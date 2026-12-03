<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$opciones = getopt('', array('enviar', 'informe', 'importar-rebotes', 'cerrar-periodo:', 'prueba', 'prueba-informe', 'prueba-informe-final:', 'prueba-seguimiento', 'prueba-interna:', 'destino:', 'limite:', 'url:'));
$prueba = array_key_exists('prueba', $opciones);
$pruebaInforme = array_key_exists('prueba-informe', $opciones);
$pruebaInformeFinal = array_key_exists('prueba-informe-final', $opciones);
$seguimiento = array_key_exists('prueba-seguimiento', $opciones);
$interna = array_key_exists('prueba-interna', $opciones);
$enviar = array_key_exists('enviar', $opciones);
$informe = array_key_exists('informe', $opciones);
$importarRebotes = array_key_exists('importar-rebotes', $opciones);
$cerrar = array_key_exists('cerrar-periodo', $opciones);
if ((int)$prueba + (int)$pruebaInforme + (int)$pruebaInformeFinal + (int)$seguimiento + (int)$interna + (int)$enviar + (int)$informe + (int)$importarRebotes + (int)$cerrar > 1) {
    fwrite(STDERR, "Indica un solo modo de envio.\n");
    exit(1);
}
$limite = filter_var($opciones['limite'] ?? 25, FILTER_VALIDATE_INT,
    array('options'=>array('min_range'=>1,'max_range'=>500)));
if ($limite === false) {
    fwrite(STDERR, "El limite debe ser entre 1 y 500.\n");
    exit(1);
}

function candidatoInvitacion($repo, $periodo, $deudor)
{
    $filas = $repo->consulta("SELECT LOWER(TRIM(di.EMAIL)) EMAIL,
        TO_CHAR(d.RUT)||'-'||d.DIG_VERIF RUT,
        TRIM(d.NOMBRE) NOMBRE, TRIM(d.APELLIDO_PATERNO) APELLIDO_PATERNO,
        TRIM(d.APELLIDO_MATERNO) APELLIDO_MATERNO
        FROM CRI_CANDIDATO_MENSUAL m
        JOIN DEUDOR d ON d.COD_DEUDOR=m.COD_DEUDOR
        JOIN DIRECCION di ON di.COD_DIRECCION=f_get_direccion_deudor(d.COD_DEUDOR,'P')
          AND di.COD_DEUDOR=d.COD_DEUDOR
        WHERE m.PERIODO=TO_DATE(:periodo,'YYYY-MM-DD') AND d.COD_DEUDOR=:d
          AND d.CANDIDATO_17_BIS='S'", array('periodo'=>$periodo,'d'=>$deudor));
    if (count($filas) !== 1 || !filter_var($filas[0]['EMAIL'], FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $email = $filas[0]['EMAIL'];
    $compartido = $repo->consulta("SELECT COUNT(*) N FROM DIRECCION
        WHERE LOWER(TRIM(EMAIL))=:email AND COD_DEUDOR<>:d",
        array('email'=>$email,'d'=>$deudor));
    if ((int)$compartido[0]['N'] > 0) {
        return null;
    }
    $partesNombre = array_filter(
        array($filas[0]['NOMBRE'], $filas[0]['APELLIDO_PATERNO'], $filas[0]['APELLIDO_MATERNO']),
        function ($parte) { return $parte !== null && $parte !== ''; }
    );
    return array('email'=>$email, 'nombre'=>implode(' ', $partesNombre), 'rut'=>$filas[0]['RUT']);
}

function correoSmtpCri($clave)
{
    $mail = new PHPMailer();
    $mail->Mailer='smtp';
    $mail->Host='smtp.gmail.com';
    $mail->Port=465;
    $mail->SMTPSecure='ssl';
    $mail->SMTPAuth=true;
    $mail->Timeout=30;
    $mail->Username='agfcu@usach.cl';
    $mail->Password=$clave;
    $mail->From='agfcu@usach.cl';
    $mail->FromName='Fondo Solidario USACH';
    $mail->CharSet='UTF-8';
    return $mail;
}

function enviarPruebaInformeCri($clave)
{
    $mail = correoSmtpCri($clave);
    $mail->AddAddress('bastian.lobos.a@usach.cl');
    $mail->Subject = '[PRUEBA] Informe de seguimiento de invitaciones CRI';
    $casos = array(
        array('00.000.001-0', 'Persona de prueba 01', 'caso01@example.invalid', 'Detectada', 'Detectado', 'Sin aviso'),
        array('00.000.002-0', 'Persona de prueba 02', 'caso02@example.invalid', 'Detectada', 'Sin evento', 'Sin aviso'),
        array('00.000.003-0', 'Persona de prueba 03', 'caso03@example.invalid', 'Sin evento', 'Sin evento', 'Rebote 5.1.1'),
        array('00.000.004-0', 'Persona de prueba 04', 'caso04@example.invalid', 'Sin evento', 'Sin evento', 'Sin aviso')
    );
    $resumen = 'Aceptados por SMTP: 4 | Aperturas detectadas: 2 | Clics detectados: 1 | Rebotes: 1';
    $corte = 'Último lote: 04/11/2026 · Corte del informe: 19/11/2026';
    $nota = 'La carga de imágenes y los accesos automáticos pueden generar aperturas o clics. Sin aviso de rebote no confirma la entrega.';
    $filas = '';
    $detalleTexto = '';
    foreach ($casos as $caso) {
        $filas .= '<tr>';
        foreach ($caso as $dato) {
            $filas .= '<td style="padding:8px;border-bottom:1px solid #dce8e7;overflow-wrap:anywhere;">'
                .htmlspecialchars($dato, ENT_QUOTES, 'UTF-8').'</td>';
        }
        $filas .= '</tr>';
        $detalleTexto .= implode(' | ', $caso)."\n";
    }
    $mail->IsHTML(true);
    $mail->Body = <<<HTML
<!doctype html>
<html lang="es"><meta charset="UTF-8"><body style="margin:0;background:#f2f5f5;font-family:Arial,sans-serif;color:#263b40;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="820" cellspacing="0" cellpadding="0" style="width:100%;max-width:820px;background:#fff;text-align:left;">
<tr><td style="padding:24px;background:#007f79;color:#fff;border-bottom:5px solid #ea7600;"><strong>Universidad de Santiago de Chile</strong><br>Fondo Solidario de Crédito Universitario</td></tr>
<tr><td style="padding:24px;">
<p style="color:#674300;background:#fff3df;padding:10px;"><strong>Prueba interna.</strong> Todos los datos son ficticios.</p>
<h1 style="font-size:22px;color:#174851;">Informe de seguimiento de invitaciones CRI</h1>
<p>$corte</p><p style="background:#eaf6f4;padding:12px;"><strong>$resumen</strong></p>
<table width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;">
<thead><tr style="background:#edf1f2;text-align:left;">
<th scope="col" style="padding:8px;">RUT</th><th scope="col" style="padding:8px;">Nombre del destinatario</th>
<th scope="col" style="padding:8px;">Correo</th><th scope="col" style="padding:8px;">Apertura</th>
<th scope="col" style="padding:8px;">Clic en el botón</th><th scope="col" style="padding:8px;">Rebote</th>
</tr></thead><tbody>$filas</tbody></table>
<p style="font-size:13px;">$nota</p></td></tr>
</table></td></tr></table></body></html>
HTML;
    $mail->AltBody = "Prueba interna con datos ficticios.\n\nInforme de seguimiento de invitaciones CRI\n"
        ."$corte\n$resumen\n\nRUT | Nombre del destinatario | Correo | Apertura | Clic | Rebote\n$detalleTexto\n$nota";
    return $mail->Send();
}

function enviarInvitacionCri($email, $nombre, $url, $clave, $fecha, $saldo, $multa, $modoPrueba = '', $pixelUrl = '', $messageId = '')
{
    $mail = correoSmtpCri($clave);
    $mail->MessageID = $messageId;
    $mail->AddAddress($email);
    $mail->Subject='Invitación a revisar una opción de reprogramación | Fondo Solidario USACH';
    $avisoTexto = '';
    if ($modoPrueba === 'interna') {
        $mail->Subject = '[PRUEBA INTERNA] '.$mail->Subject;
        $avisoTexto = 'Uso interno. Este mensaje contiene datos reales de HELEN.';
    } elseif ($modoPrueba === 'ficticia') {
        $mail->Subject = '[PRUEBA] '.$mail->Subject;
        $avisoTexto = 'Correo de prueba. Los montos son ficticios.';
    }
    $pesos = function ($monto) { return '$'.number_format($monto, 0, ',', '.'); };
    $saludo = $nombre === '' ? 'Estimado(a):' : 'Estimado(a) '.$nombre.':';
    $mail->Body=$saludo."\n\nSegún nuestros registros, usted cumple las condiciones iniciales para solicitar la reprogramación de su deuda con el Fondo Solidario de Crédito Universitario de la Universidad de Santiago de Chile.\n\n"
        ."Fecha de cálculo: $fecha\n"
        ."Saldo pendiente antes de intereses penales: ".$pesos($saldo)."\n"
        ."Intereses penales acumulados: ".$pesos($multa)."\n"
        ."Total pendiente antes de descuentos: ".$pesos($saldo+$multa)."\n\n"
        ."La reprogramación puede reducir hasta en un 80 % los intereses penales. El porcentaje aplicable depende de las condiciones de su caso.\n\n"
        ."Ingrese al portal oficial para simular el pago inicial, las cuotas y el descuento que corresponda:\n$url\n\n"
        ."Los montos pueden variar según la fecha de consulta.\n\n"
        ."Fondo Solidario de Crédito Universitario\nUniversidad de Santiago de Chile";
    if ($avisoTexto !== '') {
        $mail->Body = $avisoTexto."\n\n".$mail->Body;
    }
    $mail->AltBody = $mail->Body."\nhttps://www.usach.cl/\n\nEste es un correo automático. Por favor, no responda a este mensaje.";

    $rutaLogo = dirname(__DIR__).'/w_mail_class/logo_universidad.jpg';
    $logo = '';
    if (is_file($rutaLogo) && $mail->AddEmbeddedImage(
        $rutaLogo, 'usach_identidad', 'usach.jpg', 'base64', 'image/jpeg'
    )) {
        $logo = '<td width="108" valign="middle"><img src="cid:usach_identidad" width="88" height="88" alt="USACH" style="display:block;border:0;"></td>';
    }
    $aviso = $avisoTexto !== ''
        ? '<p style="margin:0 0 18px;padding:10px;background:#fff3df;color:#674300;">'.$avisoTexto.'</p>'
        : '';
    $fechaHtml = htmlspecialchars((string)$fecha, ENT_QUOTES, 'UTF-8');
    $saludoHtml = htmlspecialchars($saludo, ENT_QUOTES, 'UTF-8');
    $urlHtml = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $pixel = $pixelUrl === '' ? '' : '<img src="'.htmlspecialchars($pixelUrl, ENT_QUOTES, 'UTF-8')
        .'" width="1" height="1" alt="" style="display:block;border:0;">';
    $saldoHtml = $pesos($saldo);
    $multaHtml = $pesos($multa);
    $totalHtml = $pesos($saldo + $multa);
    $mail->IsHTML(true);
    $mail->Body = <<<HTML
<!doctype html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Invitación a reprogramar</title></head>
<body style="margin:0;padding:0;background:#f2f5f5;font-family:Arial,Helvetica,sans-serif;color:#263b40;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f5f5;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="680" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:680px;background:#fff;border:1px solid #dde5e5;text-align:left;">
<tr><td style="padding:24px;background:#007f79;border-bottom:5px solid #ea7600;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
        $logo
        <td valign="middle" style="color:#fff;">
            <p style="margin:0;font-size:21px;font-weight:bold;line-height:1.3;">Universidad de Santiago de Chile</p>
            <p style="margin:8px 0 0;font-size:14px;line-height:1.5;">Administración General del Fondo de Crédito Universitario</p>
        </td>
    </tr></table>
</td></tr>
<tr><td style="padding:28px 24px;font-size:16px;line-height:1.65;">
    $aviso
    <h1 style="margin:0 0 16px;color:#174851;font-size:22px;line-height:1.3;">Invitación a simular su reprogramación</h1>
    <p style="margin:0 0 12px;font-weight:bold;">$saludoHtml</p>
    <p style="margin:0 0 24px;">Según nuestros registros, usted cumple las condiciones iniciales para solicitar la reprogramación de su deuda con el Fondo Solidario de Crédito Universitario.</p>
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eaf6f4;border:1px solid #b7dcd7;color:#174851;font-size:15px;">
        <caption style="padding:0 0 8px;text-align:left;font-weight:bold;">Saldo al $fechaHtml (pesos chilenos)</caption>
        <tr><th scope="row" align="left" style="padding:12px;">Saldo pendiente antes de intereses penales</th><td align="right" style="padding:12px;white-space:nowrap;">$saldoHtml</td></tr>
        <tr><th scope="row" align="left" style="padding:12px;border-top:1px solid #b7dcd7;">Intereses penales acumulados</th><td align="right" style="padding:12px;border-top:1px solid #b7dcd7;white-space:nowrap;">$multaHtml</td></tr>
        <tr><th scope="row" align="left" style="padding:12px;border-top:1px solid #b7dcd7;">Total pendiente antes de descuentos</th><td align="right" style="padding:12px;border-top:1px solid #b7dcd7;white-space:nowrap;font-weight:bold;">$totalHtml</td></tr>
    </table>
    <p style="margin:24px 0 12px;">La reprogramación puede <strong>reducir hasta en un 80 % los intereses penales</strong>. El porcentaje aplicable depende de las condiciones de su caso.</p>
    <p style="margin:0 0 12px;">En el Portal del Deudor podrá simular el pago inicial, las cuotas disponibles y el descuento que le corresponde.</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="#007f79" style="padding:9px 18px;">
        <a href="$urlHtml" style="color:#fff;font-weight:bold;text-decoration:underline;">Ir al Portal del Deudor</a>
    </td></tr></table>
    <p style="margin:20px 0 0;font-size:14px;">Los montos pueden variar según la fecha de consulta.</p>
</td></tr>
<tr><td align="center" style="padding:22px 24px;background:#edf1f2;border-top:1px solid #dde5e5;font-size:13px;line-height:1.65;color:#405358;">
    <strong>Fondo Solidario de Crédito Universitario · USACH</strong><br>
    Administración General del Fondo de Crédito Universitario<br>
    <a href="https://www.usach.cl/" style="color:#17615b;text-decoration:underline;">www.usach.cl</a><br>
    Este es un correo automático. Por favor, no responda a este mensaje.
</td></tr>
</table>
</td></tr></table>
$pixel
</body>
</html>
HTML;
    return $mail->Send();
}

function montosInvitacionCri($contexto)
{
    return array(
        round(array_sum(array_column($contexto['DEUDAS'], 'SALDO_CAPITAL'))*$contexto['UTM']),
        round(array_sum(array_column($contexto['DEUDAS'], 'SALDO_MULTA'))*$contexto['UTM'])
    );
}

function registrarSeguimientoCri($repo, $periodo, $deudor, $contacto = array())
{
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $repo->ejecutar("INSERT INTO CRI_INVITACION_SEGUIMIENTO
        (PERIODO,COD_DEUDOR,TOKEN_HASH,RUT_DESTINO,NOMBRE_DESTINO,CORREO_DESTINO)
        VALUES (TO_DATE(:periodo,'YYYY-MM-DD'),:d,HEXTORAW(:hash),:rut,:nombre,:email)",
        array('periodo'=>$periodo,'d'=>$deudor,'hash'=>$hash,
            'rut'=>$contacto['rut'] ?? null,'nombre'=>$contacto['nombre'] ?? null,
            'email'=>$contacto['email'] ?? null));
    $base = 'https://sishelen.usach.cl/helen_usach/trunk/appl/webpay_usach/simulacion_RCS/seguimiento_invitacion.php';
    return array('clic'=>$base.'?e=clic&t='.$token, 'pixel'=>$base.'?e=apertura&t='.$token,
        'message_id'=>'<cri-'.$hash.'@usach.cl>');
}

function importarRebotesCri($repo)
{
    $avisos = json_decode(stream_get_contents(STDIN), true);
    if (!is_array($avisos)) {
        throw new InvalidArgumentException('No se recibió una lista válida de avisos IMAP.');
    }
    $registrados = 0;
    foreach ($avisos as $aviso) {
        if (!is_array($aviso) || !isset($aviso['id'],$aviso['correo'],$aviso['codigo'],$aviso['fecha']) ||
            !preg_match('/^[a-f0-9]{64}$/D', $aviso['id']) ||
            !filter_var($aviso['correo'], FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^5\.[0-9]{1,3}\.[0-9]{1,3}$/D', $aviso['codigo']) ||
            !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9:]{8} \+00:00$/D', $aviso['fecha'])) {
            throw new InvalidArgumentException('Se recibió un aviso con formato inválido.');
        }
        $registrados += $repo->ejecutarAfectadas("UPDATE CRI_INVITACION_SEGUIMIENTO s
            SET REBOTE_EN=TO_TIMESTAMP_TZ(:fecha,'YYYY-MM-DD HH24:MI:SS TZH:TZM'),CODIGO_REBOTE=:codigo
            WHERE TOKEN_HASH=HEXTORAW(:id) AND LOWER(CORREO_DESTINO)=:correo
              AND (REBOTE_EN IS NULL OR REBOTE_EN>TO_TIMESTAMP_TZ(:fecha,'YYYY-MM-DD HH24:MI:SS TZH:TZM'))
              AND EXISTS (SELECT 1 FROM CRI_INVITACION_ENVIO e WHERE e.PERIODO=s.PERIODO
                AND e.COD_DEUDOR=s.COD_DEUDOR AND e.ESTADO='ENVIADO')", $aviso);
    }
    $repo->commit();
    printf("Avisos CRI leídos: %d | rebotes nuevos o corregidos: %d\n", count($avisos), $registrados);
}

function cerrarCampanaCri($repo, $periodo)
{
    if (!is_string($periodo) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])-01$/D', $periodo)) {
        throw new InvalidArgumentException('Indica el periodo en formato AAAA-MM-01.');
    }
    $repo->ejecutar('LOCK TABLE CRI_INVITACION_ENVIO IN SHARE ROW EXCLUSIVE MODE NOWAIT');
    $datos = $repo->consulta("SELECT COUNT(CASE WHEN ESTADO='EN_PROCESO' THEN 1 END) ABIERTOS,
        COUNT(CASE WHEN ESTADO='ENVIADO' THEN 1 END) ENVIADOS
        FROM CRI_INVITACION_ENVIO WHERE PERIODO=TO_DATE(:periodo,'YYYY-MM-DD')",
        array('periodo'=>$periodo))[0];
    if ((int)$datos['ABIERTOS'] !== 0 || (int)$datos['ENVIADOS'] === 0) {
        throw new RuntimeException('El cierre requiere al menos un correo enviado y ningun envio en proceso.');
    }
    $repo->ejecutar("INSERT INTO CRI_INVITACION_INFORME
        (PERIODO,ULTIMO_ENVIO,CERRADO_EN,INFORMAR_DESDE)
        SELECT PERIODO,MAX(FECHA),SYSTIMESTAMP,MAX(FECHA)+INTERVAL '15' DAY
        FROM CRI_INVITACION_ENVIO
        WHERE PERIODO=TO_DATE(:periodo,'YYYY-MM-DD') AND ESTADO='ENVIADO'
        GROUP BY PERIODO", array('periodo'=>$periodo));
    $repo->commit();
    echo "Campaña cerrada. El informe se habilita a los 15 días del último envío aceptado.\n";
}

function enviarInformesCri($repo, $clave, $idPrueba = null)
{
    if ($idPrueba !== null) {
        if (!is_string($idPrueba) || !preg_match('/^-[1-9][0-9]{0,9}$/D', $idPrueba)) {
            throw new InvalidArgumentException('Indica el identificador negativo de la prueba de seguimiento.');
        }
        $pendientes = $repo->consulta("SELECT '1900-01-01' PERIODO,
            TO_CHAR(FECHA AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') ULTIMO,
            TO_CHAR(SYSTIMESTAMP AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') CORTE
            FROM CRI_INVITACION_ENVIO WHERE PERIODO=DATE '1900-01-01' AND COD_DEUDOR=:d
              AND ESTADO='ENVIADO'", array('d'=>$idPrueba));
        if (!$pendientes) {
            throw new InvalidArgumentException('No se encontró un correo aceptado para ese identificador de prueba.');
        }
    } else {
        $pendientes = $repo->consulta("SELECT TO_CHAR(PERIODO,'YYYY-MM-DD') PERIODO,
        TO_CHAR(ULTIMO_ENVIO AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') ULTIMO,
        TO_CHAR(INFORMAR_DESDE AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') CORTE
        FROM CRI_INV_INFORME_PENDIENTE ORDER BY PERIODO");
    }
    foreach ($pendientes as $pendiente) {
        $param = array('periodo'=>$pendiente['PERIODO']);
        if ($idPrueba !== null) {
            $filas = $repo->consulta("SELECT '00.000.001-0' RUT,'Persona de prueba' NOMBRE,
                'bastian.lobos.a@usach.cl' CORREO,e.ESTADO,
                TO_CHAR(s.PRIMERA_APERTURA AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') APERTURA,
                TO_CHAR(s.PRIMER_CLIC AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') CLIC,
                CASE WHEN s.REBOTE_EN IS NOT NULL THEN NVL(s.CODIGO_REBOTE,'SIN CODIGO') END REBOTE
                FROM CRI_INVITACION_ENVIO e
                JOIN CRI_INVITACION_SEGUIMIENTO s ON s.PERIODO=e.PERIODO AND s.COD_DEUDOR=e.COD_DEUDOR
                WHERE e.PERIODO=DATE '1900-01-01' AND e.COD_DEUDOR=:d", array('d'=>$idPrueba));
        } else {
            $filas = $repo->consulta("SELECT s.RUT_DESTINO RUT,s.NOMBRE_DESTINO NOMBRE,s.CORREO_DESTINO CORREO,
            e.ESTADO,
            CASE WHEN s.PRIMERA_APERTURA<=i.INFORMAR_DESDE THEN TO_CHAR(s.PRIMERA_APERTURA AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') END APERTURA,
            CASE WHEN s.PRIMER_CLIC<=i.INFORMAR_DESDE THEN TO_CHAR(s.PRIMER_CLIC AT TIME ZONE 'America/Santiago','DD/MM/YYYY HH24:MI') END CLIC,
            CASE WHEN s.REBOTE_EN<=i.INFORMAR_DESDE THEN NVL(s.CODIGO_REBOTE,'SIN CODIGO') END REBOTE
            FROM CRI_INVITACION_INFORME i
            JOIN CRI_INVITACION_ENVIO e ON e.PERIODO=i.PERIODO
            LEFT JOIN CRI_INVITACION_SEGUIMIENTO s ON s.PERIODO=e.PERIODO AND s.COD_DEUDOR=e.COD_DEUDOR
            WHERE i.PERIODO=TO_DATE(:periodo,'YYYY-MM-DD')
            ORDER BY e.COD_DEUDOR", $param);
        }
        $csv = fopen('php://temp', 'w+');
        fputs($csv, "\xEF\xBB\xBF");
        fputcsv($csv, array('RUT','Nombre','Correo','Estado SMTP','Apertura','Clic','Rebote'), ';');
        $aceptados = $aperturas = $clics = $rebotes = 0;
        foreach ($filas as $fila) {
            $aceptados += (int)($fila['ESTADO'] === 'ENVIADO');
            $aperturas += (int)($fila['APERTURA'] !== null);
            $clics += (int)($fila['CLIC'] !== null);
            $rebotes += (int)($fila['REBOTE'] !== null);
            $celdas = array_map(function ($valor) {
                $texto = (string)$valor;
                return preg_match('/^[\s]*[=+@-]/u', $texto) ? "'".$texto : $texto;
            }, array_values($fila));
            fputcsv($csv, $celdas, ';');
        }
        rewind($csv);
        $contenido = stream_get_contents($csv);
        fclose($csv);
        $mail = correoSmtpCri($clave);
        $mail->AddAddress('bastian.lobos.a@usach.cl');
        if ($idPrueba === null) {
            $mail->AddAddress('mariana.castillo@usach.cl');
        }
        $mail->Subject = 'Informe de seguimiento de invitaciones CRI · '.$pendiente['PERIODO'];
        $mail->Body = "Último envío aceptado: ".$pendiente['ULTIMO']."\nCorte: ".$pendiente['CORTE']
            ."\n\nAceptados por SMTP: $aceptados\nAperturas detectadas: $aperturas\nClics detectados: $clics"
            ."\nRebotes registrados: $rebotes\n\nEl CSV adjunto contiene el detalle por destinatario. "
            ."La carga automática de imágenes o enlaces puede generar eventos. Los rebotes reflejan los avisos incorporados al registro.";
        if (!$mail->AddStringAttachment($contenido, 'informe-cri-'.$pendiente['PERIODO'].'.csv',
            'base64', 'text/csv')) {
            throw new RuntimeException('No se pudo adjuntar el informe.');
        }
        if ($idPrueba !== null) {
            $mail->Subject = '[PRUEBA FINAL] '.$mail->Subject;
            $mail->Body = "Prueba con un registro reservado. El corte se adelanta solo para esta verificación.\n\n".$mail->Body;
            if (!$mail->Send()) {
                throw new RuntimeException('SMTP no aceptó el informe de prueba.');
            }
            echo "SMTP acepto el informe de prueba final para bastian.lobos.a@usach.cl.\n";
            return;
        }
        $tomado = $repo->ejecutarAfectadas("UPDATE CRI_INVITACION_INFORME SET ESTADO='EN_PROCESO'
            WHERE PERIODO=TO_DATE(:periodo,'YYYY-MM-DD') AND ESTADO='PENDIENTE'", $param);
        $repo->commit();
        if ($tomado !== 1) {
            continue;
        }
        $ok = $mail->Send();
        $param['estado'] = $ok ? 'ENVIADO' : 'REVISAR';
        $repo->ejecutar("UPDATE CRI_INVITACION_INFORME SET ESTADO=:estado,
            ENVIADO_EN=CASE WHEN :estado='ENVIADO' THEN SYSTIMESTAMP END
            WHERE PERIODO=TO_DATE(:periodo,'YYYY-MM-DD') AND ESTADO='EN_PROCESO'", $param);
        $repo->commit();
        if (!$ok) {
            throw new RuntimeException('SMTP no aceptó el informe. Revisar su registro antes de reintentar.');
        }
        echo "Informe enviado para ".$pendiente['PERIODO'].".\n";
    }
}

if ($interna) {
    $rut = $opciones['prueba-interna'];
    $destino = $opciones['destino'] ?? '';
    $destinosInternos = array('bastian.lobos.a@usach.cl', 'mariana.castillo@usach.cl',
        'patricia.palma.g@usach.cl');
    if (!is_string($rut) || !preg_match('/^[0-9]{7,8}$/D', $rut) ||
        !in_array($destino, $destinosInternos, true)) {
        fwrite(STDERR, "Indica el RUT sin digito verificador y una casilla interna autorizada.\n");
        exit(1);
    }
}

$url = 'https://fondocredito.usach.cl/helen_usach/trunk/appl/webpay_usach/inicio_sesion.php';
$requiereSmtp = $enviar || $prueba || $pruebaInforme || $pruebaInformeFinal || $interna || $seguimiento || $informe;
$clave = $requiereSmtp ? getenv('USACH_REPRO_SMTP_PASSWORD') : '';
if ($requiereSmtp) {
    if (isset($opciones['url']) && $opciones['url'] !== $url) {
        fwrite(STDERR, "Actualiza --url al enlace oficial del Fondo de Credito u omite esa opcion.\n");
        exit(1);
    }
    if (!$clave) {
        fwrite(STDERR, "Configura la clave SMTP institucional.\n");
        exit(1);
    }
    require_once dirname(__DIR__).'/w_mail_class/class_PHPMailer.php';
}

try {
    if ($pruebaInforme) {
        $ok = enviarPruebaInformeCri($clave);
        echo $ok ? "SMTP acepto el informe de prueba para bastian.lobos.a@usach.cl.\n"
            : "SMTP rechazo el informe de prueba.\n";
        exit($ok ? 0 : 1);
    }
    if ($prueba) {
        $fechaPrueba = new DateTimeImmutable('now', new DateTimeZone('America/Santiago'));
        $ok = enviarInvitacionCri('bastian.lobos.a@usach.cl', 'Bastián Lobos', $url, $clave,
            $fechaPrueba->format('Y-m-d'), 350000, 85000, 'ficticia');
        if (!$ok) {
            fwrite(STDERR, "SMTP no acepto el correo de prueba.\n");
            exit(1);
        }
        echo "SMTP acepto el correo de prueba para bastian.lobos.a@usach.cl.\n";
        exit;
    }
    // La configuracion compartida construye K_ROOT_URL a partir del host web.
    $_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'sishelen.usach.cl';
    require_once dirname(__DIR__, 5).'/commonlib_seven/trunk/php/auto_load.php';
    require_once dirname(__DIR__, 3).'/appl.ini';
    require_once dirname(__DIR__, 2).'/repro_rcs/local_dev/RepoCriOracle.php';
    $repo = new RepoCriOracle();
    if ($seguimiento) {
        $identidad = $repo->identidad();
        if (strtolower($identidad['HOST_BD']) !== 'legacyprd' ||
            strtoupper($identidad['NOMBRE_BD']) !== 'HELEN' ||
            strtoupper($identidad['ESQUEMA']) !== 'HELEN') {
            fwrite(STDERR, "La prueba de seguimiento requiere HELEN de produccion.\n");
            exit(1);
        }
        $deudorPrueba = -random_int(1, 2147483647);
        $repo->ejecutar("INSERT INTO CRI_INVITACION_ENVIO (PERIODO,COD_DEUDOR,ESTADO,FECHA)
            VALUES (DATE '1900-01-01',:d,'EN_PROCESO',SYSTIMESTAMP)", array('d'=>$deudorPrueba));
        $enlaces = registrarSeguimientoCri($repo, '1900-01-01', $deudorPrueba);
        $repo->commit();
        $fechaPrueba = new DateTimeImmutable('now', new DateTimeZone('America/Santiago'));
        $ok = enviarInvitacionCri('bastian.lobos.a@usach.cl', 'Bastián Lobos',
            $enlaces['clic'], $clave, $fechaPrueba->format('Y-m-d'),
            350000, 85000, 'ficticia', $enlaces['pixel']);
        $repo->ejecutar("UPDATE CRI_INVITACION_ENVIO SET ESTADO=:estado, FECHA=SYSTIMESTAMP
            WHERE PERIODO=DATE '1900-01-01' AND COD_DEUDOR=:d",
            array('estado'=>$ok ? 'ENVIADO' : 'REVISAR','d'=>$deudorPrueba));
        $repo->commit();
        printf("Prueba de seguimiento %d | SMTP %s\n", $deudorPrueba, $ok ? 'aceptado' : 'rechazado');
        exit($ok ? 0 : 1);
    }
    if ($enviar || $interna || $informe || $pruebaInformeFinal || $importarRebotes || $cerrar) {
        $identidad = $repo->identidad();
        if (strtolower($identidad['HOST_BD']) !== 'legacyprd' ||
            strtoupper($identidad['NOMBRE_BD']) !== 'HELEN' ||
            strtoupper($identidad['ESQUEMA']) !== 'HELEN') {
            fwrite(STDERR, "Este modo requiere HELEN de produccion.\n");
            exit(1);
        }
    }
    if ($importarRebotes) {
        importarRebotesCri($repo);
        exit;
    }
    if ($cerrar || $informe || $pruebaInformeFinal) {
        if ($cerrar) {
            cerrarCampanaCri($repo, $opciones['cerrar-periodo']);
        } else {
            enviarInformesCri($repo, $clave, $opciones['prueba-informe-final'] ?? null);
        }
        exit;
    }
    $fecha = $repo->consulta("SELECT TO_CHAR(SYSDATE,'YYYY-MM-DD') HOY,
        TO_CHAR(SYSTIMESTAMP AT TIME ZONE 'America/Santiago','YYYY-MM')||'-01' PERIODO FROM DUAL")[0];
    if ($interna) {
        $filas = $repo->consulta("SELECT COD_DEUDOR,
            TRIM(NOMBRE||' '||APELLIDO_PATERNO||' '||APELLIDO_MATERNO) NOMBRE
            FROM DEUDOR WHERE RUT=:rut", array('rut'=>$rut));
        if (count($filas) !== 1) {
            fwrite(STDERR, "El RUT no identifica un deudor unico.\n");
            exit(1);
        }
        try {
            $contexto = $repo->contexto($filas[0]['COD_DEUDOR']);
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'El deudor no es candidato disponible para una nueva reprogramacion.') {
                throw $e;
            }
            fwrite(STDERR, "El deudor no es elegible o ya tiene una reprogramacion sin anular.\n");
            exit(1);
        }
        if (!$contexto['DEUDAS']) {
            fwrite(STDERR, "El deudor no tiene deudas elegibles para la simulacion.\n");
            exit(1);
        }
        list($saldo, $multa) = montosInvitacionCri($contexto);
        $ok = enviarInvitacionCri($destino, (string)$filas[0]['NOMBRE'], $url, $clave,
            $fecha['HOY'], $saldo, $multa, 'interna');
        echo $ok ? "SMTP acepto el correo de prueba interna.\n" : "SMTP rechazo el correo de prueba interna.\n";
        exit($ok ? 0 : 1);
    }
    $periodo = $fecha['PERIODO'];
    if ($enviar) {
        $corrida = $repo->consulta("SELECT COUNT(*) N
            FROM USER_SCHEDULER_JOB_RUN_DETAILS
            WHERE JOB_NAME='CRI_CANDIDATOS_MENSUAL' AND STATUS='SUCCEEDED'
              AND TO_CHAR(ACTUAL_START_DATE AT TIME ZONE 'America/Santiago',
                          'YYYY-MM')||'-01'=:periodo", array('periodo'=>$periodo));
        if ((int)$corrida[0]['N'] === 0) {
            echo "En espera de la evaluacion mensual de candidatos.\n";
            exit;
        }
    }
    $candidatos = $repo->consulta("SELECT m.COD_DEUDOR FROM CRI_CANDIDATO_MENSUAL m
        JOIN DEUDOR d ON d.COD_DEUDOR=m.COD_DEUDOR
        WHERE m.PERIODO=TO_DATE(:periodo,'YYYY-MM-DD') AND d.CANDIDATO_17_BIS='S'
          AND NOT EXISTS (SELECT 1 FROM CRI_INVITACION_ENVIO e
              WHERE e.PERIODO=m.PERIODO AND e.COD_DEUDOR=m.COD_DEUDOR)
        ORDER BY m.COD_DEUDOR", array('periodo'=>$periodo));
    $procesados = 0;
    $enviados = 0;
    $revisar = 0;
    foreach ($candidatos as $fila) {
        if ($procesados >= $limite) {
            break;
        }
        $deudor = $fila['COD_DEUDOR'];
        $contacto = candidatoInvitacion($repo, $periodo, $deudor);
        if ($contacto === null) {
            continue;
        }
        try {
            $contexto = $repo->contexto($deudor);
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Operacion Oracle no completada') === 0) {
                throw $e;
            }
            continue;
        }
        if (!$contexto['DEUDAS']) {
            continue;
        }
        list($saldo, $multa) = montosInvitacionCri($contexto);
        $procesados++;
        if (!$enviar) {
            continue;
        }
        $params = array('periodo'=>$periodo,'d'=>$deudor);
        try {
            $repo->ejecutar('LOCK TABLE CRI_INVITACION_ENVIO IN SHARE ROW EXCLUSIVE MODE NOWAIT');
            $cerrada = $repo->consulta("SELECT PERIODO FROM CRI_INVITACION_INFORME
                WHERE PERIODO=TO_DATE(:periodo,'YYYY-MM-DD')", array('periodo'=>$periodo));
            if ($cerrada) {
                $repo->rollback();
                echo "La campaña del periodo ya está cerrada.\n";
                break;
            }
            $repo->ejecutar("INSERT INTO CRI_INVITACION_ENVIO
                (PERIODO,COD_DEUDOR,ESTADO,FECHA)
                VALUES (TO_DATE(:periodo,'YYYY-MM-DD'),:d,'EN_PROCESO',SYSTIMESTAMP)", $params);
            $enlaces = registrarSeguimientoCri($repo, $periodo, $deudor, $contacto);
            $repo->commit();
        } catch (RuntimeException $e) {
            $repo->rollback();
            if (strpos($e->getMessage(), 'ORA-00001') !== false) {
                continue;
            }
            throw $e;
        }
        $ok = enviarInvitacionCri($contacto['email'], $contacto['nombre'], $enlaces['clic'], $clave,
            $fecha['HOY'], $saldo, $multa, '', $enlaces['pixel'], $enlaces['message_id']);
        $params['estado'] = $ok ? 'ENVIADO' : 'REVISAR';
        $repo->ejecutar("UPDATE CRI_INVITACION_ENVIO SET ESTADO=:estado, FECHA=SYSTIMESTAMP
            WHERE PERIODO=TO_DATE(:periodo,'YYYY-MM-DD') AND COD_DEUDOR=:d", $params);
        $repo->commit();
        $enviados += (int)$ok;
        $revisar += (int)!$ok;
        if (!$ok) {
            // Una cuota agotada o una caida SMTP no debe consumir el resto del lote.
            break;
        }
    }
    printf("Periodo %s | seleccionados %d | enviados %d | revisar %d\n",
        $periodo, $procesados, $enviados, $revisar);
    if ($revisar > 0) {
        exit(1);
    }
} catch (Throwable $e) {
    if (isset($repo)) {
        $repo->rollback();
    }
    if ($pruebaInformeFinal && $e instanceof InvalidArgumentException) {
        fwrite(STDERR, $e->getMessage()."\n");
        exit(1);
    }
    if ($cerrar && ($e instanceof InvalidArgumentException ||
        $e->getMessage() === 'El cierre requiere al menos un correo enviado y ningun envio en proceso.')) {
        fwrite(STDERR, $e->getMessage()."\n");
        exit(1);
    }
    fwrite(STDERR, "La campaña se interrumpió. Revisa el log del servidor y el registro de envíos.\n");
    exit(1);
}
