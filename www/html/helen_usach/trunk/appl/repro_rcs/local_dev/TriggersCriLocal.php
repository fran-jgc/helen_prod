<?php
/** Solo admite el trigger revisado en seefhm.xls, sin modificarlo. */
class TriggersCriLocal
{
    public static function validar($triggers,$fuentes)
    {
        foreach($triggers as $t){
            $nombre=$t['TRIGGER_NAME'];
            if($nombre!=='TR_DEUDA'||$t['TABLE_NAME']!=='DEUDA'||
               trim($t['TRIGGER_TYPE'])!=='BEFORE EACH ROW'||
               trim($t['TRIGGERING_EVENT'])!=='INSERT OR UPDATE'){
                throw new RuntimeException('Trigger activo no revisado: '.$nombre.'. No deshabilitarlo; revisar su codigo.');
            }
            $texto=isset($fuentes[$nombre])?$fuentes[$nombre]:'';
            $texto=str_replace(array("\r\n","\r"),"\n",$texto);
            $texto=trim(preg_replace('/[ \t]+$/m','',$texto));
            if(!hash_equals('bfde920e8821b27517ca5d33bf3dc85b80a82acc5883b9affa769a4840c82c03',hash('sha256',$texto))){
                throw new RuntimeException('TR_DEUDA difiere de la version revisada. Conservarlo y exportar su codigo actualizado.');
            }
        }
    }
}
