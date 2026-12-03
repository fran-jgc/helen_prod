<?php
require_once(dirname(__FILE__).'/TriggersCriLocal.php');
require_once(dirname(__FILE__).'/UniversidadesCri.php');
/** Conexion dedicada: ningun EXECUTE_SP legado ni autocommit intermedio. */
class RepoCriOracle
{
    private $conn;
    public function __construct()
    {
        if(!function_exists('oci_new_connect'))throw new RuntimeException('OCI8 no disponible.');
        $this->conn=@oci_new_connect(K_USER,K_PASS,K_SERVER,'AL32UTF8');
        if(!$this->conn)throw new RuntimeException('No se pudo abrir la conexion local dedicada.');
        $this->ejecutar("ALTER SESSION SET NLS_NUMERIC_CHARACTERS='.,'");
    }
    public function __destruct(){if($this->conn){@oci_rollback($this->conn);@oci_close($this->conn);}}
    private function error($stmt=null)
    {
        $e=oci_error($stmt?:$this->conn);
        // No incluir SQL ni valores personales en los mensajes al navegador.
        $codigo=(int)($e['code'] ?? 0);
        throw new RuntimeException('Operacion Oracle no completada (ORA-'.str_pad((string)$codigo,5,'0',STR_PAD_LEFT).'). Revisar logs del servidor.',$codigo);
    }
    public static function reintentarBloqueo(callable $operacion)
    {
        for ($intento=1;;$intento++) {
            try {
                return $operacion();
            } catch (RuntimeException $e) {
                if ($e->getCode()!==54) throw $e;
                if ($intento===3) {
                    throw new RuntimeException('La reprogramación está temporalmente bloqueada por otra operación. Intenta nuevamente en unos segundos.',54,$e);
                }
                usleep(200000*$intento + mt_rand(0,50000));
            }
        }
    }
    private function sentencia($sql,$params)
    {
        $st=@oci_parse($this->conn,$sql);if(!$st)$this->error();
        foreach($params as $k=>&$v){
            if(!@oci_bind_by_name($st,':'.$k,$v,-1)){$this->error($st);}
        }unset($v);
        if(!@oci_execute($st,OCI_NO_AUTO_COMMIT)){
            $e=oci_error($st);error_log('CRI_LOCAL ORA-'.(isset($e['code'])?$e['code']:0).' '.(isset($e['message'])?$e['message']:''));
            $this->error($st);
        }
        return $st;
    }
    public function consulta($sql,$params=array())
    {
        $st=$this->sentencia($sql,$params);$rows=array();
        while(($r=oci_fetch_array($st,OCI_ASSOC|OCI_RETURN_NULLS|OCI_RETURN_LOBS))!==false)$rows[]=$r;
        oci_free_statement($st);return $rows;
    }
    public function ejecutar($sql,$params=array()){$st=$this->sentencia($sql,$params);oci_free_statement($st);}
    public function ejecutarAfectadas($sql,$params=array())
    {
        $st=$this->sentencia($sql,$params);$n=oci_num_rows($st);oci_free_statement($st);return $n;
    }
    public function actualizarCopia($id,$json)
    {
        $st=@oci_parse($this->conn,'UPDATE CRI_LOCAL_OPERACION SET DATOS_JSON=:j WHERE COD_REPRO_RCS=:id');
        if(!$st)$this->error();
        $lob=oci_new_descriptor($this->conn,OCI_D_LOB);
        if(!$lob||!$lob->writeTemporary($json,OCI_TEMP_CLOB)){
            if($lob)$lob->free();oci_free_statement($st);throw new RuntimeException('No se pudo escribir la auditoria local.');
        }
        try{
            if(!oci_bind_by_name($st,':id',$id)||!oci_bind_by_name($st,':j',$lob,-1,OCI_B_CLOB))$this->error($st);
            if(!@oci_execute($st,OCI_NO_AUTO_COMMIT))$this->error($st);
            if(oci_num_rows($st)!==1)throw new RuntimeException('No se actualizo una unica copia de auditoria.');
        }finally{$lob->free();oci_free_statement($st);}
    }
    public function identidad()
    {
        return $this->consulta("SELECT SYS_CONTEXT('USERENV','SERVER_HOST') HOST_BD,SYS_CONTEXT('USERENV','DB_NAME') NOMBRE_BD,USER ESQUEMA,TO_CHAR(SYSDATE,'YYYY-MM-DD') HOY FROM DUAL")[0];
    }
    public function preflight()
    {
        $seq=$this->consulta("SELECT SEQUENCE_NAME FROM USER_SEQUENCES WHERE SEQUENCE_NAME IN ('DEUDA_SQ','REPRO_RCS_SQ','PLAN_PAGO_SQ','REPRO_RCS_DEUDA_SQ','PAGARE_SQ','CRUZADO_SQ','BOLETA_SQ','SUB_BOLETA_SQ','CRI_LOCAL_17BIS_SQ')");
        if(count($seq)!==9)throw new RuntimeException('Faltan secuencias. Ejecutar instalacion Oracle y revisar preflight.');
        $this->consulta('SELECT REQUEST_ID,COD_REPRO_RCS,COD_DEUDOR,COD_USUARIO,REGLA_VERSION,DATOS_JSON FROM CRI_LOCAL_OPERACION WHERE 1=0');
        $tr=$this->consulta("SELECT TRIGGER_NAME,TABLE_NAME,TRIGGER_TYPE,TRIGGERING_EVENT FROM USER_TRIGGERS WHERE STATUS='ENABLED' AND TABLE_NAME IN ('DEUDA','REPRO_RCS','PLAN_PAGO','REPRO_RCS_DEUDA','PAGARE','CRUZADO','BOLETA','SUB_BOLETA','CRI_LOCAL_OPERACION')");
        $fuentes=array();
        foreach($tr as $t){
            $filas=$this->consulta("SELECT TEXT FROM USER_SOURCE WHERE NAME=:n AND TYPE='TRIGGER' ORDER BY LINE",array('n'=>$t['TRIGGER_NAME']));
            $texto='';foreach($filas as $f)$texto.=$f['TEXT'];
            $fuentes[$t['TRIGGER_NAME']]=$texto;
        }
        TriggersCriLocal::validar($tr,$fuentes);
    }
    public function iniciar()
    {
        $this->rollback();
        // Leer datos vigentes una vez adquiridos los bloqueos explicitos de escritura.
        // SERIALIZABLE conserva una foto anterior al bloqueo y puede abortar con ORA-08177.
        $this->ejecutar('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    public function bloquear($deudor)
    {
        // Solo desarrollo. Bloqueo breve global para no calcular mientras ingresan pagos.
        $this->ejecutar('LOCK TABLE DEUDA, PLAN_PAGO, ABONO, CRUZADO IN SHARE ROW EXCLUSIVE MODE NOWAIT');
        $r=$this->consulta('SELECT COD_DEUDOR FROM DEUDOR WHERE COD_DEUDOR=:d FOR UPDATE NOWAIT',array('d'=>$deudor));
        if(count($r)!==1)throw new RuntimeException('Deudor inexistente.');
    }
    public function leerSolicitud($token)
    {
        $r=$this->consulta('SELECT o.COD_REPRO_RCS,o.COD_DEUDOR,o.COD_USUARIO,r.NRO_REPRO_RCS,r.COD_ESTADO_REPRO_RCS FROM CRI_LOCAL_OPERACION o JOIN REPRO_RCS r ON r.COD_REPRO_RCS=o.COD_REPRO_RCS WHERE o.REQUEST_ID=:t',array('t'=>$token));
        return $r?$r[0]:null;
    }
    public function contexto($deudor)
    {
        $r=$this->consulta("SELECT f_repro_rcs_es_candidato(:d,'INPUT_DEUDOR') CANDIDATO,
             f_mon_get_valor_moneda(3,SYSDATE) UTM,f_get_parametro(2) CARTERA,f_get_parametro(3) UNIVERSIDAD,
             f_get_constante('K_EST_PAGARE_VIG') ESTADO_PAGARE,
             (SELECT COUNT(*) FROM REPRO_RCS WHERE COD_DEUDOR=:d AND COD_ESTADO_REPRO_RCS<>3) EXISTENTES
             FROM DUAL",array('d'=>$deudor))[0];
        if($r['CANDIDATO']!=='S'||(int)$r['EXISTENTES']!==0)throw new RuntimeException('El deudor no es candidato disponible para una nueva reprogramacion.');
        foreach(array('UTM','CARTERA','UNIVERSIDAD','ESTADO_PAGARE') as $k)if(!is_numeric($r[$k])||(float)$r[$k]<=0)throw new RuntimeException('Falta parametro local: '.$k);
        $dup=$this->consulta('SELECT c.COD_UNIVERSIDAD FROM CRUZADO c JOIN DEUDA d ON d.COD_DEUDA=c.COD_DEUDA WHERE d.COD_DEUDOR=:d GROUP BY c.COD_DEUDA,c.COD_UNIVERSIDAD HAVING COUNT(*)>1',array('d'=>$deudor));
        if($dup)throw new RuntimeException('El deudor tiene distribuciones CRUZADO duplicadas.');
        // Mismo filtro y concepto de saldo del selector de deudas legado USACH.
        $sql="SELECT da.COD_DEUDA,NVL(cr.COD_UNIVERSIDAD,da.COD_UNIVERSIDAD) COD_UNIVERSIDAD,
          ROUND(SUM(f_pp_saldo_capital(p.COD_PLAN_PAGO,SYSDATE)+
            CASE WHEN p.COD_CONCEPTO_COBRO=11 AND p.ANO_COBRO>TO_CHAR(SYSDATE,'YYYY') THEN 0
                 ELSE f_pp_saldo_interes_normal(p.COD_PLAN_PAGO,SYSDATE) END)*NVL(cr.PORC,100)/100,4) SALDO_CAPITAL,
          ROUND(SUM(f_pp_saldo_multa(p.COD_PLAN_PAGO,SYSDATE))*NVL(cr.PORC,100)/100,4) SALDO_MULTA
          FROM DEUDA da JOIN TIPO_DEUDA t ON t.COD_TIPO_DEUDA=da.COD_TIPO_DEUDA
          JOIN PLAN_PAGO p ON p.COD_DEUDA=da.COD_DEUDA LEFT JOIN CRUZADO cr ON cr.COD_DEUDA=da.COD_DEUDA
          WHERE da.COD_DEUDOR=:d AND da.COD_ESTADO_DEUDA=2 AND t.COD_FAMILIA_DEUDA=1
          AND da.COD_TIPO_DEUDA NOT IN ('CSR','CRPI','CR12','CFR','CRI')
          AND (SELECT NVL(SUM(f_pp_saldo_mora(pp.COD_PLAN_PAGO,SYSDATE)),0) FROM PLAN_PAGO pp
               WHERE pp.COD_DEUDA=da.COD_DEUDA AND pp.FECHA_VENCTO<ADD_MONTHS(SYSDATE,-18))>0
          GROUP BY da.COD_DEUDA,da.COD_UNIVERSIDAD,cr.COD_UNIVERSIDAD,cr.PORC
          ORDER BY da.COD_DEUDA,NVL(cr.COD_UNIVERSIDAD,da.COD_UNIVERSIDAD)";
        $r['DEUDAS']=$this->consulta($sql,array('d'=>$deudor));
        foreach(array_unique(array_column($r['DEUDAS'],'COD_UNIVERSIDAD')) as $u){
            $universidad=$this->consulta('SELECT COD_UNIVERSIDAD,NOM_UNIVERSIDAD,RUT_UNIVERSIDAD,DIG_VERIF_UNIVERSIDAD,DIRECCION DIRECCION_UNIVERSIDAD FROM UNIVERSIDAD WHERE COD_UNIVERSIDAD=:u',array('u'=>$u));
            if(count($universidad)!==1)throw new RuntimeException('Falta universidad en el catalogo: '.$u);
            UniversidadesCri::beneficiario($universidad[0]);
        }
        return $r;
    }
    private function id($seq)
    {
        $permitidas=array('DEUDA_SQ','REPRO_RCS_SQ','PLAN_PAGO_SQ','REPRO_RCS_DEUDA_SQ','PAGARE_SQ','CRUZADO_SQ','BOLETA_SQ','SUB_BOLETA_SQ','CRI_LOCAL_17BIS_SQ');
        if(!in_array($seq,$permitidas,true))throw new RuntimeException('Secuencia no permitida.');
        return $this->consulta('SELECT '.$seq.'.NEXTVAL ID FROM DUAL')[0]['ID'];
    }
    public function persistir($token,$deudor,$usuario,$obs,$p,$ctx)
    {
        $deuda=$this->id('DEUDA_SQ');$repro=$this->id('REPRO_RCS_SQ');$nro=(int)$this->id('CRI_LOCAL_17BIS_SQ');
        $colision=$this->consulta('SELECT COD_REPRO_RCS FROM REPRO_RCS WHERE NRO_REPRO_RCS=:n',array('n'=>$nro));
        if($colision)throw new RuntimeException('Numero local ya utilizado. Revisar rango reservado.');
        $fecha=$p['fecha'];
        $this->ejecutar("INSERT INTO DEUDA(COD_DEUDA,COD_DEUDOR,COD_TIPO_DEUDA,COD_UNIVERSIDAD,COD_CARTERA,COD_ESTADO_DEUDA,CANT_CUOTA,FECHA_INICIO_COBRO,MONTO_INICIO_COBRO)
           VALUES(:id,:d,'CRI',:u,:c,2,:n,TO_DATE(:f,'YYYY-MM-DD'),:m)",array('id'=>$deuda,'d'=>$deudor,'u'=>$ctx['UNIVERSIDAD'],'c'=>$ctx['CARTERA'],'n'=>$p['cuotas'],'f'=>$fecha,'m'=>$p['capital_ajustado']));
        $this->ejecutar("INSERT INTO REPRO_RCS(COD_REPRO_RCS,COD_ESTADO_REPRO_RCS,FECHA_REPRO_RCS,COD_USUARIO,COD_DEUDOR,COD_DEUDA_RCS,PORC_PAGO_INICIAL,MONTO_PAGO_INICIAL,CANT_CUOTA,PORC_DSCTO_MULTA,MONTO_DSCTO_MULTA,MONTO_A_REPROGRAMAR,MONTO_CUOTA,OBS,ORIGEN,NRO_REPRO_RCS,RECIBIDO_DOCTO)
          VALUES(:id,1,TO_DATE(:f,'YYYY-MM-DD'),:actor,:d,:deuda,:pp,:pie,:n,:pd,:ds,:saldo,:cuota,:obs,'HELEN',:nro,'N')",
          array('id'=>$repro,'f'=>$fecha,'actor'=>$usuario,'d'=>$deudor,'deuda'=>$deuda,'pp'=>$p['porc_pie'],'pie'=>$p['pie'],'n'=>$p['cuotas'],'pd'=>$p['porc_descuento'],'ds'=>$p['descuento'],'saldo'=>$p['capital_ajustado'],'cuota'=>$p['cuota'],'obs'=>$obs,'nro'=>$nro));
        foreach($p['originales'] as $o)$this->ejecutar('INSERT INTO REPRO_RCS_DEUDA(COD_REPRO_RCS_DEUDA,COD_REPRO_RCS,COD_DEUDA,COD_UNIVERSIDAD,SALDO_CAPITAL,SALDO_MULTA) VALUES(:id,:r,:d,:u,:c,:m)',array('id'=>$this->id('REPRO_RCS_DEUDA_SQ'),'r'=>$repro,'d'=>$o['COD_DEUDA'],'u'=>$o['COD_UNIVERSIDAD'],'c'=>$o['SALDO_CAPITAL'],'m'=>$o['SALDO_MULTA']));
        $pp0=$this->id('PLAN_PAGO_SQ');$vence=(new DateTime($fecha))->modify('last day of this month')->format('Y-m-d');
        $this->insertarCuota($pp0,$deuda,0,(int)substr($fecha,0,4),$p['pie'],0,$vence);
        foreach($p['plan'] as $cuota)$this->insertarCuota($this->id('PLAN_PAGO_SQ'),$deuda,$cuota['NRO_CUOTA'],$cuota['ANO_COBRO'],$cuota['MONTO_CAPITAL'],$cuota['MONTO_INTERES'],$cuota['FECHA_ISO']);
        $pagares=array();$cruzados=array();
        foreach($p['universidades'] as $u){
            $folio=PlanCriLocal::folio($u['COD_UNIVERSIDAD'],$fecha,$nro);
            $this->ejecutar("INSERT INTO PAGARE(COD_PAGARE,FOLIO_PAGARE,FECHA_PAGARE,COD_DEUDA,MONTO_MONEDA,MONTO_PESOS,COD_ESTADO_PAGARE,COD_UNIVERSIDAD) VALUES(:id,:folio,TO_DATE(:f,'YYYY-MM-DD'),:d,:m,:pesos,:e,:u)",array('id'=>$this->id('PAGARE_SQ'),'folio'=>$folio,'f'=>$fecha,'d'=>$deuda,'m'=>$u['MONTO_MONEDA'],'pesos'=>$u['MONTO_PESOS'],'e'=>$ctx['ESTADO_PAGARE'],'u'=>$u['COD_UNIVERSIDAD']));
            if(count($p['universidades'])>1){
                $this->ejecutar("INSERT INTO CRUZADO(COD_CRUZADO,COD_DEUDA,COD_UNIVERSIDAD,MONTO_ACTUALIZADO,PORC,FECHA_CONSOLIDACION) VALUES(:id,:d,:u,:m,:p,TO_DATE(:f,'YYYY-MM-DD'))",array('id'=>$this->id('CRUZADO_SQ'),'d'=>$deuda,'u'=>$u['COD_UNIVERSIDAD'],'m'=>$u['CAPITAL']+$u['MULTA'],'p'=>$u['PORC'],'f'=>$fecha));
                $cruzados[]=array('COD_UNIVERSIDAD'=>$u['COD_UNIVERSIDAD'],'PORC'=>$u['PORC']);
            }
            $universidad=$this->consulta('SELECT COD_UNIVERSIDAD,NOM_UNIVERSIDAD,RUT_UNIVERSIDAD,DIG_VERIF_UNIVERSIDAD,DIRECCION DIRECCION_UNIVERSIDAD FROM UNIVERSIDAD WHERE COD_UNIVERSIDAD=:u',array('u'=>$u['COD_UNIVERSIDAD']));
            if(count($universidad)!==1)throw new RuntimeException('Falta universidad para el pagare.');
            $pagares[]=array_merge($universidad[0],array('FOLIO_PAGARE'=>$folio,'MONTO_MONEDA'=>$u['MONTO_MONEDA'],'MONTO_PESOS'=>$u['MONTO_PESOS']));
        }
        $boleta=$this->id('BOLETA_SQ');$pesos=round($p['pie']*$p['utm']);
        $this->ejecutar("INSERT INTO BOLETA(COD_BOLETA,FECHA_BOLETA,COD_USUARIO,COD_DEUDA,COD_PLAN_PAGO,MONTO_CAPITAL,MONTO_INTERES,MONTO_MULTA,MONTO_MONEDA,MONTO_PESOS,DSCTO_CAPITAL,DSCTO_INTERES,DSCTO_MULTA,DSCTO_PESOS,FECHA_PRIMERA_CUOTA,CANT,CARTERA_CONOCIDA)
            VALUES(:id,SYSDATE,:actor,:d,:pp,:pie,0,0,:pie,:pesos,0,0,0,0,TO_DATE(:v,'YYYY-MM-DD')+86399/86400,1,'N')",array('id'=>$boleta,'actor'=>$usuario,'d'=>$deuda,'pp'=>$pp0,'pie'=>$p['pie'],'pesos'=>$pesos,'v'=>$vence));
        $this->ejecutar("INSERT INTO SUB_BOLETA(COD_SUB_BOLETA,COD_BOLETA,NRO_SUB_BOLETA,FECHA_VENCTO,MONTO_CAPITAL,MONTO_INTERES,MONTO_MULTA,COD_COMPONENTE_DEUDA) VALUES(:id,:b,1,TO_DATE(:v,'YYYY-MM-DD')+86399/86400,:pie,0,0,3)",array('id'=>$this->id('SUB_BOLETA_SQ'),'b'=>$boleta,'v'=>$vence,'pie'=>$p['pie']));
        // Verificar la misma preparacion usada por el generador ANTES del COMMIT.
        $persona=$this->consulta("SELECT d.RUT,d.DIG_VERIF,TRIM(d.NOMBRE||' '||d.APELLIDO_PATERNO||' '||d.APELLIDO_MATERNO) NOMBRE_COMPLETO,
             di.DIRECCION,co.NOM_COMUNA,ci.NOM_CIUDAD,di.TELEFONO,di.CELULAR,di.EMAIL
             FROM DEUDOR d LEFT JOIN DIRECCION di ON di.COD_DEUDOR=d.COD_DEUDOR AND di.COD_DIRECCION=f_get_direccion_deudor(d.COD_DEUDOR,'P')
             LEFT JOIN COMUNA co ON co.COD_COMUNA=di.COD_COMUNA LEFT JOIN CIUDAD ci ON ci.COD_CIUDAD=di.COD_CIUDAD WHERE d.COD_DEUDOR=:d",array('d'=>$deudor));
        if(count($persona)!==1)throw new RuntimeException('Datos personales incompletos.');
        $r=array_merge($persona[0],array('COD_REPRO_RCS'=>$repro,'NRO_REPRO_RCS'=>$nro,'FECHA'=>(new DateTime($fecha))->format('d/m/Y'),'COD_ESTADO_REPRO_RCS'=>1,'CANT_CUOTA'=>$p['cuotas'],
            'CAPITAL'=>$p['capital'],'MULTA'=>$p['multa'],'MONTO_PAGO_INICIAL'=>$p['pie'],'PORC_PAGO_INICIAL'=>$p['porc_pie'],'MONTO_DSCTO_MULTA'=>$p['descuento'],'PORC_DSCTO_MULTA'=>$p['porc_descuento'],'MONTO_CUOTA'=>$p['cuota'],'UTM'=>$p['utm']));
        PagaresCri::preparar($r,$p['plan'],$pagares,$cruzados,$p['universidades']);
        $payload=json_encode(array('plan'=>$p,'persona'=>$persona[0],'pagares'=>$pagares,'cruzados'=>$cruzados,'obs'=>$obs),JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if($payload===false)throw new RuntimeException('No se pudo serializar la copia de calculo.');
        $st=@oci_parse($this->conn,'INSERT INTO CRI_LOCAL_OPERACION(REQUEST_ID,COD_REPRO_RCS,COD_DEUDOR,COD_USUARIO,FECHA,REGLA_VERSION,DATOS_JSON) VALUES(:t,:r,:d,:u,SYSDATE,:v,:s)');
        if(!$st)$this->error();
        $version=$p['version'];$lob=oci_new_descriptor($this->conn,OCI_D_LOB);
        if(!$lob||!$lob->writeTemporary($payload,OCI_TEMP_CLOB)){
            if($lob)$lob->free();oci_free_statement($st);
            throw new RuntimeException('No se pudo conservar la copia de calculo; guardado cancelado.');
        }
        oci_bind_by_name($st,':t',$token);oci_bind_by_name($st,':r',$repro);oci_bind_by_name($st,':d',$deudor);oci_bind_by_name($st,':u',$usuario);oci_bind_by_name($st,':v',$version);oci_bind_by_name($st,':s',$lob,-1,OCI_B_CLOB);
        try{if(!@oci_execute($st,OCI_NO_AUTO_COMMIT))$this->error($st);}finally{$lob->free();oci_free_statement($st);}
        return array('COD_REPRO_RCS'=>$repro,'NRO_REPRO_RCS'=>$nro,'COD_DEUDA_RCS'=>$deuda);
    }
    private function insertarCuota($id,$deuda,$nro,$ano,$capital,$interes,$vence)
    {
        $this->ejecutar("INSERT INTO PLAN_PAGO(COD_PLAN_PAGO,COD_DEUDA,NRO_CUOTA,ANO_COBRO,MONTO_CAPITAL,MONTO_INTERES,FECHA_VENCTO,COD_ESTADO_PLAN_PAGO) VALUES(:id,:d,:n,:a,:c,:i,TO_DATE(:v,'YYYY-MM-DD')+86399/86400,1)",array('id'=>$id,'d'=>$deuda,'n'=>$nro,'a'=>$ano,'c'=>$capital,'i'=>$interes,'v'=>$vence));
    }
    public function commit(){if(!@oci_commit($this->conn))$this->error();}
    public function rollback(){return !$this->conn || @oci_rollback($this->conn);}
}
