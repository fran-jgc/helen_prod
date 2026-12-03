<?php
require_once(dirname(__FILE__).'/CalculadoraCri.php');
require_once(dirname(__FILE__).'/PagaresCri.php');
/** Reglas y plan de desarrollo, versionados; no realiza operaciones Oracle. */
class PlanCriLocal
{
    const VERSION='CRI-FIJA-20261116-1';
    public static function versionSoportada($version)
    {
        return in_array($version,array('CRI-DEV-20261110-1',self::VERSION),true);
    }
    /** Folio persistido: universidad (minimo 2 digitos) + AAAA + MM + Nro.17Bis. */
    public static function folio($universidad,$fecha,$nro17bis)
    {
        foreach(array($universidad,$nro17bis) as $v){
            if(!is_scalar($v)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v))throw new InvalidArgumentException('Codigo de universidad o Nro.17Bis invalido para el folio.');
        }
        $fecha=self::fechaEntrada($fecha);
        return str_pad((string)$universidad,2,'0',STR_PAD_LEFT).substr($fecha,0,4).substr($fecha,5,2).(string)$nro17bis;
    }
    public static function numeroEntrada($v)
    {
        if(!is_scalar($v))throw new InvalidArgumentException('Numero invalido.');
        $s=trim((string)$v);
        if(preg_match('/^[0-9]{1,3}(\.[0-9]{3})+,[0-9]{1,4}$/D',$s))$s=str_replace('.','',$s);
        if(!preg_match('/^(?:[0-9]+(?:[.,][0-9]{1,4})?|[.,][0-9]{1,4})$/D',$s))throw new InvalidArgumentException('Use un numero sin separadores ambiguos.');
        $n=(float)str_replace(',','.',$s);
        if(!is_finite($n)||$n>=10000000000)throw new InvalidArgumentException('Numero fuera de rango.');
        return $n;
    }
    public static function fechaEntrada($s)
    {
        foreach(array('!d/m/Y','!d-m-Y','!Y-m-d') as $formato){
            $d=DateTime::createFromFormat($formato,(string)$s);
            if($d&&$d->format(substr($formato,1))===$s)return $d->format('Y-m-d');
        }
        throw new InvalidArgumentException('Fecha invalida.');
    }
    public static function construir($filas,$fecha,$utm,$modo,$pago,$cuotas)
    {
        if(!$filas)throw new RuntimeException('No hay deudas elegibles.');
        usort($filas,function($a,$b){$d=(int)$a['COD_DEUDA']-(int)$b['COD_DEUDA'];return $d?:((int)$a['COD_UNIVERSIDAD']-(int)$b['COD_UNIVERSIDAD']);});
        $capital=0;$multa=0;$universidades=array();$originales=array();$vistos=array();
        foreach($filas as $f){
            foreach(array('COD_DEUDA','COD_UNIVERSIDAD') as $k)if(!isset($f[$k])||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$f[$k]))throw new RuntimeException('Identificador de deuda invalido.');
            $k=$f['COD_DEUDA'].'/'.$f['COD_UNIVERSIDAD'];if(isset($vistos[$k]))throw new RuntimeException('Deuda/universidad duplicada.');$vistos[$k]=true;
            $c=(int)round(self::numeroEntrada($f['SALDO_CAPITAL'])*10000);$m=(int)round(self::numeroEntrada($f['SALDO_MULTA'])*10000);
            $capital+=$c;$multa+=$m;$u=(int)$f['COD_UNIVERSIDAD'];
            if(!isset($universidades[$u]))$universidades[$u]=array('COD_UNIVERSIDAD'=>$u,'CAPITAL'=>0,'MULTA'=>0);
            $universidades[$u]['CAPITAL']+=$c;$universidades[$u]['MULTA']+=$m;
            $originales[]=array('COD_DEUDA'=>(int)$f['COD_DEUDA'],'COD_UNIVERSIDAD'=>$u,'SALDO_CAPITAL'=>$c/10000,'SALDO_MULTA'=>$m/10000);
        }
        $calc=CalculadoraCri::calcular(array('capital'=>$capital/10000,'multa'=>$multa/10000,'utm'=>$utm,'fecha'=>$fecha,'modo'=>$modo,'pago'=>$pago,'cuotas'=>$cuotas));
        $pie=min($capital,(int)round($calc['pago_inicial_utm']*10000));
        $porcDsctoCalculo=min(80,max(20,$pie*100/$capital-10));
        $porcDscto=round($porcDsctoCalculo,2);
        $dscto=(int)round($multa*$porcDsctoCalculo/100);
        $neto=$capital+$multa-$pie-$dscto;
        if($neto<=0)throw new RuntimeException('El saldo es cero; esta etapa no crea una deuda CRI sin cuotas.');
        $max=$neto<=1500000?10:15;
        if((int)$cuotas>$max)throw new RuntimeException('El plazo supera el maximo permitido.');
        $n=(int)$cuotas===0?$max:(int)$cuotas;
        $fechaObj=new DateTime($fecha);
        $ajustado=(int)round($neto*pow(1.02,(12-(int)$fechaObj->format('m'))/12));
        $amortizacion=AmortizacionCri::construir($ajustado/10000,$n,(int)$fechaObj->format('Y'));
        $cuota=(int)round($amortizacion['cuota']*10000);
        $plan=$amortizacion['filas'];
        ksort($universidades);$universidades=array_values($universidades);
        $caps=array_column($universidades,'CAPITAL');$multas=array_column($universidades,'MULTA');
        $pies=PagaresCri::repartir($pie/10000,$caps);$descuentos=PagaresCri::repartir($dscto/10000,$multas);
        $pesos=array();foreach($universidades as $u)$pesos[]=$u['CAPITAL']+$u['MULTA'];
        // 1 UTM repartida a cuatro decimales equivale a porcentajes de 0,01%.
        $partes=PagaresCri::repartir(1,$pesos);
        foreach($universidades as $i=>&$u){
            $u['PORC']=round($partes[$i]*100,2);if($u['PORC']<=0)throw new RuntimeException('Participacion menor que precision de CRUZADO.');
            $u['CAPITAL']/=10000;$u['MULTA']/=10000;
            $u['PIE']=$pies[$i];$u['DESCUENTO']=$descuentos[$i];
            $u['MONTO_MONEDA']=round($u['CAPITAL']+$u['MULTA']-$pies[$i]-$descuentos[$i],4);
            if($u['MONTO_MONEDA']<=0)throw new RuntimeException('Una universidad queda sin saldo; revisar el caso antes de emitir.');
            $u['MONTO_PESOS']=round($u['MONTO_MONEDA']*$utm);
        }unset($u);
        return array('version'=>self::VERSION,'fecha'=>$fecha,'utm'=>(float)$utm,'capital'=>$capital/10000,'multa'=>$multa/10000,
            'pie'=>$pie/10000,'porc_pie'=>round($pie*100/$capital,2),'descuento'=>$dscto/10000,'porc_descuento'=>$porcDscto,'porc_descuento_calculo'=>$porcDsctoCalculo,
            'remanente'=>$neto/10000,'capital_ajustado'=>$ajustado/10000,'cuota'=>$cuota/10000,'cuotas'=>$n,'max_cuotas'=>$max,
            'redondeo'=>array('politica'=>$amortizacion['politica'],
                'delta_utm'=>$amortizacion['delta_redondeo_utm'],
                'interes_final_sin_ajuste_utm'=>$amortizacion['interes_final_sin_ajuste_utm'],
                'limite_delta_utm'=>$amortizacion['limite_delta_utm']),
            'originales'=>$originales,'universidades'=>$universidades,'plan'=>$plan);
    }
    public static function huella($plan,$deudor,$usuario)
    {
        return hash('sha256',json_encode(array('deudor'=>(int)$deudor,'usuario'=>(int)$usuario,'plan'=>$plan),JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION));
    }
}
