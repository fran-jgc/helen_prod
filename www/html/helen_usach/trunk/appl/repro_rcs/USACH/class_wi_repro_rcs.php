<?php
class wi_repro_rcs extends wi_repro_rcs_base {
    // CRI_LOCAL_GUARDADO_PROPERTY_V1
    public $cri_local_solicitud = null;
    private static $omitirAvisoDeGuardado = false;

    public static function message($msg)
    {
        if (self::$omitirAvisoDeGuardado && is_string($msg) &&
            strpos($msg, 'No se pudo grabar el registro.') === 0) {
            self::$omitirAvisoDeGuardado = false;
            return;
        }
        parent::message($msg);
    }

	
    function __construct($cod_item_menu) {
        parent::__construct($cod_item_menu); 
		$this->dws['dw_repro_deuda'] = new dw_repro_deuda_base();
	}
	function new_record() {
        // CRI_LOCAL_GUARDADO_NEW_V1_BEGIN
        if (defined('K_CRI_GUARDADO_LOCAL_DEV') && K_CRI_GUARDADO_LOCAL_DEV === true) {
            require_once(dirname(__FILE__).'/../local_dev/GuardadoCriLocal.php');
            GuardadoCriLocal::entornoWeb();
            $this->cri_local_solicitud = bin2hex(random_bytes(16));
            session::set('CRI_LOCAL_FORM_TOKEN', $this->cri_local_solicitud);
        }
        // CRI_LOCAL_GUARDADO_NEW_V1_END

		
		$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
		
		$this->dws['dw_repro_rcs']->set_entrable('COD_ESTADO_REPRO_RCS', false);
		$this->dws['dw_repro_rcs']->set_entrable('RECIBIDO_DOCTO', false);
        $this->dws['dw_repro_rcs']->insert_row();
        
        /////////// SE SETEA FECHA Y USUARIO CUANDO ES UN NEW_RECORD //////////////////////
        $this->dws['dw_repro_rcs']->set_item(0, 'FECHA_REPRO_RCS', $this->current_date());
		$this->dws['dw_repro_rcs']->set_item(0, 'COD_USUARIO', $this->cod_usuario);
		
		$sql = "SELECT NOM_USUARIO FROM USUARIO WHERE COD_USUARIO = $this->cod_usuario";
		$result = $db->build_results($sql);
		$this->dws['dw_repro_rcs']->set_item(0, 'NOM_USUARIO',$result[0]['NOM_USUARIO']);
		///////////////////////////////////////////////////////////////////////////////////
		$this->dws['dw_repro_rcs']->set_item(0, 'COD_ESTADO_REPRO_RCS',1);
		
		$this->b_print_visible= false;
        
    }
	function load_record(){
		parent::load_record();
	}
	
    private function colaGuardadoCri(string $clave)
    {
        if (!defined('K_CRI_COLA_HELEN_PRD') || K_CRI_COLA_HELEN_PRD !== true) return null;
        require_once dirname(__FILE__).'/../local_dev/ColaGuardadoCri.php';
        $cola = new ColaGuardadoCri();
        if ($cola->estado($clave) === 'PENDIENTE') {
            throw new RuntimeException('La solicitud ya está pendiente. HELEN la reintentará automáticamente.');
        }
        return $cola;
    }

    function save_record($db){
        self::$omitirAvisoDeGuardado = false;
        // CRI_LOCAL_GUARDADO_SAVE_V1_BEGIN
        $guardadoLocal = defined('K_CRI_GUARDADO_LOCAL_DEV') && K_CRI_GUARDADO_LOCAL_DEV === true;
        $esNueva = $this->is_new_record();
        $cola = null;
        $solicitudCola = null;
        try {
            if (!$esNueva) {
                $id = (string)$this->get_key();
                if (!preg_match('/^[1-9][0-9]{0,9}$/D',$id)) throw new RuntimeException('Identificador invalido.');
                $marca = $db->build_results('SELECT NRO_REPRO_RCS,ORIGEN,COD_ESTADO_REPRO_RCS FROM REPRO_RCS WHERE COD_REPRO_RCS='.(int)$id);
                if (!is_array($marca) || count($marca)!==1 || !isset($marca[0]['NRO_REPRO_RCS'])) {
                    throw new RuntimeException('Registro no encontrado.');
                }
                require_once(dirname(__FILE__).'/../local_dev/RegistroCriLocal.php');
                $folio = $marca[0]['NRO_REPRO_RCS'];
                $esLocal = RegistroCriLocal::esLocal($db,$id,$folio);
                $origen = trim((string)$marca[0]['ORIGEN']);
                $confirmarHistoricaHelen = $origen === 'HELEN'
                    && (string)$marca[0]['COD_ESTADO_REPRO_RCS'] === '1'
                    && (string)$this->dws['dw_repro_rcs']->get_item(0,'COD_ESTADO_REPRO_RCS') === '2';
                if ($guardadoLocal && !$esLocal && ($origen === 'WEB' || $confirmarHistoricaHelen)
                    && preg_match('/^[1-9][0-9]{0,5}$/D',(string)$folio) && (int)$folio<400000) {
                    // Las emisiones históricas elegibles conservan el guardado anterior.
                    $guardadoLocal = false;
                }
                if (!$guardadoLocal && $esLocal) {
                    throw new RuntimeException('Registro local de desarrollo: no se permite enviarlo al flujo externo.');
                }
            }
            if ($guardadoLocal) {
                require_once(dirname(__FILE__).'/../local_dev/GuardadoCriLocal.php');
                GuardadoCriLocal::entornoWeb();
                if (!$esNueva) {
                    require_once(dirname(__FILE__).'/../local_dev/ConfirmacionCriLocal.php');
                    $dw = $this->dws['dw_repro_rcs'];
                    if ((string)$dw->get_item(0,'COD_ESTADO_REPRO_RCS') === '3') {
                        require_once dirname(__FILE__).'/../local_dev/AnulacionCriLocal.php';
                        $recibido = (string)$dw->get_item(0,'RECIBIDO_DOCTO');
                        $cola = $this->colaGuardadoCri('ANULAR:'.$id);
                        if ($cola && $recibido === 'N') {
                            $registro = $cola->consulta("SELECT r.*,TO_CHAR(r.FECHA_REPRO_RCS,'YYYY-MM-DD') FECHA_LOCAL
                                FROM REPRO_RCS r WHERE COD_REPRO_RCS=:id", ['id'=>(int)$id]);
                            if (count($registro) === 1 && (int)$registro[0]['COD_ESTADO_REPRO_RCS'] === 1) {
                                $solicitudCola = ['tipo'=>'anular','id'=>(int)$id,'recibido'=>$recibido,
                                    'huella'=>ConfirmacionCriLocal::huellaRegistro($registro[0])];
                            }
                        }
                        $anulacion = new AnulacionCriLocal(new RepoConfirmacionCri());
                        $anulacion->anular((int)$id, session::get('COD_USUARIO'),
                            (string)$dw->get_item(0,'RECIBIDO_DOCTO'));
                        $this->b_print_visible = false;
                        return true;
                    }
                    $confirmacion = new ConfirmacionCriLocal(new RepoConfirmacionCri());
                    if ((string)$dw->get_item(0,'COD_ESTADO_REPRO_RCS') === '2') {
                        $cola = $this->colaGuardadoCri('CONFIRMAR:'.$id);
                        if ($cola) {
                            $registro = $cola->consulta("SELECT r.*,TO_CHAR(r.FECHA_REPRO_RCS,'YYYY-MM-DD') FECHA_LOCAL
                                FROM REPRO_RCS r WHERE COD_REPRO_RCS=:id", ['id'=>(int)$id]);
                            if (count($registro) === 1 && (int)$registro[0]['COD_ESTADO_REPRO_RCS'] === 1) {
                                $solicitudCola = ['tipo'=>'confirmar','id'=>(int)$id,
                                    'recibido'=>$dw->get_item(0,'RECIBIDO_DOCTO'),'obs'=>(string)$dw->get_item(0,'OBS'),
                                    'huella'=>ConfirmacionCriLocal::huellaRegistro($registro[0])];
                            }
                        }
                    }
                    $confirmacion->confirmar($this->get_key(),session::get('COD_USUARIO'),
                        $dw->get_item(0,'COD_ESTADO_REPRO_RCS'),$dw->get_item(0,'RECIBIDO_DOCTO'),
                        (string)$dw->get_item(0,'OBS'));
                    $this->b_print_visible = true;
                    return true;
                }
                $dw = $this->dws['dw_repro_rcs'];
                $entrada = array('deudor'=>$dw->get_item(0,'COD_DEUDOR'),'fecha'=>$dw->get_item(0,'FECHA_REPRO_RCS'),
                    'pago'=>$dw->get_item(0,'MONTO_PAGO_INICIAL'),'cuotas'=>$dw->get_item(0,'CANT_CUOTA'),
                    'estado'=>$dw->get_item(0,'COD_ESTADO_REPRO_RCS'),'obs'=>$dw->get_item(0,'OBS'));
                $clave = 'CRI_LOCAL_REV_'.$this->cri_local_solicitud;
                $revision = session::is_set($clave) ? session::get($clave) : null;
                if (is_string($this->cri_local_solicitud) && preg_match('/^[a-f0-9]{32}$/D',$this->cri_local_solicitud)) {
                    $cola = $this->colaGuardadoCri('CREAR:'.$this->cri_local_solicitud);
                    if ($cola && is_array($revision) && ($revision['vence'] ?? 0) > time()) {
                        $solicitudCola = ['tipo'=>'crear','entrada'=>$entrada,'token'=>$this->cri_local_solicitud,'revision'=>$revision];
                    }
                }
                $servicio = new GuardadoCriLocal(new RepoCriOracle());
                $creada = $servicio->crear($entrada,session::get('COD_USUARIO'),$this->cri_local_solicitud,$revision);
                $dw->set_item(0,'COD_REPRO_RCS',$creada['COD_REPRO_RCS']);
                $this->b_print_visible = true;
                return true;
            }
        } catch (Throwable $e) {
            if ($e->getCode() === 54 && $cola && $solicitudCola) {
                try {
                    $tipo = $solicitudCola['tipo'];
                    $claveCola = strtoupper($tipo).':'.($tipo === 'crear' ? $solicitudCola['token'] : $solicitudCola['id']);
                    $accion = ['crear'=>'Creación', 'confirmar'=>'Confirmación', 'anular'=>'Anulación'];
                    $cola->encolar($claveCola,(int)session::get('COD_USUARIO'),$solicitudCola);
                    $this->alert($accion[$tipo].' pendiente. HELEN reintentará durante un máximo de dos horas.');
                    self::$omitirAvisoDeGuardado = true;
                    return false;
                } catch (Throwable $errorCola) {
                    $e = $errorCola;
                }
            }
            $this->alert('Guardado cancelado: '.$e->getMessage());
            return false;
        }
        // CRI_LOCAL_GUARDADO_SAVE_V1_END

    	$cod_repro				= $this->get_key();
		$fecha_repro_rcs		= $this->dws['dw_repro_rcs']->get_item(0, 'FECHA_REPRO_RCS');
		$cod_usuario			= $this->dws['dw_repro_rcs']->get_item(0, 'COD_USUARIO');
		$COD_ESTADO_REPRO_RCS	= $this->dws['dw_repro_rcs']->get_item(0, 'COD_ESTADO_REPRO_RCS');
		$cod_deudor				= $this->dws['dw_repro_rcs']->get_item(0, 'COD_DEUDOR');
		$porc_pago_inicial		= $this->dws['dw_repro_rcs']->get_item(0, 'PORC_PAGO_INICIAL');
		$monto_pago_inicial		= $this->dws['dw_repro_rcs']->get_item(0, 'MONTO_PAGO_INICIAL');
		$cant_cuota				= $this->dws['dw_repro_rcs']->get_item(0, 'CANT_CUOTA');
		$porc_dscto_multa		= $this->dws['dw_repro_rcs']->get_item(0, 'PORC_DSCTO_MULTA_H');
		$monto_dscto_multa		= $this->dws['dw_repro_rcs']->get_item(0, 'MONTO_DSCTO_MULTA_H');
		$monto_a_reprogramar	= $this->dws['dw_repro_rcs']->get_item(0, 'MONTO_A_REPROGRAMAR_H');
		$monto_cuota			= $this->dws['dw_repro_rcs']->get_item(0, 'MONTO_CUOTA_H');
		$obs					= $this->dws['dw_repro_rcs']->get_item(0, 'OBS');
		$recibido_docto			= $this->dws['dw_repro_rcs']->get_item(0, 'RECIBIDO_DOCTO');
			
		$cod_repro 			= ($cod_repro =='') ? "null" : $cod_repro;
		$obs 				= ($obs =='') ? "null" : "'".$obs."'";
		$fecha_repro_rcs = $this->str2date($fecha_repro_rcs);
		
		$porc_pago_inicial	= str_replace(",",".", $porc_pago_inicial);
		$monto_pago_inicial	= str_replace(",",".", $monto_pago_inicial);
		$porc_dscto_multa	= str_replace(",",".", $porc_dscto_multa);
		$monto_dscto_multa	= str_replace(",",".", $monto_dscto_multa);
		$monto_a_reprogramar= str_replace(",",".", $monto_a_reprogramar);
		$monto_cuota		= str_replace(",",".", $monto_cuota);
		
		/*
		$param = "'$operacion'
					,$cod_repro
					,$fecha_repro_rcs
					,$cod_usuario
					,$COD_ESTADO_REPRO_RCS
					,$cod_deudor			
					,$porc_pago_inicial
					,$monto_pago_inicial
					,$cant_cuota
					,$porc_dscto_multa
					,$monto_dscto_multa
					,$monto_a_reprogramar
					,$monto_cuota
					,$obs
					,'$recibido_docto'
					";
		
			//echo 	'2'.$param;	
		*/
    	if ($this->is_new_record()){
    		
			//$db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
	    	$sql_deudor =  "select 
	    				(SELECT f_get_parametro(3) FROM dual) COD_UNIVERSIDAD
						,RUT
						,DIG_VERIF
						,NOMBRE
						,APELLIDO_PATERNO
						,APELLIDO_MATERNO
						,DIRECCION
						,(SELECT NOM_COMUNA FROM COMUNA CO WHERE CO.COD_COMUNA = DI.COD_COMUNA) NOM_COMUNA
						,(SELECT NOM_CIUDAD FROM CIUDAD CI WHERE CI.COD_CIUDAD = DI.COD_CIUDAD) NOM_CIUDAD
						,EMAIL
						,TELEFONO
						,CELULAR
				from DEUDOR DE left outer join DIRECCION DI on DE.COD_DEUDOR = DI.COD_DEUDOR
					and di.cod_direccion = f_get_direccion_deudor (de.COD_DEUDOR, 'P')
				where de.COD_DEUDOR = $cod_deudor
				ORDER BY FECHA_DIRECCION DESC";
			$result_deudor = $db->build_results($sql_deudor);
	    	
	        
			$sql_deudas = sql_repro_rcs::select_deuda($cod_deudor);
			$result_deudas = $db->build_results($sql_deudas);
			
			$contenido	=			"<?xml version='1.0' encoding='UTF-8'?>
									<Message>
									<REPROGRAMACION> 
									<DEUDOR>
									";
			$contenido	.=			"<COD_UNIVERSIDAD>"		.$result_deudor[0]['COD_UNIVERSIDAD'].		"</COD_UNIVERSIDAD>
									<RUT>"					.$result_deudor[0]['RUT']. 					"</RUT>
									<DIG_VERIF>"			.$result_deudor[0]['DIG_VERIF']. 			"</DIG_VERIF>
								    <NOMBRE>"				.$result_deudor[0]['NOMBRE']. 				"</NOMBRE>
									<APELLIDO_PATERNO>"		.$result_deudor[0]['APELLIDO_PATERNO']. 	"</APELLIDO_PATERNO>
									<APELLIDO_MATERNO>"		.$result_deudor[0]['APELLIDO_MATERNO']. 	"</APELLIDO_MATERNO>	
									<DIRECCION>"			.$result_deudor[0]['DIRECCION']. 			"</DIRECCION>
									<NOM_COMUNA>"			.$result_deudor[0]['NOM_COMUNA']. 			"</NOM_COMUNA>
									<NOM_CIUDAD>"			.$result_deudor[0]['NOM_CIUDAD']. 			"</NOM_CIUDAD>
									<EMAIL>"				.$result_deudor[0]['EMAIL']. 				"</EMAIL>
									<TELEFONO>"				.$result_deudor[0]['TELEFONO']. 			"</TELEFONO>
									<CELULAR>"				.$result_deudor[0]['CELULAR']. 				"</CELULAR>
									";
						
			$contenido	.=			"</DEUDOR>
									<DEUDAS_ORIGINALES>";
			
	    						for($i = 0;$i < count($result_deudas);$i++){
			$contenido	.=			"<DEUDA>
										<COD_DEUDA>"			.$result_deudas[$i]['COD_DEUDA'].		"</COD_DEUDA>
										<COD_TIPO_DEUDA>"		.$result_deudas[$i]['COD_TIPO_DEUDA']. 				"</COD_TIPO_DEUDA>
										<COD_UNIVERSIDAD>"		.$result_deudas[$i]['COD_UNIVERSIDAD']. 					"</COD_UNIVERSIDAD>
									    <SALDO_CAPITAL>"		.$result_deudas[$i]['SALDO_CAPITAL']. 				"</SALDO_CAPITAL>
										<SALDO_MULTA>"			.$result_deudas[$i]['SALDO_MULTA']. 	"</SALDO_MULTA>
									</DEUDA>
									";
								}
			$contenido	.=			"</DEUDAS_ORIGINALES>
									<REPRO_RCS>";
			
			$contenido	.=			"<PORC_PAGO_INICIAL>"	.$porc_pago_inicial.						"</PORC_PAGO_INICIAL>
									<MONTO_PAGO_INICIAL>"	.$monto_pago_inicial. 						"</MONTO_PAGO_INICIAL>
									<CANT_CUOTA>"			.$cant_cuota. 								"</CANT_CUOTA>
								    <PORC_DSCTO_MULTA>"		.$porc_dscto_multa. 						"</PORC_DSCTO_MULTA>
									<MONTO_DSCTO_MULTA>"	.$monto_dscto_multa. 						"</MONTO_DSCTO_MULTA>
									<MONTO_A_REPROGRAMAR>"	.$monto_a_reprogramar. 						"</MONTO_A_REPROGRAMAR>	
									<MONTO_CUOTA>"			.$monto_cuota. 								"</MONTO_CUOTA>
									";
			
			$contenido	.=		    "</REPRO_RCS>
									</REPROGRAMACION>
									</Message>";
			
			
			
			
			require_once(dirname(__FILE__)."/../../../../../commonlib_seven/trunk/php/nusoap-0.7.3/lib/nusoap.php");
			$cliente = new nusoap_client('http://simulacion.helen.cl/wan/simulacion/simulacion_produccion/simulacion_RCS/trunk/appl/web_service/server/ws_server.wsdl',true);
			
			$cliente->setCredentials(K_CLIENTE, "123", "basic");
			if ($cliente->getError()) {
				print_r($cliente->getError());
		        return false;
		    }
			
		    $result = $cliente->call("WS_obtiene_folio", array("ve_datos" =>base64_encode(utf8_encode($contenido))));
		    $folio = base64_decode($result);
		    
		    session::set('folio_desde_save_record', $folio);
		    session::set('OBS', $obs);
		    session::set('NEW_USUARIO', $cod_usuario);
		    require_once(dirname(__FILE__)."/../class_wakeup.php");
		  
			$sql_cod_repro  = "select MAX(COD_REPRO_RCS) COD_REPRO_RCS 
									from REPRO_RCS 
									where COD_DEUDOR = $cod_deudor";
			$res_cod_repro  = $db->build_results($sql_cod_repro);
			$cod_repro		= $res_cod_repro[0]['COD_REPRO_RCS'];

			if (!$db->EXECUTE_SP("spu_repro_rcs","'DESDE_HELEN',$cod_repro")){
				return false;
			}
			$this->dws['dw_repro_rcs']->set_item(0, 'COD_REPRO_RCS', $cod_repro);
		 	
			return true;
		}
    	else{
    	$sp = 'spu_repro_rcs';
        $operacion = 'UPDATE';
		$param = "'$operacion'
					,$cod_repro
					,$fecha_repro_rcs
					,$cod_usuario
					,$COD_ESTADO_REPRO_RCS
					,$cod_deudor			
					,$porc_pago_inicial
					,$monto_pago_inicial
					,$cant_cuota
					,$porc_dscto_multa
					,$monto_dscto_multa
					,$monto_a_reprogramar
					,$monto_cuota
					,$obs
					,'$recibido_docto'
					";
		
			if ($db->EXECUTE_SP($sp,$param)){
		
			if($COD_ESTADO_REPRO_RCS == 2){
				$etapa = 'consultar_folio';
				try {
					$sql = sql_repro_rcs::get_sql('NRO_REPRO_RCS',$cod_repro);
					$filas = $db->build_results($sql);
					if (!is_array($filas) || !isset($filas[0]['NRO_REPRO_RCS'])) {
						throw new RuntimeException('No se pudo consultar el folio para la confirmacion WEB.');
					}
					$folio = trim((string)$filas[0]['NRO_REPRO_RCS']);
					if ($folio !== '') {
						$etapa = 'cargar_cliente';
						if (!class_exists('llamada_api')) {
							$etapa = 'cliente_no_disponible';
							throw new RuntimeException('Cliente WEB no disponible.');
						}
						$etapa = 'notificar_portal';
						$this->confirma_ws($folio);
					}
				} catch (Throwable $e) {
					// Oracle ya guardó la confirmación. La sincronización WEB es posterior.
					error_log('CRI_CONFIRMACION_WEB etapa=post_guardado repro='.(int)$cod_repro
						.' paso='.$etapa.' error='.get_class($e).' archivo='.basename($e->getFile()).' linea='.$e->getLine());
					$this->alert('La reprogramacion quedo confirmada en HELEN. No se pudo verificar la sincronizacion con el portal. Informe a soporte.');
				}
			}
			return true;
    		}
       	}
    	return false;

   }
}	
?>
