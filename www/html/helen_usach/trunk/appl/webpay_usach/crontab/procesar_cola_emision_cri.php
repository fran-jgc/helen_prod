<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['SERVER_NAME'] = 'sishelen.usach.cl';
$base=dirname(__DIR__,3);
try {
    require_once dirname(__DIR__,5).'/commonlib_seven/trunk/php/auto_load.php';
    require_once $base.'/appl.ini';
    require_once dirname(__DIR__).'/simulacion_RCS/ColaEmisionCri.php';
    // Validar la configuración antes de tomar solicitudes.
    CreacionDeudorLocal::entorno();
    $cola=new ColaEmisionCri();
    $procesadas=0;
    while ($procesadas<10 && $cola->procesarUna()) $procesadas++;
    echo "Solicitudes revisadas: $procesadas\n";
} catch (Throwable $e) {
    fwrite(STDERR,"No se pudo ejecutar la cola de emisión CRI.\n");
    error_log('CRI_COLA_EMISION trabajador '.get_class($e).' codigo='.(int)$e->getCode());
    exit(1);
}
