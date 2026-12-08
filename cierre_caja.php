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

function fechaValida($fecha)
{
    $objetoFecha = DateTime::createFromFormat('Y-m-d', $fecha);
    return $objetoFecha && $objetoFecha->format('Y-m-d') === $fecha;
}

/* Crea la tabla para guardar un cierre por día. */
$crearTabla = "
    CREATE TABLE IF NOT EXISTS cierres_caja (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        fecha DATE NOT NULL,
        usuario_id INT NOT NULL,
        cantidad_ventas INT NOT NULL DEFAULT 0,
        monto_ventas DECIMAL(12,2) NOT NULL DEFAULT 0,
        efectivo_sistema DECIMAL(12,2) NOT NULL DEFAULT 0,
        tarjeta DECIMAL(12,2) NOT NULL DEFAULT 0,
        transferencia DECIMAL(12,2) NOT NULL DEFAULT 0,
        otros_pagos DECIMAL(12,2) NOT NULL DEFAULT 0,
        total_cobrado DECIMAL(12,2) NOT NULL DEFAULT 0,
        efectivo_contado DECIMAL(12,2) NOT NULL DEFAULT 0,
        diferencia DECIMAL(12,2) NOT NULL DEFAULT 0,
        observaciones VARCHAR(500) NULL,
        creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_cierre_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

if (!$mysqli->query($crearTabla)) {
    die('No se pudo preparar la tabla de cierres: ' . h($mysqli->error));
}

/* Detecta cómo se llama la fecha en la tabla de pagos. */
$columnasPago = [];
$consultaColumnas = $mysqli->query('SHOW COLUMNS FROM pagos_venta');

if (!$consultaColumnas) {
    die('No se pudo revisar la tabla pagos_venta: ' . h($mysqli->error));
}

while ($columna = $consultaColumnas->fetch_assoc()) {
    $columnasPago[] = $columna['Field'];
}
$consultaColumnas->free();

$posiblesFechas = [
    'fecha',
    'fecha_pago',
    'fecha_registro',
    'fecha_creacion',
    'creado_en',
    'created_at'
];

$columnaFechaPago = null;

foreach ($posiblesFechas as $posible) {
    if (in_array($posible, $columnasPago, true)) {
        $columnaFechaPago = $posible;
        break;
    }
}

$fecha = trim($_GET['fecha'] ?? date('Y-m-d'));

if (!fechaValida($fecha)) {
    $fecha = date('Y-m-d');
}

$error = '';
$mensaje = '';

if (!empty($_GET['cerrado'])) {
    $mensaje = 'El cierre de caja se guardó correctamente.';
}

/* Calcula ventas del día y dinero recibido por forma de pago. */
function calcularResumen($mysqli, $fecha, $columnaFechaPago)
{
    $resumen = [
        'cantidad_ventas' => 0,
        'monto_ventas' => 0,
        'efectivo_sistema' => 0,
        'tarjeta' => 0,
        'transferencia' => 0,
        'otros_pagos' => 0,
        'total_cobrado' => 0
    ];

    $stmtVentas = $mysqli->prepare(
        "SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS monto
         FROM ventas
         WHERE DATE(fecha) = ? AND estado = 'completada'"
    );

    if (!$stmtVentas) {
        throw new Exception('No se pudo calcular el total de ventas.');
    }

    $stmtVentas->bind_param('s', $fecha);
    $stmtVentas->execute();
    $datosVentas = $stmtVentas->get_result()->fetch_assoc();
    $stmtVentas->close();

    $resumen['cantidad_ventas'] = (int)$datosVentas['cantidad'];
    $resumen['monto_ventas'] = (float)$datosVentas['monto'];

    if ($columnaFechaPago !== null) {
        $columnaSegura = '`' . $columnaFechaPago . '`';

        $sqlPagos = "
            SELECT
                COALESCE(SUM(CASE WHEN metodo = 'efectivo' THEN monto ELSE 0 END), 0) AS efectivo,
                COALESCE(SUM(CASE WHEN metodo = 'tarjeta' THEN monto ELSE 0 END), 0) AS tarjeta,
                COALESCE(SUM(CASE WHEN metodo = 'transferencia' THEN monto ELSE 0 END), 0) AS transferencia,
                COALESCE(SUM(CASE WHEN metodo NOT IN ('efectivo', 'tarjeta', 'transferencia') THEN monto ELSE 0 END), 0) AS otros,
                COALESCE(SUM(monto), 0) AS total
            FROM pagos_venta
            WHERE DATE($columnaSegura) = ?
        ";

        $stmtPagos = $mysqli->prepare($sqlPagos);

        if (!$stmtPagos) {
            throw new Exception('No se pudieron calcular los pagos del día.');
        }

        $stmtPagos->bind_param('s', $fecha);
    } else {
        /*
         * Si pagos_venta no tiene una columna de fecha reconocida,
         * usa la fecha de la venta como referencia.
         */
        $sqlPagos = "
            SELECT
                COALESCE(SUM(CASE WHEN p.metodo = 'efectivo' THEN p.monto ELSE 0 END), 0) AS efectivo,
                COALESCE(SUM(CASE WHEN p.metodo = 'tarjeta' THEN p.monto ELSE 0 END), 0) AS tarjeta,
                COALESCE(SUM(CASE WHEN p.metodo = 'transferencia' THEN p.monto ELSE 0 END), 0) AS transferencia,
                COALESCE(SUM(CASE WHEN p.metodo NOT IN ('efectivo', 'tarjeta', 'transferencia') THEN p.monto ELSE 0 END), 0) AS otros,
                COALESCE(SUM(p.monto), 0) AS total
            FROM pagos_venta p
            INNER JOIN ventas v ON v.id = p.venta_id
            WHERE DATE(v.fecha) = ? AND v.estado = 'completada'
        ";

        $stmtPagos = $mysqli->prepare($sqlPagos);

        if (!$stmtPagos) {
            throw new Exception('No se pudieron calcular los pagos del día.');
        }

        $stmtPagos->bind_param('s', $fecha);
    }

    $stmtPagos->execute();
    $datosPagos = $stmtPagos->get_result()->fetch_assoc();
    $stmtPagos->close();

    $resumen['efectivo_sistema'] = (float)$datosPagos['efectivo'];
    $resumen['tarjeta'] = (float)$datosPagos['tarjeta'];
    $resumen['transferencia'] = (float)$datosPagos['transferencia'];
    $resumen['otros_pagos'] = (float)$datosPagos['otros'];
    $resumen['total_cobrado'] = (float)$datosPagos['total'];

    return $resumen;
}

try {
    $resumen = calcularResumen($mysqli, $fecha, $columnaFechaPago);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $fechaPost = trim($_POST['fecha'] ?? '');
        $efectivoTexto = str_replace(',', '.', trim($_POST['efectivo_contado'] ?? ''));
        $observaciones = trim($_POST['observaciones'] ?? '');
        $token = $_POST['token'] ?? '';

        if (
            empty($_SESSION['token_cierre']) ||
            !hash_equals($_SESSION['token_cierre'], $token)
        ) {
            throw new Exception('La página venció. Recárgala e intenta de nuevo.');
        }

        if (!fechaValida($fechaPost) || $fechaPost > date('Y-m-d')) {
            throw new Exception('Selecciona una fecha válida que no sea futura.');
        }

        if ($efectivoTexto === '' || !is_numeric($efectivoTexto) || (float)$efectivoTexto < 0) {
            throw new Exception('Escribe el efectivo contado. Si no hubo efectivo, escribe 0.');
        }

        if (strlen($observaciones) > 500) {
            throw new Exception('Las observaciones no pueden superar 500 caracteres.');
        }

        $fecha = $fechaPost;
        $resumen = calcularResumen($mysqli, $fecha, $columnaFechaPago);
        $efectivoContado = (float)$efectivoTexto;
        $diferencia = $efectivoContado - $resumen['efectivo_sistema'];
        $usuarioId = (int)$_SESSION['usuario_id'];

        $stmtExiste = $mysqli->prepare(
            'SELECT id FROM cierres_caja WHERE fecha = ? LIMIT 1'
        );
        $stmtExiste->bind_param('s', $fecha);
        $stmtExiste->execute();
        $cierreExistente = $stmtExiste->get_result()->fetch_assoc();
        $stmtExiste->close();

        if ($cierreExistente) {
            throw new Exception('Ese día ya tiene un cierre guardado.');
        }

        $stmtGuardar = $mysqli->prepare(
            'INSERT INTO cierres_caja
                (fecha, usuario_id, cantidad_ventas, monto_ventas,
                 efectivo_sistema, tarjeta, transferencia, otros_pagos,
                 total_cobrado, efectivo_contado, diferencia, observaciones)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        if (!$stmtGuardar) {
            throw new Exception('No se pudo preparar el cierre de caja.');
        }

        $tipos = 'sii' . str_repeat('d', 8) . 's';

        $stmtGuardar->bind_param(
            $tipos,
            $fecha,
            $usuarioId,
            $resumen['cantidad_ventas'],
            $resumen['monto_ventas'],
            $resumen['efectivo_sistema'],
            $resumen['tarjeta'],
            $resumen['transferencia'],
            $resumen['otros_pagos'],
            $resumen['total_cobrado'],
            $efectivoContado,
            $diferencia,
            $observaciones
        );

        if (!$stmtGuardar->execute()) {
            throw new Exception('No se pudo guardar el cierre de caja.');
        }

        $stmtGuardar->close();

        header('Location: cierre_caja.php?fecha=' . urlencode($fecha) . '&cerrado=1');
        exit;
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$consultaCierre = $mysqli->prepare(
    'SELECT cc.*, u.nombre AS usuario
     FROM cierres_caja cc
     LEFT JOIN usuarios u ON u.id = cc.usuario_id
     WHERE cc.fecha = ?
     LIMIT 1'
);

$consultaCierre->bind_param('s', $fecha);
$consultaCierre->execute();
$cierre = $consultaCierre->get_result()->fetch_assoc();
$consultaCierre->close();

if ($cierre) {
    $resumen['cantidad_ventas'] = (int)$cierre['cantidad_ventas'];
    $resumen['monto_ventas'] = (float)$cierre['monto_ventas'];
    $resumen['efectivo_sistema'] = (float)$cierre['efectivo_sistema'];
    $resumen['tarjeta'] = (float)$cierre['tarjeta'];
    $resumen['transferencia'] = (float)$cierre['transferencia'];
    $resumen['otros_pagos'] = (float)$cierre['otros_pagos'];
    $resumen['total_cobrado'] = (float)$cierre['total_cobrado'];
}

$_SESSION['token_cierre'] = bin2hex(random_bytes(32));
$mysqli->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cierre de caja | D’Ché Ferretería</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root {
            --rojo: #f1262e;
            --azul: #244c9a;
            --fondo: #0b1019;
            --panel: #151e2b;
            --borde: #344154;
            --texto: #eef3fa;
            --amarillo: #ffd329;
        }

        * { box-sizing: border-box; }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 24px 14px;
            background:
                radial-gradient(circle at 8% 5%, rgba(241,38,46,.19), transparent 30%),
                linear-gradient(135deg, #0b1019, #172131);
            color: var(--texto);
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .contenedor {
            width: 100%;
            max-width: 1250px;
            margin: 0 auto;
        }

        .marca {
            margin-bottom: 16px;
            padding: 18px 22px;
            background: linear-gradient(110deg, #101722, #30151b);
            border: 1px solid var(--borde);
            border-left: 7px solid var(--rojo);
            border-radius: 14px;
            box-shadow: 0 12px 35px rgba(0,0,0,.3), inset 0 -3px 0 var(--amarillo);
        }

        .marca h1 {
            margin: 0;
            color: #fff;
            font: italic bold 30px Georgia, serif;
        }

        .marca p {
            margin: 5px 0 0;
            color: var(--amarillo);
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .acciones {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-bottom: 14px;
        }

        .boton {
            display: inline-block;
            padding: 10px 15px;
            background: linear-gradient(110deg, #f1262e, #bd101a);
            border: 1px solid #ff5359;
            border-radius: 8px;
            color: #fff;
            font-weight: bold;
            text-decoration: none;
        }

        .boton:hover {
            color: #fff;
            filter: brightness(1.12);
            text-decoration: none;
        }

        .panel {
            margin-bottom: 15px;
            padding: 20px;
            background: linear-gradient(145deg, #1c2736, #111925);
            border: 1px solid var(--borde);
            border-radius: 14px;
            box-shadow: 0 14px 40px rgba(0,0,0,.35);
        }

        .panel h2 {
            margin: 0 0 16px;
            color: #fff;
            font-size: 21px;
            font-weight: 800;
        }

        .filtro {
            display: flex;
            flex-wrap: wrap;
            align-items: end;
            gap: 10px;
            margin-bottom: 17px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            color: #c5cfdd;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }

        input[type="date"],
        input[type="number"],
        textarea {
            width: 100%;
            min-height: 39px;
            padding: 8px 10px;
            background: #0d141f;
            border: 1px solid #3a485b;
            border-radius: 8px;
            color: #fff;
        }

        input:focus,
        textarea:focus {
            border-color: var(--amarillo);
            outline: 0;
            box-shadow: 0 0 0 3px rgba(255,211,41,.18);
        }

        .tarjetas {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
        }

        .tarjeta {
            padding: 15px;
            background: #111925;
            border: 1px solid var(--borde);
            border-top: 3px solid var(--rojo);
            border-radius: 10px;
        }

        .tarjeta span {
            display: block;
            color: #a9b5c6;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: .5px;
            text-transform: uppercase;
        }

        .tarjeta strong {
            display: block;
            margin-top: 7px;
            color: var(--amarillo);
            font-size: 21px;
        }

        .tarjeta.alerta strong {
            color: #ff7075;
        }

        .mensaje {
            margin: 0 0 14px;
            padding: 11px 13px;
            border-radius: 8px;
        }

        .mensaje.ok {
            background: #123527;
            border: 1px solid #26764b;
            color: #b8f3cf;
        }

        .mensaje.error {
            background: #3a171d;
            border: 1px solid #94313a;
            color: #ffc2c5;
        }

        .nota {
            margin-top: 13px;
            color: #a9b5c6;
            font-size: 12px;
            line-height: 1.5;
        }

        .boton-guardar {
            min-height: 41px;
            padding: 9px 16px;
            background: linear-gradient(110deg, #f1262e, #bd101a);
            border: 1px solid #ff5359;
            border-radius: 8px;
            color: #fff;
            font-weight: bold;
        }

        .boton-guardar:hover {
            filter: brightness(1.1);
        }

        .bloqueado {
            padding: 14px;
            background: #152a49;
            border: 1px solid #315b91;
            border-radius: 9px;
            color: #c6dcff;
        }

        @media (max-width: 600px) {
            body { padding: 10px; }
            .panel { padding: 14px; }
            .marca h1 { font-size: 25px; }
            .tarjetas { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
<div class="contenedor">
    <header class="marca">
        <h1>D’Ché Ferretería</h1>
        <p>Control diario · Cierre de caja</p>
    </header>

    <div class="acciones">
        <a href="index.php" class="boton">← Punto de venta</a>
        <a href="ventas_dia.php?fecha=<?php echo h($fecha); ?>" class="boton">Ver ventas del día</a>
    </div>

    <section class="panel">
        <h2>Resumen del día</h2>

        <?php if ($mensaje !== '') { ?>
            <div class="mensaje ok"><?php echo h($mensaje); ?></div>
        <?php } ?>

        <?php if ($error !== '') { ?>
            <div class="mensaje error"><?php echo h($error); ?></div>
        <?php } ?>

        <form method="GET" action="cierre_caja.php" class="filtro">
            <div>
                <label for="fecha">Fecha que vas a cerrar</label>
                <input type="date" id="fecha" name="fecha"
                       value="<?php echo h($fecha); ?>" max="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <button type="submit" class="boton">Consultar día</button>
        </form>

        <div class="tarjetas">
            <div class="tarjeta">
                <span>Ventas registradas</span>
                <strong><?php echo (int)$resumen['cantidad_ventas']; ?></strong>
            </div>

            <div class="tarjeta">
                <span>Total vendido</span>
                <strong><?php echo dinero($resumen['monto_ventas']); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Efectivo esperado</span>
                <strong><?php echo dinero($resumen['efectivo_sistema']); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Tarjeta</span>
                <strong><?php echo dinero($resumen['tarjeta']); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Transferencias</span>
                <strong><?php echo dinero($resumen['transferencia']); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Otros pagos</span>
                <strong><?php echo dinero($resumen['otros_pagos']); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Total cobrado</span>
                <strong><?php echo dinero($resumen['total_cobrado']); ?></strong>
            </div>

            <?php if ($cierre) { ?>
                <div class="tarjeta <?php echo abs((float)$cierre['diferencia']) > 0.009 ? 'alerta' : ''; ?>">
                    <span>Diferencia de efectivo</span>
                    <strong><?php echo dinero($cierre['diferencia']); ?></strong>
                </div>
            <?php } ?>
        </div>

        <?php if ($columnaFechaPago === null) { ?>
            <p class="nota">
                No encontré una columna de fecha en pagos_venta. Para este resumen
                se usa la fecha de la venta como referencia.
            </p>
        <?php } ?>
    </section>

    <section class="panel">
        <?php if ($cierre) { ?>
            <h2>Cierre guardado</h2>
            <div class="bloqueado">
                Este día ya fue cerrado. El cierre fue registrado por
                <strong><?php echo h($cierre['usuario'] ?: 'Usuario'); ?></strong>
                el <?php echo h(date('d/m/Y h:i A', strtotime($cierre['creado_en']))); ?>.
                El sistema no permite cerrar el mismo día dos veces.
            </div>

            <div class="tarjetas" style="margin-top:14px">
                <div class="tarjeta">
                    <span>Efectivo contado</span>
                    <strong><?php echo dinero($cierre['efectivo_contado']); ?></strong>
                </div>
                <div class="tarjeta <?php echo abs((float)$cierre['diferencia']) > 0.009 ? 'alerta' : ''; ?>">
                    <span>Diferencia</span>
                    <strong><?php echo dinero($cierre['diferencia']); ?></strong>
                </div>
            </div>

            <?php if (!empty($cierre['observaciones'])) { ?>
                <p class="nota">
                    <strong>Observaciones:</strong>
                    <?php echo h($cierre['observaciones']); ?>
                </p>
            <?php } ?>
        <?php } else { ?>
            <h2>Contar efectivo y cerrar</h2>

            <form method="POST" action="cierre_caja.php">
                <input type="hidden" name="fecha" value="<?php echo h($fecha); ?>">
                <input type="hidden" name="token"
                       value="<?php echo h($_SESSION['token_cierre']); ?>">

                <div class="form-group">
                    <label for="efectivo_contado">
                        Efectivo contado físicamente en caja
                    </label>
                    <input type="number" id="efectivo_contado" name="efectivo_contado"
                           min="0" step="0.01" required placeholder="Ejemplo: 5000.00">
                </div>

                <div class="form-group">
                    <label for="observaciones">Observaciones (opcional)</label>
                    <textarea id="observaciones" name="observaciones" rows="3"
                              maxlength="500"
                              placeholder="Anota cualquier diferencia o detalle del cierre."></textarea>
                </div>

                <button type="submit" class="boton-guardar">
                    Guardar cierre de caja
                </button>

                <p class="nota">
                    Diferencia = efectivo contado − efectivo esperado.
                    Si el resultado es negativo, faltó dinero; si es positivo, sobró.
                </p>
            </form>
        <?php } ?>
    </section>
</div>
</body>
</html>