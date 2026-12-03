<?php
require_once(dirname(__FILE__)."/../../../../commonlib_seven/trunk/php/auto_load.php");

$cod_campo = $_REQUEST['cod_campo'];
$value = $_REQUEST['value'];

switch ($cod_campo) {
	case 'COD_PAIS': 
		$sql = sql_deudor::get_sql('DD_REGION');
		$nom = 'NOM_REGION';
		break;
	case 'COD_REGION': 
		$sql = sql_deudor::get_sql('DD_CIUDAD');
		$nom = 'NOM_CIUDAD';
		break;
	case 'COD_CIUDAD': 
		$sql = sql_deudor::get_sql('DD_COMUNA');
		$nom = 'NOM_COMUNA';
		break;
}
$sql = base::replace_KEYS($sql, array($value));
$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
$result = $db->build_results($sql);
for($i=0; $i<count($result); $i++)
	$result[$i][$nom] = urlencode($result[$i][$nom]);  
print urlencode(json_encode($result));
?>