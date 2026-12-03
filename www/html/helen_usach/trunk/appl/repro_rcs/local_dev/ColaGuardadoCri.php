<?php
require_once __DIR__.'/ConfirmacionCriLocal.php';

class ColaGuardadoCri extends RepoCriOracle
{
    public static function habilitada(): bool
    {
        return defined('K_CRI_COLA_HELEN_PRD') && K_CRI_COLA_HELEN_PRD === true
            && defined('K_ROOT_DIR')
            && rtrim(str_replace('\\', '/', K_ROOT_DIR), '/') === '/var/www/html/helen_usach/trunk';
    }

    public function __construct()
    {
        if (!self::habilitada()) throw new RuntimeException('Cola HELEN deshabilitada.');
        parent::__construct();
        $bd = $this->identidad();
        if (strtolower($bd['HOST_BD']) !== 'legacyprd' || $bd['NOMBRE_BD'] !== 'HELEN' || $bd['ESQUEMA'] !== 'HELEN') {
            throw new RuntimeException('La cola HELEN requiere Oracle de producción.');
        }
    }

    public function estado(string $clave): ?string
    {
        $filas = $this->consulta('SELECT ESTADO FROM CRI_COLA_HELEN WHERE CLAVE=:c', ['c'=>$clave]);
        return $filas[0]['ESTADO'] ?? null;
    }

    public function encolar(string $clave, int $usuario, array $solicitud): void
    {
        $obs = $solicitud['tipo'] === 'crear' ? $solicitud['entrada']['obs'] : ($solicitud['obs'] ?? '');
        $obs = (string)$obs;
        if (!preg_match('//u', $obs)) $obs = iconv('Windows-1252', 'UTF-8', $obs);
        if ($obs === false || strlen($obs) > 500) throw new RuntimeException('Observación inválida.');
        if ($solicitud['tipo'] === 'crear') {
            $solicitud['entrada']['obs'] = $obs;
        } elseif ($solicitud['tipo'] === 'confirmar') {
            $solicitud['obs'] = $obs;
        }
        $json = json_encode($solicitud, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false || strlen($json) > 4000) throw new RuntimeException('No se pudo guardar la solicitud.');
        try {
            // Conservar el intento anterior y reservar la clave activa en la misma transacción.
            if (in_array($solicitud['tipo'], ['confirmar','anular'], true)) {
                $this->ejecutar("UPDATE CRI_COLA_HELEN
                    SET CLAVE=CLAVE||':'||SUBSTR(RAWTOHEX(SYS_GUID()),1,24)
                    WHERE CLAVE=:c AND ESTADO='REVISAR'
                    AND NVL(CORREO_ESTADO,'SIN_AVISO') NOT IN ('PENDIENTE','ENVIANDO')", ['c'=>$clave]);
            }
            $this->ejecutar("INSERT INTO CRI_COLA_HELEN (CLAVE,COD_USUARIO,SOLICITUD) VALUES (:c,:u,TO_CLOB(:j))",
                ['c'=>$clave,'u'=>$usuario,'j'=>$json]);
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            if ($e->getCode() !== 1) throw $e;
            $estado = $this->estado($clave);
            if ($estado === 'PENDIENTE') return;
            if ($estado === 'REVISAR') {
                throw new RuntimeException('La operación sigue bloqueada y ya existe una solicitud en revisión. Si el aviso anterior está pendiente de envío, espere a que termine antes de volver a guardar.', 0, $e);
            }
            throw $e;
        }
    }

    public function procesarUna(): bool
    {
        $filas = $this->consulta("SELECT CLAVE FROM (
            SELECT CLAVE FROM CRI_COLA_HELEN WHERE ESTADO='PENDIENTE' AND PROXIMO_INTENTO<=SYSTIMESTAMP
            ORDER BY PROXIMO_INTENTO,CLAVE) WHERE ROWNUM=1");
        if (!$filas) return false;
        $clave = $filas[0]['CLAVE'];
        try {
            $filas = $this->consulta("SELECT COD_USUARIO,SOLICITUD,
                FLOOR((CAST(CREADA_EN+INTERVAL '2' HOUR AS DATE)-CAST(SYSTIMESTAMP AS DATE))*86400) RESTANTE
                FROM CRI_COLA_HELEN WHERE CLAVE=:c AND ESTADO='PENDIENTE'
                AND PROXIMO_INTENTO<=SYSTIMESTAMP FOR UPDATE SKIP LOCKED", ['c'=>$clave]);
            if (!$filas) {
                $this->rollback();
                return false;
            }
            $fila = $filas[0];
            $usuario = (int)$fila['COD_USUARIO'];
            $solicitud = json_decode($fila['SOLICITUD'], true);
            $estado = 'APLICADA';
            $id = null;
            $codigo = null;
            try {
                $repo = new RepoConfirmacionCri();
                $activo = $repo->consulta("SELECT COD_USUARIO FROM USUARIO WHERE COD_USUARIO=:u AND AUTORIZA_INGRESO='S'", ['u'=>$usuario]);
                if (!$activo || !is_array($solicitud)) throw new RuntimeException('Solicitud o usuario inválido.');
                $restante = (int)$fila['RESTANTE'];
                if ($solicitud['tipo'] === 'crear') {
                    $existente = $repo->leerSolicitud($solicitud['token']);
                    if ($restante <= 0 && !$existente) throw new RuntimeException('Venció la solicitud.');
                    $solicitud['revision']['vence'] = time() + max(0, $restante);
                    $r = (new GuardadoCriLocal($repo))->crear($solicitud['entrada'],$usuario,$solicitud['token'],$solicitud['revision']);
                } elseif ($solicitud['tipo'] === 'confirmar') {
                    $r = (new ConfirmacionCriLocal($repo))->confirmar($solicitud['id'],$usuario,2,
                        $solicitud['recibido'],$solicitud['obs'],$solicitud['huella'],$restante > 0);
                } elseif ($solicitud['tipo'] === 'anular') {
                    require_once __DIR__.'/AnulacionCriLocal.php';
                    (new AnulacionCriLocal($repo))->anularEnCola($solicitud['id'],$usuario,
                        $solicitud['recibido'],$solicitud['huella'],$restante > 0);
                    $r = ['COD_REPRO_RCS'=>$solicitud['id']];
                } else {
                    throw new RuntimeException('Tipo de solicitud inválido.');
                }
                $id = $r['COD_REPRO_RCS'];
            } catch (Throwable $e) {
                $codigo = (int)$e->getCode();
                $estado = $codigo === 54 && (int)$fila['RESTANTE'] > 0 ? 'PENDIENTE' : 'REVISAR';
                $detalle = preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $e->getMessage());
                error_log('CRI_COLA_HELEN solicitud='.$clave.' estado='.$estado.' codigo='.$codigo
                    .' detalle='.substr($detalle, 0, 400));
            }
            $correo = $estado !== 'PENDIENTE' && self::correoHabilitado() ? 'PENDIENTE' : null;
            $this->ejecutar("UPDATE CRI_COLA_HELEN SET ESTADO=:e,COD_REPRO_RCS=:id,ERROR_ORACLE=:err,
                CORREO_ESTADO=:correo,
                INTENTOS=INTENTOS+1,PROXIMO_INTENTO=LEAST(CREADA_EN+INTERVAL '2' HOUR,SYSTIMESTAMP+INTERVAL '1' MINUTE)
                WHERE CLAVE=:c", ['e'=>$estado,'id'=>$id,'err'=>$codigo,'correo'=>$correo,'c'=>$clave]);
            $this->commit();
            return true;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    private static function correoHabilitado(): bool
    {
        return PHP_SAPI === 'cli'
            && getenv('USACH_CRI_COLA_HELEN_CORREO_USUARIO') === '1';
    }

    public function notificarUna(): bool
    {
        if (!self::correoHabilitado()) return false;
        $filas = $this->consulta("SELECT CLAVE FROM (
            SELECT CLAVE FROM CRI_COLA_HELEN WHERE CORREO_ESTADO='PENDIENTE'
            AND (CORREO_PROXIMO IS NULL OR CORREO_PROXIMO<=SYSTIMESTAMP)
            ORDER BY CREADA_EN,CLAVE) WHERE ROWNUM=1");
        if (!$filas) return false;
        $p = ['c'=>$filas[0]['CLAVE']];
        try {
            $filas = $this->consulta("SELECT ESTADO,COD_REPRO_RCS,CORREO_INTENTOS,COD_USUARIO FROM CRI_COLA_HELEN
                WHERE CLAVE=:c AND CORREO_ESTADO='PENDIENTE'
                AND (CORREO_PROXIMO IS NULL OR CORREO_PROXIMO<=SYSTIMESTAMP) FOR UPDATE SKIP LOCKED", $p);
            if (!$filas) {
                $this->rollback();
                return false;
            }
            $fila = $filas[0];
            $this->ejecutar("UPDATE CRI_COLA_HELEN SET CORREO_ESTADO='ENVIANDO',
                CORREO_INTENTOS=CORREO_INTENTOS+1 WHERE CLAVE=:c", $p);
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }

        $estado = 'REVISAR';
        try {
            $acciones = [
                'CREAR'=>['creación','emitida'],
                'CONFIRMAR'=>['confirmación','confirmada'],
                'ANULAR'=>['anulación','anulada']
            ];
            [$accion, $estadoAplicado] = $acciones[explode(':', $p['c'], 2)[0]];
            $resultado = 'La solicitud requiere revisión. Abra HELEN de producción para revisar el caso.';
            if ($fila['ESTADO'] === 'APLICADA') {
                $r = $this->consulta('SELECT NRO_REPRO_RCS FROM REPRO_RCS WHERE COD_REPRO_RCS=:id',
                    ['id'=>$fila['COD_REPRO_RCS']]);
                $resultado = 'La reprogramación '.($r[0]['NRO_REPRO_RCS'] ?? $fila['COD_REPRO_RCS'])
                    .' quedó '.$estadoAplicado.'.';
            }
            $usuarios = $this->consulta("SELECT MAIL FROM USUARIO
                WHERE COD_USUARIO=:u AND AUTORIZA_INGRESO='S'", ['u'=>$fila['COD_USUARIO']]);
            $correo = trim((string)($usuarios[0]['MAIL'] ?? ''));
            if (count($usuarios) === 1 && filter_var($correo, FILTER_VALIDATE_EMAIL) &&
                preg_match('/@usach\.cl$/iD', $correo)) {
                $aceptado = $this->enviarCorreo($correo, $accion, $resultado);
                $estado = $aceptado ? 'ENVIADO' : ((int)$fila['CORREO_INTENTOS'] < 2 ? 'PENDIENTE' : 'REVISAR');
            } else {
                error_log('CRI_COLA_HELEN correo solicitud='.$p['c'].' destinatario_institucional_no_disponible');
            }
        } catch (Throwable $e) {
            error_log('CRI_COLA_HELEN correo '.get_class($e).' codigo='.(int)$e->getCode());
        }
        try {
            $this->ejecutar("UPDATE CRI_COLA_HELEN SET CORREO_ESTADO=:e,
                CORREO_PROXIMO=SYSTIMESTAMP+INTERVAL '5' MINUTE,
                CORREO_ENVIADO_EN=CASE WHEN :e='ENVIADO' THEN SYSTIMESTAMP END
                WHERE CLAVE=:c AND CORREO_ESTADO='ENVIANDO'", $p+['e'=>$estado]);
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
        error_log('CRI_COLA_HELEN correo estado='.$estado);
        return true;
    }

    private function enviarCorreo(string $correo, string $accion, string $resultado): bool
    {
        $clave = getenv('USACH_REPRO_SMTP_PASSWORD');
        if (!$clave) return false;
        require_once dirname(__DIR__, 2).'/webpay_usach/w_mail_class/class_PHPMailer.php';
        $mail = new PHPMailer();
        $mail->Mailer = 'smtp';
        $mail->Host = 'smtp.gmail.com';
        $mail->Port = 465;
        $mail->SMTPSecure = 'ssl';
        $mail->SMTPAuth = true;
        $mail->Timeout = 12;
        $mail->Username = $mail->From = 'agfcu@usach.cl';
        $mail->Password = $clave;
        $mail->FromName = 'Fondo Solidario USACH';
        $mail->CharSet = 'UTF-8';
        $mail->AddAddress($correo);
        $mail->Subject = 'HELEN | Resultado de '.$accion.' CRI';
        $mail->Body = $resultado."\n\nFondo Solidario de Crédito Universitario · USACH";
        return $mail->Send();
    }
}
