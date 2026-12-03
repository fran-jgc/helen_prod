<?php
require_once dirname(__FILE__).'/DocumentosEmitidosPortal.php';
/** Reserva de envio en auditoria; no mantiene bloqueos Oracle durante SMTP. */
class CorreoDocumentosPortal
{
    private $repo;
    private $generar;
    private $transportar;
    public function __construct($repo,$generar=null,$transportar=null){
        $i=$repo->identidad();
        if(strtolower($i['HOST_BD'])!=='legacyprd'||strtoupper($i['NOMBRE_BD'])!=='HELEN'||strtoupper($i['ESQUEMA'])!=='HELEN')throw new RuntimeException('El envío de documentos requiere Oracle de producción.');
        $this->repo=$repo;
        $this->generar=$generar?:array('DocumentosEmitidosPortal','generar');
        $this->transportar=$transportar?:'enviar_documentos_local';
    }
    private function leer($id,$deudor,$bloquear=false)
    {
        $f=$this->repo->consulta('SELECT O.DATOS_JSON,R.NRO_REPRO_RCS,R.COD_ESTADO_REPRO_RCS FROM CRI_LOCAL_OPERACION O JOIN REPRO_RCS R ON R.COD_REPRO_RCS=O.COD_REPRO_RCS WHERE O.COD_REPRO_RCS=:id AND O.COD_DEUDOR=:d'.($bloquear?' FOR UPDATE OF O.DATOS_JSON NOWAIT':''),array('id'=>$id,'d'=>$deudor));
        if(count($f)!==1)throw new RuntimeException('No se encontró la emisión del deudor.');
        if(!in_array((int)$f[0]['COD_ESTADO_REPRO_RCS'],array(1,2),true))throw new RuntimeException('No se envian documentos de una reprogramacion anulada.');
        $c=json_decode($f[0]['DATOS_JSON'],true);
        if(!is_array($c)||!isset($c['canal_emision'])||$c['canal_emision']!=='PORTAL_DEUDOR')throw new RuntimeException('La emisión no pertenece al portal.');
        return array('copia'=>$c,'numero'=>$f[0]['NRO_REPRO_RCS']);
    }
    private function guardar($id,$copia)
    {
        $json=json_encode($copia,JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if($json===false)throw new RuntimeException('No se pudo guardar el estado del envío.');
        $this->repo->actualizarCopia($id,$json);
    }
    public function estado($id,$deudor)
    {
        $r=$this->leer($id,$deudor);
        return isset($r['copia']['correo_documentos'])?$r['copia']['correo_documentos']:array('estado'=>'PENDIENTE');
    }
    public function enviar($id,$deudor,$email)
    {
        $intento=bin2hex(random_bytes(16));$reservado=false;
        try {
            $this->repo->iniciar();$r=$this->leer($id,$deudor,true);$c=$r['copia'];
            $anterior=isset($c['correo_documentos'])?$c['correo_documentos']:array('estado'=>'PENDIENTE');
            if($anterior['estado']==='ENVIADO'||$anterior['estado']==='ENVIANDO'){
                $this->repo->rollback();return $anterior;
            }
            if(isset($anterior['fecha'])&&time()-(int)$anterior['fecha']<60){$this->repo->rollback();return $anterior;}
            if(!isset($c['persona']['EMAIL'])||strtolower(trim($c['persona']['EMAIL']))!==$email||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('El destinatario no coincide con la emisión.');
            $c['correo_documentos']=array('estado'=>'ENVIANDO','fecha'=>time(),'intento'=>$intento);
            $this->guardar($id,$c);$this->repo->commit();$reservado=true;
            $adjuntos=call_user_func($this->generar,$id,$r['numero'],$c);
            require_once dirname(__FILE__).'/correo_local.php';
            $ok=call_user_func($this->transportar,$email,$r['numero'],$c['persona']['NOMBRE_COMPLETO'],$adjuntos);
            $estado=array('estado'=>$ok?'ENVIADO':'ERROR','fecha'=>time(),'intento'=>$intento);
        } catch(Throwable $e) {
            $this->repo->rollback();error_log('REPRO_DOCUMENTOS: fallo '.get_class($e));
            if(!$reservado)throw $e;
            $estado=array('estado'=>'ERROR','fecha'=>time(),'intento'=>$intento);
        }
        // Releer para no sobrescribir una confirmacion administrativa concurrente.
        try {
            $this->repo->iniciar();$actual=$this->leer($id,$deudor,true);$c=$actual['copia'];
            if(isset($c['correo_documentos']['intento'])&&$c['correo_documentos']['intento']===$intento){
                $c['correo_documentos']=$estado;$this->guardar($id,$c);$this->repo->commit();
            }else{$this->repo->rollback();throw new RuntimeException('El intento de correo cambió.');}
        }catch(Throwable $e){$this->repo->rollback();throw $e;}
        return $estado;
    }
}
