<?php
/** Maquetacion A4 basada en los PDF originales aportados por USACH. */
require_once(dirname(__FILE__).'/DocumentosCri.php');
class MaquetadorCri
{
    private static function texto($pdf, $x, $y, $w, $h, $html, $size=10, $bold=false, $align='L')
    {
        $pdf->SetFont('helvetica', $bold ? 'B' : '', $size);
        $pdf->writeHTMLCell($w, $h, $x, $y, $html, 0, 0, false, true, $align, true);
        if ($pdf->GetY() + $pdf->getLastH() > $y + $h + 0.8) {
            throw new RuntimeException('El contenido excede el espacio de la plantilla. Revisar longitud de datos.');
        }
    }
    private static function campo($p,$x,$y,$w,$label,$value)
    {
        self::texto($p,$x,$y,$w,6,$label,12);
        self::texto($p,$x,$y+6,$w,6,DocumentosCri::h($value));
        $p->Line($x,$y+12,$x+$w,$y+12);
    }
    private static function pagina($p,$n,$solicitud,$logoUsach=true)
    {
        $p->AddPage();
        $p->SetAutoPageBreak(false,0);
        $p->SetLineWidth(0.15);
        if ($solicitud) {
            // Mismas dimensiones de la imagen de fondo del PDF original.
            $p->Image(dirname(__FILE__).'/assets/membrete_usach.jpg',0,0,194,298,'JPG');
        } elseif ($logoUsach) {
            $p->Image(dirname(__FILE__).'/assets/logo_usach.png',11,7,32,10.67,'PNG');
        }
        $p->SetTextColor(110,110,110);
        self::texto($p,175,277,25,5,'Pag. '.$n.'/2',8,false,'R');
        $p->SetTextColor(0,0,0);
    }
    public static function dibujar($p,$tipo,$r,$cuotas)
    {
        $html=DocumentosCri::paginas($tipo,$r,$cuotas); // validacion y texto unico
        $detalle=DocumentosCri::desglose($r);
        $e=array(); foreach($r as $k=>$v) $e[$k]=DocumentosCri::h($v);
        $rut=number_format((float)$r['RUT'],0,',','.').'-'.$e['DIG_VERIF'];
        $p->SetMargins(11,10,10);
        $p->setPrintHeader(false); $p->setPrintFooter(false);
        $p->setCellPaddings(0,0,0,0);
        $p->setCellHeightRatio(1.15);
        if ($tipo==='SOLICITUD') {
            self::pagina($p,1,true);
            self::texto($p,43,9,157,12,'UNIVERSIDAD DE SANTIAGO<br>ADMINISTRACIÓN FONDO DE CRÉDITO UNIVERSITARIO',12,true);
            self::texto($p,11,32,190,12,'FORMULARIO PARA SOLICITAR LA REPROGRAMACIÓN INDIVIDUAL DEL ARTÍCULO 17 BIS DE LA LEY N°19287',9,true);
            self::texto($p,11,47,65,6,'1) DATOS PERSONALES',10,true);
            self::texto($p,71,47,60,6,'Fecha: '.$e['FECHA'],10);
            self::texto($p,136,47,11,6,'Folio:');
            $p->Rect(148,47,50,5);
            $p->SetFont('helvetica','',10);
            $p->SetXY(149,47);
            $p->Cell(48,5,(string)$r['NRO_REPRO_RCS'],0,0,'C',false,'',0,false,'T','M');
            self::campo($p,11,60,189,'Nombre Completo:',$r['NOMBRE_COMPLETO']);
            self::campo($p,11,74,40,'Rut:',strip_tags($rut));
            self::campo($p,11,88,189,'Domicilio Particular:',$r['DIRECCION']);
            self::campo($p,11,103,90,'Comuna',$r['NOM_COMUNA']);
            self::campo($p,101,103,99,'Ciudad',$r['NOM_CIUDAD']);
            foreach(array('Fono particular'=>'TELEFONO','Celular'=>'CELULAR','Email'=>'EMAIL') as $label=>$key) {
                $y=119+array_search($key,array('TELEFONO','CELULAR','EMAIL'))*8;
                self::texto($p,11,$y,35,6,$label,12);
                self::texto($p,46,$y,150,6,$e[$key]); $p->Line(46,$y+6,120,$y+6);
            }
            self::texto($p,11,143,189,5,'2) DATOS DE LA DEUDA',10,true);
            self::texto($p,11,148,189,12,'Por la presente de conformidad a la ley N°19.287 y su reglamento, se le notifica que su deuda consolidada al '.$e['FECHA'].' es la siguiente:');
            self::texto($p,11,160,120,5,'Saldo deudor (UTM)',10,true);
            $valores=array('Deuda capital:'=>$r['CAPITAL'],'Intereses penales:'=>$r['MULTA'],'Total:'=>$r['CAPITAL']+$r['MULTA']);
            $y=167; foreach($valores as $label=>$v) {
                self::texto($p,11,$y,52,5,$label);self::texto($p,63,$y,44,5,DocumentosCri::numero($v));$p->Rect(62,$y,40,5);$y+=5;
            }
        if(!empty($r['PORCENTAJES_HISTORICOS_SEPARADOS'])){
            self::texto($p,11,187,54,5,'Descuento registrado:',9);
            self::texto($p,11,194,189,5,'Porcentaje de descuento registrado: '.DocumentosCri::numero($r['PORC_DSCTO_MULTA'],2).'%',9);
        }else{
            self::texto($p,11,187,54,5,DocumentosCri::numero($r['PORC_DSCTO_MULTA'],2).'% Dscto. Interés Penal:',9);
        }
            self::texto($p,63,187,44,5,DocumentosCri::numero($r['MONTO_DSCTO_MULTA']));$p->Rect(62,187,40,5);
            self::texto($p,11,202,189,5,'3) FORMA DE PAGO',10,true);
            self::texto($p,11,207,189,10,'Para optar a la reprogramación de mi deuda del fondo solidario, debo cancelar un pie inicial:');
            self::texto($p,11,217,100,5,'Pie Inicial:',10,true);
            self::texto($p,11,222,110,5,'<table><tr><td>'.DocumentosCri::rotuloPie($r).'</td><td>UTM</td><td>Pesos</td></tr></table>');
            self::texto($p,11,227,110,6,'<table border="1" cellpadding="1"><tr><td align="center">'.DocumentosCri::numero($r['PORC_PAGO_INICIAL'],2).'%</td><td align="center">'.DocumentosCri::numero($r['MONTO_PAGO_INICIAL']).'</td><td align="center">$'.DocumentosCri::numero(round($r['MONTO_PAGO_INICIAL']*$r['UTM']),0).'</td></tr></table>');
            $p->Rect(11,227,110,6);$p->Line(47.667,227,47.667,233);$p->Line(84.333,227,84.333,233);
            self::texto($p,11,242,189,5,'4) PLAN DE PAGO',10,true);
            self::texto($p,11,247,189,5,'El saldo de la deuda lo reprogramaré en:');
            $remanente=$r['CAPITAL']+$r['MULTA']-$r['MONTO_PAGO_INICIAL']-$r['MONTO_DSCTO_MULTA'];
            self::texto($p,11,254,189,5,$remanente<=150?'Saldo deudor menor o igual a 150 UTM, puede elegir hasta 10 cuotas:':'Saldo deudor mayor a 150 UTM, puede elegir hasta 15 cuotas:');
            self::texto($p,11,260,189,6,'Cuotas elegidas: <b>'.$e['CANT_CUOTA'].'</b> &nbsp; &nbsp; Monto cuota: <b>'.DocumentosCri::numero($r['MONTO_CUOTA']).' UTM</b>');
            self::pagina($p,2,true);
            self::texto($p,11,26,189,6,'5) PLAZO PARA HACER EFECTIVA LA REPROGRAMACIÓN',10,true);
            self::texto($p,11,36,189,17,'Cualquiera sea la opción elegida, los montos informados para hacer efectiva su reprogramación sólo tendrán validez hasta el término del mes en que se solicitó la reprogramación individual.');
            self::texto($p,11,57,189,6,'6) FIRMA PAGARÉ',10,true);
            self::texto($p,11,67,189,17,'Junto con el pago del pie inicial, deberá firmar un pagaré que de cuenta de la obligación de pago que usted contrae con la UNIVERSIDAD DE SANTIAGO.');
            self::texto($p,11,83,189,17,'Firmo y me doy por notificado del saldo deudor, consolidado al '.$e['FECHA'].', correspondiente a deudas originadas por créditos provenientes de fondos solidarios de crédito universitario.');
            self::texto($p,11,105,189,25,'__________________________<br> &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; (Firma)<br><b>'.$e['NOMBRE_COMPLETO'].'<br>'.$rut.'</b>');
            return;
        }
        self::pagina($p,1,false,(int)$r['COD_UNIVERSIDAD_PAGARE']===6);
        self::texto($p,150,10,50,5,'N°17BIS: '.$e['NRO_REPRO_RCS'],9,false,'R');
        self::texto($p,45,15,120,6,$e['BENEFICIARIO_NOMBRE'],9,false,'C');
        self::texto($p,45,23,120,6,'FONDO SOLIDARIO CRÉDITO UNIVERSITARIO',9,false,'C');
        self::texto($p,11,33,189,6,'PAGARÉ DE REPROGRAMACIÓN INDIVIDUAL SEGÚN LEY N°19287 ARTÍCULO 17 BIS',9,true,'C');
        self::texto($p,11,40,189,5,'(MODIFICACIÓN DE LA LEY 20.572)',9,true,'C');
        self::texto($p,115,45,85,6,'FOLIO N° '.$e['FOLIO_PAGARE'],10,true,'R');
        preg_match('#<p>(En .*?)</p>#s',$html[0],$intro);
        if (!isset($intro[1])) throw new RuntimeException('No se encontro el encabezado del pagare.');
        $intro=$intro[1];
        $fecha=DateTime::createFromFormat('!d/m/Y',$r['FECHA']);
        if($fecha) {
            $meses=array('Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre');
            $intro=str_replace($e['FECHA'],(int)$fecha->format('d').' de '.$meses[(int)$fecha->format('m')-1].' de '.$fecha->format('Y'),$intro);
        }
        self::texto($p,11,54,189,28,$intro,10,false,'J');
        $clausulas=array();
        foreach(array_merge($html,array()) as $page) {
            preg_match_all('#<p><b>([1-8])\.-</b> (.*?)</p>#s',$page,$matches,PREG_SET_ORDER);
            foreach($matches as $m)$clausulas[(int)$m[1]]=$m[2];
        }
        foreach(array(1=>array(84,31),2=>array(134,20),3=>array(154,16)) as $n=>$box)self::clausula($p,$n,$box[0],$box[1],$clausulas[$n]);
        if(DocumentosCri::esHistoricoPersistido($r)){
            self::texto($p,23,117,177,15,DocumentosCri::detallePagare($r,$detalle),10,false,'J');
        }else{
        self::texto($p,23,117,177,15,'a) Cuotas vencidas y por vencer e interés normal consolidado al '.$e['FECHA'].': '.DocumentosCri::numero($detalle['capital_neto']).' UTM<br><br>b) Intereses penales consolidados al '.$e['FECHA'].': '.DocumentosCri::numero($detalle['multa_neta']).' UTM',10,false,'J');
        }
        $sum=0;foreach($cuotas as $c)$sum+=$c['MONTO'];
        self::texto($p,23,170,177,5,'Plan de Pago: '.DocumentosCri::numero($sum).' UTM.');
        $tabla='<table border="1" cellpadding="1"><tr>';
        for($b=0;$b<3;$b++)$tabla.='<td width="10%" align="center">N°<br>Cuota</td><td width="12%" align="center">Fecha<br>Vencimiento</td><td width="11.33%" align="center">Monto<br>en UTM</td>';
        $tabla.='</tr>';
        for($fila=0;$fila<5;$fila++) {
            $tabla.='<tr>';for($b=0;$b<3;$b++) {
                $idx=$b*5+$fila;$c=isset($cuotas[$idx])?$cuotas[$idx]:null;
                $tabla.='<td align="center">'.($idx+1).'</td><td align="center">'.($c?DocumentosCri::h($c['VENCIMIENTO']):'').'</td><td align="center">'.($c?DocumentosCri::numero($c['MONTO']):'').'</td>';
            }$tabla.='</tr>';
        }$tabla.='</table>';
        self::texto($p,23,175,172,36,$tabla,9);
        self::clausula($p,4,213,19,$clausulas[4]);
        self::clausula($p,5,233,19,$clausulas[5]);
        self::clausula($p,6,253,18,$clausulas[6]);
        self::pagina($p,2,false,(int)$r['COD_UNIVERSIDAD_PAGARE']===6);
        self::texto($p,115,9,85,6,'FOLIO N° '.$e['FOLIO_PAGARE'],10,true,'R');
        self::clausula($p,7,25,20,$clausulas[7]);
        self::clausula($p,8,47,26,$clausulas[8]);
        $lineas=array('Firma Suscriptor:'=>'.......................................................',
            'Nombre completo:'=>$e['NOMBRE_COMPLETO'],'Cédula de Identidad:'=>$rut,
            'Teléfono:'=>$e['TELEFONO'].' &nbsp; &nbsp; Celular: '.$e['CELULAR'],
            'Correo Electrónico:'=>$e['EMAIL'],'Ciudad:'=>$e['NOM_CIUDAD']);
        $y=89;foreach($lineas as $label=>$val){self::texto($p,11,$y,64,9,$label);self::texto($p,76,$y,124,9,$val);$y+=11;}
        self::texto($p,11,175,189,6,'Exento de Ley de Timbre y estampillas D.L. 3475, Art. 23 N°3');
        $redondeo=isset($r['REDONDEO_PIE_GLOBAL_UTM'])?$r['REDONDEO_PIE_GLOBAL_UTM']:$detalle['redondeo_pie'];
        if($redondeo>0)self::texto($p,11,265,189,8,'Control de desarrollo: pie global redondeado a tres decimales; diferencia '.DocumentosCri::numero($redondeo).' UTM. Capital neto sin importe negativo.',7);
    }
    private static function clausula($p,$n,$y,$h,$texto)
    {
        self::texto($p,14,$y+2,8,$h,$n.'.-');self::texto($p,23,$y,177,$h,$texto,10,false,'J');
    }
}
