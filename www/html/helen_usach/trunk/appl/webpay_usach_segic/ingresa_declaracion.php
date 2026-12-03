<?php
	include("funciones.php");
	valida_inicio(); 
?>
<!DOCTYPE HTML PUBLIC "-//IETF//DTD HTML//EN">
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1"/>
<title>Sistema Helen</title>
<link href="style_web_pay_usach.css" rel="stylesheet" type="text/css" />
<script charset="iso-8859-1" src="{K_ROOT_URL}../../commonlib_seven/trunk/script_js/edit_filter.js" type="text/javascript"></script>
<script charset="iso-8859-1" src="{K_ROOT_URL}../../commonlib_seven/trunk/script_js/general.js" type="text/javascript"></script>
<script charset="iso-8859-1" src="../declaracion/declaracion.js" type="text/javascript"></script>

<link type="text/css" rel="stylesheet" href="estilos.css">
<link href="style_web_pay_usach.css" rel="stylesheet" type="text/css" />
</head>
<body>	
<div class="container">
<form action="" method="post" name="input" id="input" enctype="multipart/form-data">

	<h3>Declare sus Ingresos</h3>						

	<div class="sesion">
		<a href="cambio_clave.php">Cambio de clave</a>
		<a href="cerrar_sesion.php">Cerrar sesi�n</a>
	</div>
	<ul class="puntuacion">
		<li>Antes de Ingresar al <a href="declara_jurada.php" target="mainFrame">Formulario de Declaraci�n de Ingresos</a> lea los documentos que se muestran acontinuaci�n:</li>
		<li>Instructivo de llenado Formulario Ley 19848 (<a href="descarga_archivo.php?archivo=Formulario_Ley_19848">Descargar PDF</a>)</li>
		<li>Instructivo de llenado Formulario Ley 19287 (<a href="descarga_archivo.php?archivo=Formulario_Ley_19287">Descargar PDF</a>)</li>
		<li>NOTA: Para imprimir su declaraci�n jurada es necesario tener instalado Acrobat Reader."  => (<a href="descarga_archivo.php?archivo=adobe_reader">Bajar Aqui</a>)</li>
	</ul>

	<p class="alert">NO OLVIDAR HABILITAR VENTANAS EMERGENTES (POP-UP).</p>

	<ul>"Si tiene dudas con respecto a la habilitaci�n de ventanas emergentes (<a href="http://support.mozilla.org/es/kb/Ventanas%20emergentes#os=win&browser=fx35" target="_blank">ingrese aqu�)</a>"</ul>
</div>

</form>
</body>				
</html>