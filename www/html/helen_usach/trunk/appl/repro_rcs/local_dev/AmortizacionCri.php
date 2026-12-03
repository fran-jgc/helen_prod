<?php
/** Cuotas totales iguales a 4 decimales, con delta final de redondeo explicito. */
class AmortizacionCri
{
    const POLITICA='CUOTA_FIJA_DELTA_INTERES_V1';
    public static function construir($capital,$n,$ano)
    {
        if(!is_numeric($capital)||!is_finite((float)$capital)||(float)$capital<=0||(float)$capital>=10000000000 ||
            !is_int($n)||$n<1||$n>15||!is_int($ano)||$ano<1900||$ano>9900)throw new RuntimeException('Parametros de amortizacion invalidos.');
        $inicial=(int)round((float)$capital*10000);
        $factor=pow(1.02,$n);
        $cuota=(int)round(.02*$factor*$inicial/($factor-1));
        if($inicial<=0||$cuota<=0)throw new RuntimeException('El saldo no permite cuotas a cuatro decimales.');
        // Cota conservadora del error acumulado al redondear cuota e intereses
        // a unidades de 0,0001 UTM. No es una tolerancia para planes alterados.
        $limite=(int)ceil(($n+1)*pow(1.02,$n));
        $saldo=$inicial;$filas=array();$delta=0;$interesBaseFinal=0;
        for($i=1;$i<=$n;$i++){
            $interes=(int)round($saldo*.02);
            if($i===$n){
                $interesBaseFinal=$interes;
                $capitalFila=$saldo;
                $interes=$cuota-$capitalFila;
                $delta=$interes-$interesBaseFinal;
                if($interes<0||abs($delta)>$limite)throw new RuntimeException('El delta final excede el redondeo permitido.');
            }else $capitalFila=$cuota-$interes;
            if($capitalFila<=0||$capitalFila>$saldo)throw new RuntimeException('El plan no amortiza correctamente.');
            $saldo-=$capitalFila;
            $filas[]=array('NRO_CUOTA'=>$i,'ANO_COBRO'=>$ano+$i,'MONTO_CAPITAL'=>$capitalFila/10000,
                'MONTO_INTERES'=>$interes/10000,'MONTO'=>$cuota/10000,'SALDO'=>$saldo/10000,
                'VENCIMIENTO'=>'31/12/'.($ano+$i),'FECHA_ISO'=>($ano+$i).'-12-31');
        }
        if($saldo!==0)throw new RuntimeException('El capital del plan no cierra.');
        return array('filas'=>$filas,'cuota'=>$cuota/10000,'politica'=>self::POLITICA,
            'delta_redondeo_utm'=>$delta/10000,'interes_final_sin_ajuste_utm'=>$interesBaseFinal/10000,
            'limite_delta_utm'=>$limite/10000);
    }
}
