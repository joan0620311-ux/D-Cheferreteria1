<?php
require_once 'seguridad.php';
require_once 'conexion.php';

$mysqli->set_charset('utf8mb4');

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$error = '';
$ok = '';

$tablasCreadas = $mysqli->query("
    CREATE TABLE IF NOT EXISTS compras_inventario (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        proveedor VARCHAR(150) NOT NULL,
        documento VARCHAR(80) NULL,
        usuario VARCHAR(150) NOT NULL,
        observaciones TEXT NULL,
        total DECIMAL(12,2) NOT NULL DEFAULT 0,
        fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_compras_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

if (!$tablasCreadas) {
    $error = 'No se pudo preparar la tabla de compras.';
}

if ($error === '') {
    $tablasCreadas = $mysqli->query("
        CREATE TABLE IF NOT EXISTS compras_inventario_detalles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            compra_id INT UNSIGNED NOT NULL,
            producto_id INT NOT NULL,
            producto_nombre VARCHAR(150) NOT NULL,
            cantidad INT UNSIGNED NOT NULL,
            costo_unitario DECIMAL(12,2) NOT NULL DEFAULT 0,
            subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
            INDEX idx_detalles_compra (compra_id),
            INDEX idx_detalles_producto (producto_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if (!$tablasCreadas) {
        $error = 'No se pudo preparar el detalle de las compras.';
    }
}

if ($error === '') {
    $tablasCreadas = $mysqli->query("
        CREATE TABLE IF NOT EXISTS movimientos_inventario (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            producto_id INT NOT NULL,
            tipo VARCHAR(10) NOT NULL,
            cantidad INT UNSIGNED NOT NULL,
            motivo VARCHAR(255) NOT NULL DEFAULT '',
            usuario VARCHAR(150) NOT NULL DEFAULT '',
            fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_movimientos_producto (producto_id),
            INDEX idx_movimientos_fecha (fecha)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if (!$tablasCreadas) {
        $error = 'No se pudo preparar el historial de movimientos del inventario.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $proveedor = trim((string)($_POST['proveedor'] ?? ''));
    $documento = trim((string)($_POST['documento'] ?? ''));
    $observaciones = trim((string)($_POST['observaciones'] ?? ''));

    $productosPost = $_POST['producto_id'] ?? [];
    $cantidadesPost = $_POST['cantidad'] ?? [];
    $costosPost = $_POST['costo'] ?? [];

    $lineas = [];
    $productosUsados = [];

    if (!is_array($productosPost) || !is_array($cantidadesPost) || !is_array($costosPost)) {
        $error = 'Los productos enviados no son válidos.';
    } else {
        foreach ($productosPost as $i => $productoTexto) {
            $productoId = filter_var(
                $productoTexto,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            $cantidad = filter_var(
                $cantidadesPost[$i] ?? '',
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            $costoTexto = trim((string)($costosPost[$i] ?? '0'));

            if ($productoId === false || $cantidad === false || !is_numeric($costoTexto)) {
                $error = 'Revisa el producto, la cantidad y el costo de cada línea.';
                break;
            }

            $costo = (float)$costoTexto;

            if ($costo < 0) {
                $error = 'El costo de compra no puede ser negativo.';
                break;
            }

            if (isset($productosUsados[$productoId])) {
                $error = 'No repitas el mismo producto en varias líneas de la compra.';
                break;
            }

            $productosUsados[$productoId] = true;

            $lineas[] = [
                'producto_id' => (int)$productoId,
                'cantidad' => (int)$cantidad,
                'costo' => $costo
            ];
        }
    }

    if ($error === '' && !$lineas) {
        $error = 'Agrega al menos un producto a la compra.';
    }

    if ($error === '' && $proveedor === '') {
        $proveedor = 'Sin especificar';
    }

    if ($error === '' && mb_strlen($proveedor) > 150) {
        $error = 'El nombre del proveedor no puede superar 150 caracteres.';
    }

    if ($error === '' && mb_strlen($documento) > 80) {
        $error = 'El número de factura o documento no puede superar 80 caracteres.';
    }

    if ($error === '') {
        try {
            $mysqli->begin_transaction();

            $totalCompra = 0;
            $lineasValidadas = [];

            foreach ($lineas as $linea) {
                $productoId = $linea['producto_id'];

                $stmtProducto = $mysqli->prepare(
                    'SELECT nombre, existencia
                     FROM productos
                     WHERE id = ? AND activo = 1
                     FOR UPDATE'
                );

                if (!$stmtProducto) {
                    throw new Exception('No se pudo consultar un producto.');
                }

                $stmtProducto->bind_param('i', $productoId);
                $stmtProducto->execute();
                $producto = $stmtProducto->get_result()->fetch_assoc();
                $stmtProducto->close();

                if (!$producto) {
                    throw new Exception('Uno de los productos no existe o está inactivo.');
                }

                $cantidad = $linea['cantidad'];
                $costo = $linea['costo'];
                $subtotal = $cantidad * $costo;
                $totalCompra += $subtotal;

                $lineasValidadas[] = [
                    'producto_id' => $productoId,
                    'producto_nombre' => $producto['nombre'],
                    'cantidad' => $cantidad,
                    'costo' => $costo,
                    'subtotal' => $subtotal
                ];
            }

            $usuario = (string)($_SESSION['usuario_nombre'] ?? 'Sistema');
            $documentoGuardar = $documento !== '' ? $documento : null;

            $stmtCompra = $mysqli->prepare(
                'INSERT INTO compras_inventario
                    (proveedor, documento, usuario, observaciones, total)
                 VALUES (?, ?, ?, ?, ?)'
            );

            if (!$stmtCompra) {
                throw new Exception('No se pudo preparar el registro de la compra.');
            }

            $stmtCompra->bind_param(
                'ssssd',
                $proveedor,
                $documentoGuardar,
                $usuario,
                $observaciones,
                $totalCompra
            );

            if (!$stmtCompra->execute()) {
                throw new Exception('No se pudo guardar la compra.');
            }

            $compraId = (int)$mysqli->insert_id;
            $stmtCompra->close();

            foreach ($lineasValidadas as $linea) {
                $productoId = $linea['producto_id'];
                $nombreProducto = $linea['producto_nombre'];
                $cantidad = $linea['cantidad'];
                $costo = $linea['costo'];
                $subtotal = $linea['subtotal'];

                $stmtDetalle = $mysqli->prepare(
                    'INSERT INTO compras_inventario_detalles
                        (compra_id, producto_id, producto_nombre, cantidad, costo_unitario, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );

                if (!$stmtDetalle) {
                    throw new Exception('No se pudo preparar el detalle de la compra.');
                }

                $stmtDetalle->bind_param(
                    'iisidd',
                    $compraId,
                    $productoId,
                    $nombreProducto,
                    $cantidad,
                    $costo,
                    $subtotal
                );

                if (!$stmtDetalle->execute()) {
                    throw new Exception('No se pudo guardar el detalle de un producto.');
                }

                $stmtDetalle->close();

                $stmtStock = $mysqli->prepare(
                    'UPDATE productos
                     SET existencia = existencia + ?
                     WHERE id = ?'
                );

                if (!$stmtStock) {
                    throw new Exception('No se pudo preparar la actualización del inventario.');
                }

                $stmtStock->bind_param('ii', $cantidad, $productoId);

                if (!$stmtStock->execute()) {
                    throw new Exception('No se pudo actualizar la existencia de ' . $nombreProducto . '.');
                }

                $stmtStock->close();

                $tipo = 'entrada';
                $motivo = 'Compra #' . $compraId . ' · Proveedor: ' . $proveedor;

                $stmtMovimiento = $mysqli->prepare(
                    'INSERT INTO movimientos_inventario
                        (producto_id, tipo, cantidad, motivo, usuario)
                     VALUES (?, ?, ?, ?, ?)'
                );

                if (!$stmtMovimiento) {
                    throw new Exception('No se pudo preparar el movimiento de inventario.');
                }

                $stmtMovimiento->bind_param(
                    'isiss',
                    $productoId,
                    $tipo,
                    $cantidad,
                    $motivo,
                    $usuario
                );

                if (!$stmtMovimiento->execute()) {
                    throw new Exception('No se pudo guardar la entrada en el inventario.');
                }

                $stmtMovimiento->close();
            }

            $mysqli->commit();

            header('Location: compras.php?guardada=' . $compraId);
            exit;
        } catch (Throwable $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['guardada'])) {
    $ok = 'Compra #' . (int)$_GET['guardada']
        . ' guardada. Las existencias fueron actualizadas.';
}

$productosDisponibles = [];
$resultadoProductos = $mysqli->query(
    'SELECT id, codigo, nombre, medida, existencia
     FROM productos
     WHERE activo = 1
     ORDER BY nombre'
);

if ($resultadoProductos) {
    while ($producto = $resultadoProductos->fetch_assoc()) {
        $productosDisponibles[] = $producto;
    }
}

$comprasRecientes = [];
$resultadoCompras = $mysqli->query(
    'SELECT c.id, c.proveedor, c.documento, c.usuario, c.total, c.fecha,
            COUNT(d.id) AS cantidad_lineas
     FROM compras_inventario c
     LEFT JOIN compras_inventario_detalles d ON d.compra_id = c.id
     GROUP BY c.id, c.proveedor, c.documento, c.usuario, c.total, c.fecha
     ORDER BY c.fecha DESC, c.id DESC
     LIMIT 15'
);

if ($resultadoCompras) {
    while ($compra = $resultadoCompras->fetch_assoc()) {
        $comprasRecientes[] = $compra;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Compras y recepción | D’Ché Ferretería</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        *{box-sizing:border-box}
        body{min-height:100vh;margin:0;padding:20px 12px;background:radial-gradient(ellipse at 8% 4%,rgba(241,38,46,.2),transparent 30%),radial-gradient(ellipse at 95% 100%,rgba(36,76,154,.2),transparent 34%),linear-gradient(135deg,#0b1019,#121a27 55%,#0c121d);color:#eef3fa;font-family:"Segoe UI",Arial,sans-serif}
        .contenedor{width:100%;max-width:1400px;margin:0 auto}
        .marca{padding:18px 22px;background:linear-gradient(110deg,#101722,#1b2635 65%,#30151b);border:1px solid #344154;border-left:7px solid #f1262e;border-radius:15px;box-shadow:0 14px 40px rgba(0,0,0,.35),inset 0 -3px 0 rgba(255,211,41,.9)}
        .marca h1{margin:0;color:#fff;font-size:30px;font-weight:800}
        .marca p{margin:6px 0 0;color:#ffd329;font-size:12px;font-weight:800;letter-spacing:1.3px;text-transform:uppercase}
        .barra{display:flex;flex-wrap:wrap;gap:10px;margin:16px 0}
        .boton{display:inline-block;padding:10px 15px;background:linear-gradient(135deg,#26364c,#1a2638);border:1px solid #46566d;border-bottom:3px solid #f1262e;border-radius:8px;color:#fff;font-weight:750;text-decoration:none;cursor:pointer}
        .boton:hover{background:linear-gradient(135deg,#f1262e,#b90e19);color:#fff;text-decoration:none}
        .panel{margin-bottom:18px;padding:20px;background:linear-gradient(145deg,#1c2736,#111925);border:1px solid #344154;border-radius:14px;box-shadow:0 14px 40px rgba(0,0,0,.35)}
        h2{margin:0 0 16px;color:#fff;font-size:22px;font-weight:800}
        label{display:block;margin-bottom:5px;color:#c5cfdd;font-weight:700}
        input,select,textarea{width:100%;padding:9px 10px;background:#0d141f;border:1px solid #3a485b;border-radius:8px;color:#f5f7fb}
        input:focus,select:focus,textarea:focus{border-color:#ffd329;outline:0;box-shadow:0 0 0 3px rgba(255,211,41,.2)}
        select option{background:#131d2a;color:#fff}
        .campos{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:18px}
        .ayuda{color:#a9b5c6;font-size:13px}
        .mensaje{padding:12px 15px;margin:14px 0;border-radius:8px}
        .ok{background:#123527;border:1px solid #26764b;color:#b8f3cf}
        .error{background:#3a171d;border:1px solid #94313a;color:#ffc2c5}
        .tabla-wrap{overflow-x:auto}
        table{width:100%;min-width:850px;border-collapse:collapse;color:#eef3fa}
        th{padding:10px;background:linear-gradient(100deg,#a80e18,#e51d28);color:#fff;text-align:left}
        td{padding:9px;border:1px solid #303c4d;vertical-align:middle}
        tbody tr{background:#151e2b}
        tbody tr:nth-child(even){background:#1a2635}
        .linea select{min-width:240px}
        .linea .cantidad{width:100px}
        .linea .costo{width:130px}
        .quitar{padding:7px 10px;background:#b80e19;border:1px solid #f0444a;border-radius:7px;color:#fff;font-weight:bold;cursor:pointer}
        .acciones{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:15px}
        .total{margin-left:auto;color:#ffd329;font-size:20px;font-weight:800}
        .boton-guardar{padding:11px 17px;background:linear-gradient(115deg,#f1262e,#bd101a);border:1px solid #ff5359;border-radius:8px;color:#fff;font-weight:800;cursor:pointer}
        .vacio{text-align:center;color:#a9b5c6}
        @media(max-width:750px){body{padding:8px}.panel{padding:13px}.campos{grid-template-columns:1fr}.acciones{align-items:stretch;flex-direction:column}.total{margin-left:0}}
    </style>
</head>

<body>
<div class="contenedor">
    <header class="marca">
        <h1>D’Ché Ferretería</h1>
        <p>Inventario · Compras y recepción</p>
    </header>

    <div class="barra">
        <a class="boton" href="index.php">← Volver al inicio</a>
        <a class="boton" href="movimientos_inventario.php">Ver entradas y salidas</a>
    </div>

    <?php if ($ok !== '') { ?>
        <div class="mensaje ok"><?php echo h($ok); ?></div>
    <?php } ?>

    <?php if ($error !== '') { ?>
        <div class="mensaje error"><?php echo h($error); ?></div>
    <?php } ?>

    <main class="panel">
        <h2>Registrar compra y recibir mercancía</h2>

        <?php if (!$productosDisponibles) { ?>
            <div class="mensaje error">
                No hay productos activos. Registra productos antes de recibir mercancía.
            </div>
        <?php } else { ?>
            <form method="post" action="compras.php" id="formCompra">
                <div class="campos">
                    <div>
                        <label for="proveedor">Proveedor</label>
                        <input
                            type="text"
                            id="proveedor"
                            name="proveedor"
                            maxlength="150"
                            placeholder="Nombre del proveedor"
                        >
                    </div>

                    <div>
                        <label for="documento">Factura o documento</label>
                        <input
                            type="text"
                            id="documento"
                            name="documento"
                            maxlength="80"
                            placeholder="Número de factura (opcional)"
                        >
                    </div>

                    <div>
                        <label for="observaciones">Observaciones</label>
                        <input
                            type="text"
                            id="observaciones"
                            name="observaciones"
                            placeholder="Nota opcional"
                        >
                    </div>
                </div>

                <div class="tabla-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th>Existencia actual</th>
                                <th>Cantidad recibida</th>
                                <th>Costo unitario RD$</th>
                                <th>Subtotal</th>
                                <th>Quitar</th>
                            </tr>
                        </thead>
                        <tbody id="filasCompra"></tbody>
                    </table>
                </div>

                <div class="acciones">
                    <button type="button" class="boton" id="agregarLinea">
                        + Agregar producto
                    </button>

                    <div class="total">
                        Total de compra: RD$ <span id="totalCompra">0.00</span>
                    </div>

                    <button type="submit" class="boton-guardar">
                        Guardar compra y actualizar inventario
                    </button>
                </div>
            </form>
        <?php } ?>
    </main>

    <section class="panel">
        <h2>Compras recientes</h2>

        <div class="tabla-wrap">
            <table>
                <thead>
                    <tr>
                        <th>N.º compra</th>
                        <th>Fecha</th>
                        <th>Proveedor</th>
                        <th>Documento</th>
                        <th>Productos</th>
                        <th>Total</th>
                        <th>Registrado por</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($comprasRecientes) { ?>
                        <?php foreach ($comprasRecientes as $compra) { ?>
                            <tr>
                                <td>#<?php echo (int)$compra['id']; ?></td>
                                <td><?php echo h(date('d/m/Y h:i A', strtotime($compra['fecha']))); ?></td>
                                <td><?php echo h($compra['proveedor']); ?></td>
                                <td><?php echo h($compra['documento'] ?: '—'); ?></td>
                                <td><?php echo (int)$compra['cantidad_lineas']; ?></td>
                                <td>RD$ <?php echo number_format((float)$compra['total'], 2); ?></td>
                                <td><?php echo h($compra['usuario']); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="7" class="vacio">Todavía no hay compras registradas.</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
const productos = <?php echo json_encode(
    $productosDisponibles,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
); ?>;

const cuerpo = document.getElementById('filasCompra');
const botonAgregar = document.getElementById('agregarLinea');
const totalCompra = document.getElementById('totalCompra');

function escaparHtml(texto) {
    return String(texto)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function opcionesProductos() {
    let html = '<option value="">Selecciona un producto</option>';

    productos.forEach(function (producto) {
        const medida = producto.medida ? ' · ' + producto.medida : '';
        const etiqueta = producto.nombre + medida +
            ' · Existencia: ' + producto.existencia;

        html += '<option value="' + Number(producto.id) + '">' +
            escaparHtml(etiqueta) + '</option>';
    });

    return html;
}

function agregarFila() {
    const fila = document.createElement('tr');
    fila.className = 'linea';

    fila.innerHTML = `
        <td>
            <select name="producto_id[]" class="producto" required>
                ${opcionesProductos()}
            </select>
        </td>
        <td class="existencia">—</td>
        <td>
            <input
                type="number"
                name="cantidad[]"
                class="cantidad"
                min="1"
                step="1"
                value="1"
                required
            >
        </td>
        <td>
            <input
                type="number"
                name="costo[]"
                class="costo"
                min="0"
                step="0.01"
                value="0"
                required
            >
        </td>
        <td class="subtotal">RD$ 0.00</td>
        <td>
            <button type="button" class="quitar">Quitar</button>
        </td>
    `;

    cuerpo.appendChild(fila);
    actualizarTotal();
}

function actualizarFila(fila) {
    const seleccion = fila.querySelector('.producto');
    const cantidad = Number(fila.querySelector('.cantidad').value || 0);
    const costo = Number(fila.querySelector('.costo').value || 0);
    const producto = productos.find(function (item) {
        return Number(item.id) === Number(seleccion.value);
    });

    fila.querySelector('.existencia').textContent =
        producto ? producto.existencia : '—';

    const subtotal = cantidad > 0 && costo >= 0 ? cantidad * costo : 0;
    fila.querySelector('.subtotal').textContent =
        'RD$ ' + subtotal.toFixed(2);

    actualizarTotal();
}

function actualizarTotal() {
    let total = 0;

    cuerpo.querySelectorAll('.linea').forEach(function (fila) {
        const cantidad = Number(fila.querySelector('.cantidad').value || 0);
        const costo = Number(fila.querySelector('.costo').value || 0);

        if (cantidad > 0 && costo >= 0) {
            total += cantidad * costo;
        }
    });

    totalCompra.textContent = total.toFixed(2);
}

botonAgregar.addEventListener('click', agregarFila);

cuerpo.addEventListener('input', function (evento) {
    const fila = evento.target.closest('.linea');
    if (fila) {
        actualizarFila(fila);
    }
});

cuerpo.addEventListener('change', function (evento) {
    const fila = evento.target.closest('.linea');
    if (fila) {
        actualizarFila(fila);
    }
});

cuerpo.addEventListener('click', function (evento) {
    if (evento.target.classList.contains('quitar')) {
        evento.target.closest('.linea').remove();

        if (!cuerpo.querySelector('.linea')) {
            agregarFila();
        }

        actualizarTotal();
    }
});

document.getElementById('formCompra')?.addEventListener('submit', function (evento) {
    const filas = Array.from(cuerpo.querySelectorAll('.linea'));
    const productosElegidos = filas.map(function (fila) {
        return fila.querySelector('.producto').value;
    });

    if (filas.length === 0 || productosElegidos.some(function (id) { return !id; })) {
        evento.preventDefault();
        alert('Selecciona un producto en cada línea de la compra.');
        return;
    }

    if (new Set(productosElegidos).size !== productosElegidos.length) {
        evento.preventDefault();
        alert('No repitas el mismo producto. Pon su cantidad en una sola línea.');
        return;
    }

    if (!confirm('¿Guardar la compra y sumar estas cantidades al inventario?')) {
        evento.preventDefault();
    }
});

if (cuerpo) {
    agregarFila();
}
</script>
</body>
</html>
<?php
$mysqli->close();
?>