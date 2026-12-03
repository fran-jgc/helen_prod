<?php
// Incluido desde ajax_repro_rcs.php solo con la constante local activa.
require_once(dirname(__FILE__).'/GuardadoCriLocal.php');
try{
    GuardadoCriLocal::entornoWeb();
    $f=isset($_GET['campo'])?$_GET['campo']:'';
    if(!is_string($f))throw new RuntimeException('Campo invalido.');
    $token=session::is_set('CRI_LOCAL_FORM_TOKEN')?session::get('CRI_LOCAL_FORM_TOKEN'):'';
    if(!preg_match('/^[a-f0-9]{32}$/D',(string)$token))throw new RuntimeException('Abra una reprogramacion nueva para calcular localmente.');
    $cuotas=$f==='CANT_CUOTA_0'?PlanCriLocal::numeroEntrada(isset($_GET['cant_cuota'])?$_GET['cant_cuota']:'0'):0;
    $modo='utm';$pago=0;
    if(in_array($f,array('RUT_0','RUT_H_0'),true)){$modo='minimo';}
    elseif($f==='PORC_PAGO_INICIAL_0'){$modo='porcentaje';$pago=PlanCriLocal::numeroEntrada($_GET['porc_pago_inicial']);}
    elseif($f==='MONTO_PAGO_INICIAL_P_0'){$modo='pesos';$pago=PlanCriLocal::numeroEntrada($_GET['monto_pago_inicial_p']);}
    elseif(in_array($f,array('MONTO_PAGO_INICIAL_0','CANT_CUOTA_0'),true)){$pago=PlanCriLocal::numeroEntrada($_GET['monto_pago_inicial']);}
    else throw new RuntimeException('Campo de calculo no reconocido.');
    $s=new GuardadoCriLocal(new RepoCriOracle());
    $res=$s->simular($_GET['cod_deudor'],session::get('COD_USUARIO'),$_GET['fecha_repro_rcs'],$modo,$pago,$cuotas);
    $p=$res['plan'];session::set('CRI_LOCAL_REV_'.$token,$res['revision']);
    $fmt=function($v,$n=4){return number_format($v,$n,',','.');};
    $v=array($fmt($p['pie']),$fmt(round($p['pie']*$p['utm']),0),$fmt($p['porc_descuento'],2),$fmt($p['descuento']),$fmt(round($p['descuento']*$p['utm']),0),
        $fmt($p['remanente']),$fmt(round($p['remanente']*$p['utm']),0),$fmt($p['cuota']),$fmt(round($p['cuota']*$p['utm']),0),$fmt($p['porc_pie'],2),$p['max_cuotas'],$p['cuotas'],'','','');
    echo urlencode(implode('|',$v));
}catch(Throwable $e){
    $v=array_fill(0,15,'');$v[14]=str_replace(array('|',"\r","\n",'"'),array('/',' ',' ',"'"),$e->getMessage());
    echo urlencode(implode('|',$v));
}
exit;
