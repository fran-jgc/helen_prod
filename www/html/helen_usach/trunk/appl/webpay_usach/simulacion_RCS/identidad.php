<?php
require_once dirname(__FILE__).'/contexto_local.php';
require_once dirname(__FILE__).'/correo_local.php';
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    post_local();
    try {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('No tiene un correo registrado valido. Solicite su actualizacion al Fondo Solidario.');
        if (isset($_POST['accion']) && $_POST['accion'] === 'enviar') {
            $ingresado = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
            $confirmado = isset($_POST['confirmacion']) && is_string($_POST['confirmacion']) ? strtolower(trim($_POST['confirmacion'])) : '';
            if ($ingresado !== $email || $confirmado !== $email) throw new RuntimeException('Ambos campos deben coincidir con su correo registrado.');
            $captcha = session::get('repro_captcha_local');
            session::set('repro_captcha_local', null);
            if (!$captcha || time() >= $captcha['vence'] || !isset($_POST['seguridad']) || !is_string($_POST['seguridad']) || !hash_equals($captcha['respuesta'], trim($_POST['seguridad']))) {
                throw new RuntimeException('Respuesta de seguridad incorrecta o vencida.');
            }
            $nombreDestinatario = $persona['NOMBRE'];
            $enviar = function ($destinatario, $codigo) use ($nombreDestinatario) {
                return enviar_codigo_local($destinatario, $codigo, $nombreDestinatario);
            };
            IdentidadLocal::solicitar($estado, $deudor, $email, time(), $enviar);
            $mensaje = 'Codigo enviado a su correo registrado. Vence en 10 minutos.';
        } elseif (isset($_POST['accion']) && $_POST['accion'] === 'verificar') {
            IdentidadLocal::verificar($estado, $deudor, $email, isset($_POST['codigo']) ? $_POST['codigo'] : '', time());
            session::set('repro_identidad_local', $estado);
            header('Location: calculo_local.php'); exit;
        }
    } catch (RuntimeException $e) { $mensaje = $e->getMessage(); }
    session::set('repro_identidad_local', $estado);
}
$a = random_int(1, 9); $b = random_int(1, 9);
session::set('repro_captcha_local', array('respuesta'=>(string)($a+$b), 'vence'=>time()+600));
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Certificación de identidad</title><link rel="stylesheet" href="local.css"></head>
<body><main class="identidad"><h1>Bienvenido(a) <?=h_local($persona['NOMBRE'])?></h1>
<?php if ($mensaje): ?><p role="status" class="aviso"><?=h_local($mensaje)?></p><?php endif; ?>
<section><h2>Paso 1: Solicite código de autorización</h2>
<p>Ingrese el correo registrado en su ficha de deudor. El código se enviará únicamente a ese correo.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=h_local($csrf)?>"><input type="hidden" name="accion" value="enviar">
<label>E-mail:<input type="email" name="email" required autocomplete="email" maxlength="254"></label>
<label>Confirme su e-mail:<input type="email" name="confirmacion" required maxlength="254"></label>
<h2>Clave de Seguridad</h2><div class="seguridad"><label>¿Cuánto es <?=$a?> + <?=$b?>?<input name="seguridad" required inputmode="numeric" autocomplete="off"></label></div>
<div class="acciones"><button>Enviar Email</button></div></form></section>
<section><h2>Paso 2: Ingresar código enviado a su e-mail</h2>
<form method="post"><input type="hidden" name="csrf" value="<?=h_local($csrf)?>"><input type="hidden" name="accion" value="verificar">
<label>Código de autorización:<input name="codigo" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code"></label>
<button>Continuar</button></form></section><a href="inicio.php">Volver</a></main></body></html>
