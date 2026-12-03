<?php
require_once dirname(__FILE__).'/contexto_local.php';
require_once dirname(__FILE__).'/CalculadoraDeudor17Bis.php';
if (!IdentidadLocal::autorizado($estado, $deudor, $email, time())) {
    header('Location: identidad.php'); exit;
}
// Sumar cada plan una vez, incluidas deudas cruzadas, sin multiplicar por universidades.
$datos = $repo->consulta("SELECT NVL(SUM(f_pp_saldo_capital(P.COD_PLAN_PAGO,SYSDATE)+
    CASE WHEN P.COD_CONCEPTO_COBRO=11 AND P.ANO_COBRO>TO_CHAR(SYSDATE,'YYYY') THEN 0
    ELSE f_pp_saldo_interes_normal(P.COD_PLAN_PAGO,SYSDATE) END),0) CAPITAL,
    NVL(SUM(f_pp_saldo_multa(P.COD_PLAN_PAGO,SYSDATE)),0) MULTA
    FROM DEUDA D JOIN TIPO_DEUDA T ON T.COD_TIPO_DEUDA=D.COD_TIPO_DEUDA
    JOIN PLAN_PAGO P ON P.COD_DEUDA=D.COD_DEUDA
    WHERE D.COD_DEUDOR=:d AND D.COD_ESTADO_DEUDA=2 AND T.COD_FAMILIA_DEUDA=1
    AND D.COD_TIPO_DEUDA NOT IN ('CSR','CRPI','CR12','CFR','CRI')
    AND (SELECT NVL(SUM(f_pp_saldo_mora(PP.COD_PLAN_PAGO,SYSDATE)),0) FROM PLAN_PAGO PP
    WHERE PP.COD_DEUDA=D.COD_DEUDA AND PP.FECHA_VENCTO<=ADD_MONTHS(SYSDATE,-18))>0", array('d'=>$deudor))[0];
$hoy = $repo->consulta("SELECT TO_CHAR(SYSDATE,'YYYY-MM-DD') FECHA, f_mon_get_valor_moneda(3,SYSDATE) UTM FROM DUAL")[0];
$minimoGeneral = max(4, (float)$datos['CAPITAL'] * 0.1);
$minimoPosible = min(20, $minimoGeneral);
$modo = 'utm';
// Redondear hacia arriba evita mostrar un importe inferior al minimo exacto.
$pago = number_format(ceil($minimoPosible * 10000) / 10000, 4, '.', '');
$cuotas = '0'; $error = ''; $resultado = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    post_local();
    $modo = isset($_POST['modo']) && is_string($_POST['modo']) ? $_POST['modo'] : '';
    $pago = isset($_POST['pago']) && is_string($_POST['pago']) ? $_POST['pago'] : '';
    $cuotas = isset($_POST['cuotas']) && is_string($_POST['cuotas']) ? $_POST['cuotas'] : '';
    // Las opciones de minimo rellenan el campo, pero se respeta el monto editado.
    if (in_array($modo, array('minimo','general','veinte'), true)) $modo = 'utm';
}
try {
    $resultado = CalculadoraDeudor17Bis::calcular(array('capital'=>$datos['CAPITAL'],'multa'=>$datos['MULTA'],
        'utm'=>$hoy['UTM'],'fecha'=>$hoy['FECHA'],'modo'=>$modo,'pago'=>$pago,'cuotas'=>$cuotas));
} catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
function n_local($v,$d=4) { return number_format($v,$d,',','.'); }
$tokenSimulacion = '';
if ($resultado && $resultado['cantidad_cuotas'] > 0) {
    $tokenSimulacion = bin2hex(random_bytes(16));
    session::set('repro_simulacion_crear', array('token'=>$tokenSimulacion,'deudor'=>(string)$deudor,
        'email'=>$email,'fecha'=>$hoy['FECHA'],'pie'=>$resultado['pago_inicial_utm'],
        'cuotas'=>$resultado['cantidad_cuotas'],'vence'=>time()+900));
} else {
    session::set('repro_simulacion_crear', null);
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cálculo de cuota fija</title><link rel="stylesheet" href="local.css"></head><body><main>
<h1>Simulación de reprogramación — cuota fija</h1><p><?=h_local($persona['NOMBRE'])?> · Fecha: <?=h_local($hoy['FECHA'])?> · UTM: $<?=n_local($hoy['UTM'],0)?></p>
<div class="tabla"><table><thead><tr><th>Saldo</th><th>UTM</th><th>Pesos</th></tr></thead><tbody>
<?php foreach(array('Capital más intereses normales'=>$datos['CAPITAL'],'Interés penal'=>$datos['MULTA'],'Total'=>$datos['CAPITAL']+$datos['MULTA']) as $titulo=>$valor): ?>
<tr><td><?=h_local($titulo)?></td><td><?=n_local($valor)?></td><td>$<?=n_local($valor*$hoy['UTM'],0)?></td></tr><?php endforeach; ?></tbody></table></div>
<form method="post" class="controles"><input type="hidden" name="csrf" value="<?=h_local($csrf)?>">
<label>Pago inicial<select name="modo" id="modo_pago"><?php foreach(array('minimo'=>'Mínimo permitido (UTM)','general'=>'Mínimo general: 10% o 4 UTM','porcentaje'=>'Porcentaje de la base sin penales','utm'=>'Monto en UTM','pesos'=>'Monto en pesos') as $v=>$texto): ?><option value="<?=$v?>" <?=$modo===$v?'selected':''?>><?=$texto?></option><?php endforeach; ?></select></label>
<label><span id="unidad_pago">Pie inicial (UTM)</span><input id="valor_pago" name="pago" type="number" min="0" step="any" value="<?=h_local($pago)?>" aria-describedby="ayuda_pie" required></label>
<label>Cantidad de cuotas anuales<select name="cuotas"><option value="0">Automático</option><?php for($i=1;$i<=15;$i++): ?><option value="<?=$i?>" <?=(string)$cuotas===(string)$i?'selected':''?>><?=$i?></option><?php endfor; ?></select></label><button>Calcular</button></form>
<p id="ayuda_pie">El pie inicial se completa con el mínimo permitido. Puede aumentarlo y presionar «Calcular» para actualizar la simulación.</p>
<?php if($error): ?><p role="alert" class="aviso"><?=h_local($error)?></p><?php endif; ?>
<?php if($resultado): $r=$resultado; ?>
<?php if($r['pago_ajustado_al_minimo']): ?><p class="aviso">El pago inicial se ajustó al mínimo permitido.</p><?php endif; ?>
<p>Pago inicial mínimo general: <strong><?=n_local($r['minimo_general_utm'])?> UTM</strong>.
<?php if($r['opcion_20_utm']): ?>La opción «Mínimo permitido» utiliza <strong>20 UTM</strong>, el menor pago inicial permitido para esta deuda.<?php endif; ?>
Condonación penal: porcentaje pagado menos 10 puntos porcentuales, entre 20% y 80%.</p>
<h2>Saldo a reprogramar y cuota anual</h2><div class="tabla"><table><thead><tr><th>Concepto</th><th>UTM</th><th>Pesos referenciales</th></tr></thead><tbody>
<?php foreach(array('Pago inicial ('.n_local($r['porcentaje_pago_inicial'],2).'%)'=>$r['pago_inicial_utm'],
 'Descuento interés penal ('.n_local($r['porcentaje_descuento_multa'],2).'%)'=>$r['descuento_multa_utm'],
 'Saldo a reprogramar: total − pago inicial − descuento'=>$r['remanente_utm'],
 'Saldo actualizado al 2% anual ('.$r['meses_ajuste'].' meses)'=>$r['capital_ajustado_utm'],
 'Cuota anual ('.$r['cantidad_cuotas'].' cuotas)'=>$r['cuota_anual_utm']) as $titulo=>$valor): ?>
<tr><td><?=h_local($titulo)?></td><td><?=n_local($valor)?></td><td>$<?=n_local($valor*$hoy['UTM'],0)?></td></tr><?php endforeach; ?></tbody></table></div>
<p>Primer vencimiento: 31/12/<?=(int)substr($hoy['FECHA'],0,4)+1?>. Interés anual: 2%.</p>
<h2>Plan de pago en UTM</h2><div class="tabla"><table><thead><tr><th>Año</th><th>Cuota</th><th>Capital</th><th>Interés</th><th>Saldo</th></tr></thead><tbody>
<?php
$totalCuota=0; $totalCapital=0; $totalInteres=0; $saldo=0;
foreach($r['plan_pago'] as $fila):
    $anual=$fila['cuota']; $capital=$fila['capital']; $interes=$fila['interes']; $saldo=$fila['saldo'];
    $totalCuota+=$anual; $totalCapital+=$capital; $totalInteres+=$interes;
?><tr><td><?=$fila['ano']?></td><td><?=n_local($anual)?></td><td><?=n_local($capital)?></td><td><?=n_local($interes)?></td><td><?=n_local($saldo)?></td></tr><?php endforeach; ?>
<tr><th>Total</th><th><?=n_local($totalCuota)?></th><th><?=n_local($totalCapital)?></th><th><?=n_local($totalInteres)?></th><th><?=n_local($saldo)?></th></tr></tbody></table></div>
<?php if($tokenSimulacion): ?>
<form method="post" action="confirmar_local.php">
<input type="hidden" name="csrf" value="<?=h_local($csrf)?>">
<input type="hidden" name="simulacion" value="<?=h_local($tokenSimulacion)?>">
<input type="hidden" name="accion" value="revisar">
<p>Revise el resultado calculado. Si modifica el pie o el plazo, pulse «Calcular» antes de continuar.</p>
<button type="submit" id="confirmar_simulacion">Confirmar simulación y revisar reprogramación</button>
</form>
<?php endif; ?>
<?php endif; ?><p class="nota">Los montos en pesos usan la UTM de la fecha de cálculo. Antes de crear el registro se mostrarán los montos definitivos de emisión para su aceptación. La emisión no acredita pago ni recepción del pagaré.</p><a href="../consulta_deuda.php">Volver a mis deudas</a>
</main><script>
(function () {
    var modo = document.getElementById('modo_pago');
    var valor = document.getElementById('valor_pago');
    var unidad = document.getElementById('unidad_pago');
    var automaticos = <?=json_encode(array('minimo'=>$minimoPosible,'general'=>$minimoGeneral,'veinte'=>20))?>;
    var confirmar = document.getElementById('confirmar_simulacion');
    var controles = document.querySelector('form.controles');
    function pendiente() {
        if (confirmar) { confirmar.disabled = true; confirmar.textContent = 'Pulse Calcular para confirmar los cambios'; }
    }
    controles.addEventListener('input', pendiente);
    controles.addEventListener('change', pendiente);
    function actualizar(rellenar) {
        var automatico = Object.prototype.hasOwnProperty.call(automaticos, modo.value);
        if (rellenar && automatico) valor.value = (Math.ceil(automaticos[modo.value] * 10000) / 10000).toFixed(4);
        unidad.textContent = modo.value === 'porcentaje' ? 'Valor (%)' : modo.value === 'pesos' ? 'Valor ($)' : 'Valor (UTM)';
    }
    modo.addEventListener('change', function () { actualizar(true); });
    valor.addEventListener('input', function () {
        if (Object.prototype.hasOwnProperty.call(automaticos, modo.value)) modo.value = 'utm';
        actualizar(false);
    });
    actualizar(false);
}());
</script></body></html>
