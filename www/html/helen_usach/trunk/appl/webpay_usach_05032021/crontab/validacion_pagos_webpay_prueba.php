<?php
ini_set('display_errors', 'On');
require_once(dirname(__FILE__)."/../../../../../commonlib_seven/trunk/php/auto_load.php");
require_once(dirname(__FILE__)."/../../../../../commonlib_seven/trunk/php/clases/class_PHPMailer.php");
require_once ("../../../appl.ini");

session::set('K_ROOT_URL', K_ROOT_URL);
session::set('K_ROOT_DIR', K_ROOT_DIR);

$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);

echo $db->current_date();
echo '<br>';
echo  $db->current_time();
echo '<br>';
$fecha_pago = base::str2date($db->current_date(), $db->current_time());
echo $fecha_pago;
echo '<br>';

$sql = "SELECT f_get_matricula(D.COD_DEUDOR, 3000) COD_CARRERA
						,SB.MONTO_CAPITAL * f_mon_get_valor_moneda(TD.COD_MONEDA) MONTO_CAPITAL
						,SB.MONTO_INTERES * f_mon_get_valor_moneda(TD.COD_MONEDA) MONTO_INTERES
						,SB.MONTO_MULTA * f_mon_get_valor_moneda(TD.COD_MONEDA) MONTO_MULTA
						,To_Char(WP.FECHA,'DD/MM/YYYY') FECHA_TRANSACCION
            			,To_Char(WP.FECHA,'HH24:MI:SS') HORA_TRANSACCION
						FROM WP_TRANSACCION  WP
						,BOLETA B
						,WP_SUB_BOLETA WPS
						,SUB_BOLETA SB 
				        ,PLAN_PAGO PP
				        ,DEUDOR D
				        ,DEUDA DEU
				        ,TIPO_DEUDA TD
						WHERE WP.COD_WP_TRANSACCION =2555
						AND WPS.COD_WP_TRANSACCION = WP.COD_WP_TRANSACCION
						AND SB.COD_SUB_BOLETA = WPS.COD_SUB_BOLETA
						AND B.COD_BOLETA = SB.COD_BOLETA
				        AND PP.COD_PLAN_PAGO = B.COD_PLAN_PAGO
				        AND DEU.COD_DEUDA = B.COD_DEUDA
				        AND D.COD_DEUDOR = DEU.COD_DEUDOR
				        AND TD.COD_TIPO_DEUDA = DEU.COD_TIPO_DEUDA";
					$result_monto = $db->build_results($sql);
					
				
				$COD_CARRERA = $result_monto[0]['COD_CARRERA'];
				$MONTO_CAPITAL = $result_monto[0]['MONTO_CAPITAL'];
				$MONTO_INTERES = $result_monto[0]['MONTO_INTERES'];
				$MONTO_MULTA = $result_monto[0]['MONTO_MULTA'];
				$FECHA_TRANSACCION = $result_monto[0]['FECHA_TRANSACCION'];
				$HORA_TRANSACCION = $result_monto[0]['HORA_TRANSACCION'];
				
$fecha_pago = base::str2date($FECHA_TRANSACCION, $HORA_TRANSACCION);				

echo $fecha_pago;

return;


$k_ruta_peticion = "https://webpay-server.usach.cl/api/common/default/get-transaction-detail";
$k_store_id = 10;
$cant_pagados = 0;
$sum_monto_total = 0;

$sp_bitacora = 'spw_bitacora_transaccion';
$param = "NULL,'CRONTAB','LLAMADO'";
$db->EXECUTE_SP($sp_bitacora,$param);

$sql = "SELECT COD_WP_TRANSACCION
				,TOKEN
				,MONTO
		FROM WP_TRANSACCION
        WHERE TIPO_PAGO_WEB = 'PAGO_SEGIC'
        AND EXITO IS NULL
        AND TOKEN IS NOT NULL
        ORDER BY COD_WP_TRANSACCION DESC";

$result = $db->build_results($sql);
if(count($result)>0){
    for ($i = 0; $i < count($result); $i++) {
        $numTransaction = $result[$i]['TOKEN'];
        $COD_WP_TRANSACCION = $result[$i]['COD_WP_TRANSACCION'];
        $MONTO_BD = $result[$i]['MONTO'];
        
        // abrimos la sesi�n cURL
        $ch = curl_init();
        // definimos la URL a la que hacemos la petici�n
        curl_setopt($ch, CURLOPT_URL,$k_ruta_peticion);
        // indicamos el tipo de petici�n: POST
        curl_setopt($ch, CURLOPT_POST, TRUE);
        // definimos cada uno de los par�metros
        curl_setopt($ch, CURLOPT_POSTFIELDS, "store_id=$k_store_id&numTransaction=$numTransaction");
        // recibimos la respuesta y la guardamos en una variable
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $remote_server_output = curl_exec ($ch);
        /*posibles respuestas
         * {"tipo":1,"success":false,"error":"El usuario cancela la transacci�n N� 307044","estado":"no"}
         * {"tipo":1,"success":true,"estado":2,"monto":"10","voucher":"307048","numTarjeta":"2345","codigoAuth":"966087","numCota":0}
         * */
        // cerramos la sesi�n cURL
        curl_close ($ch);
        
        //objeto $json_decode devuelve la transaccion ejemplo:
        //Array ( [tipo] => 1 [success] => 1 [estado] => 2 [monto] => 45186 [voucher] => 925984 [numTarjeta] => 8910 [codigoAuth] => 008414 [numCota] => 0 )
        //Array ( [tipo] => 1 [success] => [error] => El usuario cancela la transacción N° 925529 [estado] => no )
        $json_decode = json_decode($remote_server_output,true);
        
        echo $COD_WP_TRANSACCION;
        echo '<br>';
        
        print_r($json_decode);
        
        echo '<br>';
        echo '<br>';
        echo '<br>';
        echo '<br>';
        echo '<br>';
        
        $succes = $json_decode['success'];
        
        if($succes){
        	//el monto viene solo cuando succes = true
        	$monto = $json_decode['monto'];
        	$voucher = $json_decode['voucher'];
        	$numTarjeta = $json_decode['numTarjeta'];
        	$codigoAuth = $json_decode['codigoAuth'];
        	$numCota = $json_decode['numCota'];
        	$estado = $json_decode['estado'];
        	
        	if($MONTO_BD == $monto){
	            $sp = "spw_web_pay_pago";
	            $param = "$COD_WP_TRANSACCION,'1','S'";
	            $db->EXECUTE_SP($sp,$param);
	            
	            $sql_count = "SELECT count(*) COUNT
						FROM WP_TRANSACCION_WS
				        WHERE COD_WP_TRANSACCION =$COD_WP_TRANSACCION";
				
				$result_count = $db->build_results($sql_count);
	            $count = $result[0]['COUNT'];
	            
	            if($count == 0){
		            $sp = 'sp_wp_pago_transaccion_ws';
					$param = "'INSERT',$COD_WP_TRANSACCION,'null','$numTarjeta',null,null,null,null,null,'$codigoAuth',null,'$estado',$monto,null,$numCota,'CREDITO INSTITUCIONAL','$voucher'";
					
	        		if(!$db->EXECUTE_SP($sp,$param)){ 
						$sp_bitacora = 'spw_bitacora_transaccion';
						$param = "$COD_WP_TRANSACCION,'CRONTAB','Error sp_wp_pago_transaccion_ws' $param";
						$db->EXECUTE_SP($sp_bitacora,$param);
					}
	            }
	            else{
	            	echo '<br>';
		            echo 'Ya existe en WP_TRANSACCION_WS';
		            echo '<br>';
	            }
        	}
        	else {
        		$sp_bitacora = 'spw_bitacora_transaccion';
				$param = "$COD_WP_TRANSACCION,'CRONTAB','Montos Diferentes' $MONTO_BD - $monto";
				$db->EXECUTE_SP($sp_bitacora,$param);
				
				echo '<br>';
	            echo "Montos Diferentes $MONTO_BD - $monto";
	            echo '<br>';
        	}
        	
        	
            echo '<br>';
            echo 'Abono OK';
            echo '<br>';
            
            $cant_pagados++; 
            $sum_monto_total = $sum_monto_total + $monto;
	            
        }
        else{
        	$sp = "spw_web_pay_pago";
            $param = "$COD_WP_TRANSACCION,'0','S'";
            $db->EXECUTE_SP($sp,$param);
            
            echo '<br>';
            echo 'No pagado';
            echo '<br>';
        }
        
    }
    echo '<br>';
    echo 'Pagados: '.$cant_pagados;
    echo '<br>';
    echo '<br>';
    echo 'Abonos Totales: '.$sum_monto_total;
    echo '<br>';
}

$sp_bitacora = 'spw_bitacora_transaccion';
$param = "NULL,'CRONTAB','FINALIZADO'";
$db->EXECUTE_SP($sp_bitacora,$param);

?>