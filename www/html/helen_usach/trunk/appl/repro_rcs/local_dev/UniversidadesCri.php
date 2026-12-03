<?php
/** Datos vigentes de UNIVERSIDAD; no inventa domicilios para codigos desconocidos. */
class UniversidadesCri
{
    private static function texto($v,$campo)
    {
        $v=trim((string)$v);
        if(!preg_match('//u',$v))$v=iconv('Windows-1252','UTF-8',$v);
        if($v===false||$v===''||strpos($v,"\xEF\xBF\xBD")!==false)throw new RuntimeException('Dato del beneficiario ausente o con caracteres danados: '.$campo);
        return $v;
    }
    public static function beneficiario($p)
    {
        foreach(array('COD_UNIVERSIDAD','NOM_UNIVERSIDAD','RUT_UNIVERSIDAD','DIG_VERIF_UNIVERSIDAD','DIRECCION_UNIVERSIDAD') as $k){
            if(!isset($p[$k])||trim((string)$p[$k])==='')throw new RuntimeException('Falta dato del beneficiario: '.$k);
        }
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$p['COD_UNIVERSIDAD']))throw new RuntimeException('Codigo de universidad invalido.');
        $codigo=(int)$p['COD_UNIVERSIDAD'];$rut=(string)$p['RUT_UNIVERSIDAD'];$dv=strtoupper(trim((string)$p['DIG_VERIF_UNIVERSIDAD']));
        if(!preg_match('/^[1-9][0-9]{0,8}$/D',$rut)||!preg_match('/^[0-9K]$/D',$dv))throw new RuntimeException('RUT del beneficiario invalido: universidad '.$codigo);
        $suma=0;$factor=2;
        for($i=strlen($rut)-1;$i>=0;$i--){$suma+=(int)$rut[$i]*$factor;$factor=$factor===7?2:$factor+1;}
        $resto=11-$suma%11;$esperado=$resto===11?'0':($resto===10?'K':(string)$resto);
        if($dv!==$esperado)throw new RuntimeException('Digito verificador del beneficiario no coincide: universidad '.$codigo);
        $nombre=self::texto($p['NOM_UNIVERSIDAD'],'nombre universidad '.$codigo);
        $direccion=self::texto($p['DIRECCION_UNIVERSIDAD'],'direccion universidad '.$codigo);
        // Localidades ya contrastadas con los documentos/datos aportados.
        $conocidos=array(2=>array('SANTIAGO','SANTIAGO'),4=>array('VALPARAISO','VALPARAISO'),6=>array('ESTACION CENTRAL','SANTIAGO'),21=>array('Santiago','Santiago'));
        if(isset($conocidos[$codigo])){$comuna=$conocidos[$codigo][0];$ciudad=$conocidos[$codigo][1];}
        else{
            // El catalogo exportado entrega la localidad al final del domicilio.
            // Se conserva esa localidad sin deducir una ciudad diferente.
            $partes=preg_split('/\s+-\s+/u',$direccion);
            if(count($partes)<2)throw new RuntimeException('Falta localidad al final del domicilio de la universidad '.$codigo.' (direccion - localidad).');
            $localidad=trim(end($partes));
            if(!preg_match('/^[\p{L}][\p{L}\p{M} .\x{2019}\x{0027}-]*$/u',$localidad))throw new RuntimeException('Localidad del beneficiario invalida: universidad '.$codigo);
            $comuna=$localidad;$ciudad=$localidad;
            if(preg_match('/^[NnÑñ][Uu][NnÑñ][Oo][Aa]$/u',$localidad))$ciudad='SANTIAGO';
        }
        $nombres=array(2=>'PONTIFICIA UNIVERSIDAD CATOLICA DE CHILE',4=>'PONTIFICIA UNIVERSIDAD CATOLICA DE VALPARAISO',6=>'UNIVERSIDAD DE SANTIAGO',21=>'UNIVERSIDAD TECNOLOGICA METROPOLITANA');
        if(isset($nombres[$codigo]))$nombre=$nombres[$codigo];
        return array('COD_UNIVERSIDAD_PAGARE'=>$codigo,'BENEFICIARIO_NOMBRE'=>$nombre,
            'BENEFICIARIO_RUT'=>number_format((float)$rut,0,',','.').'-'.$dv,
            'BENEFICIARIO_DIRECCION'=>$direccion,'BENEFICIARIO_COMUNA'=>$comuna,'BENEFICIARIO_CIUDAD'=>$ciudad);
    }
}
