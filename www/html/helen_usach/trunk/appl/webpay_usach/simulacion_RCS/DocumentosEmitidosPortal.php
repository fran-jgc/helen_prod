<?php
require_once dirname(__FILE__).'/../../repro_rcs/local_dev/MaquetadorCri.php';
require_once dirname(__FILE__).'/../../repro_rcs/local_dev/PagaresCri.php';
/** Construye adjuntos desde la copia Oracle emitida, no desde campos del navegador. */
class DocumentosEmitidosPortal
{
    public static function generar($id,$nro,$copia)
    {
        if(!isset($copia['plan'],$copia['persona'],$copia['pagares'],$copia['cruzados'])) throw new RuntimeException('Auditoría incompleta para generar documentos.');
        $p=$copia['plan'];
        $r=array_merge($copia['persona'],array('COD_REPRO_RCS'=>$id,'NRO_REPRO_RCS'=>$nro,
            'FECHA'=>(new DateTime($p['fecha']))->format('d/m/Y'),'COD_ESTADO_REPRO_RCS'=>1,'CANT_CUOTA'=>$p['cuotas'],
            'CAPITAL'=>$p['capital'],'MULTA'=>$p['multa'],'MONTO_PAGO_INICIAL'=>$p['pie'],'PORC_PAGO_INICIAL'=>$p['porc_pie'],
            'MONTO_DSCTO_MULTA'=>$p['descuento'],'PORC_DSCTO_MULTA'=>$p['porc_descuento'],'MONTO_CUOTA'=>$p['cuota'],'UTM'=>$p['utm']));
        $pagares=PagaresCri::preparar($r,$p['plan'],$copia['pagares'],$copia['cruzados'],$p['universidades']);
        // Validar ambos documentos antes de crear cualquier adjunto.
        DocumentosCri::validar($r,$p['plan'],'SOLICITUD');
        require_once dirname(__FILE__).'/../TCPDF-master/tcpdf.php';
        $archivos=array();
        foreach(array('SOLICITUD'=>array(array('registro'=>$r,'cuotas'=>$p['plan'])),'PAGARE'=>$pagares) as $tipo=>$documentos) {
            $pdf=new TCPDF('P','mm','A4',true,'UTF-8',false);
            $pdf->SetCreator('HELEN USACH');$pdf->SetTitle($tipo.' - Reprogramación '.$nro);
            $pdf->setPrintHeader(false);$pdf->setPrintFooter(false);
            foreach($documentos as $doc) MaquetadorCri::dibujar($pdf,$tipo,$doc['registro'],$doc['cuotas']);
            $contenido=$pdf->Output($tipo.'_reprogramacion_'.$nro.'.pdf','S');
            if(!is_string($contenido)||substr($contenido,0,5)!=='%PDF-') throw new RuntimeException('No se pudo generar el PDF completo.');
            $archivos[]=array('nombre'=>$tipo.'_reprogramacion_'.$nro.'.pdf','contenido'=>$contenido);
            unset($pdf);
        }
        return $archivos;
    }
}
