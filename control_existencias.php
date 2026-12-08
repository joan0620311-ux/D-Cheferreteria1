<?php
require_once 'seguridad.php';
require_once 'conexion.php';

$mysqli->set_charset('utf8mb4');

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$limite = filter_input(
    INPUT_GET,
    'limite',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0, 'max_range' => 100000]]
);

if ($limite === false || $limite === null) {
    $limite = 10;
}

$error = '';
$productos = [];

$sql = "
    SELECT
        p.id,
        p.codigo,
        p.nombre,
        p.medida,
        p.existencia,
        c.nombre AS categoria
    FROM productos p
    LEFT JOIN categorias c ON c.id = p.categoria_id
    WHERE p.activo = 1
      AND p.existencia <= ?
    ORDER BY p.existencia ASC, p.nombre ASC
";

$stmt = $mysqli->prepare($sql);

if (!$stmt) {
    $error = 'No se pudo preparar la consulta. Revisa las columnas de las tablas productos y categorias.';
} else {
    $stmt->bind_param('i', $limite);

    if (!$stmt->execute()) {
        $error = 'No se pudo consultar el inventario.';
    } else {
        $resultado = $stmt->get_result();

        while ($producto = $resultado->fetch_assoc()) {
            $productos[] = $producto;
        }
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
    <title>Control de existencias | D’Ché Ferretería</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 22px 14px;
            background:
                radial-gradient(ellipse at 8% 4%, rgba(241, 38, 46, .2), transparent 30%),
                radial-gradient(ellipse at 95% 100%, rgba(36, 76, 154, .2), transparent 34%),
                linear-gradient(135deg, #0b1019, #121a27 55%, #0c121d);
            color: #eef3fa;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .contenedor {
            width: 100%;
            max-width: 1250px;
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

        .panel {
            padding: 20px;
            background: linear-gradient(145deg, #1c2736, #111925);
            border: 1px solid #344154;
            border-radius: 14px;
            box-shadow: 0 14px 40px rgba(0, 0, 0, .35);
        }

        .encabezado-panel {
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

        .descripcion {
            margin: 7px 0 0;
            color: #a9b5c6;
            line-height: 1.5;
        }

        .filtro {
            display: flex;
            align-items: end;
            gap: 8px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            color: #c5cfdd;
            font-weight: 700;
        }

        input[type="number"] {
            width: 145px;
            height: 40px;
            padding: 8px 10px;
            background: #0d141f;
            border: 1px solid #3a485b;
            border-radius: 8px;
            color: #f5f7fb;
        }

        input[type="number"]:focus {
            border-color: #ffd329;
            outline: 0;
            box-shadow: 0 0 0 3px rgba(255, 211, 41, .2);
        }

        .resumen {
            margin-bottom: 14px;
            padding: 14px 16px;
            background: rgba(241, 38, 46, .12);
            border: 1px solid rgba(241, 38, 46, .45);
            border-radius: 10px;
            color: #ffc2c5;
        }

        .resumen strong {
            color: #ffd329;
        }

        .error {
            margin-bottom: 14px;
            padding: 12px 15px;
            background: #3a171d;
            border: 1px solid #94313a;
            border-radius: 8px;
            color: #ffc2c5;
        }

        .tabla-contenedor {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 760px;
            border-collapse: collapse;
            color: #eef3fa;
        }

        th {
            padding: 11px 10px;
            background: linear-gradient(100deg, #a80e18, #e51d28);
            color: #fff;
            text-align: left;
        }

        td {
            padding: 10px;
            border: 1px solid #303c4d;
            vertical-align: middle;
        }

        tbody tr {
            background: #151e2b;
        }

        tbody tr:nth-child(even) {
            background: #1a2635;
        }

        .existencia {
            display: inline-block;
            min-width: 48px;
            padding: 5px 9px;
            background: #3a171d;
            border: 1px solid #94313a;
            border-radius: 20px;
            color: #ffc2c5;
            font-weight: 800;
            text-align: center;
        }

        .sin-alertas {
            padding: 22px;
            background: #123527;
            border: 1px solid #26764b;
            border-radius: 9px;
            color: #b8f3cf;
            text-align: center;
        }

        @media (max-width: 650px) {
            body {
                padding: 8px;
            }

            .panel {
                padding: 13px;
            }

            .encabezado-panel,
            .filtro {
                align-items: stretch;
                flex-direction: column;
            }

            input[type="number"] {
                width: 100%;
            }
        }
    </style>
</head>

<body>
<div class="contenedor">
    <header class="marca">
        <h1>D’Ché Ferretería</h1>
        <p>Control de existencias</p>
    </header>

    <div class="barra">
        <a href="index.php" class="boton">← Volver al inicio</a>
        <a href="movimientos_inventario.php" class="boton">Entradas y salidas</a>
    </div>

    <main class="panel">
        <div class="encabezado-panel">
            <div>
                <h2>Productos con existencia baja</h2>
                <p class="descripcion">
                    Consulta los productos que necesitan reposición.
                </p>
            </div>

            <form method="get" action="<?php echo h($_SERVER['PHP_SELF']); ?>" class="filtro">
                <div>
                    <label for="limite">Avisar cuando queden</label>
                    <input
                        type="number"
                        id="limite"
                        name="limite"
                        min="0"
                        max="100000"
                        value="<?php echo (int)$limite; ?>"
                        required
                    >
                </div>

                <button type="submit" class="boton">Consultar</button>
            </form>
        </div>

        <?php if ($error !== '') { ?>
            <div class="error"><?php echo h($error); ?></div>
        <?php } else { ?>
            <div class="resumen">
                Se encontraron <strong><?php echo count($productos); ?></strong>
                productos con <?php echo (int)$limite; ?> unidades o menos.
            </div>

            <?php if (!$productos) { ?>
                <div class="sin-alertas">
                    No hay productos activos por debajo de ese límite.
                </div>
            <?php } else { ?>
                <div class="tabla-contenedor">
                    <table>
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th>Categoría</th>
                                <th>Medida</th>
                                <th>Existencia</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($productos as $producto) { ?>
                                <tr>
                                    <td><?php echo h($producto['codigo']); ?></td>
                                    <td><?php echo h($producto['nombre']); ?></td>
                                    <td>
                                        <?php echo h($producto['categoria'] ?: 'Sin categoría'); ?>
                                    </td>
                                    <td><?php echo h($producto['medida'] ?: '—'); ?></td>
                                    <td>
                                        <span class="existencia">
                                            <?php echo (int)$producto['existencia']; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        <?php } ?>
    </main>
</div>
</body>
</html>