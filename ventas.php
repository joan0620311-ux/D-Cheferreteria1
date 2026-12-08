<?php
require 'conexion.php';

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function dinero($valor)
{
    return '$' . number_format((float)$valor, 2);
}

$error = '';
$productos = [];
$clientes = [];
$vendedores = [];

$r = $mysqli->query(
    'SELECT id, nombre, precio, existencia
     FROM productos
     WHERE activo = 1 AND existencia > 0
     ORDER BY nombre'
);
if ($r) {
    while ($fila = $r->fetch_assoc()) {
        $productos[] = $fila;
    }
}

$r = $mysqli->query(
    'SELECT id, nombre
     FROM clientes
     WHERE activo = 1
     ORDER BY nombre'
);
if ($r) {
    while ($fila = $r->fetch_assoc()) {
        $clientes[] = $fila;
    }
}

$r = $mysqli->query(
    'SELECT id, nombre
     FROM usuarios
     WHERE activo = 1
     ORDER BY nombre'
);
if ($r) {
    while ($fila = $r->fetch_assoc()) {
        $vendedores[] = $fila;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clienteId = filter_var($_POST['cliente_id'] ?? '', FILTER_VALIDATE_INT);
    $vendedorId = filter_var($_POST['vendedor_id'] ?? '', FILTER_VALIDATE_INT);
    $metodoPago = $_POST['metodo_pago'] ?? 'credito';
    $montoPago = (float)($_POST['monto_pago'] ?? 0);
    $ids = $_POST['producto_id'] ?? [];
    $cantidades = $_POST['cantidad'] ?? [];

    if (!$clienteId) {
        $clienteId = null;
    }

    if (!$vendedorId) {
        $error = 'Selecciona el vendedor responsable.';
    } elseif (!is_array($ids) || !is_array($cantidades)) {
        $error = 'Los productos de la venta no son válidos.';
    } else {
        $lineas = [];

        foreach ($ids as $i => $idProducto) {
            $idProducto = filter_var($idProducto, FILTER_VALIDATE_INT);
            $cantidadTexto = trim((string)($cantidades[$i] ?? ''));

            $cantidad = filter_var(
                $cantidadTexto,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($idProducto && $cantidad === false) {
                $error = 'La cantidad de cada producto debe ser un número entero mayor que cero.';
                break;
            }

            if ($idProducto && $cantidad !== false) {
                $lineas[$idProducto] = ($lineas[$idProducto] ?? 0) + $cantidad;
            }
        }

        if ($error === '' && !$lineas) {
            $error = 'Agrega al menos un producto y una cantidad válida.';
        } elseif ($error === '' && $montoPago < 0) {
            $error = 'El pago no puede ser negativo.';
        } elseif ($error === '') {
            try {
                $mysqli->begin_transaction();

                $subtotal = 0;
                $detalles = [];

                foreach ($lineas as $idProducto => $cantidad) {
                    $stmt = $mysqli->prepare(
                        'SELECT nombre, precio, existencia
                         FROM productos
                         WHERE id = ? AND activo = 1
                         FOR UPDATE'
                    );
                    $stmt->bind_param('i', $idProducto);
                    $stmt->execute();
                    $producto = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$producto) {
                        throw new Exception('Uno de los productos no está disponible.');
                    }

                    if ($cantidad > (float)$producto['existencia']) {
                        throw new Exception(
                            'No hay existencias suficientes de ' . $producto['nombre'] . '.'
                        );
                    }

                    $precio = (float)$producto['precio'];
                    $importe = $precio * $cantidad;
                    $subtotal += $importe;

                    $detalles[] = [
                        'id' => (int)$idProducto,
                        'cantidad' => (int)$cantidad,
                        'precio' => $precio,
                        'subtotal' => $importe
                    ];
                }

                if ($montoPago > $subtotal) {
                    throw new Exception('El pago no puede superar el total.');
                }

                $metodos = ['efectivo', 'tarjeta', 'transferencia', 'otro', 'credito'];
                if (!in_array($metodoPago, $metodos, true)) {
                    throw new Exception('Selecciona un método de pago válido.');
                }

                if ($metodoPago === 'credito') {
                    $montoPago = 0;
                }

                $impuesto = 0;
                $total = $subtotal + $impuesto;
                $estado = 'completada';

                $stmt = $mysqli->prepare(
                    'INSERT INTO ventas
                        (cliente_id, vendedor_id, estado, subtotal, impuesto, total)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'iisddd',
                    $clienteId,
                    $vendedorId,
                    $estado,
                    $subtotal,
                    $impuesto,
                    $total
                );

                if (!$stmt->execute()) {
                    throw new Exception('No se pudo guardar la venta.');
                }

                $ventaId = $mysqli->insert_id;
                $stmt->close();

                $detalleStmt = $mysqli->prepare(
                    'INSERT INTO venta_detalles
                        (venta_id, producto_id, cantidad, precio_unitario, subtotal)
                     VALUES (?, ?, ?, ?, ?)'
                );

                $stockStmt = $mysqli->prepare(
                    'UPDATE productos
                     SET existencia = existencia - ?
                     WHERE id = ? AND existencia >= ?'
                );

                foreach ($detalles as $detalle) {
                    $productoId = $detalle['id'];
                    $cantidad = $detalle['cantidad'];
                    $precio = $detalle['precio'];
                    $importe = $detalle['subtotal'];

                    $detalleStmt->bind_param(
                        'iiidd',
                        $ventaId,
                        $productoId,
                        $cantidad,
                        $precio,
                        $importe
                    );

                    if (!$detalleStmt->execute()) {
                        throw new Exception('No se pudo guardar un producto de la venta.');
                    }

                    $stockStmt->bind_param('iii', $cantidad, $productoId, $cantidad);

                    if (!$stockStmt->execute() || $stockStmt->affected_rows !== 1) {
                        throw new Exception('No se pudo actualizar la existencia de un producto.');
                    }
                }

                $detalleStmt->close();
                $stockStmt->close();

                if ($montoPago > 0) {
                    $referencia = 'Venta #' . $ventaId;

                    $pagoStmt = $mysqli->prepare(
                        'INSERT INTO pagos_venta
                            (venta_id, usuario_id, metodo, monto, referencia)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $pagoStmt->bind_param(
                        'iisds',
                        $ventaId,
                        $vendedorId,
                        $metodoPago,
                        $montoPago,
                        $referencia
                    );

                    if (!$pagoStmt->execute()) {
                        throw new Exception('No se pudo registrar el pago.');
                    }

                    $pagoStmt->close();
                }

                $mysqli->commit();
                $mysqli->close();

                header('Location: ventas.php?guardada=1');
                exit;
            } catch (Throwable $e) {
                $mysqli->rollback();
                $error = $e->getMessage();
            }
        }
    }
}

$mensajeOk = isset($_GET['guardada'])
    ? 'La venta se guardó y las existencias se actualizaron.'
    : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ventas | D’Ché Ferretería</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        body{min-height:100vh;margin:0;padding:24px 12px 40px;background:#fff8ef;color:#292929;font-family:Arial,sans-serif}
        .contenedor{max-width:1180px;margin:auto}
        .marca{margin-bottom:22px;padding:20px 24px;background:linear-gradient(125deg,#a90009,#ed141b 65%,#b80912);border-radius:12px;box-shadow:0 5px 0 #123b9a;color:#fff}
        .marca h1{margin:0;color:#fff;font:italic bold 34px Georgia,serif}
        .marca p{margin:8px 0 0;color:#ffd51a;font-size:12px;font-weight:bold;text-transform:uppercase}
        .panel{margin:20px 0;padding:22px;background:#fff;border:1px solid #ead9ce;border-radius:12px;box-shadow:0 8px 24px rgba(80,17,14,.08)}
        .panel h2{margin:0 0 18px;color:#123b9a;font-size:22px}
        .form-control{min-height:40px;border:1px solid #d9c5b8;border-radius:7px;box-shadow:none}
        .form-control:focus{border-color:#123b9a;box-shadow:0 0 0 3px rgba(18,59,154,.14)}
        .btn-main,.btn-back,.btn-remove{display:inline-block;padding:9px 15px;border:1px solid transparent;border-radius:7px;font-weight:bold;text-decoration:none;cursor:pointer}
        .btn-main{background:#123b9a;border-color:#0b2870;color:#fff}
        .btn-main:hover{background:#0b2870;color:#fff;text-decoration:none}
        .btn-back{background:#fff6d5;border-color:#e5c750;color:#493b00}
        .btn-back:hover{background:#ffedaa;color:#332900;text-decoration:none}
        .btn-remove{background:#d20a12;border-color:#9f0710;color:#fff}
        .notice{margin:15px 0;padding:12px 15px;border-radius:7px}
        .ok{background:#edf8ee;border:1px solid #b9dfbd;color:#23642b}
        .error{background:#fff0ef;border:1px solid #efc2bf;color:#9f0710}
        .linea{padding-bottom:8px;border-bottom:1px solid #eee3da}
        .total{color:#123b9a;font-size:20px;font-weight:bold}
        .table thead th{background:#123b9a;color:#fff}
        .table tbody tr:nth-child(odd){background:#fff9eb}
        @media(max-width:767px){body{padding:10px}.panel{padding:16px}.marca h1{font-size:28px}}
    </style>
<style id="tema-ferreteria-global">
:root{--wow-red:#f1262e;--wow-red2:#b90e19;--wow-blue:#244c9a;--wow-blue2:#18336c;--wow-night:#0b1019;--wow-panel:#151e2b;--wow-panel2:#1c2736;--wow-line:#344154;--wow-text:#eef3fa;--wow-muted:#a9b5c6;--wow-yellow:#ffd329;--wow-glow:0 14px 40px rgba(0,0,0,.35)}
*{box-sizing:border-box}html{min-height:100%;background:var(--wow-night)}body{min-height:100vh;background:radial-gradient(ellipse at 8% 4%,rgba(241,38,46,.2),transparent 30%),radial-gradient(ellipse at 95% 100%,rgba(36,76,154,.2),transparent 34%),linear-gradient(135deg,#0b1019 0%,#121a27 55%,#0c121d 100%)!important;color:var(--wow-text)!important;font-family:"Segoe UI",Arial,sans-serif!important}body:before{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background-image:linear-gradient(rgba(255,255,255,.018) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.018) 1px,transparent 1px);background-size:34px 34px}
h1,h2,h3,h4{color:#fff!important;font-weight:800!important;letter-spacing:-.35px}.text-muted,small,.ayuda{color:var(--wow-muted)!important}a{color:#ff6c70}a:hover,a:focus{color:var(--wow-yellow)}label{color:#c5cfdd!important;font-weight:700!important;letter-spacing:.25px}
.marca{position:relative!important;overflow:hidden!important;padding:16px 22px!important;background:linear-gradient(110deg,#101722 0%,#1b2635 65%,#30151b 100%)!important;border:1px solid #344154!important;border-left:7px solid var(--wow-red)!important;border-radius:15px!important;color:#fff!important;box-shadow:var(--wow-glow),inset 0 -3px 0 rgba(255,211,41,.9)!important}.marca:after{content:"";position:absolute;right:24px;top:-58px;width:175px;height:175px;border:2px solid rgba(255,211,41,.24);border-radius:50%;box-shadow:0 0 0 16px rgba(241,38,46,.08),0 0 0 36px rgba(255,255,255,.03)}.marca h1{position:relative;z-index:1;color:#fff!important;font-size:clamp(24px,3vw,34px)!important;text-shadow:0 3px 12px rgba(0,0,0,.4)}.marca p{position:relative;z-index:1;color:var(--wow-yellow)!important;font-weight:800!important;letter-spacing:1.5px!important}
.menu{padding:8px!important;background:rgba(15,22,33,.92)!important;border:1px solid #2c394b!important;border-radius:12px!important;box-shadow:var(--wow-glow)!important}.menu>.btn,.menu .dropdown-toggle,.menu .btn{background:linear-gradient(135deg,#26364c,#1a2638)!important;border:1px solid #3c4b61!important;border-bottom:3px solid var(--wow-red)!important;border-radius:9px!important;color:#f4f7fb!important;font-weight:750!important;text-shadow:none!important;box-shadow:0 4px 10px rgba(0,0,0,.22)!important}.menu>.btn:hover,.menu .dropdown-toggle:hover,.menu .btn:hover{background:linear-gradient(135deg,var(--wow-red),var(--wow-red2))!important;border-color:#ff6267!important;color:#fff!important;transform:translateY(-2px)!important;box-shadow:0 8px 18px rgba(241,38,46,.3)!important}.dropdown-menu{padding:7px!important;background:#151e2b!important;border:1px solid #39485d!important;border-radius:11px!important;box-shadow:0 18px 42px rgba(0,0,0,.52)!important}.dropdown-menu>li>a{padding:10px 13px!important;border-radius:7px!important;color:#edf2f8!important}.dropdown-menu>li>a:hover,.dropdown-menu>li>a:focus{background:#26374e!important;color:var(--wow-yellow)!important}
.panel,.panel-default,.panel-primary,.panel-info,.card,.contenedor,.contenido,.bloque,.formulario,.panel-aviso,.well,.totales{background:linear-gradient(145deg,rgba(28,39,54,.98),rgba(17,25,37,.98))!important;border:1px solid #344154!important;border-radius:14px!important;color:var(--wow-text)!important;box-shadow:var(--wow-glow)!important}.panel-heading,.panel-primary>.panel-heading,.panel-info>.panel-heading,.card-header{background:linear-gradient(100deg,#a80e18,#e91f2b)!important;border-color:#fa3b43!important;border-radius:12px 12px 0 0!important;color:#fff!important}.panel-heading h1,.panel-heading h2,.panel-heading h3{color:#fff!important}.encabezado{border-color:#39475a!important}.encabezado h2,.titulo-productos{color:#fff!important}.numero{background:rgba(241,38,46,.15)!important;border:1px solid rgba(241,38,46,.55)!important;color:#ff7378!important}
.form-control,input[type=text],input[type=email],input[type=password],input[type=number],input[type=date],input[type=search],select,textarea,.campo input,.campo select,.buscador,.cantidad,.precio{background:#0d141f!important;border:1px solid #3a485b!important;border-radius:8px!important;color:#f5f7fb!important;box-shadow:inset 0 1px 3px rgba(0,0,0,.35)!important}.form-control::placeholder,input::placeholder,textarea::placeholder{color:#8996a8!important}.form-control:focus,input:focus,select:focus,textarea:focus,.buscador:focus,.cantidad:focus,.precio:focus{background:#111b2a!important;border-color:var(--wow-yellow)!important;outline:0!important;box-shadow:0 0 0 3px rgba(255,211,41,.2)!important}select option{background:#131d2a;color:#fff}
.btn,button,input[type=submit],input[type=button]{border-radius:8px!important;font-weight:750!important;transition:transform .16s ease,box-shadow .16s ease,filter .16s ease}.btn-primary,.btn-info,button[type=submit],input[type=submit],.boton-guardar{background:linear-gradient(115deg,#f1262e,#bd101a)!important;border:1px solid #ff5359!important;color:#fff!important;box-shadow:0 6px 16px rgba(241,38,46,.22)!important}.btn-primary:hover,.btn-info:hover,button[type=submit]:hover,input[type=submit]:hover,.boton-guardar:hover{filter:brightness(1.12)!important;transform:translateY(-2px)!important;box-shadow:0 9px 22px rgba(241,38,46,.35)!important}.btn-danger,.btn-eliminar{background:#b80e19!important;border-color:#f0444a!important;color:#fff!important}.btn-default,.btn-secondary{background:#263448!important;border-color:#46566d!important;color:#f1f4f8!important}.btn-default:hover,.btn-secondary:hover{background:#344861!important;color:var(--wow-yellow)!important}
.table,table{color:var(--wow-text)!important}.table,.tabla-scroll{background:#111925!important;border-color:#344154!important;border-radius:10px!important}.table thead th,table thead th,.tabla th,.tabla-modal th{background:linear-gradient(100deg,#a80e18,#e51d28)!important;border-color:#e9343d!important;color:#fff!important;font-weight:800!important}.table td,.table th,table td,table th,.tabla td,.tabla-modal td{border-color:#303c4d!important}.table tbody tr,.tabla tbody tr,.tabla-modal tbody tr{background:#151e2b!important;color:#eaf0f7!important}.table tbody tr:nth-child(even),.tabla tbody tr:nth-child(even),.tabla-modal tr:nth-child(even){background:#1a2635!important}.table tbody tr:hover,.tabla tbody tr:hover,.tabla-modal tr:hover,.tabla-modal tr.activo{background:#29394e!important;color:#fff!important}.dato{color:#bac6d5!important}.importe,.fila-total strong{color:var(--wow-yellow)!important}.fila-total{color:#bdc8d6!important}.fila-total.final{border-color:#435168!important}.fila-total.final strong{color:#ff6b70!important}
.alert,.mensaje{border-radius:9px!important}.alert-success,.mensaje.ok{background:#123527!important;border-color:#26764b!important;color:#b8f3cf!important}.alert-danger,.alert-warning,.mensaje.error{background:#3a171d!important;border-color:#94313a!important;color:#ffc2c5!important}.alert-info{background:#152a49!important;border-color:#315b91!important;color:#c6dcff!important}.modal-busqueda{background:rgba(3,7,13,.78)!important;backdrop-filter:blur(7px)}.ventana{background:#111925!important;border:1px solid #4b5b72!important;border-radius:15px!important;box-shadow:0 25px 85px rgba(0,0,0,.72)!important}.ventana-cabecera{background:linear-gradient(100deg,#a80e18,#ef242e)!important}.ventana-cuerpo{background:#111925!important}.ventana-cuerpo td{color:#edf2f8!important}.boton-x{background:var(--wow-red)!important;border-radius:8px!important}.minimizado{background:#243a5c!important;border:1px solid var(--wow-yellow)!important;color:#fff!important;box-shadow:0 8px 25px rgba(0,0,0,.5)!important}hr{border-color:#344154!important}
@media(max-width:768px){.panel,.panel-default,.panel-primary,.panel-info,.card,.contenedor,.contenido,.bloque,.formulario,.panel-aviso{border-radius:10px!important}.table-responsive{border:1px solid #344154!important;border-radius:9px!important}}
</style>
</head>
<body>
<div class="contenedor">
    <header class="marca">
        <h1>D’Ché Ferretería</h1>
        <p>Módulo de ventas y facturación</p>
    </header>

    <a href="index.php" class="btn-back">← Volver al inicio</a>

    <?php if ($mensajeOk) { ?>
        <div class="notice ok"><?php echo h($mensajeOk); ?></div>
    <?php } ?>

    <?php if ($error) { ?>
        <div class="notice error"><?php echo h($error); ?></div>
    <?php } ?>

    <?php if (!$productos) { ?>
        <div class="notice error">Agrega productos activos con existencias antes de registrar ventas.</div>
    <?php } ?>

    <?php if (!$vendedores) { ?>
        <div class="notice error">Agrega usuarios activos para poder asignar vendedores.</div>
    <?php } ?>

    <section class="panel">
        <h2>Registrar venta</h2>

        <form method="POST" action="ventas.php" id="formVenta">
            <div class="row">
                <div class="col-sm-6 form-group">
                    <label for="cliente_id">Cliente</label>
                    <select name="cliente_id" id="cliente_id" class="form-control">
                        <option value="">Consumidor final</option>
                        <?php foreach ($clientes as $cliente) { ?>
                            <option value="<?php echo (int)$cliente['id']; ?>">
                                <?php echo h($cliente['nombre']); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="col-sm-6 form-group">
                    <label for="vendedor_id">Vendedor</label>
                    <select name="vendedor_id" id="vendedor_id" class="form-control" required>
                        <option value="">Selecciona vendedor</option>
                        <?php foreach ($vendedores as $vendedor) { ?>
                            <option value="<?php echo (int)$vendedor['id']; ?>">
                                <?php echo h($vendedor['nombre']); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>
            </div>

            <h3>Productos</h3>

            <div id="lineas">
                <div class="row linea">
                    <div class="col-sm-7 form-group">
                        <label>Producto</label>
                        <select name="producto_id[]" class="form-control producto" required>
                            <option value="">Selecciona un producto</option>
                            <?php foreach ($productos as $producto) { ?>
                                <option
                                    value="<?php echo (int)$producto['id']; ?>"
                                    data-precio="<?php echo h($producto['precio']); ?>"
                                    data-stock="<?php echo h($producto['existencia']); ?>"
                                >
                                    <?php echo h($producto['nombre']); ?> —
                                    <?php echo dinero($producto['precio']); ?> —
                                    Existencia: <?php echo h($producto['existencia']); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-sm-3 form-group">
                        <label>Cantidad</label>
                        <input type="number" name="cantidad[]" class="form-control cantidad" min="1" step="1" value="1" required>
                    </div>
                    <div class="col-sm-2 form-group">
                        <label>Importe</label>
                        <p class="importe total">$0.00</p>
                        <button type="button" class="btn-remove quitar">Quitar</button>
                    </div>
                </div>
            </div>

            <template id="plantillaLinea">
                <div class="row linea">
                    <div class="col-sm-7 form-group">
                        <label>Producto</label>
                        <select name="producto_id[]" class="form-control producto" required>
                            <option value="">Selecciona un producto</option>
                            <?php foreach ($productos as $producto) { ?>
                                <option
                                    value="<?php echo (int)$producto['id']; ?>"
                                    data-precio="<?php echo h($producto['precio']); ?>"
                                    data-stock="<?php echo h($producto['existencia']); ?>"
                                >
                                    <?php echo h($producto['nombre']); ?> —
                                    <?php echo dinero($producto['precio']); ?> —
                                    Existencia: <?php echo h($producto['existencia']); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-sm-3 form-group">
                        <label>Cantidad</label>
                        <input type="number" name="cantidad[]" class="form-control cantidad" min="1" step="1" value="1" required>
                    </div>
                    <div class="col-sm-2 form-group">
                        <label>Importe</label>
                        <p class="importe total">$0.00</p>
                        <button type="button" class="btn-remove quitar">Quitar</button>
                    </div>
                </div>
            </template>

            <button type="button" id="agregar" class="btn-back">+ Agregar producto</button>

            <hr>

            <div class="row">
                <div class="col-sm-6 form-group">
                    <label for="metodo_pago">Forma de pago</label>
                    <select name="metodo_pago" id="metodo_pago" class="form-control">
                        <option value="efectivo">Efectivo</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="otro">Otro</option>
                        <option value="credito">Pendiente / crédito</option>
                    </select>
                </div>

                <div class="col-sm-6 form-group">
                    <label for="monto_pago">Monto recibido</label>
                    <input type="number" name="monto_pago" id="monto_pago" class="form-control" min="0" step="0.01" value="0">
                    <small>Escribe 0 si el cobro queda pendiente.</small>
                </div>
            </div>

            <p class="total">Total estimado: <span id="totalVenta">$0.00</span></p>

            <button type="submit" class="btn-main" <?php echo (!$productos || !$vendedores) ? 'disabled' : ''; ?>>
                Guardar venta
            </button>
        </form>
    </section>

    <section class="panel">
        <h2>Ventas recientes</h2>

        <div class="table-responsive">
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>N.º</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Vendedor</th>
                        <th>Total</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $recientes = $mysqli->query(
                    "SELECT v.id, v.fecha, v.total, v.estado,
                            COALESCE(c.nombre, 'Consumidor final') AS cliente,
                            u.nombre AS vendedor
                     FROM ventas v
                     LEFT JOIN clientes c ON c.id = v.cliente_id
                     INNER JOIN usuarios u ON u.id = v.vendedor_id
                     ORDER BY v.id DESC LIMIT 20"
                );
                ?>

                <?php if ($recientes && $recientes->num_rows > 0) { ?>
                    <?php while ($venta = $recientes->fetch_assoc()) { ?>
                        <tr>
                            <td><?php echo (int)$venta['id']; ?></td>
                            <td><?php echo h($venta['fecha']); ?></td>
                            <td><?php echo h($venta['cliente']); ?></td>
                            <td><?php echo h($venta['vendedor']); ?></td>
                            <td><?php echo dinero($venta['total']); ?></td>
                            <td><?php echo h($venta['estado']); ?></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="6" class="text-center">Todavía no hay ventas.</td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
    const lineas = document.getElementById('lineas');
    const plantilla = document.getElementById('plantillaLinea');

    function calcularTotal() {
        let total = 0;

        document.querySelectorAll('.linea').forEach(function (fila) {
            const selector = fila.querySelector('.producto');
            const cantidad = fila.querySelector('.cantidad');
            const opcion = selector.options[selector.selectedIndex];
            const precio = parseFloat(opcion.dataset.precio || '0');
            const existencia = parseFloat(opcion.dataset.stock || '0');
            const unidades = cantidad.value === '' ? 0 : Number(cantidad.value);

            let mensajeValidacion = '';

            if (cantidad.value !== '' && (!Number.isInteger(unidades) || unidades < 1)) {
                mensajeValidacion = 'La cantidad debe ser un número entero mayor que cero.';
            } else if (unidades > existencia) {
                mensajeValidacion = 'La cantidad supera las existencias.';
            }

            cantidad.setCustomValidity(mensajeValidacion);

            const importe = Number.isInteger(unidades) && unidades > 0
                ? precio * unidades
                : 0;

            fila.querySelector('.importe').textContent = '$' + importe.toFixed(2);
            total += importe;
        });

        document.getElementById('totalVenta').textContent = '$' + total.toFixed(2);
    }

    document.getElementById('agregar').addEventListener('click', function () {
        lineas.appendChild(plantilla.content.cloneNode(true));
        calcularTotal();
    });

    lineas.addEventListener('change', calcularTotal);
    lineas.addEventListener('input', calcularTotal);

    lineas.addEventListener('click', function (evento) {
        if (evento.target.classList.contains('quitar')) {
            const filas = lineas.querySelectorAll('.linea');

            if (filas.length > 1) {
                evento.target.closest('.linea').remove();
                calcularTotal();
            }
        }
    });

    calcularTotal();
</script>
</body>
</html>
<?php
$mysqli->close();
?>