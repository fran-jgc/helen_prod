<?php
if(!class_exists('DocumentosCri',false))require_once(dirname(__FILE__).'/DocumentosCri.php');
if(!class_exists('UniversidadesCri',false))require_once(dirname(__FILE__).'/UniversidadesCri.php');
/** Prepara documentos independientes. No escribe ni corrige datos historicos. */
class PagaresCri
{
    private static function unidades($valor, $campo)
    {
        if (!is_scalar($valor) || !is_numeric($valor) || !is_finite((float)$valor) || (float)$valor < 0) {
            throw new RuntimeException('Dato invalido: '.$campo);
        }
        return (int)round((float)$valor*10000);
    }

    /** Reparto conservativo a 4 decimales. Desempate por orden de universidad. */
    public static function repartir($monto, $pesos)
    {
        $total = self::unidades($monto, 'monto a repartir');
        if (!$pesos) throw new RuntimeException('No hay participaciones.');
        $suma = 0;
        foreach ($pesos as $p) {
            if (!is_numeric($p) || !is_finite((float)$p) || (float)$p < 0) {
                throw new RuntimeException('Participacion invalida.');
            }
            $suma += (float)$p;
        }
        if ($suma <= 0) {
            if ($total === 0) return array_fill(0,count($pesos),0.0);
            throw new RuntimeException('Participaciones sin base para el reparto.');
        }
        $partes = array(); $fracciones = array(); $asignado = 0;
        foreach (array_values($pesos) as $i=>$p) {
            $exacto = $total*((float)$p/$suma);
            $partes[$i] = (int)floor($exacto);
            $fracciones[$i] = $exacto-$partes[$i];
            $asignado += $partes[$i];
        }
        $orden = array_keys($partes);
        usort($orden, function($a,$b) use($fracciones) {
            if (abs($fracciones[$a]-$fracciones[$b]) < 1e-8) return $a-$b;
            return $fracciones[$a]>$fracciones[$b] ? -1 : 1;
        });
        $resto=$total-$asignado;
        if ($resto<0 || $resto>count($pesos)) throw new RuntimeException('No se pudo cerrar el reparto decimal.');
        for($i=0;$i<$resto;$i++) $partes[$orden[$i]]++;
        return array_map(function($v){return $v/10000;},$partes);
    }

    public static function beneficiario($p)
    {
        $beneficiario=UniversidadesCri::beneficiario($p);
        if((int)$p['COD_UNIVERSIDAD']===1){
            $beneficiario['BENEFICIARIO_NOMBRE']='UNIVERSIDAD DE CHILE';
            $beneficiario['BENEFICIARIO_COMUNA']='SANTIAGO';
            $beneficiario['BENEFICIARIO_CIUDAD']='SANTIAGO';
        }
        return $beneficiario;
    }

    public static function preparar($r,$cuotas,$pagares,$cruzados,$saldos)
    {
        if (!$pagares) throw new RuntimeException('La deuda no tiene pagares asociados.');
        usort($pagares,function($a,$b){return (int)$a['COD_UNIVERSIDAD']-(int)$b['COD_UNIVERSIDAD'];});
        $universidades=array(); $folios=array(); $total=0;
        foreach($pagares as $p) {
            $u=(int)$p['COD_UNIVERSIDAD'];
            if (isset($universidades[$u])) throw new RuntimeException('Hay varios pagares para la misma universidad '.$u.'; se requiere revisar cuales corresponden.');
            $folio=isset($p['FOLIO_PAGARE'])?(string)$p['FOLIO_PAGARE']:'';
            if ($folio==='' || isset($folios[$folio])) throw new RuntimeException('Folio ausente o repetido entre pagares.');
            $folios[$folio]=true; $universidades[$u]=true;
            $total+=self::unidades($p['MONTO_MONEDA'],'MONTO_MONEDA');
        }
        if (count($pagares)===1) {
            $unico=array_merge($r,$pagares[0],self::beneficiario($pagares[0]));
            DocumentosCri::validar($unico,$cuotas);
            return array(array('registro'=>$unico,'cuotas'=>$cuotas));
        }
        DocumentosCri::validar($r,$cuotas,'SOLICITUD');
        $detalle=DocumentosCri::desglose($r);
        $remanente=self::unidades($detalle['remanente'],'remanente');
        if ($remanente!==$total) {
            $nota=$detalle['redondeo_pie']>0 ? 'El pie al 100% presenta '.DocumentosCri::numero($detalle['redondeo_pie']).
                ' UTM de redondeo a 3 decimales. Remanente con importes registrados = '.DocumentosCri::numero($detalle['remanente_registrado']).
                ' UTM; remanente sin capital negativo por redondeo = ' : 'Capital + multa - pie - descuento = ';
            throw new RuntimeException('No concilian los saldos historicos: '.$nota.
                DocumentosCri::numero($remanente/10000).' UTM; suma de pagares = '.DocumentosCri::numero($total/10000).
                ' UTM. No se modificaron importes ni se generaron pagares parciales.');
        }
        $cr=array();foreach($cruzados as $c) {
            $u=(int)$c['COD_UNIVERSIDAD'];
            if(isset($cr[$u]))throw new RuntimeException('Participacion duplicada en CRUZADO.');
            $cr[$u]=$c;
        }
        $sd=array();foreach($saldos as $s) {
            $u=(int)$s['COD_UNIVERSIDAD'];
            if(isset($sd[$u]))throw new RuntimeException('Saldos duplicados por universidad.');
            $sd[$u]=$s;
        }
        if(count($cr)!==count($pagares) || count($sd)!==count($pagares))throw new RuntimeException('No coinciden las universidades de pagares, CRUZADO y deudas originales.');
        $pesos=array();$capitales=array();$multas=array();$porcentaje=0;
        foreach($pagares as $p) {
            $u=(int)$p['COD_UNIVERSIDAD'];
            if(!isset($cr[$u],$sd[$u]))throw new RuntimeException('Falta participacion o saldo para universidad '.$u.'.');
            $porc=$cr[$u]['PORC']; self::unidades($porc,'PORC');
            if((float)$porc<=0 || (float)$porc>100)throw new RuntimeException('Porcentaje de CRUZADO fuera de rango.');
            $porcentaje+=(float)$porc; $pesos[]=$porc;
            $capitales[]=$sd[$u]['CAPITAL']; $multas[]=$sd[$u]['MULTA'];
            self::unidades($sd[$u]['CAPITAL'],'capital por universidad');self::unidades($sd[$u]['MULTA'],'multa por universidad');
        }
        if(abs($porcentaje-100)>0.00001)throw new RuntimeException('Los porcentajes de CRUZADO no suman 100.');
        if(array_sum(array_map(function($v){return self::unidades($v,'capital');},$capitales))!==self::unidades($r['CAPITAL'],'CAPITAL') ||
           array_sum(array_map(function($v){return self::unidades($v,'multa');},$multas))!==self::unidades($r['MULTA'],'MULTA'))throw new RuntimeException('Los saldos por universidad no coinciden con el total.');
        // Pie sobre capital y descuento sobre multa; no inferir desde el monto del pagare.
        $pies=self::repartir($detalle['pie_aplicable'],$capitales);
        $descuentos=self::repartir($r['MONTO_DSCTO_MULTA'],$multas);
        $planes=array_fill(0,count($pagares),array());
        foreach($cuotas as $c) {
            $montos=self::repartir($c['MONTO'],$pesos);
            foreach($montos as $i=>$m){$fila=$c;$fila['MONTO']=$m;$planes[$i][]=$fila;}
        }
        $documentos=array();foreach($pagares as $i=>$p) {
            $unico=array_merge($r,$p,self::beneficiario($p));
            $unico['CAPITAL']=$capitales[$i];$unico['MULTA']=$multas[$i];
            $unico['MONTO_PAGO_INICIAL']=$pies[$i];$unico['MONTO_DSCTO_MULTA']=$descuentos[$i];
            if($detalle['redondeo_pie']>0)$unico['REDONDEO_PIE_GLOBAL_UTM']=$detalle['redondeo_pie'];
            $unico['MONTO_CUOTA']=$planes[$i][0]['MONTO'];
            DocumentosCri::validar($unico,$planes[$i]);
            $documentos[]=array('registro'=>$unico,'cuotas'=>$planes[$i]);
        }
        return $documentos;
    }
}
