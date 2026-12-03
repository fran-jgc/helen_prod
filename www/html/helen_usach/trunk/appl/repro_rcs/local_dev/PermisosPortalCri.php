<?php
/** Autorizacion de servidor para aceptar emisiones del portal del deudor. */
class PermisosPortalCri
{
    public static function perfilPermitido($nombre)
    {
        $nombre=trim((string)$nombre);
        if(!preg_match('//u',$nombre)) $nombre=iconv('Windows-1252','UTF-8',$nombre);
        $nombre=strtr($nombre,array('Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u'));
        $nombre=strtolower(preg_replace('/[\s_]+/u','_',$nombre));
        return in_array($nombre,array('ejecutivo_administracion','jefe_de_contabilidad','ejecutiva_cobranza','jefe_de_cobranzas','administrador'),true);
    }
    public static function exigir($repo,$usuario)
    {
        $filas=$repo->consulta('SELECT P.COD_PERFIL,P.NOM_PERFIL,U.AUTORIZA_INGRESO FROM USUARIO U JOIN PERFIL P ON P.COD_PERFIL=U.COD_PERFIL WHERE U.COD_USUARIO=:u',array('u'=>$usuario));
        if(count($filas)!==1||$filas[0]['AUTORIZA_INGRESO']!=='S'||(!in_array((int)$filas[0]['COD_PERFIL'],array(1,4,5,7,8),true)||!self::perfilPermitido($filas[0]['NOM_PERFIL']))) {
            throw new RuntimeException('Su perfil no está autorizado para aceptar reprogramaciones emitidas desde el portal del deudor.');
        }
    }
}
