<?php
require_once __DIR__.'/GuardadoCriLocal.php';
require_once __DIR__.'/RepoConfirmacionCri.php';
require_once __DIR__.'/PermisosPortalCri.php';
require_once __DIR__.'/ConfirmacionCriLocal.php';

class AnulacionCriLocal
{
    private $repo;

    public function __construct(RepoConfirmacionCri $repo)
    {
        $this->repo = $repo;
    }

    public function anular(int $id, $usuario, string $recibido): void
    {
        GuardadoCriLocal::entornoWeb();
        $this->aplicar($id, $usuario, $recibido, null, true);
    }

    public function anularEnCola(int $id, int $usuario, string $recibido, string $huella, bool $vigente): void
    {
        if (PHP_SAPI !== 'cli' || !ColaGuardadoCri::habilitada() ||
            !defined('K_CRI_GUARDADO_LOCAL_DEV') || K_CRI_GUARDADO_LOCAL_DEV !== true ||
            !defined('K_CRI_DOCUMENTOS_LOCALES_DEV') || K_CRI_DOCUMENTOS_LOCALES_DEV !== true ||
            PHP_INT_SIZE < 8 || K_CLIENTE !== 'USACH' || K_TIPO_BD !== 'oci' ||
            !preg_match('/^[a-f0-9]{64}$/D', $huella)) {
            throw new RuntimeException('Solicitud de anulacion en cola invalida.');
        }
        $this->aplicar($id, $usuario, $recibido, $huella, $vigente);
    }

    private function aplicar(int $id, $usuario, string $recibido, ?string $huella, bool $vigente): void
    {
        if ((!is_int($usuario) && !is_string($usuario)) ||
            !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', (string)$usuario)) {
            throw new RuntimeException('Usuario de sesión inválido.');
        }
        $usuario = (int)$usuario;
        if ($id <= 0 || $recibido !== 'N') {
            throw new RuntimeException('Solo se puede anular sin recepción del pagaré.');
        }
        $raiz = rtrim(str_replace('\\','/',K_ROOT_DIR),'/');
        $host = $raiz === '/var/www/html/helen_usach_prueba/trunk' ? 'legacydev' : 'legacyprd';
        $bd = $this->repo->identidad();
        if (strtolower($bd['HOST_BD']) !== $host || $bd['NOMBRE_BD'] !== 'HELEN' || $bd['ESQUEMA'] !== 'HELEN') {
            throw new RuntimeException('La base de datos no corresponde al entorno de HELEN.');
        }

        $this->repo->iniciar();
        try {
            // Impedir nuevos pagos entre la comprobación y la eliminación del plan.
            $this->repo->ejecutar('LOCK TABLE DEUDA,PLAN_PAGO,ABONO,CRUZADO,REPRO_RCS_DEUDA,REPRO_RCS,CRI_LOCAL_OPERACION,PAGARE,BOLETA,SUB_BOLETA,WP_SUB_BOLETA,ITEM_INGRESO,CAMBIO_ESTADO_PLAN_PAGO IN SHARE ROW EXCLUSIVE MODE NOWAIT');
            $datos = $this->repo->bloquearRegistro($id);
            $registro = $datos['registro'];
            $copia = $datos['copia'];
            PermisosPortalCri::exigir($this->repo, $usuario);

            if ($huella !== null) {
                $anterior = $copia['anulacion_local'] ?? [];
                if ((int)$registro['COD_ESTADO_REPRO_RCS'] === 3 &&
                    !isset($registro['COD_DEUDA_RCS']) &&
                    (string)($anterior['usuario'] ?? '') === (string)$usuario &&
                    hash_equals($huella, (string)($anterior['huella_solicitud'] ?? ''))) {
                    $this->repo->rollback();
                    return;
                }
                if (!$vigente || !hash_equals($huella, ConfirmacionCriLocal::huellaRegistro($registro))) {
                    throw new RuntimeException('La ficha cambio o vencio la solicitud de anulacion.');
                }
            }

            if ((int)$registro['NRO_REPRO_RCS'] < 400000 || trim($registro['ORIGEN']) !== 'HELEN' ||
                (int)$registro['COD_ESTADO_REPRO_RCS'] !== 1 || $registro['RECIBIDO_DOCTO'] !== 'N' ||
                isset($copia['confirmacion_local']) || !isset($copia['plan'], $copia['persona'], $copia['pagares'])) {
                throw new RuntimeException('Solo se puede anular una reprogramación local emitida sin pagaré recibido.');
            }

            $deuda = (int)$registro['COD_DEUDA_RCS'];
            $control = $this->repo->consulta("SELECT
                (SELECT COUNT(*) FROM DEUDA WHERE COD_DEUDA=:d AND COD_DEUDOR=:titular AND COD_TIPO_DEUDA='CRI') AS CRI,
                (SELECT COUNT(*) FROM REPRO_RCS WHERE COD_DEUDA_RCS=:d) AS REPROS,
                (SELECT COUNT(*) FROM REPRO_RCS_DEUDA WHERE COD_REPRO_RCS=:id AND COD_DEUDA<>:d) AS ORIGENES,
                (SELECT COUNT(*) FROM ABONO WHERE COD_DEUDA=:d OR COD_PLAN_PAGO IN
                    (SELECT COD_PLAN_PAGO FROM PLAN_PAGO WHERE COD_DEUDA=:d)) AS ABONOS,
                (SELECT COUNT(*) FROM ITEM_INGRESO WHERE COD_DEUDA=:d OR COD_PLAN_PAGO IN
                    (SELECT COD_PLAN_PAGO FROM PLAN_PAGO WHERE COD_DEUDA=:d)) AS INGRESOS,
                (SELECT COUNT(*) FROM WP_SUB_BOLETA w JOIN SUB_BOLETA s ON s.COD_SUB_BOLETA=w.COD_SUB_BOLETA
                    JOIN BOLETA b ON b.COD_BOLETA=s.COD_BOLETA WHERE b.COD_DEUDA=:d) AS WEBPAY
                FROM DUAL", array('d'=>$deuda, 'titular'=>$registro['COD_DEUDOR'], 'id'=>$id))[0];
            if ((int)$control['CRI'] !== 1 || (int)$control['REPROS'] !== 1 || (int)$control['ORIGENES'] < 1 ||
                (int)$control['ABONOS'] + (int)$control['INGRESOS'] + (int)$control['WEBPAY'] > 0) {
                throw new RuntimeException('La deuda CRI o sus pagos asociados requieren revisión antes de anular.');
            }

            $this->repo->ejecutar('BEGIN SP_ANULA_REPRO(:id); END;', array('id'=>$id));
            $resultado = $this->repo->consulta('SELECT COD_ESTADO_REPRO_RCS,COD_DEUDA_RCS FROM REPRO_RCS WHERE COD_REPRO_RCS=:id', array('id'=>$id));
            if (count($resultado) !== 1 || (int)$resultado[0]['COD_ESTADO_REPRO_RCS'] !== 3 ||
                isset($resultado[0]['COD_DEUDA_RCS'])) {
                throw new RuntimeException('Oracle no dejó la reprogramación en estado Anulada.');
            }
            $copia['anulacion_local'] = array(
                'usuario'=>$usuario,
                'fecha'=>$this->repo->consulta("SELECT TO_CHAR(SYSDATE,'YYYY-MM-DD HH24:MI:SS') AS FECHA FROM DUAL")[0]['FECHA'],
                'cod_deuda_rcs'=>$deuda,
                'nro_repro_rcs'=>(int)$registro['NRO_REPRO_RCS']
            );
            if ($huella !== null) {
                $copia['anulacion_local']['huella_solicitud'] = $huella;
            }
            $json = json_encode($copia, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            if ($json === false) throw new RuntimeException('No se pudo registrar la auditoría de anulación.');
            $this->repo->actualizarCopia($id, $json);
            $this->repo->commit();
        } catch (Throwable $e) {
            $this->repo->rollback();
            throw $e;
        }
    }
}
