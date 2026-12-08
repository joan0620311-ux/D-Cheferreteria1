<?php
require_once 'seguridad.php';
require_once 'conexion.php';

$mysqli->set_charset('utf8mb4');

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function dinero($valor)
{
    return 'RD$ ' . number_format((float)$valor, 2);
}

$error = '';
$productos = [];
$vendedores = [];

$resultadoProductos = $mysqli->query(
    "SELECT id, codigo, nombre, medida, precio, existencia
     FROM productos
     WHERE activo = 1 AND existencia > 0
     ORDER BY nombre"
);

if ($resultadoProductos) {
    while ($fila = $resultadoProductos->fetch_assoc()) {
        $productos[] = [
            'id' => (int)$fila['id'],
            'codigo' => (string)($fila['codigo'] ?? ''),
            'nombre' => (string)$fila['nombre'],
            'medida' => (string)($fila['medida'] ?? ''),
            'precio' => (float)$fila['precio'],
            'existencia' => (int)$fila['existencia']
        ];
    }
}

$resultadoVendedores = $mysqli->query(
    "SELECT id, nombre FROM usuarios WHERE activo = 1 ORDER BY nombre"
);

if ($resultadoVendedores) {
    while ($fila = $resultadoVendedores->fetch_assoc()) {
        $vendedores[] = $fila;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clienteNombre = trim((string)($_POST['cliente_nombre'] ?? ''));
    $clienteId = null;
    $vendedorId = filter_var($_POST['vendedor_id'] ?? '', FILTER_VALIDATE_INT);
    $ubicacionEntrega = trim((string)($_POST['ubicacion_entrega'] ?? ''));
    $metodoPago = $_POST['metodo_pago'] ?? 'efectivo';

    $montoPago = filter_var(
        trim((string)($_POST['monto_pago'] ?? '0')),
        FILTER_VALIDATE_FLOAT
    );

    $ids = $_POST['producto_id'] ?? [];
    $cantidades = $_POST['cantidad'] ?? [];
    $precios = $_POST['precio'] ?? [];

    if (strlen($clienteNombre) > 120) {
        $error = 'El nombre del cliente no puede superar 120 caracteres.';
    } elseif (strlen($ubicacionEntrega) > 250) {
        $error = 'La ubicación de entrega no puede superar 250 caracteres.';
    } elseif (!$vendedorId || $vendedorId < 1) {
        $error = 'Selecciona el vendedor responsable de la venta.';
    } elseif ($montoPago === false || $montoPago < 0) {
        $error = 'Escribe un monto recibido válido.';
    } elseif (!is_array($ids) || !is_array($cantidades) || !is_array($precios)) {
        $error = 'Los productos de la venta no son válidos.';
    } else {
        $detalles = [];
        $cantidadesPorProducto = [];

        foreach ($ids as $i => $idTexto) {
            $idProducto = filter_var($idTexto, FILTER_VALIDATE_INT);

            if (!$idProducto || $idProducto < 1) {
                continue;
            }

            $cantidad = filter_var(
                trim((string)($cantidades[$i] ?? '')),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            $precio = filter_var(
                trim((string)($precios[$i] ?? '')),
                FILTER_VALIDATE_FLOAT
            );

            if ($cantidad === false) {
                $error = 'La cantidad debe ser un entero mayor que cero.';
                break;
            }

            if ($precio === false || $precio < 0) {
                $error = 'El precio debe ser válido y no negativo.';
                break;
            }

            $detalles[] = [
                'id' => (int)$idProducto,
                'cantidad' => (int)$cantidad,
                'precio' => (float)$precio
            ];

            $cantidadesPorProducto[$idProducto] =
                ($cantidadesPorProducto[$idProducto] ?? 0) + (int)$cantidad;
        }

        if ($error === '' && !$detalles) {
            $error = 'Agrega por lo menos un producto a la venta.';
        }

        if ($error === '') {
            try {
                $mysqli->begin_transaction();

                foreach ($cantidadesPorProducto as $idProducto => $cantidadTotal) {
                    $stmtProducto = $mysqli->prepare(
                        'SELECT nombre, existencia
                         FROM productos
                         WHERE id = ? AND activo = 1
                         FOR UPDATE'
                    );

                    if (!$stmtProducto) {
                        throw new Exception('No se pudo consultar el producto.');
                    }

                    $stmtProducto->bind_param('i', $idProducto);
                    $stmtProducto->execute();
                    $producto = $stmtProducto->get_result()->fetch_assoc();
                    $stmtProducto->close();

                    if (!$producto) {
                        throw new Exception(
                            'Uno de los productos ya no está disponible.'
                        );
                    }

                    if ($cantidadTotal > (int)$producto['existencia']) {
                        throw new Exception(
                            'No hay existencias suficientes de '
                            . $producto['nombre'] . '.'
                        );
                    }
                }

                $subtotal = 0;

                foreach ($detalles as $detalle) {
                    $subtotal += $detalle['cantidad'] * $detalle['precio'];
                }

                $metodos = [
                    'efectivo',
                    'tarjeta',
                    'transferencia',
                    'otro',
                    'credito'
                ];

                if (!in_array($metodoPago, $metodos, true)) {
                    throw new Exception('Selecciona una forma de pago válida.');
                }

                if ($montoPago > $subtotal) {
                    throw new Exception(
                        'El monto recibido no puede superar el total.'
                    );
                }

                if ($metodoPago === 'credito') {
                    $montoPago = 0;
                }

                $impuesto = 0;
                $total = $subtotal;
                $estado = 'completada';

                if ($clienteNombre !== '') {
                    $stmtCliente = $mysqli->prepare(
                        'INSERT INTO clientes (nombre, activo) VALUES (?, 1)'
                    );

                    if (!$stmtCliente) {
                        throw new Exception('No se pudo preparar el registro del cliente.');
                    }

                    $stmtCliente->bind_param('s', $clienteNombre);

                    if (!$stmtCliente->execute()) {
                        throw new Exception('No se pudo guardar el nombre del cliente.');
                    }

                    $clienteId = (int)$mysqli->insert_id;
                    $stmtCliente->close();
                }

                $stmtVenta = $mysqli->prepare(
                    'INSERT INTO ventas
                        (
                            cliente_id,
                            vendedor_id,
                            estado,
                            ubicacion_entrega,
                            subtotal,
                            impuesto,
                            total
                        )
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );

                if (!$stmtVenta) {
                    throw new Exception(
                        'No se pudo preparar el registro de la venta.'
                    );
                }

                $stmtVenta->bind_param(
                    'iissddd',
                    $clienteId,
                    $vendedorId,
                    $estado,
                    $ubicacionEntrega,
                    $subtotal,
                    $impuesto,
                    $total
                );

                if (!$stmtVenta->execute()) {
                    throw new Exception('No se pudo guardar la venta.');
                }

                $ventaId = (int)$mysqli->insert_id;
                $stmtVenta->close();

                $stmtDetalle = $mysqli->prepare(
                    'INSERT INTO venta_detalles
                        (venta_id, producto_id, cantidad, precio_unitario, subtotal)
                     VALUES (?, ?, ?, ?, ?)'
                );

                if (!$stmtDetalle) {
                    throw new Exception(
                        'No se pudieron preparar los detalles de la venta.'
                    );
                }

                foreach ($detalles as $detalle) {
                    $productoId = $detalle['id'];
                    $cantidad = $detalle['cantidad'];
                    $precio = $detalle['precio'];
                    $importe = $cantidad * $precio;

                    $stmtDetalle->bind_param(
                        'iiidd',
                        $ventaId,
                        $productoId,
                        $cantidad,
                        $precio,
                        $importe
                    );

                    if (!$stmtDetalle->execute()) {
                        throw new Exception(
                            'No se pudo guardar un producto de la venta.'
                        );
                    }
                }

                $stmtDetalle->close();

                $stmtExistencia = $mysqli->prepare(
                    'UPDATE productos
                     SET existencia = existencia - ?
                     WHERE id = ? AND existencia >= ?'
                );

                if (!$stmtExistencia) {
                    throw new Exception(
                        'No se pudo preparar la actualización de existencias.'
                    );
                }

                foreach ($cantidadesPorProducto as $productoId => $cantidadTotal) {
                    $stmtExistencia->bind_param(
                        'iii',
                        $cantidadTotal,
                        $productoId,
                        $cantidadTotal
                    );

                    if (
                        !$stmtExistencia->execute()
                        || $stmtExistencia->affected_rows !== 1
                    ) {
                        throw new Exception(
                            'No se pudo actualizar la existencia del producto.'
                        );
                    }
                }

                $stmtExistencia->close();

                if ($montoPago > 0) {
                    $referencia = 'Venta #' . $ventaId;

                    $stmtPago = $mysqli->prepare(
                        'INSERT INTO pagos_venta
                            (venta_id, usuario_id, metodo, monto, referencia)
                         VALUES (?, ?, ?, ?, ?)'
                    );

                    if (!$stmtPago) {
                        throw new Exception(
                            'No se pudo preparar el registro del pago.'
                        );
                    }

                    $stmtPago->bind_param(
                        'iisds',
                        $ventaId,
                        $vendedorId,
                        $metodoPago,
                        $montoPago,
                        $referencia
                    );

                    if (!$stmtPago->execute()) {
                        throw new Exception('No se pudo registrar el pago.');
                    }

                    $stmtPago->close();
                }

                $mysqli->commit();
                header('Location: index.php?guardada=' . $ventaId);
                exit;
            } catch (Throwable $e) {
                $mysqli->rollback();
                $error = $e->getMessage();
            }
        }
    }
}

$ventaGuardada = filter_input(INPUT_GET, 'guardada', FILTER_VALIDATE_INT);
$fechaActual = date('Y-m-d');

$consultaFolio = $mysqli->query(
    'SELECT COALESCE(MAX(id), 0) + 1 AS siguiente FROM ventas'
);

$proximoNumeroFactura = 1;

if ($consultaFolio && ($filaFolio = $consultaFolio->fetch_assoc())) {
    $proximoNumeroFactura = max(1, (int)$filaFolio['siguiente']);
}

$facturaBuscada = filter_input(INPUT_GET, 'buscar_factura', FILTER_VALIDATE_INT);
$resultadoFactura = null;

if ($facturaBuscada && $facturaBuscada > 0) {
    $stmtBuscarFactura = $mysqli->prepare(
        "SELECT
            v.id,
            v.fecha,
            v.total,
            v.estado,
            COALESCE(c.nombre, 'Consumidor final') AS cliente
         FROM ventas v
         LEFT JOIN clientes c ON c.id = v.cliente_id
         WHERE v.id = ?
         LIMIT 1"
    );

    if ($stmtBuscarFactura) {
        $stmtBuscarFactura->bind_param('i', $facturaBuscada);
        $stmtBuscarFactura->execute();
        $resultadoFactura = $stmtBuscarFactura->get_result()->fetch_assoc();
        $stmtBuscarFactura->close();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Punto de venta | D’Ché Ferretería</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">
    <script src="js/jquery-3.1.1.min.js"></script>
    <script src="js/bootstrap.min.js"></script>

    <style>
        *{box-sizing:border-box}
        html,body{width:100%;height:100%;margin:0;overflow:hidden}
        body{padding:7px 10px;background:#fff8ef;color:#292929;font-family:Arial,sans-serif}
        .app{width:100%;max-width:1600px;height:100%;margin:auto;display:flex;flex-direction:column;gap:7px}
        .marca{flex:0 0 auto;padding:7px 14px;background:linear-gradient(125deg,#a90009,#ed141b 65%,#b80912);border-radius:8px;color:#fff;box-shadow:0 3px 0 #123b9a}
        .marca h1{margin:0;color:#fff;font:italic bold 23px Georgia,serif}
        .marca p{margin:2px 0 0;color:#ffd51a;font-size:10px;font-weight:bold;text-transform:uppercase}
        .menu{flex:0 0 auto;display:flex;flex-wrap:wrap;gap:5px}
        .menu>.btn,.menu .dropdown-toggle{padding:6px 10px;background:#123b9a;border:1px solid #0b2870;border-radius:6px;color:#fff;font-weight:bold}
        .menu>.btn:hover,.menu .dropdown-toggle:hover{background:#0b2870;color:#fff}
        .menu .dropdown-menu{min-width:220px;padding:6px;border:1px solid #ead9ce;border-radius:7px;box-shadow:0 8px 18px rgba(80,17,14,.14)}
        .menu .dropdown-menu>li{margin:3px 0}
        .menu .dropdown-menu>li>a{padding:7px 10px;background:#123b9a;border-radius:5px;color:#fff;font-weight:bold}
        .menu .dropdown-menu>li>a:hover{background:#0b2870;color:#fff}
        .panel{flex:1;min-height:0;margin:0;padding:10px;background:#fff;border:1px solid #ead9ce;border-radius:8px;box-shadow:0 6px 18px rgba(80,17,14,.08);overflow:hidden}
        .encabezado{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px;padding-bottom:6px;border-bottom:3px solid #d20a12}
        .encabezado h2{margin:0;color:#123b9a;font-size:18px;font-weight:bold}
        .numero{color:#d20a12;font-size:20px;font-weight:bold}
        .datos{display:grid;grid-template-columns:135px 150px minmax(180px,1fr) minmax(180px,1fr);gap:8px}
        .campo label{display:block;margin-bottom:3px;color:#493b35;font-size:10px;font-weight:bold;text-transform:uppercase}
        .campo input,.campo select{width:100%;height:31px;padding:4px 7px;border:1px solid #d9c5b8;border-radius:5px;background:#fff}
        .campo input:focus,.campo select:focus,.buscador:focus,.cantidad:focus,.precio:focus{border-color:#123b9a;outline:0;box-shadow:0 0 0 2px rgba(18,59,154,.12)}
        .titulo-productos{flex:0 0 auto;margin:9px 0 5px;color:#123b9a;font-size:15px;font-weight:bold}
        .contenido-venta{height:calc(100% - 115px);min-height:0;display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:10px}
        .zona-productos{min-width:0;min-height:0;display:flex;flex-direction:column}
        .tabla-scroll{flex:1;min-height:0;overflow:auto;border:1px solid #ead9ce}
        .tabla{width:100%;min-width:740px;border-collapse:collapse;table-layout:fixed}
        .tabla th{position:sticky;top:0;z-index:2;padding:6px 5px;background:#123b9a;color:#fff;text-align:left;font-size:11px}
        .tabla td{padding:4px;border:1px solid #ead9ce;vertical-align:middle}
        .tabla tbody tr:nth-child(even){background:#fffaf1}
        .tabla th:nth-child(1){width:29%}
        .tabla th:nth-child(2){width:9%}
        .tabla th:nth-child(3){width:9%}
        .tabla th:nth-child(4){width:20%}
        .tabla th:nth-child(5){width:13%}
        .tabla th:nth-child(6){width:14%}
        .tabla th:nth-child(7){width:6%}
        .celda-busqueda{min-width:200px}
        .buscador{width:100%;height:30px;padding:4px 7px;border:1px solid #d9c5b8;border-radius:5px}
        .cantidad,.precio{width:100%;height:29px;padding:4px;border:1px solid #d9c5b8;border-radius:5px;text-align:right}
        .dato{color:#66574f;font-size:11px;overflow-wrap:anywhere}
        .importe{color:#123b9a;font-size:12px;font-weight:bold;white-space:nowrap}
        .fila-finalizada{background:#fffaf1!important}
        .boton-x{display:none;width:25px;height:25px;background:#d20a12;border:0;border-radius:50%;color:#fff;font-size:18px;line-height:1;cursor:pointer}
        .fila-finalizada .boton-x{display:inline-block}
        .boton-x:hover{background:#9f0710}
        .ayuda{flex:0 0 auto;margin-top:5px;color:#74675f;font-size:10px}
        .totales{align-self:start;position:sticky;top:0;padding:10px;background:#fff;border:1px solid #ead9ce;border-radius:8px;box-shadow:0 5px 15px rgba(80,17,14,.08)}
        .fila-total{display:flex;justify-content:space-between;padding:5px 0;color:#493b35;font-size:12px}
        .fila-total strong{color:#123b9a;text-align:right}
        .fila-total.final{margin-top:5px;padding-top:8px;border-top:2px solid #123b9a;font-size:19px;font-weight:bold}
        .fila-total.final strong{color:#d20a12}
        .boton-guardar{width:100%;margin-top:9px;padding:9px;background:#123b9a;border:1px solid #0b2870;border-radius:6px;color:#fff;font-weight:bold}
        .boton-guardar:hover{background:#0b2870}
        .mensaje{margin-bottom:6px;padding:6px 9px;border-radius:5px;font-size:12px}
        .ok{background:#edf8ee;border:1px solid #b9dfbd;color:#23642b}
        .error{background:#fff0ef;border:1px solid #efc2bf;color:#9f0710}
        .modal-busqueda{position:fixed;z-index:3000;inset:0;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(25,20,18,.55)}
        .modal-busqueda.abierto{display:flex}
        .ventana{width:min(760px,96vw);max-height:82vh;display:flex;flex-direction:column;overflow:hidden;background:#fff;border:1px solid #ead9ce;border-radius:12px;box-shadow:0 18px 55px rgba(0,0,0,.3)}
        .ventana:focus{outline:3px solid #f5c400}
        .ventana-cabecera{display:flex;align-items:center;gap:8px;padding:10px 13px;background:#d20a12;color:#fff}
        .ventana-cabecera h3{flex:1;margin:0;color:#fff;font-size:17px;font-weight:bold}
        .ventana-cabecera button{width:30px;height:28px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.5);border-radius:5px;color:#fff;font-size:20px;cursor:pointer}
        .ventana-cuerpo{overflow:auto;padding:10px}
        .tabla-modal{width:100%;border-collapse:collapse}
        .tabla-modal th{position:sticky;top:0;padding:9px;background:#123b9a;color:#fff;text-align:left}
        .tabla-modal td{padding:9px;border-bottom:1px solid #ead9ce}
        .tabla-modal tbody tr{cursor:pointer}
        .tabla-modal tr:nth-child(even){background:#fffaf1}
        .tabla-modal tr.activo,.tabla-modal tr:hover{background:#fff0b3}
        .sin-resultados{padding:16px;text-align:center;color:#66574f}
        .minimizado{position:fixed;z-index:3001;right:18px;bottom:14px;display:none;padding:9px 13px;background:#123b9a;border:0;border-radius:8px;color:#fff;font-weight:bold;cursor:pointer}
        .minimizado.visible{display:block}

        @media(max-height:700px){
            body{padding:4px 8px}
            .app{gap:4px}
            .marca{padding:5px 10px}
            .marca h1{font-size:20px}
            .menu{gap:3px}
            .menu>.btn,.menu .dropdown-toggle{padding:4px 8px;font-size:11px}
            .panel{padding:7px}
            .datos{gap:5px}
            .campo input,.campo select{height:27px}
            .contenido-venta{height:calc(100% - 100px);grid-template-columns:minmax(0,1fr) 275px}
            .totales{padding:7px}
            .fila-total{padding:3px 0}
        }
    </style>
    <style id="tema-ferreteria-global">
        :root {
            --wow-red: #f1262e;
            --wow-red2: #b90e19;
            --wow-blue: #244c9a;
            --wow-blue2: #18336c;
            --wow-night: #0b1019;
            --wow-panel: #151e2b;
            --wow-panel2: #1c2736;
            --wow-line: #344154;
            --wow-text: #eef3fa;
            --wow-muted: #a9b5c6;
            --wow-yellow: #ffd329;
            --wow-glow: 0 14px 40px rgba(0,0,0,.35);
        }

        html { min-height: 100%; background: var(--wow-night); }

        body {
            min-height: 100vh;
            background:
                radial-gradient(ellipse at 8% 4%, rgba(241,38,46,.2), transparent 30%),
                radial-gradient(ellipse at 95% 100%, rgba(36,76,154,.2), transparent 34%),
                linear-gradient(135deg, #0b1019 0%, #121a27 55%, #0c121d 100%) !important;
            color: var(--wow-text) !important;
            font-family: "Segoe UI", Arial, sans-serif !important;
        }

        body:before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background-image:
                linear-gradient(rgba(255,255,255,.018) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.018) 1px, transparent 1px);
            background-size: 34px 34px;
        }

        h1, h2, h3, h4 {
            color: #fff !important;
            font-weight: 800 !important;
            letter-spacing: -.35px;
        }

        .text-muted, small, .ayuda { color: var(--wow-muted) !important; }

        a { color: #ff6c70; }
        a:hover, a:focus { color: var(--wow-yellow); }

        label {
            color: #c5cfdd !important;
            font-weight: 700 !important;
            letter-spacing: .25px;
        }

        .marca {
            position: relative !important;
            overflow: hidden !important;
            padding: 16px 22px !important;
            background: linear-gradient(110deg, #101722 0%, #1b2635 65%, #30151b 100%) !important;
            border: 1px solid #344154 !important;
            border-left: 7px solid var(--wow-red) !important;
            border-radius: 15px !important;
            color: #fff !important;
            box-shadow: var(--wow-glow), inset 0 -3px 0 rgba(255,211,41,.9) !important;
        }

        .marca:after {
            content: "";
            position: absolute;
            right: 24px;
            top: -58px;
            width: 175px;
            height: 175px;
            border: 2px solid rgba(255,211,41,.24);
            border-radius: 50%;
            box-shadow: 0 0 0 16px rgba(241,38,46,.08), 0 0 0 36px rgba(255,255,255,.03);
        }

        .marca h1 {
            position: relative;
            z-index: 1;
            color: #fff !important;
            font-size: clamp(24px, 3vw, 34px) !important;
            text-shadow: 0 3px 12px rgba(0,0,0,.4);
        }

        .marca p {
            position: relative;
            z-index: 1;
            color: var(--wow-yellow) !important;
            font-weight: 800 !important;
            letter-spacing: 1.5px !important;
        }

        .menu {
            padding: 8px !important;
            background: rgba(15,22,33,.92) !important;
            border: 1px solid #2c394b !important;
            border-radius: 12px !important;
            box-shadow: var(--wow-glow) !important;
        }

        .menu > .btn, .menu .dropdown-toggle, .menu .btn {
            background: linear-gradient(135deg,#26364c,#1a2638) !important;
            border: 1px solid #3c4b61 !important;
            border-bottom: 3px solid var(--wow-red) !important;
            border-radius: 9px !important;
            color: #f4f7fb !important;
            font-weight: 750 !important;
            text-shadow: none !important;
            box-shadow: 0 4px 10px rgba(0,0,0,.22) !important;
        }

        .menu > .btn:hover, .menu .dropdown-toggle:hover, .menu .btn:hover {
            background: linear-gradient(135deg,var(--wow-red),var(--wow-red2)) !important;
            border-color: #ff6267 !important;
            color: #fff !important;
            transform: translateY(-2px) !important;
            box-shadow: 0 8px 18px rgba(241,38,46,.3) !important;
        }

        .dropdown-menu {
            padding: 7px !important;
            background: #151e2b !important;
            border: 1px solid #39485d !important;
            border-radius: 11px !important;
            box-shadow: 0 18px 42px rgba(0,0,0,.52) !important;
        }

        .dropdown-menu > li > a {
            padding: 10px 13px !important;
            border-radius: 7px !important;
            color: #edf2f8 !important;
        }

        .dropdown-menu > li > a:hover,
        .dropdown-menu > li > a:focus {
            background: #26374e !important;
            color: var(--wow-yellow) !important;
        }

        .panel, .panel-default, .panel-primary, .panel-info, .card,
        .contenedor, .contenido, .bloque, .formulario, .panel-aviso,
        .well, .totales {
            background: linear-gradient(145deg,rgba(28,39,54,.98),rgba(17,25,37,.98)) !important;
            border: 1px solid #344154 !important;
            border-radius: 14px !important;
            color: var(--wow-text) !important;
            box-shadow: var(--wow-glow) !important;
        }

        .panel-heading, .panel-primary > .panel-heading,
        .panel-info > .panel-heading, .card-header {
            background: linear-gradient(100deg,#a80e18,#e91f2b) !important;
            border-color: #fa3b43 !important;
            border-radius: 12px 12px 0 0 !important;
            color: #fff !important;
        }

        .panel-heading h1, .panel-heading h2, .panel-heading h3 { color: #fff !important; }

        .encabezado { border-color: #39475a !important; }
        .encabezado h2, .titulo-productos { color: #fff !important; }

        .numero {
            background: rgba(241,38,46,.15) !important;
            border: 1px solid rgba(241,38,46,.55) !important;
            color: #ff7378 !important;
        }

        .form-control, input[type=text], input[type=email], input[type=password],
        input[type=number], input[type=date], input[type=search], select,
        textarea, .campo input, .campo select, .buscador, .cantidad, .precio {
            background: #0d141f !important;
            border: 1px solid #3a485b !important;
            border-radius: 8px !important;
            color: #f5f7fb !important;
            box-shadow: inset 0 1px 3px rgba(0,0,0,.35) !important;
        }

        .form-control::placeholder, input::placeholder, textarea::placeholder { color: #8996a8 !important; }

        .form-control:focus, input:focus, select:focus, textarea:focus,
        .buscador:focus, .cantidad:focus, .precio:focus {
            background: #111b2a !important;
            border-color: var(--wow-yellow) !important;
            outline: 0 !important;
            box-shadow: 0 0 0 3px rgba(255,211,41,.2) !important;
        }

        select option { background: #131d2a; color: #fff; }

        .btn, button, input[type=submit], input[type=button] {
            border-radius: 8px !important;
            font-weight: 750 !important;
            transition: transform .16s ease, box-shadow .16s ease, filter .16s ease;
        }

        .btn-primary, .btn-info, button[type=submit], input[type=submit], .boton-guardar {
            background: linear-gradient(115deg,#f1262e,#bd101a) !important;
            border: 1px solid #ff5359 !important;
            color: #fff !important;
            box-shadow: 0 6px 16px rgba(241,38,46,.22) !important;
        }

        .btn-primary:hover, .btn-info:hover, button[type=submit]:hover,
        input[type=submit]:hover, .boton-guardar:hover {
            filter: brightness(1.12) !important;
            transform: translateY(-2px) !important;
            box-shadow: 0 9px 22px rgba(241,38,46,.35) !important;
        }
                .btn-danger, .btn-eliminar {
            background: #b80e19 !important;
            border-color: #f0444a !important;
            color: #fff !important;
        }

        .btn-default, .btn-secondary {
            background: #263448 !important;
            border-color: #46566d !important;
            color: #f1f4f8 !important;
        }

        .btn-default:hover, .btn-secondary:hover {
            background: #344861 !important;
            color: var(--wow-yellow) !important;
        }

        .table, table { color: var(--wow-text) !important; }

        .table, .tabla-scroll {
            background: #111925 !important;
            border-color: #344154 !important;
            border-radius: 10px !important;
        }

        .table thead th, table thead th, .tabla th, .tabla-modal th {
            background: linear-gradient(100deg,#a80e18,#e51d28) !important;
            border-color: #e9343d !important;
            color: #fff !important;
            font-weight: 800 !important;
        }

        .table td, .table th, table td, table th, .tabla td, .tabla-modal td {
            border-color: #303c4d !important;
        }

        .table tbody tr, .tabla tbody tr, .tabla-modal tbody tr {
            background: #151e2b !important;
            color: #eaf0f7 !important;
        }

        .table tbody tr:nth-child(even), .tabla tbody tr:nth-child(even),
        .tabla-modal tr:nth-child(even) {
            background: #1a2635 !important;
        }

        .table tbody tr:hover, .tabla tbody tr:hover, .tabla-modal tr:hover,
        .tabla-modal tr.activo {
            background: #29394e !important;
            color: #fff !important;
        }

        .dato { color: #bac6d5 !important; }

        .importe, .fila-total strong { color: var(--wow-yellow) !important; }
        .fila-total { color: #bdc8d6 !important; }
        .fila-total.final { border-color: #435168 !important; }
        .fila-total.final strong { color: #ff6b70 !important; }

        .alert, .mensaje { border-radius: 9px !important; }

        .alert-success, .mensaje.ok {
            background: #123527 !important;
            border-color: #26764b !important;
            color: #b8f3cf !important;
        }

        .alert-danger, .alert-warning, .mensaje.error {
            background: #3a171d !important;
            border-color: #94313a !important;
            color: #ffc2c5 !important;
        }

        .alert-info {
            background: #152a49 !important;
            border-color: #315b91 !important;
            color: #c6dcff !important;
        }

        .modal-busqueda {
            background: rgba(3,7,13,.78) !important;
            backdrop-filter: blur(7px);
        }

        .ventana {
            background: #111925 !important;
            border: 1px solid #4b5b72 !important;
            border-radius: 15px !important;
            box-shadow: 0 25px 85px rgba(0,0,0,.72) !important;
        }

        .ventana-cabecera {
            background: linear-gradient(100deg,#a80e18,#ef242e) !important;
        }

        .ventana-cuerpo { background: #111925 !important; }
        .ventana-cuerpo td { color: #edf2f8 !important; }
        .boton-x { background: var(--wow-red) !important; border-radius: 8px !important; }

        .minimizado {
            background: #243a5c !important;
            border: 1px solid var(--wow-yellow) !important;
            color: #fff !important;
            box-shadow: 0 8px 25px rgba(0,0,0,.5) !important;
        }

        hr { border-color: #344154 !important; }

        @media(max-width:768px) {
            .panel, .panel-default, .panel-primary, .panel-info, .card,
            .contenedor, .contenido, .bloque, .formulario, .panel-aviso {
                border-radius: 10px !important;
            }

            .table-responsive {
                border: 1px solid #344154 !important;
                border-radius: 9px !important;
            }
        }
    </style>

    <style>
        .marca {
            position: relative !important;
            padding-right: 76px !important;
        }

        .boton-menu {
            position: absolute;
            z-index: 20;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            width: 46px;
            height: 42px;
            border: 1px solid #58677b;
            border-radius: 10px;
            background: #202c3d;
            color: #fff;
            font-size: 25px;
            line-height: 1;
            cursor: pointer;
        }

        .boton-menu:hover {
            background: #f1262e;
            border-color: #ff6b70;
        }

        .menu {
            display: none;
            position: absolute;
            z-index: 1000;
            right: 13px;
            top: 116px;
            width: 270px;
            flex-direction: column;
            padding: 10px;
            background: #111925;
            border: 1px solid #3b4b60;
            border-radius: 13px;
            box-shadow: 0 18px 48px #0009;
        }

        .menu.abierto { display: flex; }

        .menu .btn-group { width: 100%; }

        .menu .btn-group > .btn {
            width: 100%;
            text-align: left;
        }

        .menu .dropdown-menu {
            position: static;
            float: none;
            width: 100%;
            margin: 4px 0 0;
            background: #151e2b;
        }

        .panel { position: relative; }

        .encabezado {
            display: grid;
            grid-template-columns: 1fr auto auto;
            align-items: center;
        }

        .buscar-factura {
            display: flex;
            gap: 5px;
            align-items: center;
        }

        .buscar-factura input {
            width: 145px;
            height: 34px;
            padding: 5px 8px;
            border: 1px solid #46566d;
            border-radius: 7px;
            background: #101722;
            color: #fff;
        }

        .buscar-factura button {
            height: 34px;
            padding: 0 10px;
            border: 0;
            border-radius: 7px;
            background: #244c9a;
            color: #fff;
            font-weight: bold;
        }

        .resultado-factura {
            margin: 0 0 8px;
            padding: 8px 10px;
            background: #152a49;
            border: 1px solid #315b91;
            border-radius: 8px;
            color: #eaf1fb;
            font-size: 12px;
        }

        .datos {
            grid-template-columns: 135px 150px minmax(180px,1fr);
        }

        .datos-cliente {
            display: grid;
            grid-template-columns: 110px minmax(180px,1fr) minmax(180px,1fr);
            gap: 8px;
            margin-top: 7px;
            padding: 8px;
            background: #111925;
            border: 1px solid #344154;
            border-radius: 9px;
        }

        .dato-cliente {
            align-self: end;
            min-height: 31px;
            padding: 7px 9px;
            border: 1px solid #344154;
            border-radius: 6px;
            background: #172231;
            color: #dce6f3;
            font-size: 12px;
        }

        .contenido-venta {
            height: calc(100% - 170px);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .zona-productos {
            flex: 1;
            min-height: 90px;
        }

        .totales {
            position: static;
            display: grid;
            grid-template-columns: 1.15fr 1.2fr repeat(3,minmax(105px,.7fr)) 1.2fr 150px;
            gap: 8px;
            align-items: end;
            padding: 8px;
        }

        .totales .campo { margin: 0 !important; }

        .fila-total {
            align-self: center;
            padding: 4px 0;
            gap: 6px;
        }

        .fila-total.final {
            margin: 0;
            padding: 4px 0;
            border: 0;
            font-size: 17px;
        }

        .boton-guardar {
            height: 38px;
            margin: 0;
            padding: 6px;
        }

        @media(max-height:700px) {
            .menu { top: 90px; }
            .contenido-venta { height: calc(100% - 150px); }
            .totales { padding: 5px; gap: 5px; }
            .datos-cliente { margin-top: 4px; padding: 5px; }
        }

        @media(max-width:1050px) {
            .totales { grid-template-columns: repeat(4,minmax(110px,1fr)); }
            .boton-guardar { grid-column: span 2; }
            .contenido-venta { height: calc(100% - 205px); }
        }
    </style>
</head>

<body>
<div class="app">
    <header class="marca">
        <h1>D’Ché Ferretería</h1>
        <p>Herramientas · Plomería · Cristalería · Iluminación · Maderas</p>
        <button type="button" class="boton-menu" id="botonMenu"
                aria-label="Abrir menú" aria-expanded="false">☰</button>
    </header>

    <nav class="menu" id="menuPrincipal">
        <div class="btn-group">
            <button type="button" class="btn dropdown-toggle" data-toggle="dropdown">
                Ventas <span class="caret"></span>
            </button>
            <ul class="dropdown-menu">
                <li><a href="ventas_dia.php">Ventas del día</a></li>
                <li><a href="clientes.php">Clientes</a></li>
                <li><a href="cuentas_por_cobrar.php">Cuentas por cobrar</a></li>
            </ul>
        </div>

        <div class="btn-group">
            <button type="button" class="btn dropdown-toggle" data-toggle="dropdown">
                Administradores <span class="caret"></span>
            </button>
            <ul class="dropdown-menu">
                <li><a href="usuarios_permisos.php">Usuarios y permisos</a></li>
                <li><a href="configuracion_sistema.php">Configuración del sistema</a></li>
                <li><a href="auditoria_respaldos.php">Auditoría y respaldos</a></li>
            </ul>
        </div>

        <div class="btn-group">
            <button type="button" class="btn dropdown-toggle" data-toggle="dropdown">
                Inventario <span class="caret"></span>
            </button>
            <ul class="dropdown-menu">
                <li><a href="inventario_productos.php">Productos</a></li>
                <li><a href="movimientos_inventario.php">Entradas y salidas</a></li>
                <li><a href="control_existencias.php">Control de existencias</a></li>
            </ul>
        </div>

        <div class="btn-group">
            <button type="button" class="btn dropdown-toggle" data-toggle="dropdown">
                Personal <span class="caret"></span>
            </button>
            <ul class="dropdown-menu">
                <li><a href="empleados.php">Empleados</a></li>
                <li><a href="nomina.php">Nómina</a></li>
            </ul>
        </div>

        <a href="pdf/index.php" class="btn">Reporte PDF</a>
        <a href="cierre_caja.php" class="btn">Cierre de caja</a>
    </nav>

    <main class="panel">
        <div class="encabezado">
            <h2>Factura de venta</h2>

            <form class="buscar-factura" method="GET" action="index.php">
                <input type="number" min="1" name="buscar_factura"
                       placeholder="Buscar factura N.º"
                       aria-label="Buscar factura por número">
                <button type="submit">Buscar</button>
            </form>

            <div class="numero">
                N.º <?php
                    echo str_pad(
                        (string)($ventaGuardada ?: $proximoNumeroFactura),
                        8,
                        '0',
                        STR_PAD_LEFT
                    );
                ?>
            </div>
        </div>

        <?php if ($facturaBuscada) { ?>
            <?php if ($resultadoFactura) { ?>
                <div class="resultado-factura">
                    Factura N.º <?php
                        echo str_pad(
                            (string)$resultadoFactura['id'],
                            8,
                            '0',
                            STR_PAD_LEFT
                        );
                    ?>
                    · <?php echo h(date('d/m/Y H:i', strtotime($resultadoFactura['fecha']))); ?>
                    · Cliente: <?php echo h($resultadoFactura['cliente']); ?>
                    · Total: <?php echo h(dinero($resultadoFactura['total'])); ?>
                    · Estado: <?php echo h($resultadoFactura['estado']); ?>
                </div>
            <?php } else { ?>
                <div class="mensaje error">
                    No se encontró la factura N.º <?php echo (int)$facturaBuscada; ?>.
                </div>
            <?php } ?>
        <?php } ?>

        <?php if ($ventaGuardada) { ?>
            <div class="mensaje ok">
                Venta #<?php echo (int)$ventaGuardada; ?> guardada correctamente.
            </div>
        <?php } ?>

        <?php if ($error !== '') { ?>
            <div class="mensaje error"><?php echo h($error); ?></div>
        <?php } ?>

        <?php if (!$productos) { ?>
            <div class="mensaje error">
                No hay productos activos con existencia.
            </div>
        <?php } ?>

        <?php if (!$vendedores) { ?>
            <div class="mensaje error">
                No hay usuarios activos para seleccionar como vendedor.
            </div>
        <?php } ?>

        <form method="POST" action="index.php" id="formVenta"
              style="height:calc(100% - 35px);display:flex;flex-direction:column;min-height:0">

            <section class="datos">
                <div class="campo">
                    <label for="tipo_factura">Tipo de factura</label>
                    <select id="tipo_factura">
                        <option value="contado">Contado</option>
                        <option value="credito">Crédito</option>
                    </select>
                </div>

                <div class="campo">
                    <label for="fecha_factura">Fecha</label>
                    <input type="date" id="fecha_factura"
                           value="<?php echo h($fechaActual); ?>" readonly>
                </div>

                <div class="campo">
                    <label for="vendedor_id">Vendedor</label>
                    <select name="vendedor_id" id="vendedor_id" required>
                        <option value="">Selecciona vendedor</option>
                        <?php foreach ($vendedores as $vendedor) { ?>
                            <option value="<?php echo (int)$vendedor['id']; ?>">
                                <?php echo h($vendedor['nombre']); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>
            </section>

            <section class="datos-cliente" aria-label="Información del cliente y entrega">
                <div class="campo">
                    <label for="idClienteVista">ID del cliente</label>
                    <input type="text" id="idClienteVista"
                           value="<?php echo h(str_pad((string)($ventaGuardada ?: $proximoNumeroFactura), 8, '0', STR_PAD_LEFT)); ?>"
                           readonly>
                </div>

                <div class="campo">
                    <label for="nombreClienteVista">Nombre del cliente</label>
                    <input type="text" id="nombreClienteVista"
                           name="cliente_nombre" maxlength="120"
                           placeholder="Escribe el nombre del cliente"
                           autocomplete="off">
                </div>

                <div class="campo">
                    <label for="ubicacion_entrega">Ubicación de entrega</label>
                    <input type="text" id="ubicacion_entrega"
                           name="ubicacion_entrega"
                           placeholder="Sector, calle o referencia">
                </div>
            </section>

            <div class="contenido-venta">
                <section class="zona-productos">
                    <h3 class="titulo-productos">Productos</h3>

                    <div class="tabla-scroll">
                        <table class="tabla">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Cantidad</th>
                                    <th>Existencia</th>
                                    <th>Medida</th>
                                    <th>Precio</th>
                                    <th>Monto</th>
                                    <th>Quitar</th>
                                </tr>
                            </thead>
                            <tbody id="filasProductos" tabindex="0"></tbody>
                        </table>
                    </div>

                    <div class="ayuda">
                        Escribe el producto y presiona Enter. Usa ↑/↓ y Enter
                        para elegir. Enter pasa de cantidad a precio.
                        Backspace quita una fila vacía.
                    </div>
                </section>

                <aside class="totales">
                    <div class="campo">
                        <label for="metodo_pago">Forma de pago</label>
                        <select name="metodo_pago" id="metodo_pago">
                            <option value="efectivo">Efectivo</option>
                            <option value="tarjeta">Tarjeta</option>
                            <option value="transferencia">Transferencia</option>
                            <option value="otro">Otro</option>
                            <option value="credito">Pendiente / crédito</option>
                        </select>
                    </div>

                    <div class="campo" style="margin-top:8px">
                        <label for="monto_pago">Monto recibido</label>
                        <input type="number" name="monto_pago" id="monto_pago"
                               min="0" step="0.01" value="0">
                    </div>

                    <div class="fila-total">
                        <span>SUB-TOTAL</span>
                        <strong id="subtotal">RD$ 0.00</strong>
                    </div>

                    <div class="fila-total">
                        <span>DESCUENTO</span>
                        <strong>RD$ 0.00</strong>
                    </div>

                    <div class="fila-total">
                        <span>ITBIS</span>
                        <strong>RD$ 0.00</strong>
                    </div>

                    <div class="fila-total final">
                        <span>TOTAL</span>
                        <strong id="total">RD$ 0.00</strong>
                    </div>

                    <button type="submit" class="boton-guardar"
                        <?php echo (!$productos || !$vendedores) ? 'disabled' : ''; ?>>
                        Guardar venta
                    </button>
                </aside>
            </div>
        </form>
    </main>
</div>

<div class="modal-busqueda" id="modalBusqueda" aria-hidden="true">
    <section class="ventana"
             id="ventanaBusqueda"
             tabindex="-1"
             role="dialog"
             aria-modal="true"
             aria-labelledby="tituloModal">
        <header class="ventana-cabecera">
            <h3 id="tituloModal">Productos encontrados</h3>
            <button type="button" id="minimizarModal" title="Minimizar">−</button>
            <button type="button" id="cerrarModal" title="Cerrar">×</button>
        </header>

        <div class="ventana-cuerpo">
            <table class="tabla-modal">
                <thead>
                    <tr>
                        <th>Producto y medida</th>
                        <th>Existencia</th>
                        <th>Precio</th>
                    </tr>
                </thead>
                <tbody id="resultadosModal"></tbody>
            </table>
        </div>
    </section>
</div>

<button type="button" class="minimizado" id="restaurarModal">
    Ver productos encontrados
</button>

<script>
(function () {
    const catalogo = <?php
        echo json_encode(
            $productos,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        );
    ?>;

    const cuerpo = document.getElementById('filasProductos');
    const modal = document.getElementById('modalBusqueda');
    const ventana = document.getElementById('ventanaBusqueda');
    const cuerpoModal = document.getElementById('resultadosModal');
    const botonRestaurar = document.getElementById('restaurarModal');
    const menuPrincipal = document.getElementById('menuPrincipal');
    const botonMenu = document.getElementById('botonMenu');

    botonMenu.addEventListener('click', function () {
        const abierto = menuPrincipal.classList.toggle('abierto');
        botonMenu.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    });

    document.addEventListener('click', function (evento) {
        if (!menuPrincipal.contains(evento.target) &&
            !botonMenu.contains(evento.target)) {
            menuPrincipal.classList.remove('abierto');
            botonMenu.setAttribute('aria-expanded', 'false');
        }
    });

    let filaBuscada = null;
    let resultadosActuales = [];
    let indiceActivo = 0;

    function normalizar(texto) {
        return String(texto || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function moneda(valor) {
        return 'RD$ ' + Number(valor || 0).toLocaleString('es-DO', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function crearFila() {
        const fila = document.createElement('tr');
        fila.className = 'fila-producto';

        const celdaProducto = document.createElement('td');
        celdaProducto.className = 'celda-busqueda';

        const id = document.createElement('input');
        id.type = 'hidden';
        id.name = 'producto_id[]';
        id.className = 'id-producto';

        const buscador = document.createElement('input');
        buscador.type = 'text';
        buscador.className = 'buscador';
        buscador.placeholder = 'Escribe el nombre y presiona Enter...';
        buscador.autocomplete = 'off';
        celdaProducto.append(id, buscador);

        const celdaCantidad = document.createElement('td');

        const cantidadOculta = document.createElement('input');
        cantidadOculta.type = 'hidden';
        cantidadOculta.name = 'cantidad[]';
        cantidadOculta.className = 'cantidad-oculta';
        cantidadOculta.value = '1';

        const cantidad = document.createElement('input');
        cantidad.type = 'number';
        cantidad.className = 'cantidad';
        cantidad.min = '1';
        cantidad.step = '1';
        cantidad.value = '1';
        cantidad.disabled = true;
        celdaCantidad.append(cantidadOculta, cantidad);

        const existencia = document.createElement('td');
        existencia.className = 'existencia dato';
        existencia.textContent = '—';

        const medida = document.createElement('td');
        medida.className = 'medida dato';
        medida.textContent = '—';

        const celdaPrecio = document.createElement('td');

        const precioOculto = document.createElement('input');
        precioOculto.type = 'hidden';
        precioOculto.name = 'precio[]';
        precioOculto.className = 'precio-oculto';

        const precio = document.createElement('input');
        precio.type = 'number';
        precio.readOnly = true;
        precio.className = 'precio';
        precio.min = '0';
        precio.step = '0.01';
        precio.value = '0.00';
        precio.disabled = true;
        celdaPrecio.append(precioOculto, precio);

        const monto = document.createElement('td');
        monto.className = 'importe';
        monto.textContent = moneda(0);

        const celdaQuitar = document.createElement('td');
        const botonQuitar = document.createElement('button');
        botonQuitar.type = 'button';
        botonQuitar.className = 'boton-x';
        botonQuitar.textContent = '×';
        botonQuitar.title = 'Quitar producto';
        celdaQuitar.appendChild(botonQuitar);

        fila.append(
            celdaProducto,
            celdaCantidad,
            existencia,
            medida,
            celdaPrecio,
            monto,
            celdaQuitar
        );

        cuerpo.appendChild(fila);
        return fila;
    }

    function mostrarModal(fila) {
        const consulta = normalizar(
            fila.querySelector('.buscador').value
        );

        if (!consulta) return;

        resultadosActuales = catalogo.filter(function (producto) {
            return normalizar(producto.nombre).includes(consulta) ||
                normalizar(producto.codigo).includes(consulta) ||
                normalizar(producto.medida).includes(consulta);
        });

        filaBuscada = fila;
        indiceActivo = 0;
        cuerpoModal.replaceChildren();

        if (!resultadosActuales.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');

            td.colSpan = 3;
            td.className = 'sin-resultados';
            td.textContent =
                'No se encontraron productos con ese nombre o código.';

            tr.appendChild(td);
            cuerpoModal.appendChild(tr);
        } else {
            resultadosActuales.forEach(function (producto, indice) {
                const tr = document.createElement('tr');
                tr.dataset.indice = indice;
                tr.tabIndex = 0;

                const nombre = document.createElement('td');
                nombre.textContent = producto.nombre +
                    (producto.medida ? ' · ' + producto.medida : '') +
                    (producto.codigo
                        ? ' · Código: ' + producto.codigo
                        : '');

                const existencia = document.createElement('td');
                existencia.textContent = producto.existencia;

                const precio = document.createElement('td');
                precio.textContent = moneda(producto.precio);

                tr.append(nombre, existencia, precio);

                tr.addEventListener('click', function () {
                    elegirProducto(Number(tr.dataset.indice));
                });

                cuerpoModal.appendChild(tr);
            });

            resaltarResultado();
        }

        document.getElementById('tituloModal').textContent =
            'Productos encontrados: ' + resultadosActuales.length;

        modal.classList.add('abierto');
        modal.setAttribute('aria-hidden', 'false');
        botonRestaurar.classList.remove('visible');
        ventana.focus();
    }

    function resaltarResultado() {
        cuerpoModal.querySelectorAll('tr[data-indice]').forEach(
            function (fila, indice) {
                fila.classList.toggle('activo', indice === indiceActivo);
            }
        );

        const filaActiva = cuerpoModal.querySelector(
            'tr[data-indice="' + indiceActivo + '"]'
        );

        if (filaActiva) {
            filaActiva.scrollIntoView({ block: 'nearest' });
        }
    }

    function elegirProducto(indice) {
        const producto = resultadosActuales[indice];

        if (!producto || !filaBuscada || !filaBuscada.isConnected) {
            return;
        }

        filaBuscada.querySelector('.id-producto').value = producto.id;

        const buscador = filaBuscada.querySelector('.buscador');
        buscador.value = producto.nombre;
        buscador.readOnly = true;

        filaBuscada.querySelector('.existencia').textContent =
            producto.existencia;

        filaBuscada.querySelector('.medida').textContent =
            producto.medida || '—';

        const cantidad = filaBuscada.querySelector('.cantidad');
        const precio = filaBuscada.querySelector('.precio');

        cantidad.disabled = false;
        precio.disabled = false;
        precio.value = Number(producto.precio).toFixed(2);

        filaBuscada.dataset.existencia = producto.existencia;
        filaBuscada.dataset.confirmada = '0';

        modal.classList.remove('abierto');
        modal.setAttribute('aria-hidden', 'true');
        botonRestaurar.classList.remove('visible');
        resultadosActuales = [];

        cantidad.focus();
        cantidad.select();
        actualizarTotales();
    }

    function actualizarTotales() {
        let total = 0;

        cuerpo.querySelectorAll('.fila-producto').forEach(function (fila) {
            if (!fila.querySelector('.id-producto').value) return;

            const cantidad = Number(
                fila.querySelector('.cantidad').value || 0
            );

            const precio = Number(
                fila.querySelector('.precio').value || 0
            );

            const importe =
                Number.isInteger(cantidad) && cantidad > 0
                    ? cantidad * precio
                    : 0;

            fila.querySelector('.cantidad-oculta').value = cantidad;
            fila.querySelector('.precio-oculto').value = precio;
            fila.querySelector('.importe').textContent = moneda(importe);
            total += importe;
        });

        document.getElementById('subtotal').textContent = moneda(total);
        document.getElementById('total').textContent = moneda(total);
    }

    function asegurarFilaVacia() {
        const hayFilaVacia = Array.from(
            cuerpo.querySelectorAll('.fila-producto')
        ).some(function (fila) {
            return fila.querySelector('.id-producto').value === '';
        });

        if (!hayFilaVacia) crearFila();
    }

    function validarExistencia(fila) {
        const id = fila.querySelector('.id-producto').value;

        const producto = catalogo.find(function (item) {
            return String(item.id) === String(id);
        });

        if (!producto) return false;

        let cantidadTotal = Number(
            fila.querySelector('.cantidad').value || 0
        );

        cuerpo.querySelectorAll('.fila-producto').forEach(
            function (otraFila) {
                if (
                    otraFila !== fila &&
                    otraFila.querySelector('.id-producto').value === String(id)
                ) {
                    cantidadTotal += Number(
                        otraFila.querySelector('.cantidad').value || 0
                    );
                }
            }
        );

        if (cantidadTotal > producto.existencia) {
            alert(
                'La cantidad supera la existencia de ' +
                producto.nombre +
                '.'
            );

            fila.querySelector('.cantidad').focus();
            fila.querySelector('.cantidad').select();
            return false;
        }

        return true;
    }

    cuerpo.addEventListener('keydown', function (evento) {
        const fila = evento.target.closest('.fila-producto');

        if (!fila) {
            if (evento.target === cuerpo && evento.key === 'Enter') {
                evento.preventDefault();
                crearFila().querySelector('.buscador').focus();
            }
            return;
        }

        const campo = evento.target;

        if (campo.classList.contains('buscador')) {
            if (evento.key === 'Enter') {
                evento.preventDefault();

                if (fila.querySelector('.id-producto').value) {
                    fila.querySelector('.cantidad').focus();
                    fila.querySelector('.cantidad').select();
                } else {
                    mostrarModal(fila);
                }
                return;
            }

            if (evento.key === 'Backspace') {
                const seleccionado =
                    fila.querySelector('.id-producto').value !== '';

                const confirmada = fila.dataset.confirmada === '1';

                if (seleccionado && !confirmada) {
                    evento.preventDefault();
                    fila.remove();
                    asegurarFilaVacia();
                    actualizarTotales();
                    return;
                }

                if (!seleccionado && campo.value === '') {
                    evento.preventDefault();
                    fila.remove();

                    if (!cuerpo.querySelector('.fila-producto')) {
                        const aviso = document.createElement('tr');
                        aviso.className = 'fila-vacia';

                        const celda = document.createElement('td');
                        celda.colSpan = 7;
                        celda.textContent =
                            'Presiona Enter aquí para crear una fila de producto.';

                        aviso.appendChild(celda);
                        cuerpo.appendChild(aviso);
                    }

                    cuerpo.focus();
                }
            }
            return;
        }

        if (
            campo.classList.contains('cantidad') &&
            evento.key === 'Enter'
        ) {
            evento.preventDefault();

            const cantidad = Number(campo.value || 0);

            if (!Number.isInteger(cantidad) || cantidad < 1) {
                alert('Escribe una cantidad entera mayor que cero.');
                campo.focus();
                campo.select();
                return;
            }

            if (validarExistencia(fila)) {
                fila.querySelector('.precio').focus();
                fila.querySelector('.precio').select();
            }
            return;
        }

        if (
            campo.classList.contains('precio') &&
            evento.key === 'Enter'
        ) {
            evento.preventDefault();

            const precio = Number(campo.value || 0);

            if (!Number.isFinite(precio) || precio < 0) {
                alert('Escribe un precio válido.');
                campo.focus();
                campo.select();
                return;
            }

            if (!validarExistencia(fila)) return;

            fila.dataset.confirmada = '1';
            fila.classList.add('fila-finalizada');
            actualizarTotales();
            crearFila().querySelector('.buscador').focus();
        }
    });

    cuerpo.addEventListener('input', function (evento) {
        if (
            evento.target.classList.contains('cantidad') ||
            evento.target.classList.contains('precio')
        ) {
            actualizarTotales();
        }
    });

    cuerpo.addEventListener('click', function (evento) {
        if (evento.target.classList.contains('boton-x')) {
            evento.target.closest('.fila-producto').remove();
            asegurarFilaVacia();
            actualizarTotales();
        }

        if (evento.target.closest('.fila-vacia')) {
            crearFila().querySelector('.buscador').focus();
        }
    });

    ventana.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            evento.preventDefault();
            modal.classList.remove('abierto');
            modal.setAttribute('aria-hidden', 'true');
            botonRestaurar.classList.remove('visible');
            return;
        }

        if (!resultadosActuales.length) return;

        if (evento.key === 'ArrowDown') {
            evento.preventDefault();
            indiceActivo = Math.min(
                indiceActivo + 1,
                resultadosActuales.length - 1
            );
            resaltarResultado();
        } else if (evento.key === 'ArrowUp') {
            evento.preventDefault();
            indiceActivo = Math.max(indiceActivo - 1, 0);
            resaltarResultado();
        } else if (evento.key === 'Enter') {
            evento.preventDefault();
            elegirProducto(indiceActivo);
        }
    });

    document.getElementById('cerrarModal').addEventListener('click', function () {
        modal.classList.remove('abierto');
        modal.setAttribute('aria-hidden', 'true');
        botonRestaurar.classList.remove('visible');

        if (filaBuscada && filaBuscada.isConnected) {
            filaBuscada.querySelector('.buscador').focus();
        }
    });

    document.getElementById('minimizarModal').addEventListener(
        'click',
        function () {
            modal.classList.remove('abierto');
            botonRestaurar.classList.add('visible');
        }
    );

    botonRestaurar.addEventListener('click', function () {
        modal.classList.add('abierto');
        botonRestaurar.classList.remove('visible');
        ventana.focus();
    });

    modal.addEventListener('click', function (evento) {
        if (evento.target === modal) {
            modal.classList.remove('abierto');
            modal.setAttribute('aria-hidden', 'true');
        }
    });

    document.getElementById('metodo_pago').addEventListener(
        'change',
        function () {
            const credito = this.value === 'credito';

            document.getElementById('tipo_factura').value =
                credito ? 'credito' : 'contado';

            document.getElementById('monto_pago').disabled = credito;

            if (credito) {
                document.getElementById('monto_pago').value = '0';
            }
        }
    );

    document.getElementById('formVenta').addEventListener(
        'submit',
        function (evento) {
            actualizarTotales();

            const filas = Array.from(
                cuerpo.querySelectorAll('.fila-producto')
            ).filter(function (fila) {
                return fila.querySelector('.id-producto').value !== '';
            });

            if (!filas.length) {
                evento.preventDefault();
                alert('Busca y selecciona por lo menos un producto.');
                return;
            }

            for (const fila of filas) {
                const cantidad = Number(
                    fila.querySelector('.cantidad').value || 0
                );

                const precio = Number(
                    fila.querySelector('.precio').value || 0
                );

                if (
                    !Number.isInteger(cantidad) ||
                    cantidad < 1 ||
                    !Number.isFinite(precio) ||
                    precio < 0
                ) {
                    evento.preventDefault();
                    alert('Revisa la cantidad y el precio de cada producto.');
                    return;
                }
            }
        }
    );

    crearFila().querySelector('.buscador').focus();
})();
</script>
</body>
</html>
<?php
$mysqli->close();
?>