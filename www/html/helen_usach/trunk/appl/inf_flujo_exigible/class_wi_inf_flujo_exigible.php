<?php
require_once(dirname(__FILE__)."/../../../../commonlib_seven/trunk/php/auto_load.php");
require_once(dirname(__FILE__)."/../common_appl/class_w_param_informe_helen.php");
require_once(dirname(__FILE__)."/../common_appl/class_reporte_helen.php");
require_once(session::get('K_ROOT_DIR')."appl.ini");

ini_set('memory_limit', '480M');
ini_set('max_execution_time', 900); //900 seconds = 15 minutes

class wi_inf_flujo_exigible extends w_param_informe_helen {
    
	function __construct($cod_item_menu) {
		$xml = session::get('K_ROOT_DIR').'appl/inf_flujo_exigible/inf_flujo_exigible.xml';
		$sql_informe = "";
		parent::__construct('inf_flujo_exigible', $cod_item_menu, 'Flujo deudas EXIGIBLE', $xml, $sql_informe, 'spi_flujo_exigible');

		$sql = "SELECT	To_Char(SYSDATE,'YYYY') ANO
						,null COD_CARTERA
				FROM 	DUAL";
		
		$this->dws['dw_param'] = new datawindow($sql);
		$this->dws['dw_param']->add_control(new edit_num('ANO', 4, 4));
		$sql = "SELECT	0 			COD_CARTERA
						,'Todas' 	NOM_CARTERA
				from DUAL
				union
				SELECT		COD_CARTERA
							, NOM_CARTERA
				FROM 		CARTERA
				ORDER BY	COD_CARTERA";
		$this->dws['dw_param']->add_control(new drop_down_dw('COD_CARTERA', $sql, 0, '', false));

		// mandatorys		
		$this->dws['dw_param']->set_mandatory('ANO', 'Año');	
	}
	function make_filtro() {
		$ano 			= $this->dws['dw_param']->get_item(0, 'ANO');
		$cod_cartera 	= $this->dws['dw_param']->get_item(0, 'COD_CARTERA'); 

		// Arma los paramaetros para el SP
		$this->param = "$ano, $cod_cartera,$this->cod_usuario";	
	}
	function genera_pdf($labels = array(), $con_logo = true,$orientation='L',$unit='pt',$format='letter') {
		$ano = $this->dws['dw_param']->get_item(0, 'ANO');
		$ano = $ano+2;
		for ($i=0; $i<13; $i++){
			$labels['str_ano'.($i+1)] = $ano + $i;
		}
		parent::genera_pdf($labels, $con_logo,$orientation, $unit,$format);
	}
	
	function genera_xls() {
        // No se aumenta el limite vigente ni se modifica el procedimiento Oracle.
        ini_set('memory_limit', '128M');
        ini_set('max_execution_time', 300);
        $inicio = microtime(true);
        $id = bin2hex(random_bytes(8));
        $estado = (object) array('etapa' => 'inicio', 'filas' => 0, 'terminado' => false);
        $archivo = null;
        $db = null;
        $reserva = str_repeat('x', 65536);
        $log = function ($evento) use ($inicio, $id, $estado) {
            error_log('[FLUJO_EXIGIBLE_XLS] id='.$id.' evento='.$evento.
                ' etapa='.$estado->etapa.' filas='.$estado->filas.
                ' segundos='.round(microtime(true)-$inicio, 3).
                ' memoria_mb='.round(memory_get_usage(true)/1048576, 2).
                ' pico_mb='.round(memory_get_peak_usage(true)/1048576, 2));
        };
        // Reserva minima para registrar tambien agotamiento de memoria.
        register_shutdown_function(function () use (&$reserva, &$archivo, $estado, $log) {
            $reserva = null;
            if (!$estado->terminado) {
                $error = error_get_last();
                $tipo = $error ? (int)$error['type'] : 0;
                $log('terminacion_no_controlada_tipo_'.$tipo);
            }
            if ($archivo !== null && is_file($archivo)) {
                unlink($archivo);
            }
        });
        $log('inicio');
        try {
            $ano_sp = isset($_POST['ANO_0']) ? (string)$_POST['ANO_0'] : '';
            $cartera = isset($_POST['COD_CARTERA_0']) ? (string)$_POST['COD_CARTERA_0'] : '';
            $usuario = (string)$this->cod_usuario;
            if (!preg_match('/^[0-9]{4}$/D', $ano_sp) || (int)$ano_sp < 1900 ||
                !preg_match('/^[0-9]{1,10}$/D', $cartera) ||
                !preg_match('/^[0-9]{1,10}$/D', $usuario)) {
                throw new RuntimeException('parametros_invalidos');
            }
            $ano = (int)$ano_sp;
            if (!class_exists('XLSXWriter', false)) {
                require_once dirname(__FILE__).'/../../../../commonlib_seven/trunk/php/PHP_XLSXWriter_master/xlsxwriter.class.php';
            }
            if (!class_exists('ZipArchive')) {
                throw new RuntimeException('zip_no_disponible');
            }
            $writer = new XLSXWriter();
            $writer->setAuthor('Integrasystem');
            $header = array(
                'RUT'=>'integer', 'DV'=>'string', 'COD DEUDA'=>'integer',
                'TIPO DEUDA'=>'string', 'FECHA INICIO COBRO'=>'string',
                'ANOS PACTADOS'=>'integer', 'PORC USACH'=>'#,##0.0000',
                'POR FONDO'=>'#,##0.0000', 'ESTADO DEUDA'=>'string',
                'NOMBRE UNIVERSIDAD'=>'string', 'NOMBRE CARTERA'=>'string'
            );
            for ($i=0; $i<17; $i++) {
                $header['MONTO '.($ano+$i)] = '#,##0.0000';
            }
            $header += array('MONTO 9999'=>'#,##0.0000', 'CTY'=>'#,##0.0000',
                'CAT'=>'#,##0.0000', 'CRUZADO'=>'string', 'CRUZADO INTERNO'=>'string',
                'PRORROGA'=>'string', 'SUSPENSION'=>'string', 'FECHA CONDONACION'=>'string',
                'CUOTA FIJA'=>'string', 'COD CARRERA'=>'integer', 'NOM CARRERA'=>'string');
            $writer->writeSheetHeader('Detalle', $header);
            $estado->etapa = 'oracle_procedimiento';
            $log('antes_sp');
            $db = new database(K_TIPO_BD, K_SERVER, K_BD, K_USER, K_PASS);
            $this->param = $ano.', '.(int)$cartera.', '.(int)$usuario;
            $this->sp = 'spi_flujo_exigible';
            if (!$db->EXECUTE_SP($this->sp, $this->param)) {
                throw new RuntimeException('procedimiento_fallido');
            }
            $log('despues_sp');
            $estado->etapa = 'consulta';
            $sql = "SELECT RUT, DIG_VERIF, COD_DEUDA, TIPO_DEUDA,
		               to_char(FECHA_INICIO_COBRO, 'dd/mm/yyyy') FECHA_INICIO_COBRO,
		               ANOS_PACTADOS, PORC_USACH, POR_FONDO, ESTADO_DEUDA,
		               NOMBRE_UNIVERSIDAD, NOMBRE_CARTERA,
		               MONTO_ANO1, MONTO_ANO2, MONTO_ANO3, MONTO_ANO4, MONTO_ANO5,
		               MONTO_ANO6, MONTO_ANO7, MONTO_ANO8, MONTO_ANO9, MONTO_ANO10,
		               MONTO_ANO11, MONTO_ANO12, MONTO_ANO13, MONTO_ANO14, MONTO_ANO15,
		               MONTO_ANO16, MONTO_ANO17, MONTO_9999,
		               CTY, CAT, CRUZADO, CRUZADO_INTERNO, PRORROGA, SUSPENSION,
		               FECHA_CONDONACION, CUOTA_FIJA, COD_CARRERA, NOM_CARRERA
		        FROM TEMP_FLUJO_EXIGIBLE
		        where COD_USUARIO = $this->cod_usuario
		        ORDER BY RUT";
            $res = $db->query($sql);
            if ($res === false) {
                throw new RuntimeException('consulta_fallida');
            }
            $campos = ["RUT", "DIG_VERIF", "COD_DEUDA", "TIPO_DEUDA", "FECHA_INICIO_COBRO", "ANOS_PACTADOS", "PORC_USACH", "POR_FONDO", "ESTADO_DEUDA", "NOMBRE_UNIVERSIDAD", "NOMBRE_CARTERA", "MONTO_ANO1", "MONTO_ANO2", "MONTO_ANO3", "MONTO_ANO4", "MONTO_ANO5", "MONTO_ANO6", "MONTO_ANO7", "MONTO_ANO8", "MONTO_ANO9", "MONTO_ANO10", "MONTO_ANO11", "MONTO_ANO12", "MONTO_ANO13", "MONTO_ANO14", "MONTO_ANO15", "MONTO_ANO16", "MONTO_ANO17", "MONTO_9999", "CTY", "CAT", "CRUZADO", "CRUZADO_INTERNO", "PRORROGA", "SUSPENSION", "FECHA_CONDONACION", "CUOTA_FIJA", "COD_CARRERA", "NOM_CARRERA"];
            $estado->etapa = 'filas';
            while ($my_row = $db->get_row()) {
                if ($estado->filas >= 1048575) {
                    throw new RuntimeException('limite_filas_excel');
                }
                $fila = array();
                foreach ($campos as $campo) {
                    if (!array_key_exists($campo, $my_row)) {
                        throw new RuntimeException('columna_ausente');
                    }
                    $fila[] = $my_row[$campo];
                }
                $writer->writeSheetRow('Detalle', $fila);
                $estado->filas++;
                if ($estado->filas % 10000 === 0) {
                    $log('avance');
                }
            }
            if ($db->database_type == 'oci' && $db->query_id) {
                $error = oci_error($db->query_id);
                if ($error !== false) {
                    throw new RuntimeException('lectura_oracle_fallida');
                }
                oci_free_statement($db->query_id);
                $db->query_id = false;
            }
            $estado->etapa = 'archivo';
            $archivo = tempnam(sys_get_temp_dir(), 'flujo_xls_');
            if ($archivo === false) {
                $archivo = null;
                throw new RuntimeException('temporal_no_disponible');
            }
            chmod($archivo, 0600);
            $writer->writeToFile($archivo);
            unset($writer);
            clearstatcache(true, $archivo);
            $zip = new ZipArchive();
            if ($zip->open($archivo, ZipArchive::CHECKCONS) !== true) {
                throw new RuntimeException('xlsx_invalido');
            }
            $valido = $zip->locateName('xl/workbook.xml') !== false &&
                      $zip->locateName('xl/worksheets/sheet1.xml') !== false;
            $zip->close();
            if (!$valido) {
                throw new RuntimeException('xlsx_incompleto');
            }
            if (headers_sent()) {
                throw new RuntimeException('respuesta_ya_iniciada');
            }
            // Un aviso previo no debe mezclarse con los bytes del XLSX.
            while (ob_get_level() > 0) {
                if (!ob_end_clean()) {
                    throw new RuntimeException('buffer_no_limpiable');
                }
            }
            $estado->etapa = 'descarga';
            $log('archivo_listo');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="inf_flujo_exigible.xlsx"');
            header('Cache-Control: private, no-store');
            if (readfile($archivo) === false) {
                throw new RuntimeException('descarga_fallida');
            }
            $log('fin');
        } catch (Throwable $e) {
            // La referencia permite correlacionar el fallo sin exponer datos del informe.
            $motivo = $e instanceof RuntimeException && preg_match('/^[a-z_]+$/D', $e->getMessage())
                ? $e->getMessage() : get_class($e);
            $log('error_'.$motivo);
            if (!headers_sent()) {
                while (ob_get_level() > 0 && ob_end_clean()) {}
                http_response_code(500);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'No se pudo generar el Excel. Referencia: '.$id;
            }
        } finally {
            $estado->terminado = true;
            if ($db !== null && $db->database_type == 'oci' && $db->query_id) {
                oci_free_statement($db->query_id);
                $db->query_id = false;
            }
            if ($archivo !== null && is_file($archivo)) {
                unlink($archivo);
            }
            $archivo = null;
        }
    }

}
?>
