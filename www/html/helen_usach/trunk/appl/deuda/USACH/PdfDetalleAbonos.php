<?php
require_once dirname(__FILE__).'/../../webpay_usach/TCPDF-master/tcpdf.php';
/** Informe acotado a una deuda, sin construir un arreglo con todo el resultset. */
class PdfDetalleAbonos extends TCPDF
{
    public $datosDeuda=array();
    private $filaAlterna=false;
    private $fechaHoraEmision=null;
    private $anchos=array(32,30,38,35,45);
    public function Header()
    {
        if($this->fechaHoraEmision===null){
            $emision=new DateTimeImmutable('now',new DateTimeZone('America/Santiago'));
            $this->fechaHoraEmision=$emision->format('d/m/Y H:i:s').' (hora de Chile)';
        }
        $logo=dirname(__FILE__).'/assets/logo_usach_detalle.png';
        if(!is_file($logo))throw new RuntimeException('Falta el logo institucional del informe.');
        $this->Image($logo,15,11,23,23,'PNG');
        $this->SetTextColor(23,72,81);$this->SetFont('helvetica','B',12);
        $this->SetXY(43,14);$this->Cell(152,7,'Universidad de Santiago de Chile',0,1,'C');
        $this->SetFont('helvetica','',9);$this->SetXY(43,22);
        $this->Cell(152,6,'Administración del Fondo de Crédito Universitario',0,1,'C');
        $this->SetDrawColor(0,127,121);$this->SetLineWidth(0.6);$this->Line(15,38,195,38);
        $this->SetXY(15,42);$this->SetFont('helvetica','B',18);
        $this->Cell(180,11,'Detalle Abonos',0,1,'C');
        $this->SetFont('helvetica','',9);
        $this->Cell(180,7,'Fecha y hora de emisión: '.$this->fechaHoraEmision,0,1,'C');
        $this->SetFont('helvetica','',10);$this->SetTextColor(38,59,64);
        $this->setCellPaddings(2,1,2,1);$this->SetFillColor(241,246,246);
        $r=$this->datosDeuda;
        $rut=number_format((float)$r['RUT'],0,',','.').'-'.$r['DIG_VERIF'];
        foreach(array('RUT: '.$rut,'Nombre: '.$r['NOMBRE'],'N.º Deuda: '.$r['COD_DEUDA'],
            'Tipo de deuda: '.(!empty($r['NOM_TIPO_DEUDA'])?$r['NOM_TIPO_DEUDA']:'Sin información'),
            'Estado de deuda: '.(!empty($r['NOM_ESTADO_DEUDA'])?$r['NOM_ESTADO_DEUDA']:'Sin información'),
            'Inicio de cobro: '.$r['INICIO_COBRO']) as $texto) {
            $this->SetX(15);$this->MultiCell(180,7,$texto,0,'L',true,1);
        }
        $this->SetX(15);$this->SetFont('helvetica','',8);
        $this->Ln(3);$this->Cell(180,6,'Solo abonos vigentes. Montos expresados en UTM y pesos.',0,1,'L');
        if(isset($r['COD_MONEDA'])&&(int)$r['COD_MONEDA']!==3){
            $this->SetX(15);$this->MultiCell(180,5,'Conversión desde pesos con la UTM vigente en la fecha de cada abono.',0,'L',false,1);
        }
        $this->SetDrawColor(201,216,217);$this->SetLineWidth(0.15);
        $this->SetFillColor(0,127,121);$this->SetTextColor(255,255,255);$this->SetFont('helvetica','B',9);
        foreach(array('Código abono','Año cuota','Monto UTM','Monto pesos','Origen') as $i=>$titulo) {
            $this->Cell($this->anchos[$i],9,$titulo,1,0,($i===2||$i===3)?'R':($i<2?'C':'L'),true);
        }
        $this->Ln();$this->SetTextColor(0,0,0);$this->SetFont('helvetica','',9);
        $this->SetTopMargin($this->GetY());
    }
    public function Footer()
    {
        $this->SetY(-12);$this->SetFont('helvetica','',8);$this->SetTextColor(90,90,90);
        $this->Cell(180,6,'HELEN USACH · Página '.$this->getAliasNumPage().' de '.$this->getAliasNbPages(),0,0,'R');
    }
    public function filaAbono($r)
    {
        // TCPDF restaura la fuente del cuerpo tras Header; fijarla antes de medir y dibujar.
        $this->SetFont('helvetica','',9);$this->setCellPaddings(2,1.5,2,1.5);
        if(!isset($r['MONTO_UTM'])||!is_numeric($r['MONTO_UTM']))throw new RuntimeException('No se pudo determinar el monto UTM de un abono.');
        if(!isset($r['MONTO_PESOS'])||!is_numeric($r['MONTO_PESOS']))throw new RuntimeException('No se pudo determinar el monto en pesos de un abono.');
        $valores=array((string)$r['COD_ABONO'],isset($r['ANO_CUOTA'])?(string)$r['ANO_CUOTA']:'Sin cuota',
            number_format((float)$r['MONTO_UTM'],4,',','.'),
            number_format((float)$r['MONTO_PESOS'],0,',','.'),$r['ORIGEN']?:'Sin origen informado');
        $alto=7;
        foreach($valores as $i=>$v)$alto=max($alto,$this->getStringHeight($this->anchos[$i],$v));
        if($alto>180)throw new RuntimeException('El origen del abono excede el espacio disponible.');
        if($this->GetY()+$alto>274){$this->AddPage();$this->SetFont('helvetica','',9);$this->setCellPaddings(2,1.5,2,1.5);}
        $this->SetDrawColor(201,216,217);$this->SetLineWidth(0.15);$this->SetTextColor(38,59,64);
        $this->SetFillColor($this->filaAlterna?242:255,$this->filaAlterna?247:255,$this->filaAlterna?247:255);
        $x=15;$y=$this->GetY();
        foreach($valores as $i=>$v){
            $this->MultiCell($this->anchos[$i],$alto,$v,1,($i===2||$i===3)?'R':($i<2?'C':'L'),true,0,$x,$y,true,0,false,true,$alto,'M');
            $x+=$this->anchos[$i];
        }
        $this->SetXY(15,$y+$alto);
        $this->filaAlterna=!$this->filaAlterna;
    }
}
