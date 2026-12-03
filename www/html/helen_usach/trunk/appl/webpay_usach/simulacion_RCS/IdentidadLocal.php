<?php
/** Estado privado de la sesion del portal; nunca guarda el codigo en claro. */
class IdentidadLocal
{
    public static function solicitar(&$estado, $deudor, $email, $ahora, $enviar)
    {
        if (isset($estado['envio']) && $ahora - $estado['envio'] < 60) {
            throw new RuntimeException('Espere un minuto antes de solicitar otro codigo.');
        }
        $codigo = (string)random_int(100000, 999999);
        // Invalida tambien la verificacion anterior al reenviar.
        $estado = array('deudor'=>(string)$deudor, 'email'=>$email, 'envio'=>$ahora, 'intentos'=>0);
        if (!$enviar($email, $codigo)) {
            throw new RuntimeException('No se pudo enviar el correo. Intente nuevamente mas tarde.');
        }
        $estado['hash'] = password_hash($codigo, PASSWORD_DEFAULT);
        $estado['vence'] = $ahora + 600;
    }

    public static function verificar(&$estado, $deudor, $email, $codigo, $ahora)
    {
        if (!isset($estado['hash']) || $estado['deudor'] !== (string)$deudor ||
            $estado['email'] !== $email || $ahora >= $estado['vence'] || $estado['intentos'] >= 5) {
            throw new RuntimeException('Solicite un nuevo codigo: el anterior vencio o agoto sus intentos.');
        }
        $estado['intentos']++;
        if (!is_string($codigo) || !password_verify($codigo, $estado['hash'])) {
            throw new RuntimeException('Codigo incorrecto.');
        }
        unset($estado['hash']);
        $estado['verificado_hasta'] = $ahora + 1800;
    }

    public static function autorizado($estado, $deudor, $email, $ahora)
    {
        return isset($estado['verificado_hasta']) && $estado['deudor'] === (string)$deudor &&
            $estado['email'] === $email && $ahora < $estado['verificado_hasta'];
    }
}
