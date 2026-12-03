<?php
require_once __DIR__.'/PagaresCri.php';
/** Reconstruccion sin corregir Oracle ni recalcular intereses de las cuotas. */
class PagaresHistoricosCri
{
    private static function unidades($v)
    {
        if(!is_scalar($v)||!is_numeric($v)||!is_finite((float)$v)||(float)$v<0)throw new RuntimeException('Importe historico invalido.');
        return (int)round((float)$v*10000);
    }
    public static function preparar($r,$cuotas,$pagares,$cruzados,$saldos)
    {
        $suma=0;foreach($pagares as $p)$suma+=self::unidades($p['MONTO_MONEDA']);
        $detalle=DocumentosCri::desglose($r);
        // Conservar la reconstruccion ya contrastada para los casos conciliados.
        if($suma===self::unidades($detalle['remanente']))return PagaresCri::preparar($r,$cuotas,$pagares,$cruzados,$saldos);
        DocumentosCri::validar($r,$cuotas,'SOLICITUD');
        if(!$pagares||!isset($r['MONTO_A_REPROGRAMAR'])||$suma!==self::unidades($r['MONTO_A_REPROGRAMAR']))throw new RuntimeException('Los pagares no concilian con MONTO_A_REPROGRAMAR registrado. No se ajustan importes.');
        usort($pagares,function($a,$b){return (int)$a['COD_UNIVERSIDAD']-(int)$b['COD_UNIVERSIDAD'];});
        $folios=array();$universidades=array();
        foreach($pagares as $p){
            $u=(int)$p['COD_UNIVERSIDAD'];$folio=isset($p['FOLIO_PAGARE'])?(string)$p['FOLIO_PAGARE']:'';
            if($u<1||isset($universidades[$u])||$folio===''||isset($folios[$folio]))throw new RuntimeException('Universidad o folio historico ausente o ambiguo.');
            self::unidades($p['MONTO_PESOS']);PagaresCri::beneficiario($p);
            $universidades[$u]=true;$folios[$folio]=true;
        }
        $planes=array();$totales=array();
        foreach($cuotas as $c)$totales[]=self::unidades($c['MONTO']);
        if(count($pagares)===1){$planes=array($cuotas);}
        else{
            $cr=array();$sd=array();$porcentaje=0;$cap=0;$multa=0;
            foreach($cruzados as $c){
                $u=(int)$c['COD_UNIVERSIDAD'];
                if(isset($cr[$u])||!isset($universidades[$u])||!isset($c['MONTO_ACTUALIZADO']))throw new RuntimeException('Distribucion historica incompleta o duplicada.');
                $p=self::unidades($c['PORC']);if($p<=0||$p>1000000)throw new RuntimeException('Porcentaje historico invalido.');
                $porcentaje+=$p;$cr[$u]=$c;
            }
            foreach($saldos as $s){
                $u=(int)$s['COD_UNIVERSIDAD'];
                if(isset($sd[$u])||!isset($universidades[$u]))throw new RuntimeException('Saldos historicos ambiguos.');
                $sd[$u]=$s;$cap+=self::unidades($s['CAPITAL']);$multa+=self::unidades($s['MULTA']);
            }
            if(count($cr)!==count($pagares)||count($sd)!==count($pagares)||$porcentaje!==1000000||$cap!==self::unidades($r['CAPITAL'])||$multa!==self::unidades($r['MULTA']))throw new RuntimeException('Universidades, porcentajes o saldos no concilian.');
            $pesos=array();$restantes=array();$planes=array_fill(0,count($pagares),array());
            foreach($pagares as $p){
                $v=self::unidades($cr[(int)$p['COD_UNIVERSIDAD']]['MONTO_ACTUALIZADO']);
                if($v<=0)throw new RuntimeException('Total de cuotas por universidad ausente.');
                $pesos[]=$v;$restantes[]=$v;
            }
            // No interpretar MONTO_ACTUALIZADO como capital: se acepta como total
            // de cuotas SOLO cuando la igualdad se comprueba en este registro.
            if(array_sum($pesos)!==array_sum($totales))throw new RuntimeException('CRUZADO.MONTO_ACTUALIZADO no concilia con el total del plan. Se requiere revision.');
            foreach($cuotas as $i=>$c){
                if($i===count($cuotas)-1)$partes=$restantes;
                else $partes=array_map(function($v){return (int)round($v*10000);},PagaresCri::repartir($c['MONTO'],$pesos));
                if(array_sum($partes)!==$totales[$i])throw new RuntimeException('No cierra la cuota global historica.');
                foreach($partes as $j=>$v){
                    if($v<=0||$v>$restantes[$j])throw new RuntimeException('No cierra el reparto de cuotas por universidad.');
                    $fila=$c;$fila['MONTO']=$v/10000;$planes[$j][]=$fila;$restantes[$j]-=$v;
                }
            }
            if(array_sum($restantes)!==0)throw new RuntimeException('Queda un residuo en el plan historico.');
        }
        $docs=array();foreach($pagares as $i=>$p){
            $registro=array_merge($r,$p,PagaresCri::beneficiario($p));
            // El saldo del pagare es un valor persistido, no una derivacion
            // de porcentajes que hoy contradicen el detalle historico.
            $registro['FUENTE_IMPORTE_HISTORICO']='PAGARE_ORACLE_V1';
            $registro['IMPORTE_HISTORICO_PERSISTIDO']=$p['MONTO_MONEDA'];
            $registro['MONTO_CUOTA']=$planes[$i][0]['MONTO'];
            DocumentosCri::validar($registro,$planes[$i],'PAGARE');
            $docs[]=array('registro'=>$registro,'cuotas'=>$planes[$i]);
        }
        return $docs;
    }
}
