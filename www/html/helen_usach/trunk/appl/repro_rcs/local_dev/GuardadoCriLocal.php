<?php
require_once(dirname(__FILE__).'/PlanCriLocal.php');
require_once(dirname(__FILE__).'/RepoCriOracle.php');
class GuardadoCriLocal
{
    private $repo;
    public function __construct($repo){$this->repo=$repo;}
    public static function entornoWeb()
    {
        if(PHP_INT_SIZE<8)throw new RuntimeException('El guardado requiere PHP de 64 bits.');
        if(!defined('K_CRI_GUARDADO_LOCAL_DEV')||K_CRI_GUARDADO_LOCAL_DEV!==true ||
           !defined('K_CRI_DOCUMENTOS_LOCALES_DEV')||K_CRI_DOCUMENTOS_LOCALES_DEV!==true ||
           !defined('K_ROOT_DIR')||rtrim(str_replace('\\','/',K_ROOT_DIR),'/')!=='/var/www/html/helen_usach/trunk' ||
           K_CLIENTE!=='USACH'||K_TIPO_BD!=='oci')throw new RuntimeException('Guardado local permitido solo en Helen de produccion con impresion local activa.');
        if(!session::is_set('COD_USUARIO')||!session::get('COD_USUARIO'))throw new RuntimeException('Inicie sesion en Helen de produccion.');
    }
    private static function id($v,$permitirCero=false)
    {
        // USUARIO REPRO / WEB utiliza COD_USUARIO=0. No admitir cero para deudores.
        if($permitirCero && is_scalar($v) && (string)$v==='0')return 0;
        if(!is_scalar($v)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v))throw new InvalidArgumentException('Identificador invalido.');return (int)$v;
    }
    private function identidad()
    {
        $i=$this->repo->identidad();
        if(strtolower($i['HOST_BD'])!=='legacyprd'||strtoupper($i['NOMBRE_BD'])!=='HELEN'||strtoupper($i['ESQUEMA'])!=='HELEN')throw new RuntimeException('La conexion no es legacyprd / HELEN / HELEN.');
        return $i;
    }
    public function simular($deudor,$usuario,$fecha,$modo,$pago,$cuotas)
    {
        $deudor=self::id($deudor);$usuario=self::id($usuario,true);$identidad=$this->identidad();$this->repo->preflight();
        $fecha=PlanCriLocal::fechaEntrada($fecha);
        if($fecha!==$identidad['HOY'])throw new RuntimeException('Esta etapa solo permite simular y guardar con la fecha actual de Oracle.');
        $ctx=$this->repo->contexto($deudor);
        $p=PlanCriLocal::construir($ctx['DEUDAS'],$fecha,(float)$ctx['UTM'],$modo,$pago,$cuotas);
        return array('plan'=>$p,'revision'=>array('deudor'=>$deudor,'usuario'=>$usuario,'fecha'=>$fecha,
            'huella'=>PlanCriLocal::huella($p,$deudor,$usuario),'vence'=>time()+900));
    }
    public function crear($entrada,$usuario,$token,$revision)
    {
        return RepoCriOracle::reintentarBloqueo(function() use ($entrada,$usuario,$token,$revision) {
            return $this->crearUnaVez($entrada,$usuario,$token,$revision);
        });
    }
    private function crearUnaVez($entrada,$usuario,$token,$revision)
    {
        $deudor=self::id($entrada['deudor']);$usuario=self::id($usuario,true);
        if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))throw new RuntimeException('Reabra Nuevo para obtener una solicitud local valida.');
        $identidad=$this->identidad();$this->repo->preflight();
        $confirmandoTransaccion=false;
        try{
            $this->repo->iniciar();
            $anterior=$this->repo->leerSolicitud($token);
            if($anterior){
                if((int)$anterior['COD_DEUDOR']!==$deudor||(int)$anterior['COD_USUARIO']!==$usuario ||
                   !in_array((int)$anterior['COD_ESTADO_REPRO_RCS'],array(1,2),true))throw new RuntimeException('La solicitud anterior no coincide o fue anulada.');
                $this->repo->rollback();return $anterior;
            }
            if(!is_array($revision)||!isset($revision['deudor'],$revision['usuario'],$revision['fecha'],$revision['huella'],$revision['vence'])||
                $revision['vence']<time()||(int)$revision['deudor']!==$deudor||(int)$revision['usuario']!==$usuario)throw new RuntimeException('Recalcule en el formulario antes de guardar; la revision local falta o vencio.');
            $fecha=PlanCriLocal::fechaEntrada($entrada['fecha']);
            if($fecha!==$identidad['HOY']||$fecha!==$revision['fecha'])throw new RuntimeException('La fecha cambio. Reabra Nuevo y calcule nuevamente.');
            if(!isset($entrada['estado'])||(int)$entrada['estado']!==1)throw new RuntimeException('Una nueva reprogramacion debe quedar emitida.');
            $pago=PlanCriLocal::numeroEntrada($entrada['pago']);$cuotas=PlanCriLocal::numeroEntrada($entrada['cuotas']);
            $obs=isset($entrada['obs'])?(string)$entrada['obs']:'';
            if(!preg_match('//u',$obs))$obs=iconv('Windows-1252','UTF-8',$obs);
            if($obs===false||strlen($obs)>500)throw new RuntimeException('La observacion supera 500 bytes o tiene codificacion invalida.');
            $this->repo->bloquear($deudor);
            if($this->identidad()['HOY']!==$fecha)throw new RuntimeException('Cambio el dia de Oracle. Calcule nuevamente.');
            $ctx=$this->repo->contexto($deudor);
            $p=PlanCriLocal::construir($ctx['DEUDAS'],$fecha,(float)$ctx['UTM'],'utm',$pago,$cuotas);
            if(!hash_equals($revision['huella'],PlanCriLocal::huella($p,$deudor,$usuario)))throw new RuntimeException('Los saldos o condiciones cambiaron desde el calculo. Recalcule y revise los nuevos valores.');
            $resultado=$this->repo->persistir($token,$deudor,$usuario,$obs,$p,$ctx);
            $confirmandoTransaccion=true;
            $this->repo->commit();return $resultado;
        }catch(Throwable $e){
            $revertida=$this->repo->rollback();
            if (($confirmandoTransaccion || $revertida===false) && $e->getCode()===54) {
                throw new RuntimeException($e->getMessage(),0,$e);
            }
            throw $e;
        }
    }
}
