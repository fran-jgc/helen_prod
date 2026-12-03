<?php
require_once(dirname(__FILE__)."/../../../../commonlib_seven/trunk/php/auto_load.php");

if (!class_exists('w_proceso')) {
	require_once __DIR__.'/../proc_common/class_w_proceso.php';
}
require_once __DIR__.'/class_wp_carga_matricula.php';

if (w_proceso::f_viene_del_menu('carga_matricula')) {
	$w = new wp_carga_matricula();
}
else {
    $w = unserialize(session::get('wp_carga_matricula'));
	$w->procesa_event();	
}
?>