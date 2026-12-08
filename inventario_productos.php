<?php
require_once 'seguridad.php';
require_once 'conexion.php';

function h($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$error = '';
$ok = '';
$editar = null;

$categorias = [];
$resultadoCategorias = $mysqli->query(
    'SELECT id, nombre FROM categorias ORDER BY nombre'
);

if ($resultadoCategorias) {
    while ($categoria = $resultadoCategorias->fetch_assoc()) {
        $categorias[] = $categoria;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $categoriaId = filter_var($_POST['categoria_id'] ?? '', FILTER_VALIDATE_INT);
    $codigo = trim($_POST['codigo'] ?? '');
    $nombre = trim($_POST['nombre'] ?? '');
    $medida = trim($_POST['medida'] ?? '');
    $precio = filter_var($_POST['precio'] ?? '', FILTER_VALIDATE_FLOAT);
    $existencia = filter_var($_POST['existencia'] ?? '', FILTER_VALIDATE_INT);
    $activo = isset($_POST['activo']) ? 1 : 0;

    if (!$categoriaId || $nombre === '' || $precio === false ||
        $precio < 0 || $existencia === false || $existencia < 0) {
        $error = 'Completa los campos con datos válidos.';
    } elseif ($codigo === '' || !preg_match('/^[0-9]+$/', $codigo)) {
        $error = 'El código del producto debe contener únicamente números.';
    } else {
        $stmt = null;

        if ($id) {
            $stmt = $mysqli->prepare(
                'UPDATE productos
                 SET categoria_id = ?, codigo = ?, nombre = ?, medida = ?,
                     precio = ?, existencia = ?, activo = ?
                 WHERE id = ?'
            );

            if ($stmt) {
                $stmt->bind_param(
                    'isssdiii',
                    $categoriaId,
                    $codigo,
                    $nombre,
                    $medida,
                    $precio,
                    $existencia,
                    $activo,
                    $id
                );
            }
        } else {
            $stmt = $mysqli->prepare(
                'INSERT INTO productos
                    (categoria_id, codigo, nombre, medida, precio, existencia, activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );

            if ($stmt) {
                $stmt->bind_param(
                    'isssdii',
                    $categoriaId,
                    $codigo,
                    $nombre,
                    $medida,
                    $precio,
                    $existencia,
                    $activo
                );
            }
        }

        if (!$stmt) {
            $error = 'No se pudo preparar el producto. Confirma que exista la columna medida.';
        } elseif ($stmt->execute()) {
            $stmt->close();
            header('Location: inventario_productos.php?guardado=1');
            exit;
        } else {
            $error = 'No se pudo guardar. Revisa si el código ya existe.';
            $stmt->close();
        }
    }
}

if (isset($_GET['editar'])) {
    $idEditar = filter_var($_GET['editar'], FILTER_VALIDATE_INT);

    if ($idEditar) {
        $stmt = $mysqli->prepare(
            'SELECT id, categoria_id, codigo, nombre, medida, precio, existencia, activo
             FROM productos
             WHERE id = ?'
        );

        if ($stmt) {
            $stmt->bind_param('i', $idEditar);
            $stmt->execute();
            $editar = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
}

$productos = $mysqli->query(
    'SELECT p.id, p.codigo, p.nombre, p.medida, p.precio, p.existencia,
            p.activo, c.nombre AS categoria
     FROM productos p
     LEFT JOIN categorias c ON c.id = p.categoria_id
     ORDER BY p.nombre'
);

if (isset($_GET['guardado'])) {
    $ok = 'El producto se guardó correctamente.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Productos | D’Ché Ferretería</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        body{min-height:100vh;margin:0;padding:24px 12px 40px;background:#fff8ef;color:#292929;font-family:Arial,sans-serif}
        .wrap{max-width:1180px;margin:auto}
        .brand{padding:20px 24px;margin-bottom:22px;background:linear-gradient(125deg,#a90009,#ed141b 65%,#b80912);border-radius:12px;box-shadow:0 5px 0 #123b9a;color:#fff}
        .brand h1{margin:0;color:#fff;font:italic bold 32px Georgia,serif}
        .brand p{margin:8px 0 0;color:#ffd51a;font-size:12px;font-weight:bold;text-transform:uppercase}
        .panel{margin:20px 0;padding:22px;background:#fff;border:1px solid #ead9ce;border-radius:12px;box-shadow:0 8px 24px rgba(80,17,14,.08)}
        .panel h2{margin:0 0 18px;color:#123b9a}
        .form-control{min-height:39px;border-color:#d9c5b8;border-radius:7px}
        .btn-main,.btn-back{display:inline-block;padding:9px 15px;border:1px solid transparent;border-radius:7px;font-weight:bold;text-decoration:none;cursor:pointer}
        .btn-main{background:#123b9a;border-color:#0b2870;color:#fff}
        .btn-main:hover{background:#0b2870;color:#fff}
        .btn-back{background:#fff6d5;border-color:#e5c750;color:#493b00}
        .btn-back:hover{background:#ffedaa;color:#332900;text-decoration:none}
        .table thead th{background:#123b9a;color:#fff}
        .table tbody tr:nth-child(odd){background:#fff9eb}
        .notice{padding:12px 15px;margin:15px 0;border-radius:7px}
        .ok{background:#edf8ee;border:1px solid #b9dfbd;color:#23642b}
        .error{background:#fff0ef;border:1px solid #efc2bf;color:#9f0710}
        .ayuda-codigo{display:block;margin-top:5px;color:#a9b5c6;font-size:12px}
        @media(max-width:767px){body{padding:10px}.panel{padding:16px}.brand h1{font-size:27px}}
    </style>

    <style id="tema-ferreteria-global">
        :root{--wow-red:#f1262e;--wow-red2:#b90e19;--wow-blue:#244c9a;--wow-blue2:#18336c;--wow-night:#0b1019;--wow-panel:#151e2b;--wow-panel2:#1c2736;--wow-line:#344154;--wow-text:#eef3fa;--wow-muted:#a9b5c6;--wow-yellow:#ffd329;--wow-glow:0 14px 40px rgba(0,0,0,.35)}
        *{box-sizing:border-box}
        html{min-height:100%;background:var(--wow-night)}
        body{min-height:100vh;background:radial-gradient(ellipse at 8% 4%,rgba(241,38,46,.2),transparent 30%),radial-gradient(ellipse at 95% 100%,rgba(36,76,154,.2),transparent 34%),linear-gradient(135deg,#0b1019 0%,#121a27 55%,#0c121d 100%)!important;color:var(--wow-text)!important;font-family:"Segoe UI",Arial,sans-serif!important}
        body:before{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background-image:linear-gradient(rgba(255,255,255,.018) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.018) 1px,transparent 1px);background-size:34px 34px}
        h1,h2,h3,h4{color:#fff!important;font-weight:800!important;letter-spacing:-.35px}
        .text-muted,small,.ayuda{color:var(--wow-muted)!important}
        a{color:#ff6c70}
        a:hover,a:focus{color:var(--wow-yellow)}
        label{color:#c5cfdd!important;font-weight:700!important;letter-spacing:.25px}
        .marca{position:relative!important;overflow:hidden!important;padding:16px 22px!important;background:linear-gradient(110deg,#101722 0%,#1b2635 65%,#30151b 100%)!important;border:1px solid #344154!important;border-left:7px solid var(--wow-red)!important;border-radius:15px!important;color:#fff!important;box-shadow:var(--wow-glow),inset 0 -3px 0 rgba(255,211,41,.9)!important}
        .marca:after{content:"";position:absolute;right:24px;top:-58px;width:175px;height:175px;border:2px solid rgba(255,211,41,.24);border-radius:50%;box-shadow:0 0 0 16px rgba(241,38,46,.08),0 0 0 36px rgba(255,255,255,.03)}
        .marca h1{position:relative;z-index:1;color:#fff!important;font-size:clamp(24px,3vw,34px)!important;text-shadow:0 3px 12px rgba(0,0,0,.4)}
        .marca p{position:relative;z-index:1;color:var(--wow-yellow)!important;font-weight:800!important;letter-spacing:1.5px!important}
        .menu{padding:8px!important;background:rgba(15,22,33,.92)!important;border:1px solid #2c394b!important;border-radius:12px!important;box-shadow:var(--wow-glow)!important}
        .menu>.btn,.menu .dropdown-toggle,.menu .btn{background:linear-gradient(135deg,#26364c,#1a2638)!important;border:1px solid #3c4b61!important;border-bottom:3px solid var(--wow-red)!important;border-radius:9px!important;color:#f4f7fb!important;font-weight:750!important;text-shadow:none!important;box-shadow:0 4px 10px rgba(0,0,0,.22)!important}
        .menu>.btn:hover,.menu .dropdown-toggle:hover,.menu .btn:hover{background:linear-gradient(135deg,var(--wow-red),var(--wow-red2))!important;border-color:#ff6267!important;color:#fff!important;transform:translateY(-2px)!important;box-shadow:0 8px 18px rgba(241,38,46,.3)!important}
        .dropdown-menu{padding:7px!important;background:#151e2b!important;border:1px solid #39485d!important;border-radius:11px!important;box-shadow:0 18px 42px rgba(0,0,0,.52)!important}
        .dropdown-menu>li>a{padding:10px 13px!important;border-radius:7px!important;color:#edf2f8!important}
        .dropdown-menu>li>a:hover,.dropdown-menu>li>a:focus{background:#26374e!important;color:var(--wow-yellow)!important}
        .panel,.panel-default,.panel-primary,.panel-info,.card,.contenedor,.contenido,.bloque,.formulario,.panel-aviso,.well,.totales{background:linear-gradient(145deg,rgba(28,39,54,.98),rgba(17,25,37,.98))!important;border:1px solid #344154!important;border-radius:14px!important;color:var(--wow-text)!important;box-shadow:var(--wow-glow)!important}
        .panel-heading,.panel-primary>.panel-heading,.panel-info>.panel-heading,.card-header{background:linear-gradient(100deg,#a80e18,#e91f2b)!important;border-color:#fa3b43!important;border-radius:12px 12px 0 0!important;color:#fff!important}
        .panel-heading h1,.panel-heading h2,.panel-heading h3{color:#fff!important}
        .encabezado{border-color:#39475a!important}
        .encabezado h2,.titulo-productos{color:#fff!important}
        .numero{background:rgba(241,38,46,.15)!important;border:1px solid rgba(241,38,46,.55)!important;color:#ff7378!important}
        .form-control,input[type=text],input[type=email],input[type=password],input[type=number],input[type=date],input[type=search],select,textarea,.campo input,.campo select,.buscador,.cantidad,.precio{background:#0d141f!important;border:1px solid #3a485b!important;border-radius:8px!important;color:#f5f7fb!important;box-shadow:inset 0 1px 3px rgba(0,0,0,.35)!important}
        .form-control::placeholder,input::placeholder,textarea::placeholder{color:#8996a8!important}
        .form-control:focus,input:focus,select:focus,textarea:focus,.buscador:focus,.cantidad:focus,.precio:focus{background:#111b2a!important;border-color:var(--wow-yellow)!important;outline:0!important;box-shadow:0 0 0 3px rgba(255,211,41,.2)!important}
        select option{background:#131d2a;color:#fff}
        .btn,button,input[type=submit],input[type=button]{border-radius:8px!important;font-weight:750!important;transition:transform .16s ease,box-shadow .16s ease,filter .16s ease}
        .btn-primary,.btn-info,button[type=submit],input[type=submit],.boton-guardar{background:linear-gradient(115deg,#f1262e,#bd101a)!important;border:1px solid #ff5359!important;color:#fff!important;box-shadow:0 6px 16px rgba(241,38,46,.22)!important}
        .btn-primary:hover,.btn-info:hover,button[type=submit]:hover,input[type=submit]:hover,.boton-guardar:hover{filter:brightness(1.12)!important;transform:translateY(-2px)!important;box-shadow:0 9px 22px rgba(241,38,46,.35)!important}
        .btn-danger,.btn-eliminar{background:#b80e19!important;border-color:#f0444a!important;color:#fff!important}
        .btn-default,.btn-secondary{background:#263448!important;border-color:#46566d!important;color:#f1f4f8!important}
        .btn-default:hover,.btn-secondary:hover{background:#344861!important;color:var(--wow-yellow)!important}
        .table,table{color:var(--wow-text)!important}
        .table,.tabla-scroll{background:#111925!important;border-color:#344154!important;border-radius:10px!important}
        .table thead th,table thead th,.tabla th,.tabla-modal th{background:linear-gradient(100deg,#a80e18,#e51d28)!important;border-color:#e9343d!important;color:#fff!important;font-weight:800!important}
        .table td,.table th,table td,table th,.tabla td,.tabla-modal td{border-color:#303c4d!important}
        .table tbody tr,.tabla tbody tr,.tabla-modal tbody tr{background:#151e2b!important;color:#eaf0f7!important}
        .table tbody tr:nth-child(even),.tabla tbody tr:nth-child(even),.tabla-modal tr:nth-child(even){background:#1a2635!important}
        .table tbody tr:hover,.tabla tbody tr:hover,.tabla-modal tbody tr:hover,.tabla-modal tr.activo{background:#29394e!important;color:#fff!important}
        .dato{color:#bac6d5!important}
        .importe,.fila-total strong{color:var(--wow-yellow)!important}
        .fila-total{color:#bdc8d6!important}
        .fila-total.final{border-color:#435168!important}
        .fila-total.final strong{color:#ff6b70!important}
        .alert,.mensaje{border-radius:9px!important}
        .alert-success,.mensaje.ok{background:#123527!important;border-color:#26764b!important;color:#b8f3cf!important}
        .alert-danger,.alert-warning,.mensaje.error{background:#3a171d!important;border-color:#94313a!important;color:#ffc2c5!important}
        .alert-info{background:#152a49!important;border-color:#315b91!important;color:#c6dcff!important}
        .modal-busqueda{background:rgba(3,7,13,.78)!important;backdrop-filter:blur(7px)}
        .ventana{background:#111925!important;border:1px solid #4b5b72!important;border-radius:15px!important;box-shadow:0 25px 85px rgba(0,0,0,.72)!important}
        .ventana-cabecera{background:linear-gradient(100deg,#a80e18,#ef242e)!important}
        .ventana-cuerpo{background:#111925!important}
        .ventana-cuerpo td{color:#edf2f8!important}
        .boton-x{background:var(--wow-red)!important;border-radius:8px!important}
        .minimizado{background:#243a5c!important;border:1px solid var(--wow-yellow)!important;color:#fff!important;box-shadow:0 8px 25px rgba(0,0,0,.5)!important}
        hr{border-color:#344154!important}
        @media(max-width:768px){.panel,.panel-default,.panel-primary,.panel-info,.card,.contenedor,.contenido,.bloque,.formulario,.panel-aviso{border-radius:10px!important}.table-responsive{border:1px solid #344154!important;border-radius:9px!important}}
    </style>
</head>

<body>
<main class="wrap">
    <header class="brand">
        <h1>D’Ché Ferretería</h1>
        <p>Inventario · Productos</p>
    </header>

    <a class="btn-back" href="index.php">← Volver al inicio</a>

    <?php if ($ok) { ?>
        <div class="notice ok"><?php echo h($ok); ?></div>
    <?php } ?>

    <?php if ($error) { ?>
        <div class="notice error"><?php echo h($error); ?></div>
    <?php } ?>

    <section class="panel">
        <h2><?php echo $editar ? 'Editar producto' : 'Registrar producto'; ?></h2>

        <?php if (!$categorias) { ?>
            <div class="notice error">
                Primero agrega categorías en la tabla categorias.
            </div>
        <?php } ?>

        <form method="post" action="inventario_productos.php">
            <input
                type="hidden"
                name="id"
                value="<?php echo h($editar['id'] ?? ''); ?>"
            >

            <div class="row">
                <div class="col-sm-4 form-group">
                    <label for="categoria_id">Categoría</label>
                    <select
                        id="categoria_id"
                        name="categoria_id"
                        class="form-control"
                        required
                    >
                        <option value="">Selecciona categoría</option>

                        <?php foreach ($categorias as $categoria) { ?>
                            <option
                                value="<?php echo (int)$categoria['id']; ?>"
                                <?php echo (int)($editar['categoria_id'] ?? 0) === (int)$categoria['id'] ? 'selected' : ''; ?>
                            >
                                <?php echo h($categoria['nombre']); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="col-sm-4 form-group">
                    <label for="codigo">Código numérico</label>
                    <input
                        id="codigo"
                        name="codigo"
                        type="text"
                        class="form-control"
                        maxlength="60"
                        inputmode="numeric"
                        pattern="[0-9]+"
                        title="Escribe únicamente números, sin letras ni guiones."
                        value="<?php echo h($editar['codigo'] ?? ''); ?>"
                        placeholder="Ejemplo: 1001"
                        required
                    >
                    <small class="ayuda-codigo">
                        Solo números; no uses letras, espacios ni guiones.
                    </small>
                </div>

                <div class="col-sm-4 form-group">
                    <label for="nombre">Nombre</label>
                    <input
                        id="nombre"
                        name="nombre"
                        class="form-control"
                        maxlength="150"
                        value="<?php echo h($editar['nombre'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-sm-4 form-group">
                    <label for="medida">Medida</label>
                    <input
                        id="medida"
                        name="medida"
                        class="form-control"
                        maxlength="50"
                        placeholder="Ej.: 1/2 pulgada"
                        value="<?php echo h($editar['medida'] ?? ''); ?>"
                    >
                </div>

                <div class="col-sm-4 form-group">
                    <label for="precio">Precio RD$</label>
                    <input
                        id="precio"
                        type="number"
                        name="precio"
                        class="form-control"
                        min="0"
                        step="0.01"
                        value="<?php echo h($editar['precio'] ?? '0'); ?>"
                        required
                    >
                </div>

                <div class="col-sm-2 form-group">
                    <label for="existencia">Existencia</label>
                    <input
                        id="existencia"
                        type="number"
                        name="existencia"
                        class="form-control"
                        min="0"
                        step="1"
                        value="<?php echo h($editar['existencia'] ?? '0'); ?>"
                        required
                    >
                </div>

                <div class="col-sm-2 form-group" style="padding-top:28px">
                    <label>
                        <input
                            type="checkbox"
                            name="activo"
                            value="1"
                            <?php echo !isset($editar['activo']) || (int)$editar['activo'] === 1 ? 'checked' : ''; ?>
                        >
                        Activo
                    </label>
                </div>
            </div>

            <button class="btn-main" type="submit">Guardar producto</button>

            <?php if ($editar) { ?>
                <a class="btn-back" href="inventario_productos.php">Cancelar</a>
            <?php } ?>
        </form>
    </section>

    <section class="panel">
        <h2>Productos registrados</h2>

        <div class="table-responsive">
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th>Medida</th>
                        <th>Precio</th>
                        <th>Existencia</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($productos && $productos->num_rows > 0) { ?>
                        <?php while ($p = $productos->fetch_assoc()) { ?>
                            <tr>
                                <td><?php echo h($p['codigo']); ?></td>
                                <td><?php echo h($p['nombre']); ?></td>
                                <td><?php echo h($p['categoria'] ?? ''); ?></td>
                                <td><?php echo h($p['medida']); ?></td>
                                <td>
                                    RD$ <?php echo number_format((float)$p['precio'], 2); ?>
                                </td>
                                <td><?php echo (int)$p['existencia']; ?></td>
                                <td>
                                    <?php echo (int)$p['activo'] === 1 ? 'Activo' : 'Inactivo'; ?>
                                </td>
                                <td>
                                    <a
                                        class="btn-back"
                                        href="inventario_productos.php?editar=<?php echo (int)$p['id']; ?>"
                                    >
                                        Editar
                                    </a>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="8" class="text-center">
                                No hay productos registrados.
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
<?php
$mysqli->close();
?>