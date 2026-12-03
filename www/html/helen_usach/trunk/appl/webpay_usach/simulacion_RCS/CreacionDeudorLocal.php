<?php
require_once dirname(__FILE__).'/../../repro_rcs/local_dev/GuardadoCriLocal.php';
/** Agrega procedencia a la auditoria antes del COMMIT de GuardadoCriLocal. */
class RepoCreacionPortal extends RepoCriOracle
{
    public function persistir($token,$deudor,$usuario,$obs,$p,$ctx)
    {
        $r=parent::persistir($token,$deudor,$usuario,$obs,$p,$ctx);
        $filas=$this->consulta('SELECT DATOS_JSON FROM CRI_LOCAL_OPERACION WHERE COD_REPRO_RCS=:id',array('id'=>$r['COD_REPRO_RCS']));
        $copia=count($filas)===1?json_decode($filas[0]['DATOS_JSON'],true):null;
        if(!is_array($copia)) throw new RuntimeException('No se pudo identificar la auditoría de la emisión del portal.');
        $copia['canal_emision']='PORTAL_DEUDOR';
        $copia['correo_documentos']=array('estado'=>'PENDIENTE');
        $json=json_encode($copia,JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if($json===false) throw new RuntimeException('No se pudo serializar la procedencia del portal.');
        $this->actualizarCopia($r['COD_REPRO_RCS'],$json);
        return $r;
    }
}
/** Emision local en prueba; no confirma pago, recepcion de pagare ni activa deudas. */
class CreacionDeudorLocal
{
    private $repo;
    public function __construct($repo) { $this->repo = $repo; }
    public static function entorno()
    {
        if (!defined('K_ROOT_DIR') || rtrim(str_replace('\\','/',K_ROOT_DIR),'/') !== '/var/www/html/helen_usach/trunk' ||
            !defined('K_CLIENTE') || K_CLIENTE !== 'USACH' || !defined('K_TIPO_BD') || K_TIPO_BD !== 'oci' || PHP_INT_SIZE < 8) {
            throw new RuntimeException('La creación desde el portal está disponible únicamente en el entorno de producción.');
        }
        if (!defined('K_CRI_GUARDADO_LOCAL_DEV') || K_CRI_GUARDADO_LOCAL_DEV !== true ||
            !defined('K_CRI_DOCUMENTOS_LOCALES_DEV') || K_CRI_DOCUMENTOS_LOCALES_DEV !== true) {
            throw new RuntimeException('El flujo local no ha sido habilitado en este entorno.');
        }
        $usuario = getenv('USACH_REPRO_COD_USUARIO_PORTAL');
        if (!is_string($usuario) || !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',$usuario)) {
            throw new RuntimeException('Falta configurar el usuario técnico del portal. Solicite la configuración al administrador.');
        }
        return (int)$usuario;
    }
    public function preparar($deudor, $usuario, $fecha, $pie, $cuotas)
    {
        $u = $this->repo->consulta('SELECT COD_USUARIO FROM USUARIO WHERE COD_USUARIO=:u',array('u'=>$usuario));
        if (count($u)!==1) throw new RuntimeException('El usuario técnico configurado no existe en HELEN.');
        $servicio = new GuardadoCriLocal($this->repo);
        return $servicio->simular($deudor,$usuario,$fecha,'utm',$pie,$cuotas);
    }
    public function crear($solicitud, $deudor, $usuario)
    {
        if (!is_array($solicitud) || !isset($solicitud['deudor'],$solicitud['usuario'],$solicitud['token'],$solicitud['plan'],$solicitud['revision']) ||
            (string)$solicitud['deudor'] !== (string)$deudor || (int)$solicitud['usuario'] !== (int)$usuario) {
            throw new RuntimeException('La solicitud no corresponde al deudor autenticado.');
        }
        $p=$solicitud['plan'];
        $servicio=new GuardadoCriLocal($this->repo);
        return $servicio->crear(array('deudor'=>$deudor,'fecha'=>$p['fecha'],'estado'=>1,
            'pago'=>number_format($p['pie'],4,'.',''),'cuotas'=>$p['cuotas'],
            'obs'=>'Solicitud emitida desde portal del deudor con identidad verificada por correo. Pendiente pago inicial y gestión administrativa.'),
            $usuario,$solicitud['token'],$solicitud['revision']);
    }
}
