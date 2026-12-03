<?php
function enviar_documentos_local($email,$numero,$nombre,$adjuntos)
{
    require_once dirname(__FILE__).'/../w_mail_class/class_PHPMailer.php';
    $clave=getenv('USACH_REPRO_SMTP_PASSWORD');
    if(!$clave||count($adjuntos)!==2)return false;
    $mail=new PHPMailer();$mail->Mailer='smtp';$mail->Host='smtp.gmail.com';$mail->Port=465;
    $mail->SMTPSecure='ssl';$mail->SMTPAuth=true;$mail->SMTPDebug=0;$mail->Timeout=30;
    $mail->Username='agfcu@usach.cl';$mail->Password=$clave;$mail->From='agfcu@usach.cl';
    $mail->FromName='Fondo Solidario USACH';$mail->CharSet='UTF-8';$mail->AddAddress($email);
    $mail->Subject='Solicitud y pagaré - Reprogramación '.$numero;
    $h=function($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');};
    $mail->IsHTML(true);
    $mail->Body='<html lang="es"><body style="font-family:Arial,sans-serif;color:#263b40"><div style="max-width:680px;margin:auto;border:1px solid #dde5e5"><div style="background:#007f79;color:white;padding:24px;border-bottom:5px solid #ea7600"><h2>Universidad de Santiago de Chile</h2><p>Fondo Solidario de Crédito Universitario</p></div><div style="padding:24px"><p>Estimado(a) '.$h($nombre).':</p><p>Su reprogramación N.º <strong>'.$h($numero).'</strong> fue emitida. Adjuntamos la <strong>solicitud y el pagaré en PDF</strong>. Si corresponde a varias universidades, el archivo de pagaré contiene todos los documentos asociados.</p><p>Revise los documentos y contacte al Fondo Solidario para completar el pago inicial y la entrega del pagaré. La emisión y este correo no acreditan pago, firma ni aceptación administrativa.</p></div><p style="padding:20px;background:#edf1f2">Este es un correo automático. Por favor, no responda.</p></div></body></html>';
    $mail->AltBody='Estimado(a) '.$nombre.': su reprogramación N.º '.$numero.' fue emitida. Adjuntamos la solicitud y el pagaré en PDF. Contacte al Fondo Solidario para completar el pago inicial y la entrega del pagaré. La emisión no acredita pago, firma ni aceptación administrativa. Correo automático; no responda.';
    $avisoNotarial='<div style="margin:24px 0;padding:18px;background:#fff3df;border-left:5px solid #ea7600"><p style="margin:0 0 8px;font-size:16px;font-weight:bold;color:#174851">IMPORTANTE: VALIDACIÓN ANTE NOTARIO</p><p style="margin:0;line-height:1.6">El pagaré debe ser <strong>validado ante notario antes de su entrega al Fondo Solidario</strong>. Recibir el documento por correo no reemplaza este trámite.</p></div>';
    $mail->Body=str_replace('<p>Revise los documentos',$avisoNotarial.'<p>Revise los documentos',$mail->Body);
    $mail->AltBody.="\n\nIMPORTANTE: el pagaré debe ser VALIDADO ANTE NOTARIO antes de su entrega al Fondo Solidario. Recibir el documento por correo no reemplaza este trámite.";
    foreach($adjuntos as $a){
        if(!isset($a['contenido'],$a['nombre'])||substr($a['contenido'],0,5)!=='%PDF-')return false;
        if(!$mail->AddStringAttachment($a['contenido'],$a['nombre'],'base64','application/pdf'))return false;
    }
    $ok=$mail->Send();
    if(!$ok)error_log('REPRO_DOCUMENTOS: SMTP no aceptó el envío.');
    return $ok;
}

function enviar_codigo_local($email, $codigo, $nombre = '')
{
    require_once dirname(__FILE__).'/../w_mail_class/class_PHPMailer.php';
    require_once dirname(__FILE__).'/plantilla_correo.php';
    $clave = getenv('USACH_REPRO_SMTP_PASSWORD');
    if (!$clave) {
        error_log('REPRO_MAIL: falta USACH_REPRO_SMTP_PASSWORD en el entorno de PHP/Apache.');
        return false;
    }
    $mail = new PHPMailer();
    $mail->Mailer = 'smtp';
    $mail->Host = 'smtp.gmail.com';
    $mail->Port = 465;
    $mail->SMTPSecure = 'ssl';
    $mail->SMTPAuth = true;
    // Diagnostico del servidor SMTP solamente; descartar comandos y datos del cliente.
    $mail->SMTPDebug = 0;
    $mail->Debugoutput = function ($texto, $nivel) use ($clave, $email, $codigo) {
        if (strpos($texto, 'SERVER -> CLIENT:') === false && strpos($texto, 'SMTP ERROR:') === false) return;
        $texto = str_replace(array($clave, base64_encode($clave), $email, $codigo), '[oculto]', $texto);
        $texto = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[correo oculto]', $texto);
        error_log('REPRO_SMTP: '.substr(str_replace(array("\r", "\n"), ' ', $texto), 0, 1500));
    };
    $mail->Username = 'agfcu@usach.cl';
    $mail->Password = $clave;
    $mail->From = 'agfcu@usach.cl';
    $mail->FromName = 'Fondo Solidario USACH';
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 20;
    $mail->AddAddress($email);
    $mail->Subject = 'Código de autorización para simular reprogramación';
    $rutaLogo = dirname(__FILE__).'/../w_mail_class/logo_universidad.jpg';
    $logo = is_file($rutaLogo) && $mail->AddEmbeddedImage($rutaLogo, 'usach_identidad', 'usach.jpg', 'base64', 'image/jpeg');
    $contenido = contenido_correo_local($codigo, $nombre, $logo);
    $mail->IsHTML(true);
    $mail->Body = $contenido['html'];
    $mail->AltBody = $contenido['texto'];
    $enviado = $mail->Send();
    if (!$enviado) {
        // Registrar solo la categoria: nunca credenciales, destinatario ni codigo.
        $error = strtolower((string)$mail->ErrorInfo);
        $categoria = 'envio_rechazado';
        if (strpos($error, 'auth') !== false) $categoria = 'autenticacion_smtp';
        elseif (strpos($error, 'certificate') !== false || strpos($error, 'crypto') !== false || strpos($error, 'tls') !== false) $categoria = 'conexion_tls';
        elseif (strpos($error, 'connect') !== false) $categoria = 'conexion_smtp';
        $detalle = str_replace(array($clave, $codigo, $email, base64_encode($clave)), '[oculto]', (string)$mail->ErrorInfo);
        $detalle = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[correo oculto]', $detalle);
        $detalle = str_replace(array("\r", "\n"), ' ', $detalle);
        error_log('REPRO_MAIL: '.$categoria.'. Detalle: '.substr($detalle, 0, 1200));
    }
    return $enviado;
}
