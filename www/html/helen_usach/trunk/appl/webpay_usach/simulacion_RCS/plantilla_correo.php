<?php
/** HTML por tablas y estilos en linea para clientes de correo. */
function contenido_correo_local($codigo, $nombre = '', $logo = false)
{
    $nombre = trim((string)$nombre);
    $saludo = $nombre !== '' ? 'Estimado(a) '.$nombre.':' : 'Estimado(a) exalumno(a):';
    $saludo = htmlspecialchars($saludo, ENT_QUOTES, 'UTF-8');
    $codigoHtml = htmlspecialchars((string)$codigo, ENT_QUOTES, 'UTF-8');
    $imagen = $logo ? '<img src="cid:usach_identidad" width="88" height="88" alt="USACH" style="display:block;border:0;">' : '';
    $html = '<!doctype html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Código de autorización</title></head>';
    $html .= '<body style="margin:0;padding:0;background-color:#f2f5f5;font-family:Arial,Helvetica,sans-serif;color:#263b40;">';
    $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f2f5f5;"><tr><td align="center" style="padding:24px 12px;">';
    $html .= '<table role="presentation" width="680" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:680px;background-color:#ffffff;border:1px solid #dde5e5;">';
    $html .= '<tr><td style="padding:24px;background-color:#007f79;border-bottom:5px solid #ea7600;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';
    if ($logo) $html .= '<td width="108" style="vertical-align:middle;">'.$imagen.'</td>';
    $html .= '<td style="vertical-align:middle;color:#ffffff;"><p style="margin:0;font-size:21px;font-weight:bold;line-height:1.3;">Universidad de Santiago de Chile</p><p style="margin:8px 0 0;font-size:14px;line-height:1.5;">Administración General del Fondo de Crédito Universitario</p></td></tr></table></td></tr>';
    $html .= '<tr><td style="padding:32px 24px 16px;"><h1 style="margin:0 0 20px;font-size:21px;line-height:1.4;color:#174851;">'.$saludo.'</h1><p style="margin:0;font-size:16px;line-height:1.7;">Para iniciar la simulación de reprogramación de su deuda, ingrese el siguiente código de autorización en el portal del deudor:</p></td></tr>';
    $html .= '<tr><td align="center" style="padding:16px 24px 28px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eaf6f4;border:1px solid #b7dcd7;"><tr><td align="center" style="padding:24px 12px;"><p style="margin:0 0 12px;font-size:13px;font-weight:bold;color:#17615b;">SU CÓDIGO DE AUTORIZACIÓN</p><p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:36px;letter-spacing:8px;font-weight:bold;color:#174851;">'.$codigoHtml.'</p><p style="margin:16px 0 0;font-size:14px;color:#385653;">Este código vence en <strong>10 minutos</strong> y puede utilizarse una sola vez.</p></td></tr></table></td></tr>';
    $html .= '<tr><td style="padding:0 24px 32px;font-size:14px;line-height:1.7;"><p style="margin:0 0 12px;">Por su seguridad, no comparta este código. El envío del código no formaliza una reprogramación.</p><p style="margin:0;">Si no solicitó esta autorización, ignore este mensaje.</p></td></tr>';
    $html .= '<tr><td align="center" style="padding:22px 24px;background-color:#edf1f2;border-top:1px solid #dde5e5;font-size:12px;line-height:1.7;color:#526367;">Este es un correo automático. Por favor, no responda a este mensaje.<br>Fondo Solidario de Crédito Universitario · USACH<br><a href="https://www.usach.cl/" style="color:#17615b;text-decoration:underline;">www.usach.cl</a></td></tr>';
    $html .= '</table></td></tr></table></body></html>';
    $texto = html_entity_decode(strip_tags(str_replace('<br>', "\n", $saludo)), ENT_QUOTES, 'UTF-8');
    $texto .= "\n\nPara iniciar la simulación de reprogramación de su deuda, ingrese este código en el portal del deudor: ".$codigo;
    $texto .= "\n\nVence en 10 minutos y puede utilizarse una sola vez. No comparta este código.\nEl envío del código no formaliza una reprogramación.\nSi no lo solicitó, ignore este mensaje.\n\nCorreo automático; por favor, no responda.\nFondo Solidario de Crédito Universitario - USACH";
    return array('html'=>$html, 'texto'=>$texto);
}
