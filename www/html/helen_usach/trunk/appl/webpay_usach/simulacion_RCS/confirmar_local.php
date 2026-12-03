<?php
// El recibo se muestra antes del filtro de candidato: emitir deja de hacerlo elegible.
require_once dirname(__FILE__).'/../../../../../commonlib_seven/trunk/php/auto_load.php';
require_once dirname(__FILE__).'/../../../appl.ini';
require_once dirname(__FILE__).'/IdentidadLocal.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
$sesionDeudor=session::is_set('cod_deudor')?session::get('cod_deudor'):'';
$recibo=session::is_set('repro_recibo_local')?session::get('repro_recibo_local'):null;
$identidad=session::is_set('repro_identidad_local')?session::get('repro_identidad_local'):array();
if (is_array($recibo) && isset($recibo['deudor'],$recibo['email'],$recibo['resultado']) &&
    (string)$recibo['deudor']===(string)$sesionDeudor &&
    IdentidadLocal::autorizado($identidad,$sesionDeudor,$recibo['email'],time())) {
    $r=$recibo['resultado'];
    $estadoCorreo='DESCONOCIDO';
    try {
        require_once dirname(__FILE__).'/CreacionDeudorLocal.php';
        require_once dirname(__FILE__).'/CorreoDocumentosPortal.php';
        CreacionDeudorLocal::entorno();
        $correo=new CorreoDocumentosPortal(new RepoCreacionPortal());
        if($_SERVER['REQUEST_METHOD']==='POST') {
            $csrfRecibo=session::is_set('repro_csrf_local')?session::get('repro_csrf_local'):'';
            if(!isset($_POST['csrf'])||!is_string($_POST['csrf'])||!is_string($csrfRecibo)||!hash_equals($csrfRecibo,$_POST['csrf'])){
                http_response_code(403);exit('Formulario vencido. Recargue la página.');
            }
            $correo->enviar($r['COD_REPRO_RCS'],$sesionDeudor,$recibo['email']);
            header('Location: confirmar_local.php');exit;
        }
        $estadoCorreo=$correo->estado($r['COD_REPRO_RCS'],$sesionDeudor)['estado'];
    }catch(Throwable $e){error_log('REPRO_DOCUMENTOS: no se pudo consultar o reintentar '.get_class($e));}
    ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reprogramación emitida</title><link rel="stylesheet" href="local.css"></head><body><main>
    <h1>Reprogramación creada</h1><p role="status">Su solicitud quedó registrada en estado <strong>Emitida</strong>.</p>
    <p>Número de reprogramación: <strong><?=htmlspecialchars((string)$r['NRO_REPRO_RCS'],ENT_QUOTES,'UTF-8')?></strong>.</p>
    <?php if($estadoCorreo==='ENVIADO'): ?>
    <p role="status">Enviamos a su correo registrado la solicitud y el pagaré en PDF. Revise también la carpeta de correo no deseado.</p>
    <?php elseif(in_array($estadoCorreo,array('PENDIENTE','ERROR'),true)): ?>
    <p class="aviso" role="status">La reprogramación fue creada, pero aún no se pudo enviar la solicitud y el pagaré a su correo. Puede reintentar el envío sin crear otra reprogramación. Espere un minuto entre intentos.</p>
    <form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars((string)session::get('repro_csrf_local'),ENT_QUOTES,'UTF-8')?>"><button>Reintentar envío de documentos</button></form>
    <?php else: ?>
    <p class="aviso" role="status">La reprogramación fue creada. El envío de la solicitud y el pagaré está en proceso o pendiente de verificar. Contacte al Fondo Solidario si no recibe los documentos; no vuelva a emitir la reprogramación.</p>
    <?php endif; ?>
    <p>La emisión no acredita el pago inicial ni la recepción del pagaré. Contacte al Fondo Solidario para completar las gestiones pendientes.</p>
    <a href="../consulta_deuda.php">Volver a mis deudas</a></main></body></html><?php exit;
}
require_once __DIR__.'/ColaEmisionCri.php';
$pendiente=session::is_set('repro_cola_local')?session::get('repro_cola_local'):null;
if (ColaEmisionCri::habilitada() && is_array($pendiente) &&
    $pendiente['deudor']===(string)$sesionDeudor &&
    IdentidadLocal::autorizado($identidad,$sesionDeudor,$pendiente['email'],time())) {
    try {
        $estadoCola=(new ColaEmisionCri())->estado($pendiente['token'],$sesionDeudor,$pendiente['email']);
        if ($estadoCola && $estadoCola['ESTADO']==='EMITIDA') {
            session::set('repro_recibo_local',array('deudor'=>(string)$sesionDeudor,
                'email'=>$pendiente['email'],'resultado'=>$estadoCola));
            session::set('repro_cola_local',null);
            header('Location: confirmar_local.php'); exit;
        }
        if ($estadoCola) {
            $mensaje=$estadoCola['ESTADO']==='PENDIENTE'
                ? 'Su solicitud de reprogramación está en proceso. La emisión puede demorar hasta dos horas desde que recibimos su solicitud. Una vez emitida, le enviaremos una notificación a su correo registrado con la solicitud y el pagaré en PDF. Imprima por ambos lados los documentos que debe presentar para su legalización ante notario. Puede consultar el estado de su solicitud en esta página.'
                : 'La solicitud requiere revisión. Vuelva a calcular y revise los importes antes de intentarlo nuevamente.';
        }
    } catch (Throwable $e) {
        error_log('CRI_COLA_EMISION consulta '.get_class($e));
        $mensaje='No se pudo consultar el estado de la solicitud. Intente más tarde.';
    }
    if (isset($mensaje)) {
        ?><!doctype html><html lang="es"><head><meta charset="utf-8"><title>Estado de solicitud</title><link rel="stylesheet" href="local.css"></head>
        <body><main><h1>Estado de la solicitud</h1><p class="aviso" role="status"><?=htmlspecialchars($mensaje,ENT_QUOTES,'UTF-8')?></p>
        <?php if (($estadoCola['ESTADO'] ?? '')==='REVISAR') { session::set('repro_cola_local',null); ?>
        <a href="calculo_local.php">Volver a calcular</a>
        <?php } else { ?><a href="confirmar_local.php">Consultar estado</a><?php } ?>
        </main></body></html><?php
        exit;
    }
}
require_once dirname(__FILE__).'/contexto_local.php';
require_once dirname(__FILE__).'/CreacionDeudorLocal.php';
if (!IdentidadLocal::autorizado($estado,$deudor,$email,time())) { header('Location: identidad.php'); exit; }
$error=''; $solicitud=null;
try {
    $usuario=CreacionDeudorLocal::entorno();
    if ($_SERVER['REQUEST_METHOD']!=='POST') throw new RuntimeException('Vuelva al cálculo para confirmar una simulación vigente.');
    post_local();
    $accion=isset($_POST['accion'])&&is_string($_POST['accion'])?$_POST['accion']:'';
    $servicio=new CreacionDeudorLocal(new RepoCreacionPortal());
    if ($accion==='revisar') {
        $s=session::is_set('repro_simulacion_crear')?session::get('repro_simulacion_crear'):null;
        $token=isset($_POST['simulacion'])&&is_string($_POST['simulacion'])?$_POST['simulacion']:'';
        if (!is_array($s)||!isset($s['token'],$s['deudor'],$s['email'],$s['fecha'],$s['pie'],$s['cuotas'],$s['vence'])||
            !hash_equals($s['token'],$token)||(string)$s['deudor']!==(string)$deudor||$s['email']!==$email||time()>=$s['vence']) {
            throw new RuntimeException('La simulación venció o fue reemplazada. Calcule nuevamente.');
        }
        $revision=$servicio->preparar($deudor,$usuario,$s['fecha'],$s['pie'],$s['cuotas']);
        $solicitud=array('deudor'=>(string)$deudor,'email'=>$email,'usuario'=>$usuario,'token'=>bin2hex(random_bytes(16)),
            'plan'=>$revision['plan'],'revision'=>$revision['revision']);
        session::set('repro_emision_local',$solicitud);
    } elseif ($accion==='crear') {
        $solicitud=session::is_set('repro_emision_local')?session::get('repro_emision_local'):null;
        $token=isset($_POST['solicitud'])&&is_string($_POST['solicitud'])?$_POST['solicitud']:'';
        if (!is_array($solicitud)||!isset($solicitud['token'],$solicitud['email'])||$solicitud['email']!==$email||!hash_equals($solicitud['token'],$token)) {
            throw new RuntimeException('La revisión no coincide. Vuelva al cálculo.');
        }
        if (!isset($_POST['acepto'])||$_POST['acepto']!=='S') throw new RuntimeException('Debe aceptar los montos antes de crear la reprogramación.');
        try {
            $resultado=$servicio->crear($solicitud,$deudor,$usuario);
        } catch (RuntimeException $e) {
            if ($e->getCode()!==54 || !ColaEmisionCri::habilitada()) throw $e;
            (new ColaEmisionCri())->encolar($solicitud);
            session::set('repro_cola_local',array('deudor'=>(string)$deudor,'email'=>$email,'token'=>$token));
            header('Location: confirmar_local.php'); exit;
        }
        session::set('repro_recibo_local',array('deudor'=>(string)$deudor,'email'=>$email,'resultado'=>$resultado));
        session::set('repro_simulacion_crear',null);
        session::set('repro_emision_local',null);
        // El COMMIT ya finalizo: un fallo SMTP nunca deshace ni repite la emision.
        try {
            require_once dirname(__FILE__).'/CorreoDocumentosPortal.php';
            $correo=new CorreoDocumentosPortal(new RepoCreacionPortal());
            $correo->enviar($resultado['COD_REPRO_RCS'],$deudor,$email);
        }catch(Throwable $e){error_log('REPRO_DOCUMENTOS: envio posterior a emision pendiente '.get_class($e));}
        header('Location: confirmar_local.php'); exit;
    } else { throw new RuntimeException('Acción no válida.'); }
} catch (Throwable $e) {
    error_log('REPRO_PORTAL_CREAR: '.get_class($e));
    $error=$e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo completar la operación. Vuelva al cálculo e intente nuevamente.';
    $solicitud=null;
}
function monto_emision($v) { return number_format($v,4,',','.'); }
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Confirmar reprogramación</title><link rel="stylesheet" href="local.css"></head><body><main>
<h1>Revisar y crear reprogramación</h1><p><?=h_local($persona['NOMBRE'])?></p>
<?php if($error): ?><p class="aviso" role="alert"><?=h_local($error)?></p><?php endif; ?>
<?php if($solicitud): $p=$solicitud['plan']; ?>
<p>Estos son los valores definitivos de emisión, calculados con los saldos actuales y el redondeo contable de HELEN. Revise el pago inicial y el plan antes de aceptar.</p>
<p>Al crear la reprogramación enviaremos la solicitud y el pagaré en PDF a su correo registrado.</p>
<div class="tabla"><table><thead><tr><th>Concepto</th><th>UTM</th></tr></thead><tbody>
<?php foreach(array('Capital más intereses normales'=>$p['capital'],'Intereses penales'=>$p['multa'],'Pago inicial'=>$p['pie'],
    'Condonación de intereses penales'=>$p['descuento'],'Saldo a reprogramar'=>$p['remanente'],'Saldo actualizado'=>$p['capital_ajustado'],
    'Cuota anual referencial'=>$p['cuota']) as $titulo=>$valor): ?>
<tr><td><?=h_local($titulo)?></td><td><?=monto_emision($valor)?></td></tr><?php endforeach; ?></tbody></table></div>
<p>Cantidad de cuotas: <strong><?=(int)$p['cuotas']?></strong>. Fecha de emisión: <?=h_local($p['fecha'])?>.</p>
<div class="tabla"><table><thead><tr><th>Vencimiento</th><th>Capital UTM</th><th>Interés UTM</th><th>Cuota UTM</th></tr></thead><tbody>
<?php foreach($p['plan'] as $cuota): ?><tr><td><?=h_local($cuota['VENCIMIENTO'])?></td><td><?=monto_emision($cuota['MONTO_CAPITAL'])?></td><td><?=monto_emision($cuota['MONTO_INTERES'])?></td><td><?=monto_emision($cuota['MONTO'])?></td></tr><?php endforeach; ?></tbody></table></div>
<form method="post"><input type="hidden" name="csrf" value="<?=h_local($csrf)?>"><input type="hidden" name="accion" value="crear"><input type="hidden" name="solicitud" value="<?=h_local($solicitud['token'])?>">
<p><label><input type="checkbox" name="acepto" value="S" required> Solicito crear la reprogramación con estos montos y este plazo. Entiendo que quedan pendientes el pago inicial, el pagaré y la gestión administrativa.</label></p>
<button type="submit">Aceptar y crear reprogramación</button></form>
<?php endif; ?><p><a href="calculo_local.php">Volver a calcular</a></p></main></body></html>
