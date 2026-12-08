<?php
require 'conexion.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    die('El ID del registro no es válido.');
}

$stmt = $mysqli->prepare(
    'SELECT id, nombre, correo, telefono, estado_civil, hijos, intereses
     FROM personas
     WHERE id = ?'
);

if (!$stmt) {
    die('Error al preparar la consulta: ' . $mysqli->error);
}

$stmt->bind_param('i', $id);
$stmt->execute();

$resultado = $stmt->get_result();
$row = $resultado->fetch_assoc();

$stmt->close();

if (!$row) {
    die('No se encontró el registro solicitado.');
}

function h($valor)
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$interesesSeleccionados = preg_split(
    '/\s+/',
    trim((string)$row['intereses']),
    -1,
    PREG_SPLIT_NO_EMPTY
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>D’Ché Ferretería | Modificar registro</title>

    <link href="css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root {
            --rojo: #d20a12;
            --rojo-oscuro: #9f0710;
            --azul: #123b9a;
            --azul-oscuro: #0b2870;
            --amarillo: #ffd51a;
            --texto: #292929;
        }

        body {
            min-height: 100vh;
            padding: 20px 0;
            background: radial-gradient(ellipse at top, #fff 0, #fff8ef 55%, #f5e8d8 100%);
            color: var(--texto);
            font-family: Arial, sans-serif;
        }

        .panel-formulario {
            margin-top: 30px;
            margin-bottom: 40px;
            padding: 0 0 35px;
            overflow: hidden;
            background: #fff;
            border: 1px solid #ead9ce;
            border-top: 7px solid var(--rojo);
            border-radius: 14px;
            box-shadow: 0 16px 42px rgba(80, 17, 14, .12);
        }

        .marca-ferreteria {
            margin-bottom: 30px;
            padding: 22px 18px;
            background: linear-gradient(125deg, #a90009, #ed141b 65%, #b80912);
            color: #fff;
            text-align: center;
            box-shadow: 0 5px 0 var(--azul);
        }

        .marca-etiqueta {
            display: block;
            color: #fff;
            font-family: Georgia, serif;
            font-size: 38px;
            font-style: italic;
            font-weight: bold;
            text-shadow: 2px 3px 0 #69030a;
        }

        .marca-ferreteria p {
            margin: 8px 0 0;
            color: var(--amarillo);
            font-size: 12px;
            font-weight: bold;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .contenido-formulario {
            padding: 0 35px;
        }

        h3 {
            margin: 5px 0 35px;
            color: var(--azul);
            font-size: 25px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .control-label {
            color: #393939;
            font-weight: 600;
        }

        .form-control {
            height: 44px;
            background-color: #fffdf8;
            color: var(--texto);
            border: 1px solid #d9c5b8;
            border-radius: 8px;
            box-shadow: none;
        }

        .form-control:focus {
            background-color: #fff;
            border-color: var(--azul);
            box-shadow: 0 0 0 3px rgba(18, 59, 154, .14);
        }

        .radio-inline,
        .checkbox-inline {
            color: #393939;
            margin-right: 10px;
        }

        input[type="radio"],
        input[type="checkbox"] {
            accent-color: var(--azul);
        }

        .btn {
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 600;
            transition: background-color .2s ease, transform .2s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn-regresar {
            background: #fff6d5;
            color: #493b00;
            border: 1px solid #e5c750;
        }

        .btn-regresar:hover,
        .btn-regresar:focus {
            background: #ffedaa;
            color: #332900;
            border-color: #d6b637;
        }

        .btn-azul {
            background: var(--azul);
            color: #fff;
            border: 1px solid var(--azul-oscuro);
        }

        .btn-azul:hover,
        .btn-azul:focus {
            background: var(--azul-oscuro);
            color: #fff;
            border-color: var(--azul-oscuro);
        }

        .modal-content {
            border: 1px solid #ead9ce;
            border-radius: 12px;
            box-shadow: 0 12px 35px rgba(80, 17, 14, .15);
        }

        .modal-header {
            background: var(--rojo);
            color: #fff;
            border-radius: 11px 11px 0 0;
        }

        .modal-header .close {
            color: #fff;
            opacity: .9;
        }

        .modal-title {
            color: #fff;
            font-weight: bold;
        }

        .modal-body {
            color: #333;
        }

        @media (max-width: 767px) {
            body {
                padding: 8px;
            }

            .panel-formulario {
                margin-top: 10px;
            }

            .marca-ferreteria {
                padding: 18px 10px;
            }

            .marca-etiqueta {
                font-size: 32px;
            }

            .contenido-formulario {
                padding: 0 18px;
            }

            h3 {
                margin-bottom: 28px;
                font-size: 22px;
            }

            .control-label {
                margin-bottom: 8px;
                text-align: left !important;
            }
        }
    </style>

    <script src="js/jquery-3.1.1.min.js"></script>
    <script src="js/bootstrap.min.js"></script>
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
    <div class="container">
        <div class="row">
            <div class="col-md-8 col-md-offset-2 panel-formulario">
                <header class="marca-ferreteria">
                    <span class="marca-etiqueta">D’Ché Ferretería</span>
                    <p>Herramientas · Plomería · Cristalería · Iluminación · Maderas</p>
                </header>

                <div class="contenido-formulario">
                    <h3 class="text-center">MODIFICAR REGISTRO</h3>

                    <form
                        id="formModificar"
                        class="form-horizontal"
                        method="POST"
                        action="update.php"
                        autocomplete="off"
                    >
                        <input
                            type="hidden"
                            name="id"
                            value="<?php echo h($row['id']); ?>"
                        >

                        <div class="form-group">
                            <label for="nombre" class="col-sm-2 control-label">Nombre</label>
                            <div class="col-sm-10">
                                <input
                                    type="text"
                                    class="form-control"
                                    id="nombre"
                                    name="nombre"
                                    placeholder="Nombre"
                                    value="<?php echo h($row['nombre']); ?>"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="email" class="col-sm-2 control-label">Email</label>
                            <div class="col-sm-10">
                                <input
                                    type="email"
                                    class="form-control"
                                    id="email"
                                    name="email"
                                    placeholder="Email"
                                    value="<?php echo h($row['correo']); ?>"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="telefono" class="col-sm-2 control-label">Teléfono</label>
                            <div class="col-sm-10">
                                <input
                                    type="tel"
                                    class="form-control"
                                    id="telefono"
                                    name="telefono"
                                    placeholder="Teléfono"
                                    value="<?php echo h($row['telefono']); ?>"
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="estado_civil" class="col-sm-2 control-label">Estado civil</label>
                            <div class="col-sm-10">
                                <select
                                    class="form-control"
                                    id="estado_civil"
                                    name="estado_civil"
                                    required
                                >
                                    <option value="SOLTERO" <?php echo $row['estado_civil'] === 'SOLTERO' ? 'selected' : ''; ?>>
                                        SOLTERO
                                    </option>
                                    <option value="CASADO" <?php echo $row['estado_civil'] === 'CASADO' ? 'selected' : ''; ?>>
                                        CASADO
                                    </option>
                                    <option value="OTRO" <?php echo $row['estado_civil'] === 'OTRO' ? 'selected' : ''; ?>>
                                        OTRO
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-2 control-label">¿Tiene hijos?</label>
                            <div class="col-sm-10">
                                <label class="radio-inline">
                                    <input
                                        type="radio"
                                        name="hijos"
                                        value="1"
                                        <?php echo (string)$row['hijos'] === '1' ? 'checked' : ''; ?>
                                    >
                                    SÍ
                                </label>

                                <label class="radio-inline">
                                    <input
                                        type="radio"
                                        name="hijos"
                                        value="0"
                                        <?php echo (string)$row['hijos'] === '0' ? 'checked' : ''; ?>
                                    >
                                    NO
                                </label>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-2 control-label">Intereses</label>
                            <div class="col-sm-10">
                                <label class="checkbox-inline">
                                    <input
                                        type="checkbox"
                                        name="intereses[]"
                                        value="Libros"
                                        <?php echo in_array('Libros', $interesesSeleccionados, true) ? 'checked' : ''; ?>
                                    >
                                    Libros
                                </label>

                                <label class="checkbox-inline">
                                    <input
                                        type="checkbox"
                                        name="intereses[]"
                                        value="Música"
                                        <?php echo in_array('Música', $interesesSeleccionados, true) || in_array('Musica', $interesesSeleccionados, true) ? 'checked' : ''; ?>
                                    >
                                    Música
                                </label>

                                <label class="checkbox-inline">
                                    <input
                                        type="checkbox"
                                        name="intereses[]"
                                        value="Deportes"
                                        <?php echo in_array('Deportes', $interesesSeleccionados, true) ? 'checked' : ''; ?>
                                    >
                                    Deportes
                                </label>

                                <label class="checkbox-inline">
                                    <input
                                        type="checkbox"
                                        name="intereses[]"
                                        value="Otros"
                                        <?php echo in_array('Otros', $interesesSeleccionados, true) ? 'checked' : ''; ?>
                                    >
                                    Otros
                                </label>
                            </div>
                        </div>

                        <div class="form-group" style="margin-top: 30px; margin-bottom: 0;">
                            <div class="col-sm-offset-2 col-sm-10">
                                <a href="index.php" class="btn btn-regresar">Regresar</a>
                                <button type="button" id="btnVerificar" class="btn btn-azul">
                                    Guardar
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalConfirmar" tabindex="-1" role="dialog" aria-labelledby="tituloModal">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button
                        type="button"
                        class="close"
                        data-dismiss="modal"
                        aria-label="Cerrar"
                    >
                        <span aria-hidden="true">&times;</span>
                    </button>
                    <h4 class="modal-title" id="tituloModal">Confirmar modificación</h4>
                </div>

                <div class="modal-body">
                    ¿Deseas guardar los cambios de este registro?
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-regresar" data-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="button" id="btnConfirmarGuardar" class="btn btn-azul">
                        Guardar cambios
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            $('#btnVerificar').on('click', function () {
                var formulario = document.getElementById('formModificar');

                if (formulario.checkValidity()) {
                    $('#modalConfirmar').modal('show');
                } else {
                    formulario.reportValidity();
                }
            });

            $('#btnConfirmarGuardar').on('click', function () {
                document.getElementById('formModificar').submit();
            });
        });
    </script>
</body>
</html>