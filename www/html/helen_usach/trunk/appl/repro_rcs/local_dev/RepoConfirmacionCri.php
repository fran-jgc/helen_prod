<?php
require_once(dirname(__FILE__).'/RepoCriOracle.php');
class RepoConfirmacionCri extends RepoCriOracle
{
    private $conciliacion = null;
    private $deudaPagada = null;

    public function bloquearRegistro($id)
    {
        // Desarrollo: conservar la proteccion de pagos y del plan.
        $this->ejecutar('LOCK TABLE DEUDA,PLAN_PAGO,ABONO,CRUZADO,REPRO_RCS_DEUDA,REPRO_RCS,CRI_LOCAL_OPERACION IN SHARE ROW EXCLUSIVE MODE NOWAIT');
        $r=$this->consulta("SELECT r.*,TO_CHAR(r.FECHA_REPRO_RCS,'YYYY-MM-DD') FECHA_LOCAL FROM REPRO_RCS r WHERE COD_REPRO_RCS=:id FOR UPDATE NOWAIT",array('id'=>$id));
        if(count($r)!==1)throw new RuntimeException('Reprogramacion inexistente.');
        $m=$this->consulta('SELECT COD_DEUDOR,DATOS_JSON FROM CRI_LOCAL_OPERACION WHERE COD_REPRO_RCS=:id FOR UPDATE NOWAIT',array('id'=>$id));
        if(count($m)!==1||(string)$m[0]['COD_DEUDOR']!==(string)$r[0]['COD_DEUDOR'])throw new RuntimeException('Falta la operacion local asociada al deudor.');
        $copia=json_decode($m[0]['DATOS_JSON'],true);
        if(!is_array($copia))throw new RuntimeException('Copia local ilegible.');
        return array('registro'=>$r[0],'copia'=>$copia);
    }
    private static function unidades($v)
    {
        if(!is_numeric($v)||!is_finite((float)$v))throw new RuntimeException('Importe persistido invalido.');
        return (int)round((float)$v*10000);
    }
    private function mesesDesfasados($fechaRegistro,$fechaPlan)
    {
        if (!is_string($fechaPlan) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$fechaPlan,$partes)
            || !checkdate((int)$partes[2],(int)$partes[3],(int)$partes[1])) {
            return false;
        }
        return substr($fechaRegistro,0,7)!==substr($fechaPlan,0,7);
    }
    public function validarPersistido($datos,$confirmada,$usuario=null)
    {
        $this->conciliacion = null;
        $this->deudaPagada = null;
        $r=$datos['registro'];$p=$datos['copia']['plan'];$id=$r['COD_REPRO_RCS'];$deuda=$r['COD_DEUDA_RCS'];
        if(!isset($p['originales'],$p['plan'],$p['universidades'])||!$p['originales'])throw new RuntimeException('Copia local incompleta.');
        if(!isset($p['version'],$p['fecha'])||!in_array($p['version'],array('CRI-DEV-20261110-1','CRI-FIJA-20261116-1'),true)) {
            throw new RuntimeException('Version o fecha de emision no coincide con la copia local.');
        }
        if ($r['FECHA_LOCAL']!==$p['fecha']) {
            if (!$this->mesesDesfasados($r['FECHA_LOCAL'],$p['fecha'])) {
                throw new RuntimeException('La fecha de emision no coincide con la copia local.');
            }
            $perfiles=$usuario===null?array():$this->consulta(
                "SELECT COD_PERFIL FROM USUARIO WHERE COD_USUARIO=:u AND AUTORIZA_INGRESO='S'",
                array('u'=>$usuario)
            );
            if (count($perfiles)!==1 || (string)$perfiles[0]['COD_PERFIL']!=='1') {
                throw new RuntimeException('Solo el perfil 1 puede confirmar con meses de emision desfasados.');
            }
        }
        $conciliacion = null;
        if ((int)$id===6051 && !$confirmada && $r['FECHA_LOCAL']==='2026-09-24' &&
            $p['fecha']==='2026-11-20') {
            $conciliacion = $this->leerConciliacion6051($r,$p);
        } elseif ((int)$id===6052 && !$confirmada && $r['FECHA_LOCAL']==='2026-09-29' &&
            $p['fecha']==='2026-11-20') {
            $conciliacion = $this->leerConciliacion6052($r,$p);
        }
        if ($conciliacion!==null) {
            foreach ($conciliacion['ficha'] as $clave=>$valor) $p[$clave]=$valor;
            $p['fecha']=$r['FECHA_LOCAL'];
            $p['plan']=$conciliacion['cuotas'];
            $datos['copia']['pagares']=$conciliacion['pagares'];
        }
        foreach(array('PORC_PAGO_INICIAL'=>'porc_pie','PORC_DSCTO_MULTA'=>'porc_descuento','MONTO_PAGO_INICIAL'=>'pie','MONTO_DSCTO_MULTA'=>'descuento','MONTO_A_REPROGRAMAR'=>'capital_ajustado','MONTO_CUOTA'=>'cuota','CANT_CUOTA'=>'cuotas') as $k=>$v){
            if(!isset($p[$v])||self::unidades($r[$k])!==self::unidades($p[$v]))throw new RuntimeException('El registro cambio respecto del calculo local: '.$k);
        }
        $d=$this->consulta('SELECT COD_DEUDOR,COD_TIPO_DEUDA,COD_ESTADO_DEUDA,MONTO_INICIO_COBRO FROM DEUDA WHERE COD_DEUDA=:d',array('d'=>$deuda));
        $montoDeudaEsperado=$conciliacion['inicio_cobro_anterior_utm'] ??
            $conciliacion['monto_deuda_con_intereses_utm'] ?? $p['capital_ajustado'];
        if(count($d)!==1||(string)$d[0]['COD_DEUDOR']!==(string)$r['COD_DEUDOR']||$d[0]['COD_TIPO_DEUDA']!=='CRI'||self::unidades($d[0]['MONTO_INICIO_COBRO'])!==self::unidades($montoDeudaEsperado))throw new RuntimeException('Deuda CRI inconsistente con la operacion local.');
        $estadoDeuda=(int)$d[0]['COD_ESTADO_DEUDA'];
        $deudaPagada=null;
        if ($estadoDeuda!==2) {
            if ($estadoDeuda!==4 || $confirmada || (int)$r['COD_ESTADO_REPRO_RCS']!==1 ||
                $conciliacion!==null || $r['FECHA_LOCAL']!==$p['fecha']) {
                throw new RuntimeException('Deuda CRI inconsistente con la operacion local.');
            }
            $deudaPagada=$this->verificarDeudaPagada($deuda);
        }
        $rd=$this->consulta('SELECT rd.COD_DEUDA,rd.COD_UNIVERSIDAD,rd.SALDO_CAPITAL,rd.SALDO_MULTA,d.COD_DEUDOR,d.COD_ESTADO_DEUDA FROM REPRO_RCS_DEUDA rd JOIN DEUDA d ON d.COD_DEUDA=rd.COD_DEUDA WHERE rd.COD_REPRO_RCS=:id ORDER BY rd.COD_DEUDA,rd.COD_UNIVERSIDAD',array('id'=>$id));
        $originales=$p['originales'];usort($originales,function($a,$b){return ((int)$a['COD_DEUDA']-(int)$b['COD_DEUDA'])?:((int)$a['COD_UNIVERSIDAD']-(int)$b['COD_UNIVERSIDAD']);});
        if(count($rd)!==count($originales))throw new RuntimeException('El detalle de deudas de origen cambio.');
        foreach($rd as $i=>$o){
            foreach(array('COD_DEUDA','COD_UNIVERSIDAD','SALDO_CAPITAL','SALDO_MULTA') as $k)if(self::unidades($o[$k])!==self::unidades($originales[$i][$k]))throw new RuntimeException('El detalle original no coincide con la copia local.');
            if((string)$o['COD_DEUDOR']!==(string)$r['COD_DEUDOR']||(string)$o['COD_DEUDA']===(string)$deuda||(int)$o['COD_ESTADO_DEUDA']!==($confirmada?22:2))throw new RuntimeException('Estado o titular de una deuda original incompatible.');
        }
        $otros=$this->consulta('SELECT COUNT(*) N FROM REPRO_RCS_DEUDA rd JOIN REPRO_RCS r ON r.COD_REPRO_RCS=rd.COD_REPRO_RCS WHERE r.COD_ESTADO_REPRO_RCS=2 AND r.COD_REPRO_RCS<>:id AND rd.COD_DEUDA IN (SELECT COD_DEUDA FROM REPRO_RCS_DEUDA WHERE COD_REPRO_RCS=:id)',array('id'=>$id));
        if((int)$otros[0]['N']!==0)throw new RuntimeException('Una deuda de origen pertenece a otra reprogramacion confirmada.');
        $cuotas=$this->consulta("SELECT NRO_CUOTA,MONTO_CAPITAL,MONTO_INTERES,TO_CHAR(FECHA_VENCTO,'YYYY-MM-DD') FECHA_ISO FROM PLAN_PAGO WHERE COD_DEUDA=:d ORDER BY NRO_CUOTA",array('d'=>$deuda));
        if(count($cuotas)!==count($p['plan'])+1)throw new RuntimeException('Cantidad de cuotas modificada.');
        $esperadas=$p['plan'];array_unshift($esperadas,array('NRO_CUOTA'=>0,'MONTO_CAPITAL'=>$p['pie'],'MONTO_INTERES'=>0,'FECHA_ISO'=>(new DateTime($p['fecha']))->modify('last day of this month')->format('Y-m-d')));
        foreach($cuotas as $i=>$c){
            foreach(array('NRO_CUOTA','MONTO_CAPITAL','MONTO_INTERES') as $k)if(self::unidades($c[$k])!==self::unidades($esperadas[$i][$k]))throw new RuntimeException('El plan de pago cambio desde la emision.');
            if($c['FECHA_ISO']!==$esperadas[$i]['FECHA_ISO'])throw new RuntimeException('Vencimiento de cuota modificado.');
        }
        // Validar con un bloqueo de fila contra actualizaciones concurrentes.
        $pg=$this->consulta('SELECT COD_UNIVERSIDAD,FOLIO_PAGARE,MONTO_MONEDA,MONTO_PESOS FROM PAGARE WHERE COD_DEUDA=:d ORDER BY COD_UNIVERSIDAD FOR UPDATE NOWAIT',array('d'=>$deuda));
        $esperados=$datos['copia']['pagares'];usort($esperados,function($a,$b){return (int)$a['COD_UNIVERSIDAD']-(int)$b['COD_UNIVERSIDAD'];});
        if(count($pg)!==count($esperados))throw new RuntimeException('Cantidad de pagares modificada.');
        foreach($pg as $i=>$pagare){
            foreach(array('COD_UNIVERSIDAD','MONTO_MONEDA','MONTO_PESOS') as $k)if(self::unidades($pagare[$k])!==self::unidades($esperados[$i][$k]))throw new RuntimeException('Los pagares no coinciden con la emision.');
            if((string)$pagare['FOLIO_PAGARE']!==(string)$esperados[$i]['FOLIO_PAGARE'])throw new RuntimeException('Folio de pagare modificado.');
        }
        $this->conciliacion=$conciliacion;
        $this->deudaPagada=$deudaPagada;
    }
    private function verificarDeudaPagada($deuda)
    {
        $parametros=array('d'=>$deuda);
        $this->ejecutar('LOCK TABLE ABONO_FICTICIO IN SHARE MODE NOWAIT');
        $cuotas=$this->consulta("SELECT P.NRO_CUOTA,P.COD_ESTADO_PLAN_PAGO,
            P.MONTO_CAPITAL+P.MONTO_INTERES TOTAL_UTM,
            f_pp_saldo_plan_pago(P.COD_PLAN_PAGO,SYSDATE) SALDO_UTM
            FROM PLAN_PAGO P WHERE P.COD_DEUDA=:d ORDER BY P.NRO_CUOTA",$parametros);
        $abonos=$this->consulta("SELECT P.NRO_CUOTA,A.COD_ABONO,A.MONTO_MONEDA,A.MONTO_PESOS,
            TO_CHAR(A.FECHA_ABONO,'YYYY-MM-DD') FECHA
            FROM ABONO A JOIN PLAN_PAGO P ON P.COD_PLAN_PAGO=A.COD_PLAN_PAGO AND P.COD_DEUDA=A.COD_DEUDA
            WHERE P.COD_DEUDA=:d AND A.COD_ESTADO_PAGO=1 ORDER BY P.NRO_CUOTA,A.COD_ABONO",$parametros);
        $complementos=$this->consulta("SELECT P.NRO_CUOTA,F.COD_ABONO_FICTICIO,F.COD_ABONO,F.MONTO_PESOS,
            TO_CHAR(F.FECHA_ABONO,'YYYY-MM-DD') FECHA,
            ROUND(F.MONTO_PESOS/NULLIF(f_mon_get_valor_moneda(3,F.FECHA_ABONO),0),4) MONTO_UTM
            FROM ABONO_FICTICIO F JOIN ABONO A ON A.COD_ABONO=F.COD_ABONO
            AND A.COD_DEUDA=F.COD_DEUDA AND A.COD_PLAN_PAGO=F.COD_PLAN_PAGO
            JOIN PLAN_PAGO P ON P.COD_PLAN_PAGO=A.COD_PLAN_PAGO AND P.COD_DEUDA=A.COD_DEUDA
            WHERE P.COD_DEUDA=:d AND A.COD_ESTADO_PAGO=1 ORDER BY P.NRO_CUOTA,F.COD_ABONO_FICTICIO",$parametros);
        if (!$cuotas || !$abonos) {
            throw new RuntimeException('La deuda cancelada no tiene cuotas o abonos vigentes para verificar el pago.');
        }
        $pagado=array();
        $abonoVigente=array();
        foreach ($abonos as $abono) {
            $numero=(int)$abono['NRO_CUOTA'];
            $monto=self::unidades($abono['MONTO_MONEDA']);
            $pagado[$numero]=($pagado[$numero] ?? 0)+$monto;
            if ($monto>0) $abonoVigente[$numero]=true;
        }
        foreach ($complementos as $complemento) {
            $numero=(int)$complemento['NRO_CUOTA'];
            $pagado[$numero]=($pagado[$numero] ?? 0)+self::unidades($complemento['MONTO_UTM']);
        }
        foreach ($cuotas as $cuota) {
            $numero=(int)$cuota['NRO_CUOTA'];
            $total=self::unidades($cuota['TOTAL_UTM']);
            if ((int)$cuota['COD_ESTADO_PLAN_PAGO']!==3 || self::unidades($cuota['SALDO_UTM'])!==0 ||
                ($total>0 && (empty($abonoVigente[$numero]) || ($pagado[$numero] ?? 0)<$total))) {
                throw new RuntimeException('La cuota '.$numero.' de la deuda cancelada no tiene el pago completo verificado.');
            }
        }
        return array('cod_deuda'=>(int)$deuda,'estado_deuda_conservado'=>4,
            'abonos'=>$abonos,'complementos'=>$complementos);
    }
    private function leerConciliacion6052($r,$plan)
    {
        if ((int)$r['NRO_REPRO_RCS']!==400012 || (int)$r['COD_DEUDA_RCS']!==21038690 ||
            (int)$r['COD_ESTADO_REPRO_RCS']!==1 || $plan['version']!=='CRI-FIJA-20261116-1' ||
            self::unidades($plan['capital_ajustado'])!==462597) {
            throw new RuntimeException('La repro 6052 no coincide con la conciliacion revisada.');
        }
        $abono=$this->consulta("SELECT A.MONTO_PESOS,A.COD_ESTADO_PAGO,
            TO_CHAR(A.FECHA_ABONO,'YYYY-MM-DD') FECHA, F.MONTO_PESOS COMPLEMENTO,
            TO_CHAR(F.FECHA_ABONO,'YYYY-MM-DD') FECHA_COMPLEMENTO
            FROM ABONO A JOIN ABONO_FICTICIO F ON F.COD_ABONO=A.COD_ABONO
            AND F.COD_DEUDA=A.COD_DEUDA AND F.COD_PLAN_PAGO=A.COD_PLAN_PAGO
            JOIN PLAN_PAGO P ON P.COD_PLAN_PAGO=A.COD_PLAN_PAGO AND P.COD_DEUDA=A.COD_DEUDA
            WHERE A.COD_ABONO=31370169 AND F.COD_ABONO_FICTICIO=470035
              AND P.COD_DEUDA=21038690 AND P.COD_PLAN_PAGO=1706733 AND P.NRO_CUOTA=0
            FOR UPDATE OF F.MONTO_PESOS NOWAIT");
        if (count($abono)!==1 || (int)$abono[0]['COD_ESTADO_PAGO']!==1 ||
            (float)$abono[0]['MONTO_PESOS']!==5756098.0 || (float)$abono[0]['COMPLEMENTO']!==1029354.0 ||
            $abono[0]['FECHA']!=='2026-09-25' || $abono[0]['FECHA_COMPLEMENTO']!=='2026-09-25') {
            throw new RuntimeException('El abono o el complemento de la repro 6052 cambio.');
        }
        $pagares=$this->consulta('SELECT COD_UNIVERSIDAD,FOLIO_PAGARE,MONTO_MONEDA,MONTO_PESOS
            FROM PAGARE WHERE COD_DEUDA=21038690 ORDER BY COD_UNIVERSIDAD FOR UPDATE NOWAIT');
        $folios=array_map(function($folio){
            $folio=(string)$folio;
            return substr($folio,-2)==="\r\n"?substr($folio,0,-2):$folio;
        },array_column($pagares,'FOLIO_PAGARE'));
        if ($folios!==array('0620260601255','2020260601255')) {
            throw new RuntimeException('Los folios de la repro 6052 difieren de los documentos revisados.');
        }
        if (array_map('intval',array_column($pagares,'COD_UNIVERSIDAD'))!==array(6,20) ||
            self::unidades(array_sum(array_column($pagares,'MONTO_MONEDA')))!==247260) {
            throw new RuntimeException('Los pagares de la repro 6052 difieren de los revisados.');
        }
        $cuotas=array();
        foreach (array(array(4.7514,.4945),array(4.8464,.3995),array(4.9433,.3026),
            array(5.0422,.2037),array(5.1430,.1029)) as $i=>$montos) {
            $cuotas[]=array('NRO_CUOTA'=>$i+1,'MONTO_CAPITAL'=>$montos[0],
                'MONTO_INTERES'=>$montos[1],'FECHA_ISO'=>(2027+$i).'-12-31');
        }
        return array('ficha'=>array('pie'=>94.609,'porc_pie'=>100,'descuento'=>98.905,
            'porc_descuento'=>80,'capital_ajustado'=>24.726,'cuota'=>5.2459,'cuotas'=>5),
            'cuotas'=>$cuotas,'pagares'=>$pagares,'inicio_cobro_anterior_utm'=>46.2597,
            'inicio_cobro_nuevo_utm'=>24.726,'capital_documentos_utm'=>24.7263,
            'saldo_cuotas_utm'=>26.2295,'utm_emision_pesos'=>71721,
            'abono'=>array('codigo'=>31370169,'fecha'=>'2026-09-25','monto_pesos'=>5756098),
            'complemento'=>array('codigo'=>470035,'fecha'=>'2026-09-25','monto_pesos'=>1029354));
    }
    private function leerConciliacion6051($r,$plan)
    {
        if ((int)$r['NRO_REPRO_RCS']!==400011 || (int)$r['COD_DEUDA_RCS']!==21038689 ||
            (int)$r['COD_ESTADO_REPRO_RCS']!==1 || $plan['version']!=='CRI-FIJA-20261116-1') {
            throw new RuntimeException('La repro 6051 no coincide con el caso de conciliacion.');
        }
        $campos=array('pie'=>array('MONTO_PAGO_INICIAL',299.9210),'porc_pie'=>array('PORC_PAGO_INICIAL',100),
            'descuento'=>array('MONTO_DSCTO_MULTA',209.4890),'porc_descuento'=>array('PORC_DSCTO_MULTA',80),
            'capital_ajustado'=>array('MONTO_A_REPROGRAMAR',52.3720),'cuota'=>array('MONTO_CUOTA',26.9742),
            'cuotas'=>array('CANT_CUOTA',2));
        $ficha=array();
        foreach ($campos as $clave=>$campo) {
            if (self::unidades($r[$campo[0]])!==self::unidades($campo[1])) {
                throw new RuntimeException('Cambio un valor revisado de la repro 6051: '.$campo[0]);
            }
            $ficha[$clave]=$campo[1];
        }
        // La validación general contrasta estos valores con las filas y los vencimientos reales.
        $cuotas=array(
            array('NRO_CUOTA'=>1,'MONTO_CAPITAL'=>25.9268,'MONTO_INTERES'=>1.0474,'FECHA_ISO'=>'2027-12-31'),
            array('NRO_CUOTA'=>2,'MONTO_CAPITAL'=>26.4453,'MONTO_INTERES'=>0.5289,'FECHA_ISO'=>'2028-12-31')
        );
        $pagares=array(
            array('COD_UNIVERSIDAD'=>6,'FOLIO_PAGARE'=>'0620262401253','MONTO_MONEDA'=>8.883,'MONTO_PESOS'=>637105),
            array('COD_UNIVERSIDAD'=>24,'FOLIO_PAGARE'=>'2420262401253','MONTO_MONEDA'=>43.489,'MONTO_PESOS'=>3119082)
        );
        $abono=$this->consulta("SELECT A.MONTO_PESOS,TO_CHAR(A.FECHA_ABONO,'YYYY-MM-DD') FECHA
            FROM ABONO A JOIN PLAN_PAGO P ON P.COD_PLAN_PAGO=A.COD_PLAN_PAGO AND P.COD_DEUDA=A.COD_DEUDA
            WHERE P.COD_DEUDA=21038689 AND P.NRO_CUOTA=0 AND A.COD_ABONO=31370168");
        if (count($abono)!==1 || (float)$abono[0]['MONTO_PESOS']!==3648203.0 || $abono[0]['FECHA']!=='2026-09-25') {
            throw new RuntimeException('El abono historico de la repro 6051 cambio.');
        }
        return array('ficha'=>$ficha,'cuotas'=>$cuotas,'pagares'=>$pagares,
            'monto_deuda_con_intereses_utm'=>53.9484,'utm_emision_pesos'=>71721,
            'abono'=>array('codigo'=>31370168,'fecha'=>'2026-09-25','monto_pesos'=>3648203));
    }
    public function aplicar($datos,$usuario,$recibido,$obs)
    {
        $r=$datos['registro'];$id=$r['COD_REPRO_RCS'];$copia=$datos['copia'];
        if ((int)$id===6052 && isset($this->conciliacion['inicio_cobro_nuevo_utm'])) {
            $n=$this->ejecutarAfectadas("UPDATE DEUDA SET MONTO_INICIO_COBRO=:nuevo
                WHERE COD_DEUDA=21038690 AND COD_DEUDOR=:d AND COD_TIPO_DEUDA='CRI'
                  AND COD_ESTADO_DEUDA=2 AND MONTO_INICIO_COBRO=:anterior",
                array('nuevo'=>$this->conciliacion['inicio_cobro_nuevo_utm'],
                    'anterior'=>$this->conciliacion['inicio_cobro_anterior_utm'],'d'=>$r['COD_DEUDOR']));
            $verificacion=$this->consulta("SELECT MONTO_INICIO_COBRO,
                f_deuda_saldo_total(COD_DEUDA,SYSDATE) SALDO FROM DEUDA WHERE COD_DEUDA=21038690");
            if ($n!==1 || count($verificacion)!==1 ||
                self::unidades($verificacion[0]['MONTO_INICIO_COBRO'])!==247260 ||
                self::unidades($verificacion[0]['SALDO'])!==262295) {
                throw new RuntimeException('No se pudo verificar la correccion de la deuda de la repro 6052.');
            }
        }
        $ids=array_unique(array_column($copia['plan']['originales'],'COD_DEUDA'));
        $n=$this->ejecutarAfectadas('UPDATE DEUDA SET COD_ESTADO_DEUDA=22 WHERE COD_DEUDOR=:d AND COD_ESTADO_DEUDA=2 AND COD_DEUDA IN (SELECT COD_DEUDA FROM REPRO_RCS_DEUDA WHERE COD_REPRO_RCS=:id)',array('d'=>$r['COD_DEUDOR'],'id'=>$id));
        if($n!==count($ids))throw new RuntimeException('No se actualizaron todas las deudas de origen.');
        $n=$this->ejecutarAfectadas("UPDATE REPRO_RCS SET COD_ESTADO_REPRO_RCS=2,OBS=:obs,
            FECHA_RECIBIDO_DOCTO=CASE WHEN RECIBIDO_DOCTO='N' AND :rec='S' THEN SYSDATE ELSE FECHA_RECIBIDO_DOCTO END,
            USUARIO_RECIBIDO_DOCTO=CASE WHEN RECIBIDO_DOCTO='N' AND :rec='S' THEN CAST(:u AS NUMBER) ELSE USUARIO_RECIBIDO_DOCTO END,
            RECIBIDO_DOCTO=:rec WHERE COD_REPRO_RCS=:id AND COD_ESTADO_REPRO_RCS=1",array('obs'=>$obs,'rec'=>$recibido,'u'=>$usuario,'id'=>$id));
        if($n!==1)throw new RuntimeException('La reprogramacion cambio mientras se confirmaba.');
        $fecha=$this->consulta("SELECT TO_CHAR(SYSDATE,'YYYY-MM-DD HH24:MI:SS') FECHA FROM DUAL")[0]['FECHA'];
        $copia['confirmacion_local']=array('version'=>'CRI-CONF-20261110-1','usuario'=>$usuario,'fecha'=>$fecha,'estado_anterior'=>1,'estado_nuevo'=>2,'deudas_origen'=>$ids,'estado_deuda_anterior'=>2,'estado_deuda_nuevo'=>22,'recibido_anterior'=>$r['RECIBIDO_DOCTO'],'recibido_nuevo'=>$recibido,'obs'=>$obs);
        if ($this->mesesDesfasados($r['FECHA_LOCAL'],$copia['plan']['fecha'])) {
            $copia['confirmacion_local']['excepcion_fecha_emision']=array(
                'fecha_registro'=>$r['FECHA_LOCAL'],
                'fecha_plan'=>$copia['plan']['fecha']
            );
        }
        if (in_array((int)$id,array(6051,6052),true) && $this->conciliacion!==null) {
            $copia['confirmacion_local']['conciliacion_'.$id]=$this->conciliacion;
        }
        if ($this->deudaPagada!==null && (int)$r['COD_DEUDA_RCS']===$this->deudaPagada['cod_deuda']) {
            $copia['confirmacion_local']['deuda_cri_pagada']=$this->deudaPagada;
        }
        $json=json_encode($copia,JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if($json===false)throw new RuntimeException('No se pudo conservar la auditoria de confirmacion.');
        $this->actualizarCopia($id,$json);
    }
}
