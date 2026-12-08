<?php
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/conexion.php';

$mysqli->set_charset('utf8mb4');

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function dinero($valor)
{
    return 'RD$ ' . number_format((float)$valor, 2);
}

$mysqli->query("
    CREATE TABLE IF NOT EXISTS anulaciones_venta (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        venta_id INT NOT NULL,
        usuario VARCHAR(150) NOT NULL,
        motivo VARCHAR(500) NOT NULL,
        monto DECIMAL(12,2) NOT NULL DEFAULT 0,
        fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_anulacion_venta (venta_id),
        INDEX idx_anulacion_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$error = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ventaId = filter_var($_POST['venta_id'] ?? '', FILTER_VALIDATE_INT);
    $motivo = trim((string)($_POST['motivo'] ?? ''));

    if (!$ventaId || $ventaId < 1) {
        $error = 'El número de venta no es válido.';
    } elseif ($motivo === '') {
        $error = 'Escribe el motivo de la anulación.';
    } elseif (mb_strlen($motivo) > 500) {
        $error = 'El motivo no puede superar 500 caracteres.';
    } else {
        try {
            $mysqli->begin_transaction();

            $stmt = $mysqli->prepare(
                'SELECT id, estado, total
                 FROM ventas
                 WHERE id = ?
                 FOR UPDATE'
            );

            if (!$stmt) {
                throw new Exception('No se pudo consultar la venta.');
            }

            $stmt->bind_param('i', $ventaId);
            $stmt->execute();
            $venta = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$venta) {
                throw new Exception('No existe una venta con ese número.');
            }

            if (mb_strtolower((string)$venta['estado'], 'UTF-8') !== 'completada') {
                throw new Exception('Solo se pueden anular ventas que estén completadas.');
            }

            $stmt = $mysqli->prepare(
                'SELECT producto_id, cantidad
                 FROM venta_detalles
                 WHERE venta_id = ?
                 FOR UPDATE'
            );

            if (!$stmt) {
                throw new Exception('No se pudieron consultar los productos de la venta.');
            }

            $stmt->bind_param('i', $ventaId);
            $stmt->execute();
            $resDetalles = $stmt->get_result();

            $detalles = [];

            while ($detalle = $resDetalles->fetch_assoc()) {
                $detalles[] = $detalle;
            }

            $stmt->close();

            if (!$detalles) {
                throw new Exception('La venta no tiene productos para devolver al inventario.');
            }

            foreach ($detalles as $detalle) {
                $productoId = (int)$detalle['producto_id'];
                $cantidad = (int)$detalle['cantidad'];

                if ($productoId < 1 || $cantidad < 1) {
                    throw new Exception('Hay un producto o una cantidad inválida en la venta.');
                }

                $stmt = $mysqli->prepare(
                    'SELECT nombre
                     FROM productos
                     WHERE id = ?
                     FOR UPDATE'
                );

                if (!$stmt) {
                    throw new Exception('No se pudo verificar un producto de la venta.');
                }

                $stmt->bind_param('i', $productoId);
                $stmt->execute();
                $producto = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$producto) {
                    throw new Exception(
                        'Un producto de esta venta ya no existe en el inventario. No se anuló la venta.'
                    );
                }

                $stmt = $mysqli->prepare(
                    'UPDATE productos
                     SET existencia = existencia + ?
                     WHERE id = ?'
                );

                if (!$stmt) {
                    throw new Exception('No se pudo preparar la reposición del inventario.');
                }

                $stmt->bind_param('ii', $cantidad, $productoId);

                if (!$stmt->execute()) {
                    throw new Exception(
                        'No se pudo reponer la existencia de ' . $producto['nombre'] . '.'
                    );
                }

                $stmt->close();

                $tipo = 'entrada';
                $razonMovimiento = 'Devolución por anulación de venta #' . $ventaId;
                $usuario = (string)($_SESSION['usuario_nombre'] ?? 'Sistema');

                $stmt = $mysqli->prepare(
                    'INSERT INTO movimientos_inventario
                        (producto_id, tipo, cantidad, motivo, usuario)
                     VALUES (?, ?, ?, ?, ?)'
                );

                if (!$stmt) {
                    throw new Exception('No se pudo preparar el historial del inventario.');
                }

                $stmt->bind_param(
                    'isiss',
                    $productoId,
                    $tipo,
                    $cantidad,
                    $razonMovimiento,
                    $usuario
                );

                if (!$stmt->execute()) {
                    throw new Exception('No se pudo guardar el movimiento del inventario.');
                }

                $stmt->close();
            }

            $estadoAnulada = 'anulada';

            $stmt = $mysqli->prepare(
                'UPDATE ventas
                 SET estado = ?
                 WHERE id = ?'
            );

            if (!$stmt) {
                throw new Exception('No se pudo actualizar el estado de la venta.');
            }

            $stmt->bind_param('si', $estadoAnulada, $ventaId);

            if (!$stmt->execute()) {
                throw new Exception('No se pudo marcar la venta como anulada.');
            }

            $stmt->close();

            $usuario = (string)($_SESSION['usuario_nombre'] ?? 'Sistema');
            $monto = (float)$venta['total'];

            $stmt = $mysqli->prepare(
                'INSERT INTO anulaciones_venta
                    (venta_id, usuario, motivo, monto)
                 VALUES (?, ?, ?, ?)'
            );

            if (!$stmt) {
                throw new Exception('No se pudo preparar el registro de auditoría.');
            }

            $stmt->bind_param('issd', $ventaId, $usuario, $motivo, $monto);

            if (!$stmt->execute()) {
                throw new Exception('No se pudo guardar el registro de auditoría.');
            }

            $stmt->close();

            $mysqli->commit();

            header('Location: devoluciones.php?anulada=' . $ventaId);
            exit;
        } catch (Throwable $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['anulada'])) {
    $ok = 'La venta #' . (int)$_GET['anulada']
        . ' fue anulada y sus productos regresaron al inventario.';
}

$filtro = trim((string)($_GET['buscar'] ?? ''));
$ventas = [];

if ($filtro !== '' && ctype_digit($filtro)) {
    $ventaIdFiltro = (int)$filtro;

    $stmt = $mysqli->prepare("
        SELECT
            v.id,
            v.fecha,
            v.estado,
            v.total,
            COALESCE(c.nombre, 'Consumidor final') AS cliente,
            GROUP_CONCAT(
                CONCAT(p.nombre, ' × ', vd.cantidad)
                ORDER BY p.nombre
                SEPARATOR ', '
            ) AS productos
        FROM ventas v
        LEFT JOIN clientes c ON c.id = v.cliente_id
        LEFT JOIN venta_detalles vd ON vd.venta_id = v.id
        LEFT JOIN productos p ON p.id = vd.producto_id
        WHERE v.id = ?
        GROUP BY v.id, v.fecha, v.estado, v.total, c.nombre
        ORDER BY v.id DESC
    ");

    $stmt->bind_param('i', $ventaIdFiltro);
} else {
    $stmt = $mysqli->prepare("
        SELECT
            v.id,
            v.fecha,
            v.estado,
            v.total,
            COALESCE(c.nombre, 'Consumidor final') AS cliente,
            GROUP_CONCAT(
                CONCAT(p.nombre, ' × ', vd.cantidad)
                ORDER BY p.nombre
                SEPARATOR ', '
            ) AS productos
        FROM ventas v
        LEFT JOIN clientes c ON c.id = v.cliente_id
        LEFT JOIN venta_detalles vd ON vd.venta_id = v.id
        LEFT JOIN productos p ON p.id = vd.producto_id
        WHERE DATE(v.fecha) = CURDATE()
        GROUP BY v.id, v.fecha, v.estado, v.total, c.nombre
        ORDER BY v.fecha DESC, v.id DESC
    ");
}

if ($stmt) {
    $stmt->execute();
    $resultado = $stmt->get_result();

    while ($fila = $resultado->fetch_assoc()) {
        $ventas[] = $fila;
    }

    $stmt->close();
}

$mysqli->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Devoluciones y anulaciones | D’Ché Ferretería</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 20px 12px;
            background: #0b1019;
            color: #eef3fa;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .contenedor {
            max-width: 1450px;
            margin: auto;
        }

        .marca {
            padding: 16px 22px;
            background: linear-gradient(110deg, #101722, #1b2635 65%, #30151b);
            border: 1px solid #344154;
            border-left: 7px solid #f1262e;
            border-radius: 15px;
            box-shadow: 0 14px 40px #0006, inset 0 -3px #ffd329;
        }

        .marca h1 {
            margin: 0;
            color: #fff;
            font-size: 30px;
            font-weight: 800;
        }

        .marca p {
            margin: 5px 0 0;
            color: #ffd329;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .barra {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            align-items: center;
            margin: 16px 0;
        }

        .boton {
            display: inline-block;
            padding: 10px 15px;
            background: #26364c;
            border: 1px solid #46566d;
            border-bottom: 3px solid #f1262e;
            border-radius: 8px;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            cursor: pointer;
        }

        .boton:hover {
            background: #f1262e;
            color: #fff;
            text-decoration: none;
        }

        .panel {
            padding: 18px;
            background: linear-gradient(145deg, #1c2736, #111925);
            border: 1px solid #344154;
            border-radius: 14px;
            box-shadow: 0 14px 40px #0006;
        }

        h2 {
            margin: 0 0 12px;
            color: #fff;
            font-size: 22px;
        }

        .ayuda {
            color: #a9b5c6;
            line-height: 1.5;
        }

        .filtro {
            display: flex;
            align-items: end;
            gap: 8px;
            margin: 16px 0;
        }

        label {
            display: block;
            margin-bottom: 5px;
            color: #c5cfdd;
            font-weight: 700;
        }

        input {
            height: 40px;
            padding: 8px 10px;
            background: #0d141f;
            border: 1px solid #3a485b;
            border-radius: 8px;
            color: #f5f7fb;
        }

        .alerta {
            padding: 12px 14px;
            margin: 12px 0;
            border-radius: 8px;
        }

        .error {
            background: #3a171d;
            border: 1px solid #94313a;
            color: #ffc2c5;
        }

        .ok {
            background: #123527;
            border: 1px solid #26764b;
            color: #b8f3cf;
        }

        .tabla {
            overflow: auto;
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th {
            padding: 10px;
            background: linear-gradient(100deg, #a80e18, #e51d28);
            color: #fff;
            text-align: left;
        }

        td {
            padding: 10px;
            border: 1px solid #303c4d;
            vertical-align: top;
        }

        tbody tr {
            background: #151e2b;
        }

        tbody tr:nth-child(even) {
            background: #1a2635;
        }

        .estado {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            background: #263448;
            color: #ffd329;
            font-size: 12px;
            font-weight: bold;
        }

        .estado.completada {
            background: #123527;
            color: #b8f3cf;
        }

        .anular {
            padding: 7px 10px;
            background: #b80e19;
            border: 1px solid #f0444a;
            border-radius: 7px;
            color: #fff;
            font-weight: bold;
            cursor: pointer;
        }

        .anular:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .vacio {
            text-align: center;
            color: #a9b5c6;
        }

        .modal-confirmacion {
            position: fixed;
            z-index: 5000;
            inset: 0;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(3, 7, 13, .82);
            backdrop-filter: blur(6px);
        }

        .modal-confirmacion.abierto {
            display: flex;
        }

        .modal-caja {
            width: min(480px, 96vw);
            overflow: hidden;
            background: linear-gradient(145deg, #1c2736, #111925);
            border: 1px solid #46566d;
            border-top: 4px solid #f1262e;
            border-bottom: 3px solid #ffd329;
            border-radius: 14px;
            box-shadow: 0 22px 65px rgba(0, 0, 0, .7);
            color: #eef3fa;
        }

        .modal-cabecera {
            padding: 16px 20px 8px;
            color: #ffd329;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.2px;
            text-transform: uppercase;
        }

        .modal-contenido {
            padding: 8px 20px 18px;
        }

        .modal-contenido h3 {
            margin: 0 0 10px;
            color: #fff;
            font-size: 21px;
        }

        .modal-contenido p {
            margin: 0;
            color: #c5cfdd;
            line-height: 1.5;
        }

        .modal-ayuda {
            margin-top: 8px !important;
            color: #a9b5c6 !important;
            font-size: 13px;
        }

        .modal-acciones {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            padding: 14px 20px 18px;
            border-top: 1px solid #344154;
        }

        .modal-acciones button {
            min-height: 40px;
            padding: 9px 15px;
            border: 1px solid transparent;
            border-radius: 8px;
            color: #fff;
            font-weight: 750;
            cursor: pointer;
        }

        .modal-cancelar {
            background: #26364c;
            border-color: #46566d !important;
        }

        .modal-cancelar:hover {
            background: #344861;
            border-color: #ffd329 !important;
        }

        .modal-confirmar {
            background: linear-gradient(115deg, #f1262e, #bd101a);
            border-color: #ff5359 !important;
            box-shadow: 0 5px 15px rgba(241, 38, 46, .25);
        }

        .modal-confirmar:hover {
            filter: brightness(1.12);
        }

        .modal-acciones button:focus-visible {
            outline: 3px solid #ffd329;
            outline-offset: 2px;
        }
        @media (max-width: 650px) {
            body {
                padding: 8px;
            }

            .panel {
                padding: 12px;
            }

            .barra,
            .filtro {
                align-items: stretch;
                flex-direction: column;
            }

            .filtro input {
                width: 100%;
            }
        }
    </style>
</head>

<body>
<div class="contenedor">
    <header class="marca">
        <h1>D’Ché Ferretería</h1>
        <p>Control de devoluciones · anulación de ventas</p>
    </header>

    <div class="barra">
        <a class="boton" href="ventas_dia.php">← Volver a ventas del día</a>
        <a class="boton" href="index.php">Punto de venta</a>
    </div>

    <main class="panel">
        <h2>Devoluciones y anulaciones</h2>

        <p class="ayuda">
            Esta acción anula la venta completa, repone todos sus productos
            y registra el movimiento en el inventario y en la auditoría.
            Busca por número de venta; sin búsqueda se muestran las ventas de hoy.
        </p>

        <?php if ($error !== '') { ?>
            <div class="alerta error"><?php echo h($error); ?></div>
        <?php } ?>

        <?php if ($ok !== '') { ?>
            <div class="alerta ok"><?php echo h($ok); ?></div>
        <?php } ?>

        <form method="get" class="filtro">
            <div>
                <label for="buscar">Número de venta</label>
                <input
                    id="buscar"
                    name="buscar"
                    inputmode="numeric"
                    value="<?php echo h($filtro); ?>"
                    placeholder="Ejemplo: 125"
                >
            </div>

            <button class="boton" type="submit">Buscar venta</button>
        </form>

        <div class="tabla">
            <table>
                <thead>
                    <tr>
                        <th>Venta</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Productos</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$ventas) { ?>
                        <tr>
                            <td colspan="7" class="vacio">
                                No hay ventas para mostrar.
                            </td>
                        </tr>
                    <?php } else { ?>
                        <?php foreach ($ventas as $venta) {
                            $completada = mb_strtolower(
                                (string)$venta['estado'],
                                'UTF-8'
                            ) === 'completada';
                        ?>
                            <tr>
                                <td>#<?php echo (int)$venta['id']; ?></td>
                                <td>
                                    <?php
                                    echo h(date(
                                        'd/m/Y h:i A',
                                        strtotime($venta['fecha'])
                                    ));
                                    ?>
                                </td>
                                <td><?php echo h($venta['cliente']); ?></td>
                                <td>
                                    <?php
                                    echo h($venta['productos'] ?: 'Sin detalle');
                                    ?>
                                </td>
                                <td><?php echo dinero($venta['total']); ?></td>
                                <td>
                                    <span class="estado <?php echo $completada ? 'completada' : ''; ?>">
                                        <?php echo h($venta['estado']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($completada) { ?>
                                        <form method="post" onsubmit="return confirmarAnulacion(this);">
                                            <input
                                                type="hidden"
                                                name="venta_id"
                                                value="<?php echo (int)$venta['id']; ?>"
                                            >
                                            <input
                                                type="text"
                                                name="motivo"
                                                maxlength="500"
                                                placeholder="Motivo obligatorio"
                                                required
                                            >
                                            <button class="anular" type="submit">
                                                Anular y devolver
                                            </button>
                                        </form>
                                    <?php } else { ?>
                                        <span class="ayuda">Sin acción</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

<div class="modal-confirmacion" id="modalConfirmacionAnulacion"
     aria-hidden="true">
    <section class="modal-caja" role="dialog" aria-modal="true"
             aria-labelledby="tituloConfirmacionAnulacion">
        <div class="modal-cabecera">D’Ché Ferretería · Confirmación</div>
        <div class="modal-contenido">
            <h3 id="tituloConfirmacionAnulacion">
                ¿Estás seguro de anular esta Factura?
            </h3>
            <p>La venta se anulará y sus productos regresarán al inventario.</p>
            <p class="modal-ayuda">Esta acción no se puede deshacer.</p>
        </div>
        <div class="modal-acciones">
            <button type="button" class="modal-cancelar" id="cancelarAnulacion">
                No, cancelar
            </button>
            <button type="button" class="modal-confirmar" id="confirmarAnulacion">
                Sí, anular factura
            </button>
        </div>
    </section>
</div>

<script>
let formularioAnulacionPendiente = null;
let botonAnulacionAnterior = null;

const modalAnulacion = document.getElementById('modalConfirmacionAnulacion');
const botonCancelarAnulacion = document.getElementById('cancelarAnulacion');
const botonConfirmarAnulacion = document.getElementById('confirmarAnulacion');

function cerrarModalAnulacion() {
    modalAnulacion.classList.remove('abierto');
    modalAnulacion.setAttribute('aria-hidden', 'true');
    formularioAnulacionPendiente = null;

    if (botonAnulacionAnterior) {
        botonAnulacionAnterior.focus();
    }
}

function confirmarAnulacion(formulario) {
    const campoMotivo = formulario.querySelector('[name="motivo"]');

    if (!campoMotivo.value.trim()) {
        campoMotivo.focus();
        return false;
    }

    formularioAnulacionPendiente = formulario;
    botonAnulacionAnterior = formulario.querySelector('button[type="submit"]');
    modalAnulacion.classList.add('abierto');
    modalAnulacion.setAttribute('aria-hidden', 'false');
    botonCancelarAnulacion.focus();
    return false;
}

botonCancelarAnulacion.addEventListener('click', cerrarModalAnulacion);

botonConfirmarAnulacion.addEventListener('click', function () {
    if (!formularioAnulacionPendiente) return;

    const formulario = formularioAnulacionPendiente;
    modalAnulacion.classList.remove('abierto');
    modalAnulacion.setAttribute('aria-hidden', 'true');
    formularioAnulacionPendiente = null;
    HTMLFormElement.prototype.submit.call(formulario);
});

modalAnulacion.addEventListener('click', function (evento) {
    if (evento.target === modalAnulacion) {
        cerrarModalAnulacion();
    }
});

document.addEventListener('keydown', function (evento) {
    if (
        evento.key === 'Escape' &&
        modalAnulacion.classList.contains('abierto')
    ) {
        cerrarModalAnulacion();
    }
});
</script>
</body>
</html>