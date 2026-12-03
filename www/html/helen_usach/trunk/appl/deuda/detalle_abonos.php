<?php
require_once dirname(__FILE__).'/../../../../../commonlib_seven/trunk/php/auto_load.php';
require_once dirname(__FILE__).'/../../../appl.ini';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
ini_set('memory_limit','256M');
$conn=null;$stmt=null;
function error_detalle_abonos($conn,$stmt=null)
{
    $e=oci_error($stmt?:$conn);
    error_log('DETALLE_ABONOS: ORA-'.(isset($e['code'])?$e['code']:0));
    throw new RuntimeException('No se pudo consultar el detalle de abonos.');
}
try {
    if(K_CLIENTE!=='USACH'||K_TIPO_BD!=='oci'||!session::is_set('COD_USUARIO'))throw new RuntimeException('Inicie sesión en HELEN.');
    $permiso=session::is_set('DEUDA_DETALLE_ABONOS')?session::get('DEUDA_DETALLE_ABONOS'):null;
    $token=isset($_GET['token'])&&is_string($_GET['token'])?$_GET['token']:'';
    if(!is_array($permiso)||!isset($permiso['token'],$permiso['deuda'],$permiso['usuario'],$permiso['vence'])||
        !hash_equals($permiso['token'],$token)||(string)$permiso['usuario']!==(string)session::get('COD_USUARIO')||time()>=$permiso['vence']||
        !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$permiso['deuda']))throw new RuntimeException('Abra la deuda y seleccione Imprimir → Detalle Abonos.');
    $id=$permiso['deuda'];
    $conn=@oci_new_connect(K_USER,K_PASS,K_SERVER,'AL32UTF8');
    if(!$conn)throw new RuntimeException('No se pudo conectar para generar el informe.');
    $sql="SELECT D.COD_DEUDA,DE.RUT,DE.DIG_VERIF,
        TRIM(DE.NOMBRE||' '||DE.APELLIDO_PATERNO||' '||DE.APELLIDO_MATERNO) NOMBRE,
        TO_CHAR(D.FECHA_INICIO_COBRO,'DD/MM/YYYY') INICIO_COBRO,TD.COD_MONEDA,
        TD.NOM_TIPO_DEUDA,ED.NOM_ESTADO_DEUDA
        FROM DEUDA D JOIN DEUDOR DE ON DE.COD_DEUDOR=D.COD_DEUDOR
        JOIN TIPO_DEUDA TD ON TD.COD_TIPO_DEUDA=D.COD_TIPO_DEUDA
        LEFT JOIN ESTADO_DEUDA ED ON ED.COD_ESTADO_DEUDA=D.COD_ESTADO_DEUDA WHERE D.COD_DEUDA=:id";
    $stmt=@oci_parse($conn,$sql);if(!$stmt)error_detalle_abonos($conn);
    oci_bind_by_name($stmt,':id',$id);
    if(!@oci_execute($stmt,OCI_NO_AUTO_COMMIT))error_detalle_abonos($conn,$stmt);
    $datos=oci_fetch_array($stmt,OCI_ASSOC|OCI_RETURN_NULLS);oci_free_statement($stmt);$stmt=null;
    if(!$datos)throw new RuntimeException('No se encontró la deuda.');
    require_once dirname(__FILE__).'/PdfDetalleAbonos.php';
    $pdf=new PdfDetalleAbonos('P','mm','A4',true,'UTF-8',false);
    $pdf->datosDeuda=$datos;$pdf->SetCreator('HELEN USACH');$pdf->SetTitle('Detalle Abonos - Deuda '.$id);
    $pdf->SetMargins(15,65,15);$pdf->SetAutoPageBreak(false,18);$pdf->AddPage();
    // Un registro por ABONO; LEFT JOIN conserva pagos sin plan o sin origen catalogado.
    $sql="SELECT A.COD_ABONO,PP.ANO_COBRO ANO_CUOTA,TO_CHAR(A.FECHA_ABONO,'DD/MM/YYYY') FECHA_ABONO,
        CASE WHEN TD.COD_MONEDA=3 THEN A.MONTO_MONEDA
             ELSE A.MONTO_PESOS/NULLIF(f_mon_get_valor_moneda(3,A.FECHA_ABONO),0) END MONTO_UTM,
        A.MONTO_PESOS,
        OP.NOM_ORIGEN_PAGO ORIGEN
        FROM ABONO A JOIN DEUDA D ON D.COD_DEUDA=A.COD_DEUDA
        JOIN TIPO_DEUDA TD ON TD.COD_TIPO_DEUDA=D.COD_TIPO_DEUDA
        LEFT JOIN PLAN_PAGO PP ON PP.COD_PLAN_PAGO=A.COD_PLAN_PAGO
        LEFT JOIN ORIGEN_PAGO OP ON OP.COD_ORIGEN_PAGO=A.COD_ORIGEN_PAGO
        WHERE A.COD_DEUDA=:id AND A.COD_ESTADO_PAGO=1 ORDER BY A.FECHA_ABONO,A.COD_ABONO";
    $stmt=@oci_parse($conn,$sql);if(!$stmt)error_detalle_abonos($conn);
    oci_bind_by_name($stmt,':id',$id);oci_set_prefetch($stmt,100);
    if(!@oci_execute($stmt,OCI_NO_AUTO_COMMIT))error_detalle_abonos($conn,$stmt);
    $cantidad=0;
    while(($fila=oci_fetch_array($stmt,OCI_ASSOC|OCI_RETURN_NULLS))!==false){
        // Detener antes de construir un informe excepcionalmente masivo en memoria TCPDF.
        if(++$cantidad>10000)throw new RuntimeException('La deuda supera 10.000 abonos. Solicite un informe por períodos al administrador.');
        $pdf->filaAbono($fila);
    }
    if(oci_error($stmt))error_detalle_abonos($conn,$stmt);
    oci_free_statement($stmt);$stmt=null;oci_close($conn);$conn=null;
    if($cantidad===0){$pdf->SetX(15);$pdf->MultiCell(180,12,'Esta deuda no registra abonos vigentes.',1,'L');}
    $pdf->Output('Detalle_Abonos_Deuda_'.$id.'.pdf','D');
}catch(Throwable $e){
    if($stmt)@oci_free_statement($stmt);if($conn)@oci_close($conn);
    error_log('DETALLE_ABONOS: fallo '.get_class($e));
    http_response_code(403);header('Content-Type: text/plain; charset=UTF-8');
    echo $e instanceof RuntimeException?$e->getMessage():'No se pudo generar el PDF. Revise el registro del servidor.';
}
