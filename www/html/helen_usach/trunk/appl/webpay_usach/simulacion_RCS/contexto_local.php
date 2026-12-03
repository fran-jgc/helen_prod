<?php
require_once dirname(__FILE__).'/../../../../../commonlib_seven/trunk/php/auto_load.php';
require_once dirname(__FILE__).'/../../../appl.ini';
require_once dirname(__FILE__).'/IdentidadLocal.php';
require_once dirname(__FILE__).'/../../repro_rcs/local_dev/RepoCriOracle.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
$deudor = session::get('cod_deudor');
if (!is_scalar($deudor) || !ctype_digit((string)$deudor) || (int)$deudor <= 0) {
    header('Location: ../error.php?error=1'); exit;
}
$repo = new RepoCriOracle();
$filas = $repo->consulta("SELECT D.NOMBRE||' '||D.APELLIDO_PATERNO||' '||D.APELLIDO_MATERNO NOMBRE,
    DI.EMAIL, f_repro_rcs_es_candidato(D.COD_DEUDOR,'WEBPAY') CANDIDATO
    FROM DEUDOR D LEFT JOIN DIRECCION DI ON DI.COD_DIRECCION=f_get_direccion_deudor(D.COD_DEUDOR,'P')
    AND DI.COD_DEUDOR=D.COD_DEUDOR WHERE D.COD_DEUDOR=:d", array('d'=>$deudor));
if (!$filas || $filas[0]['CANDIDATO'] !== 'S') { http_response_code(403); exit('No disponible para reprogramacion.'); }
// No habilitar una segunda reprogramacion vigente, aunque el selector legado cambie.
$anteriores = $repo->consulta('SELECT COUNT(*) CANTIDAD FROM REPRO_RCS WHERE COD_DEUDOR=:d AND COD_ESTADO_REPRO_RCS<>3', array('d'=>$deudor));
if ((int)$anteriores[0]['CANTIDAD'] > 0) { http_response_code(403); exit('Tiene una reprogramacion anterior. Solicite revision al administrador del Fondo.'); }
$persona = $filas[0];
$email = strtolower(trim($persona['EMAIL']));
$estado = session::get('repro_identidad_local');
if (!is_array($estado)) $estado = array();
$csrf = session::get('repro_csrf_local');
if (!$csrf) { $csrf = bin2hex(random_bytes(32)); session::set('repro_csrf_local', $csrf); }
function h_local($valor) { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function post_local() {
    global $csrf;
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403); exit('Formulario vencido. Recargue la pagina.');
    }
}
