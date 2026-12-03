<?php
require_once __DIR__.'/CreacionDeudorLocal.php';

class ColaEmisionCri extends RepoCriOracle
{
    public static function habilitada()
    {
        return defined('K_CRI_COLA_EMISION_PRD') && K_CRI_COLA_EMISION_PRD===true;
    }

    public function __construct()
    {
        parent::__construct();
        $bd=$this->identidad();
        if (!self::habilitada() || strtolower($bd['HOST_BD'])!=='legacyprd' ||
            $bd['NOMBRE_BD']!=='HELEN' || $bd['ESQUEMA']!=='HELEN') {
            throw new RuntimeException('La cola de emisión está disponible solo en producción.');
        }
    }

    public function encolar($solicitud)
    {
        if (($solicitud['revision']['vence'] ?? 0)<=time()) {
            throw new RuntimeException('La revisión venció. Vuelva a calcular antes de enviar la solicitud.');
        }
        $json=json_encode($solicitud,JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if ($json===false || strlen($json)>4000) {
            // Solo hacen falta los campos usados para revalidar la emisión.
            unset($solicitud['plan']['plan'],$solicitud['plan']['originales'],$solicitud['plan']['universidades']);
            $json=json_encode($solicitud,JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        }
        if ($json===false || strlen($json)>4000) throw new RuntimeException('No se pudo guardar la solicitud pendiente.');
        try {
            $this->ejecutar('INSERT INTO CRI_COLA_EMISION (TOKEN,COD_DEUDOR,SOLICITUD) VALUES (:t,:d,TO_CLOB(:j))',
                array('t'=>$solicitud['token'],'d'=>$solicitud['deudor'],'j'=>$json));
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            if ($e->getCode()!==1 || !$this->estado($solicitud['token'],$solicitud['deudor'],$solicitud['email'])) throw $e;
        }
    }

    public function estado($token,$deudor,$email)
    {
        $filas=$this->consulta('SELECT ESTADO,COD_REPRO_RCS,NRO_REPRO_RCS,SOLICITUD
            FROM CRI_COLA_EMISION WHERE TOKEN=:t AND COD_DEUDOR=:d',array('t'=>$token,'d'=>$deudor));
        if (!$filas) return null;
        $solicitud=json_decode($filas[0]['SOLICITUD'],true);
        if (($solicitud['email'] ?? null)!==$email) return null;
        unset($filas[0]['SOLICITUD']);
        return $filas[0];
    }

    public function procesarUna()
    {
        $pendientes=$this->consulta("SELECT TOKEN FROM (
            SELECT TOKEN FROM CRI_COLA_EMISION WHERE ESTADO='PENDIENTE' AND PROXIMO_INTENTO<=SYSTIMESTAMP
            ORDER BY PROXIMO_INTENTO,CREADA_EN,TOKEN) WHERE ROWNUM=1");
        if (!$pendientes) return false;
        $param=array('t'=>$pendientes[0]['TOKEN']);
        try {
            $filas=$this->consulta("SELECT COD_DEUDOR,SOLICITUD,
                FLOOR((CAST(CREADA_EN+INTERVAL '2' HOUR AS DATE)-CAST(SYSTIMESTAMP AS DATE))*86400) SEGUNDOS_RESTANTES
                FROM CRI_COLA_EMISION
                WHERE TOKEN=:t AND ESTADO='PENDIENTE' AND PROXIMO_INTENTO<=SYSTIMESTAMP FOR UPDATE SKIP LOCKED",$param);
            if (!$filas) {
                $this->rollback();
                return false;
            }
            $solicitud=json_decode($filas[0]['SOLICITUD'],true);
            $deudor=$filas[0]['COD_DEUDOR'];
            $resultado=null;
            try {
                $usuario=CreacionDeudorLocal::entorno();
                if (!is_array($solicitud) || ($solicitud['token'] ?? null)!==$param['t']) {
                    throw new RuntimeException('Solicitud pendiente inválida.');
                }
                // Recuperar primero una emisión que ya hizo COMMIT antes de un fallo del procesador.
                $repoEmision=new RepoCreacionPortal();
                $existente=$repoEmision->leerSolicitud($param['t']);
                if (!$existente) {
                    $restantes=(int)$filas[0]['SEGUNDOS_RESTANTES'];
                    if ($restantes<=0 || !isset($solicitud['revision']['vence'])) {
                        throw new RuntimeException('Venció la espera de dos horas de la solicitud.');
                    }
                    // Extender solo en la cola. GuardadoCriLocal exige el mismo día y la misma huella.
                    $solicitud['revision']['vence']=time()+min(7200,$restantes);
                }
                $resultado=(new CreacionDeudorLocal($repoEmision))->crear($solicitud,$deudor,$usuario);
            } catch (Throwable $e) {
                $estado=$e->getCode()===54 && ($solicitud['revision']['vence'] ?? 0)>time()?'PENDIENTE':'REVISAR';
                $this->ejecutar("UPDATE CRI_COLA_EMISION SET ESTADO=:e, INTENTOS=INTENTOS+1,
                    PROXIMO_INTENTO=LEAST(CREADA_EN+INTERVAL '2' HOUR,SYSTIMESTAMP+INTERVAL '1' MINUTE)
                    WHERE TOKEN=:t",$param+array('e'=>$estado));
                $this->commit();
                error_log('CRI_COLA_EMISION estado='.$estado.' codigo='.(int)$e->getCode());
                return true;
            }
            $this->ejecutar("UPDATE CRI_COLA_EMISION SET ESTADO='EMITIDA', INTENTOS=INTENTOS+1,
                COD_REPRO_RCS=:id,NRO_REPRO_RCS=:n WHERE TOKEN=:t",
                $param+array('id'=>$resultado['COD_REPRO_RCS'],'n'=>$resultado['NRO_REPRO_RCS']));
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
        try {
            require_once __DIR__.'/CorreoDocumentosPortal.php';
            (new CorreoDocumentosPortal(new RepoCreacionPortal()))->enviar($resultado['COD_REPRO_RCS'],$deudor,$solicitud['email']);
        } catch (Throwable $e) {
            error_log('CRI_COLA_EMISION documentos pendientes '.get_class($e));
        }
        return true;
    }
}
