<?php
require_once(dirname(__FILE__).'/GuardadoCriLocal.php');
require_once(dirname(__FILE__).'/RepoConfirmacionCri.php');
require_once(dirname(__FILE__).'/PermisosPortalCri.php');
/** Confirma exclusivamente registros locales. No invoca SP con COMMIT ni servicios. */
class ConfirmacionCriLocal
{
    private $repo;
    public function __construct($repo){$this->repo=$repo;}
    public static function huellaRegistro(array $registro): string
    {
        ksort($registro);
        return hash('sha256', serialize($registro));
    }

    public function confirmar($id,$usuario,$estado,$recibido,$obs,$huella=null,$vigente=true)
    {
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)
            || (!is_int($usuario) && !is_string($usuario)) || !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',(string)$usuario)) {
            throw new RuntimeException('Identificador invalido.');
        }
        if((string)$estado!=='2')throw new RuntimeException('Esta etapa permite confirmar. Anular y otras modificaciones siguen pendientes.');
        if(!in_array($recibido,array('S','N'),true))throw new RuntimeException('Recepcion de documento invalida.');
        if(!is_string($obs))throw new RuntimeException('Observacion invalida.');
        if(!preg_match('//u',$obs))$obs=iconv('Windows-1252','UTF-8',$obs);
        if($obs===false||strlen($obs)>500)throw new RuntimeException('Observacion invalida o mayor que 500 bytes.');
        $i=$this->repo->identidad();
        if(strtolower($i['HOST_BD'])!=='legacyprd'||strtoupper($i['NOMBRE_BD'])!=='HELEN'||strtoupper($i['ESQUEMA'])!=='HELEN')throw new RuntimeException('Confirmacion permitida solo en legacyprd / HELEN / HELEN.');
        $this->repo->preflight();$this->repo->iniciar();
        $confirmandoTransaccion=false;
        try{
            $datos=$this->repo->bloquearRegistro((int)$id);
            $r=$datos['registro'];$copia=$datos['copia'];
            if(isset($copia['canal_emision'])&&$copia['canal_emision']==='PORTAL_DEUDOR') {
                PermisosPortalCri::exigir($this->repo,$usuario);
            }
            if((float)$r['NRO_REPRO_RCS']<400000||$r['ORIGEN']!=='HELEN'||!isset($copia['plan'],$copia['persona'],$copia['pagares']))throw new RuntimeException('El registro no pertenece al flujo local o no tiene copia de origen.');
            if(!in_array((int)$r['COD_ESTADO_REPRO_RCS'],array(1,2),true))throw new RuntimeException('Solo se confirma una reprogramacion emitida.');
            $esReintento=(int)$r['COD_ESTADO_REPRO_RCS']===2;
            if($esReintento!==isset($copia['confirmacion_local']))throw new RuntimeException('El estado no coincide con la auditoria local; revisar antes de continuar.');
            if($esReintento){
                if((string)$r['RECIBIDO_DOCTO']!==$recibido||(string)$r['OBS']!==$obs)throw new RuntimeException('Ya esta confirmada. Reabra el registro; no se modifican recepcion ni observacion en un reintento.');
                $this->repo->rollback();return array('COD_REPRO_RCS'=>(int)$id,'YA_CONFIRMADA'=>true);
            }
            if (!$vigente || ($huella !== null && !hash_equals($huella,self::huellaRegistro($r)))) {
                throw new RuntimeException('La ficha cambió o venció la solicitud de confirmación.');
            }
            $this->repo->validarPersistido($datos,false,(int)$usuario);
            if($r['RECIBIDO_DOCTO']==='S'&&$recibido!=='S')throw new RuntimeException('No se puede desmarcar un pagare ya recibido.');
            $this->repo->aplicar($datos,(int)$usuario,$recibido,$obs);
            $confirmandoTransaccion=true;
            $this->repo->commit();return array('COD_REPRO_RCS'=>(int)$id,'YA_CONFIRMADA'=>false);
        }catch(Throwable $e){
            $revertida=$this->repo->rollback();
            if (($confirmandoTransaccion || $revertida===false) && $e->getCode()===54) {
                throw new RuntimeException($e->getMessage(),0,$e);
            }
            throw $e;
        }
    }
}
