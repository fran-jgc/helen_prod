<?php
ini_set('display_errors', 'ON');
require_once(dirname(__FILE__)."/../../../../commonlib_seven/trunk/php/auto_load.php");
require_once ("../../appl.ini");
require_once ("funciones.php");

class w_webpay_cupon {
	function w_webpay_cupon() {
		$data	= $_REQUEST['data'];
		$dato = explode('|', $data);
		$cod_estado_transaccion = $dato[0];
		$cod_transaccion = $dato[1];
		
		session::set('K_ROOT_DIR', K_ROOT_DIR);
		
		$t = new Template_appl("webpay_cupon.html");
		$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
		
		if ($cod_estado_transaccion == 'RECHAZADO') {
			$MENSAJE_TRANSACCION = "Su transacci&oacute;n no se ha podido efectuar con &eacute;xito, si el problema<br>persiste, comun&iacute;quese con su banco emisor";

			$sql_tbk = "SELECT	 '' DISPLAY_FRACASO
							    ,'none' DISPLAY_APROBADO
								,'TRANSACCION RECHAZADA' TITULO_TRANSACCION
							    ,'Su transaccion no se ha podido efectuar ' MENSAJE_TRANSACCION
							    ,'$cod_transaccion' NRO_COMPRA
							    ,'' NOM_COMPRADOR
							    ,'' NRO_TARJETA
							    ,'' MONTO_PAGO
							    ,'' FECHA_TRANSACCION
							    ,'' HORA_TRANSACCION
							    ,'' CODIGO_TRANSACCION
							    ,'' NRO_TRANSACCION
							    ,'' TIPO_TRANSACCION
							    ,'' NRO_CUOTAS
							    ,'' TIPO_CUOTAS
						FROM dual";
			
		}else if ($cod_estado_transaccion == 'APROBADO') {
			$cod_autorizacion = $dato[1];
			$fecha_transaccion = $dato[2];
			$tarjeta_final = $dato[3];
			$nro_cuota = $dato[4];
			$tipo_cuota = $dato[5];
			$orden_compra = $dato[6];
			$MENSAJE_TRANSACCION = "";
			
			$dato_compra = explode('_', $orden_compra);
			$tbk_rut = $dato_compra[0];
			$tbk_monto_pago = $dato_compra[1];
			$tbk_cod_transacion = $dato_compra[2];
			
			$db_pago = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
			$sql_pago	=  "SELECT	NOMBRE ||' '|| APELLIDO_PATERNO || ' '|| APELLIDO_MATERNO NOMBRE
							  FROM	deudor
							 WHERE	to_char(RUT) || DIG_VERIF = '$tbk_rut'";

			$result_pago = $db_pago->build_results($sql_pago);
			$monto_pesos = number_format($tbk_monto_pago, 0, ',', '.');
			//existe la posibilidad que el deudor page la deuda con datos de un tercero validar esa opcion
			$nom_deudor = $result_pago[0]['NOMBRE'];

			$sql_tbk = "SELECT	 'none' DISPLAY_FRACASO
							    ,'' DISPLAY_APROBADO
								,'TRANSACCION EXITOSA' TITULO_TRANSACCION
							    ,'' MENSAJE_TRANSACCION
							    ,'$tbk_cod_transacion' NRO_COMPRA
							    ,'$nom_deudor' NOM_COMPRADOR
							    ,'************$tarjeta_final' NRO_TARJETA
							    ,'$monto_pesos' MONTO_PAGO
							    ,SUBSTR('$fecha_transaccion',1,11) FECHA_TRANSACCION
							    ,SUBSTR('$fecha_transaccion',11,19) HORA_TRANSACCION
							    ,'$cod_autorizacion' CODIGO_TRANSACCION
							    ,'TRANSBANK' TIPO_TRANSACCION
							    ,'$nro_cuota' NRO_CUOTAS
							    ,'$tipo_cuota' TIPO_CUOTAS
						FROM dual";
		}

		$dw_transbank = new datawindow($sql_tbk);
		
		$dw_transbank->retrieve();
		$dw_transbank->habilitar($t, false);
		
		$t->setVar("MENSAJE_TRANSACCION", $MENSAJE_TRANSACCION);
		
		print $t->toString();
	}
}		
$w = new w_webpay_cupon();
?>