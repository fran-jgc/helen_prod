<?php
ini_set('display_errors', 'On');
require_once(dirname(__FILE__)."/../../../../../commonlib_seven/trunk/php/auto_load.php");
require_once ("../../../appl.ini");

session::set('K_ROOT_DIR', K_ROOT_DIR);

echo 'entra';
echo '<br>';
///////////// legacy
			/*$K_TIPO_BD = "oci";
			$K_SERVER = "(DESCRIPTION=(ADDRESS_LIST=(ADDRESS=(PROTOCOL=TCP)(HOST=158.170.10.206)(PORT = 1521)))(CONNECT_DATA=(SERVICE_NAME=finatstps)))";
			$K_BD = "CONS_INTERNET_EX";
			$K_USER ="CONS_INTERNET_EX";
			$K_PASS = "consulta2019";*/
			
///////////// legacy
			$K_TIPO_BD = "oci";
			$K_SERVER = "(DESCRIPTION=(ADDRESS_LIST=(ADDRESS=(PROTOCOL=TCP)(HOST=bdprdlegacy.usach.cl)(PORT = 1521)))(CONNECT_DATA=(SERVICE_NAME=FINA)))";
			$K_BD = "FINA";
			$K_USER ="CONS_INTERNET_EX";
			$K_PASS = "consulta2019";
			
			
			

			$db_segic = new database($K_TIPO_BD, $K_SERVER, $K_BD, $K_USER, $K_PASS);
			print_r($db_segic);
			echo 'conexion';
			echo '<br>';
			
				
					$sql = "Paq_FondoCredito.pro_ConsPagoWebFC('16971486K','264718',{RESULT})";
					//$sql = "SELECT 'Hola' FROM dual";
					echo $sql;
					echo '<br>';
					$result_consulta = $db_segic->build_results2($sql);
					
					if(count($result_consulta)>0){
						echo 'vienen registros de legacy';
						
						$NUM_TRANS_CONS = $result_consulta[0]['NUM_TRANS'];
						$FECPAGO_CONS = $result_consulta[0]['FEC_PAGO'];
						$RUT_CONS = $result_consulta[0]['RUT_ALUMNO'];
						$CARR_CONS = $result_consulta[0]['CARRERA'];
						$COD_COMERCIO_CONS = $result_consulta[0]['COD_COMERCIO'];
						$CAPITAL_CONS = $result_consulta[0]['CAPITAL'];
						$INTERES_CONS = $result_consulta[0]['INTERES'];
						$MULTA_CONS = $result_consulta[0]['MULTA'];
						$ESTADO_CONS = $result_consulta[0]['ESTADO'];
						
					}
					else{
						echo 'NO vienen';
					}
					
					print_r($result_consulta);


?>