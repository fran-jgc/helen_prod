<?php
require_once(dirname(__FILE__).'/../../../../../commonlib_seven/trunk/php/auto_load.php');
require_once(dirname(__FILE__).'/../../../appl.ini');
require_once(dirname(__FILE__).'/DocumentosCri.php');
require_once(dirname(__FILE__).'/MaquetadorCri.php');
require_once(dirname(__FILE__).'/PagaresCri.php');
header('Cache-Control: no-store');
try {
    if (!defined('K_CRI_DOCUMENTOS_LOCALES_DEV') || K_CRI_DOCUMENTOS_LOCALES_DEV !== true ||
        rtrim(str_replace('\\', '/', K_ROOT_DIR), '/') !== '/var/www/html/helen_usach/trunk' ||
        K_CLIENTE !== 'USACH' || K_TIPO_BD !== 'oci') {
        throw new RuntimeException('Impresion local no habilitada en este entorno.');
    }
    if (!session::is_set('COD_USUARIO') || !session::get('COD_USUARIO')) {
        throw new RuntimeException('Inicie sesion en Helen de desarrollo.');
    }
    $id = isset($_GET['cod_repro']) && is_string($_GET['cod_repro']) ? $_GET['cod_repro'] : '';
    $tipo = isset($_GET['tipo']) && is_string($_GET['tipo']) ? $_GET['tipo'] : '';
    if (!preg_match('/^[1-9][0-9]{0,9}$/D', $id) || !in_array($tipo, array('SOLICITUD', 'PAGARE'), true)) {
        throw new RuntimeException('Parametros invalidos.');
    }
    // El permiso se emite desde el boton del registro abierto, no desde un ID libre.
    $permiso = session::is_set('CRI_LOCAL_IMPRESION') ? session::get('CRI_LOCAL_IMPRESION') : null;
    if (!is_array($permiso) || !isset($permiso['id'], $permiso['usuario'], $permiso['tipo'], $permiso['vence']) ||
        (string)$permiso['id'] !== $id || $permiso['tipo'] !== $tipo ||
        (string)$permiso['usuario'] !== (string)session::get('COD_USUARIO') ||
        $permiso['vence'] < time()) {
        throw new RuntimeException('Abra el registro y solicite el documento desde Imprimir.');
    }
    $db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
    $identidad = $db->build_results("SELECT SYS_CONTEXT('USERENV','SERVER_HOST') HOST_BD, SYS_CONTEXT('USERENV','DB_NAME') NOMBRE_BD, USER ESQUEMA FROM DUAL");
    if (!is_array($identidad) || !isset($identidad[0]['HOST_BD']) ||
        strtolower($identidad[0]['HOST_BD']) !== 'legacyprd' ||
        strtoupper($identidad[0]['NOMBRE_BD']) !== 'HELEN' || strtoupper($identidad[0]['ESQUEMA']) !== 'HELEN') {
        throw new RuntimeException('La conexion no corresponde a legacyprd / HELEN / HELEN.');
    }
    require_once __DIR__.'/RepoCriOracle.php';
    require_once __DIR__.'/LecturaDocumentosCri.php';
    $repo=new RepoCriOracle();
    try {
        // Una sola foto consistente para plan, saldos y pagares. No bloquea tablas.
        $repo->ejecutar('SET TRANSACTION READ ONLY');
        $lectura=LecturaDocumentosCri::leer($repo,$id,$tipo);
        $documentos=$lectura['documentos'];
    } finally { $repo->rollback(); }
    $tcpdf = dirname(__FILE__).'/../../webpay_usach/TCPDF-master/tcpdf.php';
    if (!is_file($tcpdf)) throw new RuntimeException('No se encontro TCPDF local.');
    require_once($tcpdf);
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('HELEN USACH');
    $pdf->SetTitle($tipo.' CRI');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    foreach($documentos as $documento) {
        MaquetadorCri::dibujar($pdf,$tipo,$documento['registro'],$documento['cuotas']);
    }
    $pdf->Output($tipo.'_CRI_'.$id.'.pdf', 'I');
} catch (Exception $e) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'No se genero el documento: '.strip_tags($e->getMessage());
}
