<?php
require 'conexion.php';

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$error = '';
$clienteEditar = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'estado') {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

        if ($id) {
            $stmt = $mysqli->prepare(
                'UPDATE clientes SET activo = IF(activo = 1, 0, 1) WHERE id = ?'
            );

            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }

            header('Location: clientes.php');
            exit;
        }
    }

    if ($accion === 'guardar') {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        $nombre = trim($_POST['nombre'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo = trim($_POST['correo'] ?? '');

        if ($nombre === '') {
            $error = 'El nombre del cliente es obligatorio.';
        } elseif ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $error = 'Escribe un correo válido.';
        } else {
            if ($id) {
                $stmt = $mysqli->prepare(
                    'UPDATE clientes
                     SET nombre = ?, telefono = ?, correo = ?
                     WHERE id = ?'
                );

                if ($stmt) {
                    $stmt->bind_param('sssi', $nombre, $telefono, $correo, $id);
                }
            } else {
                /*
                 * Documento y dirección se guardan vacíos para mantener
                 * compatibilidad con las columnas existentes en la tabla.
                 */
                $stmt = $mysqli->prepare(
                    "INSERT INTO clientes
                        (nombre, documento, correo, telefono, direccion)
                     VALUES (?, '', ?, ?, '')"
                );

                if ($stmt) {
                    $stmt->bind_param('sss', $nombre, $correo, $telefono);
                }
            }

            if (isset($stmt) && $stmt && $stmt->execute()) {
                $stmt->close();
                header('Location: clientes.php?guardado=1');
                exit;
            }

            $error = 'No se pudo guardar. Revisa los datos e inténtalo de nuevo.';

            if (isset($stmt) && $stmt) {
                $stmt->close();
            }
        }
    }
}

$idEditar = filter_var($_GET['editar'] ?? '', FILTER_VALIDATE_INT);

if ($idEditar) {
    $stmt = $mysqli->prepare(
        'SELECT id, nombre, correo, telefono
         FROM clientes
         WHERE id = ?'
    );

    if ($stmt) {
        $stmt->bind_param('i', $idEditar);
        $stmt->execute();
        $clienteEditar = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

$clientes = $mysqli->query(
    'SELECT id, nombre, telefono, correo, activo
     FROM clientes
     ORDER BY nombre'
);

$mensajeOk = isset($_GET['guardado'])
    ? 'Los datos del cliente se guardaron correctamente.'
    : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Clientes | D’Ché Ferretería</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            min-height: 100vh;
            margin: 0;
            padding: 24px 12px 40px;
            background: #fff8ef;
            color: #292929;
            font-family: Arial, sans-serif;
        }

        .contenedor {
            max-width: 1180px;
            margin: auto;
        }

        .marca {
            margin-bottom: 22px;
            padding: 20px 24px;
            background: linear-gradient(125deg, #a90009, #ed141b 65%, #b80912);
            border-radius: 12px;
            box-shadow: 0 5px 0 #123b9a;
            color: #fff;
        }

        .marca h1 {
            margin: 0;
            color: #fff;
            font: italic bold 34px Georgia, serif;
        }

        .marca p {
            margin: 8px 0 0;
            color: #ffd51a;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .panel {
            margin: 20px 0;
            padding: 22px;
            background: #fff;
            border: 1px solid #ead9ce;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(80, 17, 14, .08);
        }

        .panel h2 {
            margin: 0 0 18px;
            color: #123b9a;
            font-size: 22px;
        }

        .form-control {
            min-height: 40px;
            border: 1px solid #d9c5b8;
            border-radius: 7px;
            box-shadow: none;
        }

        .form-control:focus {
            border-color: #123b9a;
            box-shadow: 0 0 0 3px rgba(18, 59, 154, .14);
        }

        .btn-main,
        .btn-back {
            display: inline-block;
            padding: 9px 15px;
            border: 1px solid transparent;
            border-radius: 7px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-main {
            background: #123b9a;
            border-color: #0b2870;
            color: #fff;
        }

        .btn-main:hover {
            background: #0b2870;
            color: #fff;
            text-decoration: none;
        }

        .btn-back {
            background: #fff6d5;
            border-color: #e5c750;
            color: #493b00;
        }

        .btn-back:hover {
            background: #ffedaa;
            color: #332900;
            text-decoration: none;
        }

        .notice {
            margin: 15px 0;
            padding: 12px 15px;
            border-radius: 7px;
        }

        .ok {
            background: #edf8ee;
            border: 1px solid #b9dfbd;
            color: #23642b;
        }

        .error {
            background: #fff0ef;
            border: 1px solid #efc2bf;
            color: #9f0710;
        }

        .table thead th {
            background: #123b9a;
            color: #fff;
        }

        .table tbody tr:nth-child(odd) {
            background: #fff9eb;
        }

        @media (max-width: 767px) {
            body {
                padding: 10px;
            }

            .panel {
                padding: 16px;
            }

            .marca h1 {
                font-size: 28px;
            }
        }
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
        <p>Módulo de clientes</p>
    </header>

    <a href="index.php" class="btn-back">← Volver al inicio</a>

    <?php if ($mensajeOk) { ?>
        <div class="notice ok">
            <?php echo h($mensajeOk); ?>
        </div>
    <?php } ?>

    <?php if ($error) { ?>
        <div class="notice error">
            <?php echo h($error); ?>
        </div>
    <?php } ?>

    <section class="panel">
        <h2><?php echo $clienteEditar ? 'Editar cliente' : 'Registrar cliente'; ?></h2>

        <form method="POST" action="clientes.php">
            <input type="hidden" name="accion" value="guardar">
            <input
                type="hidden"
                name="id"
                value="<?php echo h($clienteEditar['id'] ?? ''); ?>"
            >

            <div class="row">
                <div class="col-sm-4 form-group">
                    <label for="nombre">Nombre</label>
                    <input
                        type="text"
                        id="nombre"
                        name="nombre"
                        class="form-control"
                        maxlength="120"
                        value="<?php echo h($clienteEditar['nombre'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="col-sm-4 form-group">
                    <label for="telefono">Teléfono</label>
                    <input
                        type="tel"
                        id="telefono"
                        name="telefono"
                        class="form-control"
                        maxlength="30"
                        value="<?php echo h($clienteEditar['telefono'] ?? ''); ?>"
                    >
                </div>

                <div class="col-sm-4 form-group">
                    <label for="correo">Correo</label>
                    <input
                        type="email"
                        id="correo"
                        name="correo"
                        class="form-control"
                        maxlength="150"
                        value="<?php echo h($clienteEditar['correo'] ?? ''); ?>"
                    >
                </div>
            </div>

            <button type="submit" class="btn-main">
                <?php echo $clienteEditar ? 'Guardar cambios' : 'Agregar cliente'; ?>
            </button>

            <?php if ($clienteEditar) { ?>
                <a href="clientes.php" class="btn-back">Cancelar edición</a>
            <?php } ?>
        </form>
    </section>

    <section class="panel">
        <h2>Clientes registrados</h2>

        <div class="table-responsive">
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($clientes && $clientes->num_rows > 0) { ?>
                        <?php while ($cliente = $clientes->fetch_assoc()) { ?>
                            <tr>
                                <td><?php echo h($cliente['nombre']); ?></td>
                                <td><?php echo h($cliente['telefono']); ?></td>
                                <td><?php echo h($cliente['correo']); ?></td>
                                <td>
                                    <?php echo (int)$cliente['activo'] === 1 ? 'Activo' : 'Inactivo'; ?>
                                </td>
                                <td>
                                    <a
                                        href="clientes.php?editar=<?php echo (int)$cliente['id']; ?>"
                                        class="btn-back"
                                    >Editar</a>

                                    <form method="POST" action="clientes.php" style="display:inline">
                                        <input type="hidden" name="accion" value="estado">
                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?php echo (int)$cliente['id']; ?>"
                                        >
                                        <button type="submit" class="btn-main">
                                            <?php echo (int)$cliente['activo'] === 1 ? 'Desactivar' : 'Activar'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="5" class="text-center">
                                Todavía no hay clientes registrados.
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
</body>
</html>
<?php
$mysqli->close();
?>