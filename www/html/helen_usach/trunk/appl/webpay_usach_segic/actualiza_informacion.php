<?php
require_once(dirname(__FILE__)."/../../../../commonlib_seven/trunk/php/auto_load.php");
require_once(dirname(__FILE__)."/../deudor/class_sql_deudor.php");
require_once(dirname(__FILE__)."/../deudor/class_direccion_deudor.php");
include("funciones.php");

class dw_direccion_web extends dw_direccion_deudor {
	function dw_direccion_web($tipo_direccion) {
		parent::dw_direccion_deudor($tipo_direccion, 'actualiza_direccion');
		$this->controls['COD_PAIS_'.$this->nom_tipo_direccion]->set_onChange("load_drop_down_web(this);");
		$this->controls['COD_REGION_'.$this->nom_tipo_direccion]->set_onChange("load_drop_down_web(this);");
		$this->controls['COD_CIUDAD_'.$this->nom_tipo_direccion]->set_onChange("load_drop_down_web(this);");
	}
}

class w_actualiza_direccion{
	var $dws = array();
	var $cod_deudor;

	function w_actualiza_direccion(){
		valida_inicio();
		$this->cod_deudor = session::get('cod_deudor');
		
		$t = new Template_appl("actualiza_informacion.html");
		
		$this->crea_dws();

		// draw
		$this->dws['dw_direccionP']->habilitar($t, true);
		$this->dws['dw_direccionC']->habilitar($t, true);
		
		session::set('w_actualiza_direccion', $this);
		print $t->toString();
	}
	function crea_dws() {
		// Direccion PARTICULAR
		$this->dws['dw_direccionP'] = new dw_direccion_web('P');
		$this->dws['dw_direccionP']->retrieve($this->cod_deudor);
		if ($this->dws['dw_direccionP']->row_count() == 0){
			$this->dws['dw_direccionP']->insert_row();
		}
		
		// Direccion COMERCIAL
		$this->dws['dw_direccionC'] = new dw_direccion_web('C');
		$this->dws['dw_direccionC']->retrieve($this->cod_deudor);
		if ($this->dws['dw_direccionC']->row_count() == 0){
			$this->dws['dw_direccionC']->insert_row();
		}
	}
	function save_direccion() {
		/////////////////////////
		// VMC, 16-02-2011
		// por ennredos de autoload �? no reconoce los datos de dw_direccion_deudor, por eso se vuelve a crear el objeto como medida parche
		$this->crea_dws();
		$this->dws['dw_direccionP']->entrable = true;
		$this->dws['dw_direccionC']->entrable = true;
		/////////////////////////
		
		$this->dws['dw_direccionP']->get_values_from_POST();
		$this->dws['dw_direccionC']->get_values_from_POST();
		
		$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
		$db->BEGIN_TRANSACTION();
		if ($this->dws['dw_direccionP']->update($db,$this->cod_deudor)){
			if ($this->dws['dw_direccionC']->update($db,$this->cod_deudor)){
				$db->COMMIT_TRANSACTION();
				header ('Location:'."error.php?error=2");
				return true;
			}
		}
		$db->ROLLBACK_TRANSACTION();
		header ('Location:'."error.php?error=3");
		return false;
	}
}

if (isset($_POST['b_enviar'])){
	$w = session::get('w_actualiza_direccion');
	$w->save_direccion();
}
else{
	new w_actualiza_direccion();
}
?>