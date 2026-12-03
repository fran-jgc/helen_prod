<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['SERVER_NAME'] = 'sishelen.usach.cl';
try {
    $base = dirname(__DIR__, 3);
    require_once dirname(__DIR__, 5).'/commonlib_seven/trunk/php/auto_load.php';
    require_once $base.'/appl.ini';
    require_once $base.'/appl/repro_rcs/local_dev/ColaGuardadoCri.php';
    $cola = new ColaGuardadoCri();
    $procesadas = 0;
    while ($procesadas < 10 && $cola->procesarUna()) $procesadas++;
    echo "Solicitudes HELEN revisadas: $procesadas\n";
    $avisos = 0;
    while ($avisos < 10 && $cola->notificarUna()) $avisos++;
    if ($avisos) echo "Avisos HELEN revisados: $avisos\n";
} catch (Throwable $e) {
    error_log('CRI_COLA_HELEN trabajador '.get_class($e).' codigo='.(int)$e->getCode());
    exit(1);
}
