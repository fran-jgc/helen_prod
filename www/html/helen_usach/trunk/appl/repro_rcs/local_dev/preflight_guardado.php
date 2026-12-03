<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(!isset($_SERVER['SERVER_NAME']))$_SERVER['SERVER_NAME']='sishelen.usach.cl';
require_once(dirname(__FILE__).'/../../../appl.ini');
require_once(dirname(__FILE__).'/RepoCriOracle.php');
try{
    if(rtrim(str_replace('\\','/',K_ROOT_DIR),'/')!=='/var/www/html/helen_usach/trunk')throw new RuntimeException('Ruta distinta de produccion.');
    $repo=new RepoCriOracle();$i=$repo->identidad();
    if(strtolower($i['HOST_BD'])!=='legacyprd'||strtoupper($i['NOMBRE_BD'])!=='HELEN'||strtoupper($i['ESQUEMA'])!=='HELEN')throw new RuntimeException('Base distinta de produccion.');
    $repo->preflight();echo 'OK: '.$i['HOST_BD'].' / '.$i['NOMBRE_BD'].' / '.$i['ESQUEMA']."; objetos disponibles y triggers compatibles con la version revisada.\n";
    echo "Solo comprobacion. No activa el guardado ni inserta reprogramaciones.\n";
}catch(Throwable $e){fwrite(STDERR,'NO ACTIVAR: '.$e->getMessage()."\n");exit(1);}
