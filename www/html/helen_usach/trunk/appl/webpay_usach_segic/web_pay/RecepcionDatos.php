<?php
require_once(dirname(__FILE__)."/../../../../../commonlib_seven/trunk/php/auto_load.php");
require_once ("../../../appl.ini");
require_once ("../funciones.php");

$parametros = $_REQUEST['parametros'];
//$usuario.'&'.$password.'&'.$rut_deudor.'&'.$monto_abono_pesos.'&'.$codigo_trans
//fondoCreditoWebPay&WebPay&910131419&22153&13
$usuario = "fondoCreditoWebPay";  ///usuario de conexion
$password = "WebPay";	///password de conexion

$datos = base64_decode($parametros);

//$fp=fopen("privada.pem","r");
$fp=fopen("/var/www/cgi-helen/maestros/privada.pem","r");
$pub_key=fread ($fp,8192);

if(!openssl_get_privatekey($pub_key)) {
	$error = 1;	//echo"Error abriendo clave";
	$param_descripter = "ERROR_CLAVE";
}else if(!openssl_private_decrypt($datos, &$param_descripter, openssl_get_privatekey($pub_key))) {
	$error = 2; //echo "Error encriptando datos";
	$param_descripter = "ERROR_ENCRIPTADO";
}

$dato = explode('&', $param_descripter);
$usuario_webpay = $dato[0]; //rut+dig sin gion
$pass_webpay = $dato[1];
$rut_deudor = $dato[2];
$monto_abono_pesos = $dato[3];
$codigo_trans = $dato[4];
/***falta de descriptacion de datos**/

if($usuario_webpay == $usuario && $pass_webpay == $password){
	//Tipo de transacci�n (TR_NORMAL) LARGO = 50  TIPO = A
	$TBK_TIPO_TRANSACCION = 'TR_NORMAL';
	//Monto. Sin separadores de miles ni de decimales. Se asume los dos �ltimos d�gitos como valores decimales. LARGO = 10  TIPO = N
	$TBK_MONTO = $monto_abono_pesos.'00'; //se agrega 2 ceros que corresponde a los decimales de pago
	//Orden de compra, generado por el comercio. LARGO = 26 TIPO = A
	$TBK_ORDEN_COMPRA = $codigo_trans;
	//Identificador de sesi�n. (opcional) LARGO = 61 TIPO = A
	$TBK_ID_SESION = '';
	/******se cambia y apunta al servidor que corresponde usach_pro******************/
	//$TBK_URL_EXITO = 'http://201.238.213.60/wan/helen/trunk/appl/webpay_usach/web_pay/exito.php';
	//$TBK_URL_FRACASO = 'http://201.238.213.60/wan/helen/trunk/appl/webpay_usach/web_pay/fracaso.php';

	$TBK_URL_EXITO = 'http://sishelen.usach.cl/new_helen_pro/helen/trunk/appl/webpay_usach/web_pay/exito.php';
	$TBK_URL_FRACASO = 'http://sishelen.usach.cl/new_helen_pro/helen/trunk/appl/webpay_usach/web_pay/fracaso.php';

	//S�lo se env�a para caso de pago CI. (opcional) Monto correspondiente de cada cuota. LARGO = 9 TIPO = N
	$TBK_MONTO_CUOTA = '';
	//S�lo se env�a para caso de pago CI. (opcional) N�mero de cuotas a pagar. LARGO = 2 TIPO = N
	$TBK_NUMERO_CUOTAS = '';
	
	//header('Location: '."consulta_deuda.php?TBK_TIPO_TRANSACCION=".$TBK_TIPO_TRANSACCION."TBK_MONTO");
	
//	$url  = 'http://201.238.213.60/cgi_helen/cgi-bin/tbk_bp_pago.cgi?TBK_TIPO_TRANSACCION='.$TBK_TIPO_TRANSACCION;
	$url  = 'http://sishelen.usach.cl/cgi-helen/tbk_bp_pago.cgi?TBK_TIPO_TRANSACCION='.$TBK_TIPO_TRANSACCION;
	$url .= '&TBK_MONTO='.$TBK_MONTO;
	$url .= '&TBK_ORDEN_COMPRA='.$TBK_ORDEN_COMPRA;
	$url .= '&TBK_ID_SESION='.$TBK_ID_SESION;
	$url .= '&TBK_URL_EXITO='.$TBK_URL_EXITO;
	$url .= '&TBK_URL_FRACASO='.$TBK_URL_FRACASO;
	$url .= '&TBK_MONTO_CUOTA='.$TBK_MONTO_CUOTA;
	$url .= '&TBK_NUMERO_CUOTAS='.$TBK_NUMERO_CUOTAS;
	
	header ('Location: '.$url);
}else{
	$error = 1;
	echo "error al encriptar";
}
?>
