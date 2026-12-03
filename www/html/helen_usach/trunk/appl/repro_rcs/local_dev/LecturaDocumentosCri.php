<?php
if(!class_exists('PagaresCri',false))require_once __DIR__.'/PagaresCri.php';
/** Lectura de importes y fechas persistidos; sin calculadora, DML ni NEXTVAL. */
class LecturaDocumentosCri
{
    private static function fechaValida($fecha)
    {
        if(!is_string($fecha))return false;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$fecha,new DateTimeZone('America/Santiago'));
        return $d!==false&&$d->format('Y-m-d H:i:s')===$fecha;
    }
    public static function seleccionarDireccion($filas,$emision)
    {
        if(!self::fechaValida($emision)||!is_array($filas))throw new RuntimeException('Fecha de emision o historial de direcciones invalido.');
        $ultima=null;$coincidencias=0;
        foreach($filas as $f){
            if(!isset($f['FECHA_HIST'])||!self::fechaValida($f['FECHA_HIST']))throw new RuntimeException('Direccion con fecha historica invalida.');
            if(strcmp($f['FECHA_HIST'],$emision)>0)continue;
            if($ultima===null||strcmp($f['FECHA_HIST'],$ultima['FECHA_HIST'])>0){$ultima=$f;$coincidencias=1;}
            elseif($f['FECHA_HIST']===$ultima['FECHA_HIST'])$coincidencias++;
        }
        if($ultima===null)throw new RuntimeException('No existe direccion particular anterior o simultanea a la emision. No se usa la direccion actual.');
        if($coincidencias!==1)throw new RuntimeException('Varias direcciones tienen la misma fecha y hora; se requiere revision historica.');
        foreach(array('COD_DIRECCION','DIRECCION','TELEFONO','CELULAR','EMAIL','NOM_COMUNA','NOM_CIUDAD') as $k){
            if(!array_key_exists($k,$ultima))throw new RuntimeException('Historial de direccion incompleto.');
        }
        return $ultima;
    }
    public static function leer($repo,$id,$tipo)
    {
        if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||!in_array($tipo,array('PAGARE','SOLICITUD'),true))throw new RuntimeException('Parametros invalidos.');
    $sql = "SELECT r.*, TO_CHAR(r.FECHA_REPRO_RCS,'YYYY-MM-DD HH24:MI:SS') FECHA_EMISION_ISO, TO_CHAR(r.FECHA_REPRO_RCS,'DD/MM/YYYY') FECHA,
                   d.RUT, d.DIG_VERIF,
                   TRIM(d.NOMBRE || ' ' || d.APELLIDO_PATERNO || ' ' || d.APELLIDO_MATERNO) NOMBRE_COMPLETO,
                   di.DIRECCION, di.TELEFONO, di.CELULAR, di.EMAIL,
                   co.NOM_COMUNA, ci.NOM_CIUDAD,
                   (SELECT SUM(rd.SALDO_CAPITAL) FROM REPRO_RCS_DEUDA rd WHERE rd.COD_REPRO_RCS=r.COD_REPRO_RCS) CAPITAL,
                   (SELECT SUM(rd.SALDO_MULTA) FROM REPRO_RCS_DEUDA rd WHERE rd.COD_REPRO_RCS=r.COD_REPRO_RCS) MULTA,
                   f_mon_get_valor_moneda(3,r.FECHA_REPRO_RCS) UTM
            FROM REPRO_RCS r JOIN DEUDOR d ON d.COD_DEUDOR=r.COD_DEUDOR
            LEFT JOIN DIRECCION di ON di.COD_DEUDOR=d.COD_DEUDOR
                 AND di.COD_DIRECCION=f_get_direccion_deudor(d.COD_DEUDOR,'P')
            LEFT JOIN COMUNA co ON co.COD_COMUNA=di.COD_COMUNA
            LEFT JOIN CIUDAD ci ON ci.COD_CIUDAD=di.COD_CIUDAD
            WHERE r.COD_REPRO_RCS=".$id;
    $rows = $repo->consulta($sql);
    if (!is_array($rows) || count($rows) !== 1) throw new RuntimeException('No se encontro un registro unico.');
    $r = $rows[0];
    $marca=$repo->consulta('SELECT COUNT(*) N FROM CRI_LOCAL_OPERACION WHERE COD_REPRO_RCS='.$id);
    if(!is_array($marca)||count($marca)!==1||!isset($marca[0]['N']))throw new RuntimeException('No se pudo comprobar el origen del registro.');
    if((int)$marca[0]['N']===0){
        $direcciones=$repo->consulta("SELECT di.COD_DIRECCION,di.DIRECCION,di.TELEFONO,di.CELULAR,di.EMAIL,
            co.NOM_COMUNA,ci.NOM_CIUDAD,TO_CHAR(di.FECHA_DIRECCION,'YYYY-MM-DD HH24:MI:SS') FECHA_HIST
            FROM DIRECCION di LEFT JOIN COMUNA co ON co.COD_COMUNA=di.COD_COMUNA
            LEFT JOIN CIUDAD ci ON ci.COD_CIUDAD=di.COD_CIUDAD
            WHERE di.TIPO_DIRECCION='P' AND di.COD_DEUDOR=(SELECT COD_DEUDOR FROM REPRO_RCS WHERE COD_REPRO_RCS=".$id.")
            AND di.FECHA_DIRECCION<=(SELECT FECHA_REPRO_RCS FROM REPRO_RCS WHERE COD_REPRO_RCS=".$id.")");
        $direccion=self::seleccionarDireccion($direcciones,$r['FECHA_EMISION_ISO']);
        foreach(array('DIRECCION','TELEFONO','CELULAR','EMAIL','NOM_COMUNA','NOM_CIUDAD') as $campo)$r[$campo]=$direccion[$campo];
        $r['COD_DIRECCION_HISTORICA']=$direccion['COD_DIRECCION'];
        $r['PORCENTAJES_HISTORICOS_SEPARADOS']=DocumentosCri::porcentajesNoConciliados($r)?1:0;
    } elseif((int)$marca[0]['N']!==1)throw new RuntimeException('Operacion local ambigua.');
    $deuda = (string)$r['COD_DEUDA_RCS'];
    if (!preg_match('/^[1-9][0-9]{0,9}$/D', $deuda)) throw new RuntimeException('No hay deuda CRI asociada.');
    $cuotas = $repo->consulta("SELECT NRO_CUOTA, TO_CHAR(FECHA_VENCTO,'DD/MM/YYYY') VENCIMIENTO,
                                  MONTO_CAPITAL+MONTO_INTERES MONTO
                               FROM PLAN_PAGO WHERE COD_DEUDA=".$deuda.' AND NRO_CUOTA>0 ORDER BY NRO_CUOTA');
    if (!is_array($cuotas)) throw new RuntimeException('No se pudo leer el plan de pago.');
    $documentos=array(array('registro'=>$r,'cuotas'=>$cuotas));
    if ($tipo === 'PAGARE') {
        $pagares=$repo->consulta("SELECT p.COD_PAGARE,p.COD_UNIVERSIDAD,p.FOLIO_PAGARE,p.MONTO_MONEDA,p.MONTO_PESOS,
                  u.NOM_UNIVERSIDAD,u.RUT_UNIVERSIDAD,u.DIG_VERIF_UNIVERSIDAD,u.DIRECCION DIRECCION_UNIVERSIDAD
                  FROM PAGARE p LEFT JOIN UNIVERSIDAD u ON u.COD_UNIVERSIDAD=p.COD_UNIVERSIDAD
                  WHERE p.COD_DEUDA=".$deuda.' ORDER BY p.COD_UNIVERSIDAD,p.COD_PAGARE');
        if(!is_array($pagares))throw new RuntimeException('No se pudieron leer los pagares asociados.');
        $cruzados=array();$saldos=array();
        if(count($pagares)>1) {
            $cruzados=$repo->consulta('SELECT COD_UNIVERSIDAD,PORC,MONTO_ACTUALIZADO FROM CRUZADO WHERE COD_DEUDA='.$deuda.' ORDER BY COD_UNIVERSIDAD');
            $saldos=$repo->consulta('SELECT COD_UNIVERSIDAD,SUM(SALDO_CAPITAL) CAPITAL,SUM(SALDO_MULTA) MULTA FROM REPRO_RCS_DEUDA WHERE COD_REPRO_RCS='.$id.' GROUP BY COD_UNIVERSIDAD ORDER BY COD_UNIVERSIDAD');
            if(!is_array($cruzados)||!is_array($saldos))throw new RuntimeException('No se pudo leer la distribucion por universidad.');
        }
        // Validar TODOS antes de dibujar: no entregar un PDF parcial.
        if((int)$marca[0]['N']===0){
            require_once __DIR__.'/PagaresHistoricosCri.php';
            $documentos=PagaresHistoricosCri::preparar($r,$cuotas,$pagares,$cruzados,$saldos);
        }else $documentos=PagaresCri::preparar($r,$cuotas,$pagares,$cruzados,$saldos);
    }
    foreach($documentos as $documento) DocumentosCri::validar($documento['registro'],$documento['cuotas'],$tipo);
    return array('registro'=>$r,'cuotas'=>$cuotas,'documentos'=>$documentos);
    }
}
