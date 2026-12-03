<?php
/** Identificar registros locales por su operacion, sin depender del rango nuevo. */
class RegistroCriLocal
{
    public static function esLocal($db,$id,$nro)
    {
        if((float)$nro>=9000000000)return true; // Numeracion anterior, tambien protegida.
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id))throw new RuntimeException('Identificador invalido.');
        $tabla=$db->build_results("SELECT COUNT(*) N FROM USER_TABLES WHERE TABLE_NAME='CRI_LOCAL_OPERACION'");
        if(!is_array($tabla)||!isset($tabla[0]['N']))throw new RuntimeException('No se pudo comprobar el origen de la reprogramacion.');
        if((int)$tabla[0]['N']===0)return false;
        $r=$db->build_results('SELECT COUNT(*) N FROM CRI_LOCAL_OPERACION WHERE COD_REPRO_RCS='.(int)$id);
        if(!is_array($r)||!isset($r[0]['N']))throw new RuntimeException('No se pudo comprobar la operacion local.');
        return (int)$r[0]['N']===1;
    }
}
