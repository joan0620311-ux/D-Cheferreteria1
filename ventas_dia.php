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

$fecha = trim((string)($_GET['fecha'] ?? date('Y-m-d')));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    $fecha = date('Y-m-d');
}

$partesFecha = explode('-', $fecha);

if (!checkdate((int)$partesFecha[1], (int)$partesFecha[2], (int)$partesFecha[0])) {
    $fecha = date('Y-m-d');
}

$sql = "
    SELECT
        v.id,
        v.fecha,
        COALESCE(c.nombre, 'Consumidor final') AS cliente,
        u.nombre AS vendedor,
        v.total,
        v.estado,
        GROUP_CONCAT(
            CONCAT(p.nombre, ' × ', vd.cantidad)
            ORDER BY p.nombre
            SEPARATOR ', '
        ) AS productos
    FROM ventas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    INNER JOIN usuarios u ON u.id = v.vendedor_id
    LEFT JOIN venta_detalles vd ON vd.venta_id = v.id
    LEFT JOIN productos p ON p.id = vd.producto_id
    WHERE DATE(v.fecha) = ?
    GROUP BY
        v.id,
        v.fecha,
        c.nombre,
        u.nombre,
        v.total,
        v.estado
    ORDER BY v.fecha DESC, v.id DESC
";

$stmt = $mysqli->prepare($sql);

if (!$stmt) {
    die('No se pudo preparar el registro de ventas.');
}

$stmt->bind_param('s', $fecha);

if (!$stmt->execute()) {
    die('No se pudieron consultar las ventas del día.');
}

$resultado = $stmt->get_result();
$ventas = [];
$totalDia = 0;

while ($fila = $resultado->fetch_assoc()) {
    $ventas[] = $fila;

    if (strtolower(trim((string)$fila['estado'])) === 'completada') {
        $totalDia += (float)$fila['total'];
    }
}

$stmt->close();
$mysqli->close();

$fechaBonita = date('d/m/Y', strtotime($fecha));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Ventas del día | D’Ché Ferretería</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 20px 12px;
            background:
                radial-gradient(ellipse at 8% 4%, rgba(241, 38, 46, .2), transparent 30%),
                radial-gradient(ellipse at 95% 100%, rgba(36, 76, 154, .2), transparent 34%),
                linear-gradient(135deg, #0b1019, #121a27 55%, #0c121d);
            color: #eef3fa;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .contenedor {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
        }

        .marca {
            position: relative;
            overflow: hidden;
            padding: 18px 22px;
            background: linear-gradient(110deg, #101722, #1b2635 65%, #30151b);
            border: 1px solid #344154;
            border-left: 7px solid #f1262e;
            border-radius: 15px;
            box-shadow: 0 14px 40px rgba(0, 0, 0, .35),
                        inset 0 -3px 0 rgba(255, 211, 41, .9);
        }

        .marca h1 {
            margin: 0;
            color: #fff;
            font-size: clamp(24px, 3vw, 34px);
            font-weight: 800;
        }

        .marca p {
            margin: 6px 0 0;
            color: #ffd329;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.4px;
            text-transform: uppercase;
        }

        .barra {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 16px 0;
        }

        .boton {
            display: inline-block;
            padding: 10px 15px;
            background: linear-gradient(135deg, #26364c, #1a2638);
            border: 1px solid #46566d;
            border-bottom: 3px solid #f1262e;
            border-radius: 8px;
            color: #fff;
            font-weight: 750;
            text-decoration: none;
            cursor: pointer;
        }

        .boton:hover {
            background: linear-gradient(135deg, #f1262e, #b90e19);
            color: #fff;
            text-decoration: none;
        }

        .boton-excel {
            border-bottom-color: #ffd329;
        }

        .boton-pdf {
            border-bottom-color: #244c9a;
        }

        .panel {
            padding: 20px;
            background: linear-gradient(145deg, #1c2736, #111925);
            border: 1px solid #344154;
            border-radius: 14px;
            box-shadow: 0 14px 40px rgba(0, 0, 0, .35);
        }

        .cabecera-panel {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: end;
            gap: 16px;
            margin-bottom: 18px;
            padding-bottom: 14px;
            border-bottom: 2px solid #f1262e;
        }

        h2 {
            margin: 0;
            color: #fff;
            font-size: 22px;
            font-weight: 800;
        }

        .filtro {
            display: flex;
            flex-wrap: wrap;
            align-items: end;
            gap: 8px;
        }

        .filtro label {
            display: block;
            margin-bottom: 5px;
            color: #c5cfdd;
            font-weight: 700;
        }

        .filtro input {
            height: 40px;
            padding: 8px 10px;
            background: #0d141f;
            border: 1px solid #3a485b;
            border-radius: 8px;
            color: #f5f7fb;
        }

        .filtro input:focus {
            border-color: #ffd329;
            outline: 0;
            box-shadow: 0 0 0 3px rgba(255, 211, 41, .2);
        }

        .resumen {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .tarjeta {
            min-width: 190px;
            padding: 13px 16px;
            background: #172337;
            border: 1px solid #344154;
            border-radius: 10px;
        }

        .tarjeta span {
            display: block;
            color: #a9b5c6;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .tarjeta strong {
            display: block;
            margin-top: 5px;
            color: #ffd329;
            font-size: 20px;
        }

        .tabla-contenedor {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
            color: #eef3fa;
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

        .total {
            color: #ffd329;
            font-weight: 800;
            white-space: nowrap;
        }

        .estado {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 20px;
            background: #123527;
            color: #b8f3cf;
            font-size: 12px;
            font-weight: 800;
        }

        .estado.anulada {
            background: #3a171d;
            color: #ffc2c5;
        }

        .vacio {
            padding: 22px;
            color: #a9b5c6;
            text-align: center;
        }

        @media (max-width: 700px) {
            body {
                padding: 8px;
            }

            .panel {
                padding: 13px;
            }

            .cabecera-panel,
            .filtro {
                align-items: stretch;
                flex-direction: column;
            }

            .tarjeta {
                flex: 1;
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
        <p>Ventas · Registro diario</p>
    </header>

    <div class="barra">
        <a href="index.php" class="boton">
            ← Volver al punto de venta
        </a>

        <a href="devoluciones.php" class="boton">
            Devoluciones y anulaciones
        </a>

        <a
            href="Excel/reporte_ventas_dia.php?fecha=<?php echo urlencode($fecha); ?>"
            class="boton boton-excel"
        >
            Descargar Excel con gráfico
        </a>

        <a
            href="pdf/ventas_dia.php?fecha=<?php echo urlencode($fecha); ?>"
            class="boton boton-pdf"
            target="_blank"
        >
            Reporte PDF del día
        </a>
    </div>

    <main class="panel">
        <div class="cabecera-panel">
            <h2>Ventas del día</h2>

            <form method="get" action="ventas_dia.php" class="filtro">
                <div>
                    <label for="fecha">Consultar fecha</label>
                    <input
                        type="date"
                        id="fecha"
                        name="fecha"
                        value="<?php echo h($fecha); ?>"
                        required
                    >
                </div>

                <button type="submit" class="boton">Consultar</button>
            </form>
        </div>

        <div class="resumen">
            <div class="tarjeta">
                <span>Fecha consultada</span>
                <strong><?php echo h($fechaBonita); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Ventas registradas</span>
                <strong><?php echo count($ventas); ?></strong>
            </div>

            <div class="tarjeta">
                <span>Total vendido</span>
                <strong><?php echo dinero($totalDia); ?></strong>
            </div>
        </div>

        <div class="tabla-contenedor">
            <table>
                <thead>
                    <tr>
                        <th>N.º de venta</th>
                        <th>Hora</th>
                        <th>Cliente</th>
                        <th>Vendedor</th>
                        <th>Productos</th>
                        <th>Total</th>
                        <th>Estado</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($ventas) { ?>
                        <?php foreach ($ventas as $venta) {
                            $esAnulada =
                                strtolower(trim((string)$venta['estado'])) === 'anulada';
                        ?>
                            <tr>
                                <td>#<?php echo (int)$venta['id']; ?></td>

                                <td>
                                    <?php
                                    echo h(date(
                                        'h:i A',
                                        strtotime($venta['fecha'])
                                    ));
                                    ?>
                                </td>

                                <td><?php echo h($venta['cliente']); ?></td>
                                <td><?php echo h($venta['vendedor']); ?></td>

                                <td>
                                    <?php
                                    echo h(
                                        $venta['productos']
                                        ?: 'Sin detalle de productos'
                                    );
                                    ?>
                                </td>

                                <td class="total">
                                    <?php echo dinero($venta['total']); ?>
                                </td>

                                <td>
                                    <span class="estado <?php echo $esAnulada ? 'anulada' : ''; ?>">
                                        <?php echo h($venta['estado']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="7" class="vacio">
                                No hay ventas registradas para esta fecha.
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
</body>
</html>