<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1" />
<title></title>
<link href="style_web_pay_usach.css" rel="stylesheet" type="text/css" />
</head>
<body>
<table width="800" border="0">
	<tr>
		<td bgcolor="#FFFFFF" align="center">
		<?php
		$error = 1;
		$error = $_REQUEST['error'];
			
		if($error == 1){
			echo "USUARIO NO HA INICIADO SESSION.";
		}
		else if($error == 2){
			echo "SE HA ACTUALIZADO SU INFORMACIÓN.";
		}
		else if($error == 3){
			echo "HA OCURRIDO UN ERROR INESPERADO, VUELVA A INTENTAR NUEVAMENTE.";
		}
		else if($error == 4){
			echo "SU DECLARACION YA ESTA CONFIRMADA, NO PUEDE SER MODIFICADA.";
		}
		else if($error == 5){
			echo "SU CLAVE FUE CAMBIADA.";
		}
		else if($error == 6){
			echo "Debe Actualizar su dirección antes de Continuar.";
			
			$script  = '<table width="90%" align="center">
							<tr class="camp_sesion">
								<td colspan="3" height="26"></td>
							</tr>
							<tr>
								<td></td>
								<td align="center">
									<input type="submit" name="b_ingresar" id="b_ingresar" value="Actualizar Dirección" onclick=window.location="actualiza_informacion.php" class="button" />
								</td>							
							</tr>
						</table>';
			echo $script;
		}
		?></td>
	</tr>
</table>
</body>
</html>