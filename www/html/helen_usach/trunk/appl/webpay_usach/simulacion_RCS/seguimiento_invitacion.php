<?php
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$evento = $_GET['e'] ?? '';
$token = $_GET['t'] ?? '';
if (!in_array($evento, array('apertura', 'clic'), true)) {
    http_response_code(404);
    exit;
}

if (is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)) {
    try {
        require_once dirname(__DIR__, 5).'/commonlib_seven/trunk/php/auto_load.php';
        require_once dirname(__DIR__, 3).'/appl.ini';
        require_once dirname(__DIR__, 2).'/repro_rcs/local_dev/RepoCriOracle.php';

        $repo = new RepoCriOracle();
        $columna = $evento === 'clic' ? 'PRIMER_CLIC' : 'PRIMERA_APERTURA';
        $repo->ejecutar("UPDATE CRI_INVITACION_SEGUIMIENTO
            SET $columna=SYSTIMESTAMP
            WHERE TOKEN_HASH=HEXTORAW(:hash) AND $columna IS NULL",
            array('hash'=>hash('sha256', $token)));
        $repo->commit();
    } catch (Throwable $e) {
        if (isset($repo)) {
            $repo->rollback();
        }
        error_log('CRI_INVITACION: no se pudo registrar un evento de seguimiento.');
    }
}

if ($evento === 'clic') {
    header('Location: https://fondocredito.usach.cl/helen_usach/trunk/appl/webpay_usach/inicio_sesion.php', true, 302);
    exit;
}

header('Content-Type: image/gif');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
