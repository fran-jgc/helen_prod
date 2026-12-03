<?php
require_once(dirname(__FILE__)."/../../../../commonlib_seven/trunk/php/auto_load.php");

$cod_deuda = $_REQUEST['cod_deuda'];
$cod_deudor = session::get('COD_DEUDOR');

$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
$sql = "SELECT	 pp.COD_PLAN_PAGO
				,pp.NRO_CUOTA
				,pp.ANO_COBRO
				,to_char(pp.FECHA_VENCTO, 'dd/mm/yyyy') FECHA_VENCTO
				,f_pp_saldo_plan_pago(pp.COD_PLAN_PAGO, sysdate) SALDO
				,round(f_pp_saldo_plan_pago(pp.COD_PLAN_PAGO, sysdate) * f_mon_get_valor_moneda(td.COD_MONEDA, sysdate),0) SALDO_PESOS
		FROM	plan_pago pp, deuda de, tipo_deuda td
		WHERE	pp.COD_DEUDA = $cod_deuda
		AND		pp.COD_DEUDA = de.COD_DEUDA
		AND		de.COD_TIPO_DEUDA = td.COD_TIPO_DEUDA
		AND		pp.COD_ESTADO_PLAN_PAGO <> 3	-- PAGADA
		ORDER BY pp.NRO_CUOTA ASC";

$result = $db->build_results($sql);
$row_count = $db->count_rows();
if ($row_count == 0){
	print urlencode('NO_EXISTE_PLAN_PAGO');
}else{
	$result 	= $db->build_results($sql);
	print urlencode(json_encode($result));
}
?>