<?php
$mensaje = '';
$tipo_mensaje = '';
$name = '';

$siteKey = 'TU_CLAVE_PUBLICA';
$secretKey = 'TU_NUEVA_CLAVE_SECRETA';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $captcha = $_POST['g-recaptcha-response'] ?? '';

    if ($captcha === '') {
        $mensaje = 'Por favor, completa el CAPTCHA.';
        $tipo_mensaje = 'error';
    } else {
        $datosVerificacion = http_build_query([
            'secret' => $secretKey,
            'response' => $captcha
        ]);

        $opciones = [
            'http' => [
                'method' => 'POST',
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'content' => $datosVerificacion,
                'timeout' => 10
            ]
        ];

        $contexto = stream_context_create($opciones);
        $respuesta = @file_get_contents(
            'https://www.google.com/recaptcha/api/siteverify',
            false,
            $contexto
        );

        $resultadoCaptcha = $respuesta
            ? json_decode($respuesta, true)
            : null;

        if (!empty($resultadoCaptcha['success'])) {
            $mensaje = '¡Gracias por verificar!';
            $tipo_mensaje = 'success';
        } else {
            $mensaje = 'No se pudo comprobar el CAPTCHA. Inténtalo de nuevo.';
            $tipo_mensaje = 'error';
        }
    }
}

function h($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Google reCAPTCHA</title>

    <script src="https://www.google.com/recaptcha/api.js" async defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            background: linear-gradient(135deg, #e0f2fe, #f8fbff);
            color: #183b56;
            font-family: 'Poppins', Arial, sans-serif;
        }

        .login-container {
            width: 100%;
            max-width: 430px;
            padding: 36px;
            background: #ffffff;
            border: 1px solid #c7e7f8;
            border-radius: 18px;
            box-shadow: 0 12px 35px rgba(30, 116, 170, 0.15);
        }

        h1 {
            margin: 0 0 28px;
            color: #1677a8;
            font-size: 25px;
            font-weight: 700;
            text-align: center;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #31566e;
            font-size: 14px;
            font-weight: 600;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px 14px;
            background: #f7fcff;
            color: #183b56;
            border: 1px solid #b9d9e9;
            border-radius: 9px;
            font-family: inherit;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        input[type="text"]:focus,
        input[type="password"]:focus {
            background: #ffffff;
            border-color: #43a9d5;
            box-shadow: 0 0 0 3px rgba(67, 169, 213, 0.16);
        }

        .captcha-container {
            display: flex;
            justify-content: center;
            margin: 24px 0;
            overflow-x: auto;
        }

        .btn-submit,
        .btn-back {
            display: block;
            width: 100%;
            padding: 12px;
            border: 0;
            border-radius: 9px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.2s ease, transform 0.2s ease;
        }

        .btn-submit {
            margin-bottom: 12px;
            background: #168fc2;
            color: #ffffff;
        }

        .btn-submit:hover {
            background: #1076a3;
            transform: translateY(-1px);
        }

        .btn-back {
            background: #edf7fc;
            color: #24617f;
            border: 1px solid #b9d9e9;
        }

        .btn-back:hover {
            background: #dff1fa;
            color: #174b68;
            text-decoration: none;
        }

        .alert {
            margin-bottom: 20px;
            padding: 12px;
            border-radius: 8px;
            font-size: 14px;
            text-align: center;
        }

        .alert-success {
            background: #e8f7ee;
            color: #247344;
            border: 1px solid #bce3ca;
        }

        .alert-error {
            background: #fff0f0;
            color: #a94442;
            border: 1px solid #f0c6c6;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 26px 20px;
            }

            h1 {
                font-size: 22px;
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
    <main class="login-container">
        <h1>Verificación reCAPTCHA</h1>

        <?php if ($mensaje !== '') { ?>
            <div class="alert alert-<?php echo h($tipo_mensaje); ?>">
                <?php echo h($mensaje); ?>
            </div>
        <?php } ?>

        <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST">
            <div class="form-group">
                <label for="name">Usuario</label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    placeholder="Tu usuario"
                    value="<?php echo h($name); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Contraseña</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Tu contraseña"
                    required
                >
            </div>

            <div class="captcha-container">
                <div
                    class="g-recaptcha"
                    data-sitekey="<?php echo h($siteKey); ?>"
                ></div>
            </div>

            <button type="submit" class="btn-submit">Verificar</button>

            <a href="../index.php" class="btn-back">Volver al panel principal</a>
        </form>
    </main>
</body>
</html>