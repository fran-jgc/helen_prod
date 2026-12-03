<?php
/** Impresion de registros persistidos. No calcula ni modifica obligaciones. */
class DocumentosCri
{
    public static function porcentajesNoConciliados($r)
    {
        foreach(array('CAPITAL','MULTA','PORC_PAGO_INICIAL','MONTO_PAGO_INICIAL','PORC_DSCTO_MULTA','MONTO_DSCTO_MULTA') as $k){
            if(!isset($r[$k])||!is_numeric($r[$k])||!is_finite((float)$r[$k]))throw new RuntimeException('Importes o porcentajes invalidos.');
        }
        return abs((float)$r['CAPITAL']*(float)$r['PORC_PAGO_INICIAL']/100-(float)$r['MONTO_PAGO_INICIAL'])>0.00011 ||
            abs((float)$r['MULTA']*(float)$r['PORC_DSCTO_MULTA']/100-(float)$r['MONTO_DSCTO_MULTA'])>0.00011;
    }
    public static function rotuloDescuento($r)
    {
        if(!empty($r['PORCENTAJES_HISTORICOS_SEPARADOS']))return 'Descuento registrado (porcentaje registrado: '.self::numero($r['PORC_DSCTO_MULTA'],2).'%)';
        return self::numero($r['PORC_DSCTO_MULTA'],2).'% Dscto. Interés Penal';
    }
    public static function rotuloPie($r)
    {
        return !empty($r['PORCENTAJES_HISTORICOS_SEPARADOS'])?'% registrado':'% del capital';
    }
    public static function esHistoricoPersistido($r)
    {
        return isset($r['FUENTE_IMPORTE_HISTORICO'],$r['IMPORTE_HISTORICO_PERSISTIDO'],$r['MONTO_MONEDA']) &&
            $r['FUENTE_IMPORTE_HISTORICO']==='PAGARE_ORACLE_V1' &&
            is_numeric($r['IMPORTE_HISTORICO_PERSISTIDO']) && is_finite((float)$r['IMPORTE_HISTORICO_PERSISTIDO']) &&
            (float)$r['IMPORTE_HISTORICO_PERSISTIDO']>0 && is_numeric($r['MONTO_MONEDA']) &&
            is_finite((float)$r['MONTO_MONEDA']) &&
            (int)round((float)$r['IMPORTE_HISTORICO_PERSISTIDO']*10000)===(int)round((float)$r['MONTO_MONEDA']*10000);
    }
    public static function detallePagare($r,$detalle)
    {
        if(self::esHistoricoPersistido($r))return '<p>Saldo documentado del pagar&eacute; registrado al '.self::h($r['FECHA']).': '.self::numero($r['MONTO_MONEDA']).' UTM.</p>';
        return '<p>a) Cuotas vencidas y por vencer e interés normal consolidado al '.self::h($r['FECHA']).': '.self::numero($detalle['capital_neto']).' UTM<br>'.
            'b) Intereses penales consolidados al '.self::h($r['FECHA']).': '.self::numero($detalle['multa_neta']).' UTM</p>';
    }

    public static function h($value)
    {
        $value = (string)$value;
        if (!preg_match('//u', $value)) {
            $value = iconv('Windows-1252', 'UTF-8', $value);
        }
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    public static function numero($value, $decimales = 4)
    {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            throw new RuntimeException('Monto ausente o invalido en el registro.');
        }
        return number_format((float)$value, $decimales, ',', '.');
    }

    /** Pie 100% almacenado a 3 decimales: distinguirlo de un exceso real. */
    public static function desglose($r)
    {
        $capital=(int)round((float)$r['CAPITAL']*10000);
        $pie=(int)round((float)$r['MONTO_PAGO_INICIAL']*10000);
        $multa=(int)round((float)$r['MULTA']*10000);
        $descuento=(int)round((float)$r['MONTO_DSCTO_MULTA']*10000);
        $esRedondeo=$pie>$capital && $pie-$capital<=5 &&
            abs((float)$r['PORC_PAGO_INICIAL']-100)<0.000001 &&
            $pie===(int)round(round((float)$r['CAPITAL'],3)*10000);
        if ($pie>$capital && !$esRedondeo) {
            throw new RuntimeException('El pie registrado ('.self::numero($pie/10000).
                ' UTM) supera el capital ('.self::numero($capital/10000).' UTM); diferencia '.
                self::numero(($pie-$capital)/10000).' UTM, fuera de la regla de redondeo de pie al 100%.');
        }
        if ($descuento>$multa) {
            throw new RuntimeException('El descuento registrado ('.self::numero($descuento/10000).
                ' UTM) supera la multa ('.self::numero($multa/10000).' UTM).');
        }
        return array('capital_neto'=>max(0,$capital-$pie)/10000,
            'multa_neta'=>($multa-$descuento)/10000,
            'pie_aplicable'=>min($pie,$capital)/10000,
            'redondeo_pie'=>$esRedondeo?($pie-$capital)/10000:0,
            'remanente'=> (max(0,$capital-$pie)+$multa-$descuento)/10000,
            'remanente_registrado'=>($capital+$multa-$pie-$descuento)/10000);
    }

    public static function validar($r, $cuotas, $tipo = 'PAGARE')
    {
        $requeridos = array('COD_REPRO_RCS', 'NRO_REPRO_RCS', 'FECHA', 'RUT',
                       'NOMBRE_COMPLETO', 'DIRECCION', 'NOM_COMUNA', 'NOM_CIUDAD');
        if ($tipo === 'PAGARE') $requeridos = array_merge($requeridos, array('FOLIO_PAGARE', 'BENEFICIARIO_NOMBRE', 'BENEFICIARIO_RUT', 'BENEFICIARIO_DIRECCION', 'BENEFICIARIO_COMUNA', 'BENEFICIARIO_CIUDAD'));
        foreach ($requeridos as $campo) {
            if (!isset($r[$campo]) || trim((string)$r[$campo]) === '') {
                throw new RuntimeException('Falta el dato requerido: '.$campo);
            }
        }
        if (!isset($r['COD_ESTADO_REPRO_RCS']) ||
            !in_array((int)$r['COD_ESTADO_REPRO_RCS'], array(1, 2), true)) {
            throw new RuntimeException('Solo se imprimen reprogramaciones emitidas o confirmadas.');
        }
        $n = isset($r['CANT_CUOTA']) ? (int)$r['CANT_CUOTA'] : 0;
        if ($n < 1 || $n > 15 || count($cuotas) !== $n) {
            throw new RuntimeException('El plan persistido no coincide con la cantidad de cuotas.');
        }
        $montos = array('CAPITAL', 'MULTA', 'MONTO_PAGO_INICIAL', 'PORC_PAGO_INICIAL',
                       'MONTO_DSCTO_MULTA', 'PORC_DSCTO_MULTA', 'MONTO_CUOTA',
                       'UTM');
        if ($tipo === 'PAGARE') $montos = array_merge($montos, array('MONTO_MONEDA', 'MONTO_PESOS'));
        foreach ($montos as $campo) {
            if (!isset($r[$campo]) || !is_numeric($r[$campo]) ||
                !is_finite((float)$r[$campo]) || (float)$r[$campo] < 0) {
                throw new RuntimeException('Monto invalido: '.$campo);
            }
        }
        if ((float)$r['UTM'] <= 0) throw new RuntimeException('No hay UTM para la fecha.');
        $detalle=self::desglose($r);
        $remanente = $detalle['remanente'];
        if ($tipo === 'PAGARE' && !self::esHistoricoPersistido($r) && abs($remanente - $r['MONTO_MONEDA']) > 0.00011) {
            throw new RuntimeException('El monto del pagare no concuerda con los saldos guardados.');
        }
        foreach ($cuotas as $i => $c) {
            if ((int)$c['NRO_CUOTA'] !== $i + 1 || empty($c['VENCIMIENTO']) ||
                !isset($c['MONTO']) || !is_numeric($c['MONTO']) || (float)$c['MONTO'] <= 0) {
                throw new RuntimeException('Plan incompleto o con cuotas invalidas.');
            }
        }
    }

    /** Devuelve dos paginas HTML; los valores siempre proceden de Oracle. */
    public static function paginas($tipo, $r, $cuotas)
    {
        if (!in_array($tipo, array('PAGARE', 'SOLICITUD'), true)) {
            throw new InvalidArgumentException('Tipo de documento invalido.');
        }
        self::validar($r, $cuotas, $tipo);
        $detalle=self::desglose($r);
        $e = array();
        foreach ($r as $k => $v) $e[$k] = self::h($v);
        $rut = number_format((float)$r['RUT'], 0, ',', '.').'-'.self::h($r['DIG_VERIF']);
        $nombre = $e['NOMBRE_COMPLETO'];
        $firma = '<p>Firma Suscriptor: .......................................................</p>'.
            '<p>Nombre completo: '.$nombre.'<br>Cédula de Identidad: '.$rut.'<br>'.
            'Teléfono: '.$e['TELEFONO'].'<br>Celular: '.$e['CELULAR'].'<br>'.
            'Correo Electrónico: '.$e['EMAIL'].'<br>Ciudad: '.$e['NOM_CIUDAD'].'</p>';
        $beneficiario = $tipo === 'PAGARE' ? $e['BENEFICIARIO_NOMBRE'] : 'UNIVERSIDAD DE SANTIAGO';
        $cabecera = '<h2 style="text-align:center">'.$beneficiario.'</h2>';
        if ($tipo === 'SOLICITUD') {
            $p1 = $cabecera.'<h3 style="text-align:center">ADMINISTRACIÓN FONDO DE CRÉDITO UNIVERSITARIO</h3>'.
                '<h3>FORMULARIO PARA SOLICITAR LA REPROGRAMACIÓN INDIVIDUAL DEL ARTÍCULO 17 BIS DE LA LEY N°19287</h3>'.
                '<h3>1) DATOS PERSONALES</h3><p>Fecha: '.$e['FECHA'].' &nbsp; Folio: '.$e['NRO_REPRO_RCS'].'</p>'.
                '<p>Nombre Completo: '.$nombre.'<br>Rut: '.$rut.'<br>Domicilio Particular: '.$e['DIRECCION'].'<br>'.
                'Comuna: '.$e['NOM_COMUNA'].' &nbsp; Ciudad: '.$e['NOM_CIUDAD'].'<br>'.
                'Fono particular: '.$e['TELEFONO'].' &nbsp; Celular: '.$e['CELULAR'].'<br>Email: '.$e['EMAIL'].'</p>'.
                '<h3>2) DATOS DE LA DEUDA</h3><p>Por la presente de conformidad a la ley N°19.287 y su reglamento, se le notifica que su deuda consolidada al '.$e['FECHA'].' es la siguiente:</p>'.
                '<table border="1" cellpadding="6"><tr><th>Concepto</th><th>Saldo deudor (UTM)</th></tr>'.
                '<tr><td>Deuda capital</td><td>'.self::numero($r['CAPITAL']).'</td></tr>'.
                '<tr><td>Intereses penales</td><td>'.self::numero($r['MULTA']).'</td></tr>'.
                '<tr><td>Total</td><td>'.self::numero($r['CAPITAL'] + $r['MULTA']).'</td></tr>'.
                '<tr><td>'.self::rotuloDescuento($r).'</td><td>'.self::numero($r['MONTO_DSCTO_MULTA']).'</td></tr></table>'.
                '<h3>3) FORMA DE PAGO</h3><p>Para optar a la reprogramación de mi deuda del fondo solidario, debo cancelar un pie inicial:</p>'.
                '<table border="1" cellpadding="6"><tr><th>'.self::rotuloPie($r).'</th><th>UTM</th><th>Pesos</th></tr><tr><td>'.
                self::numero($r['PORC_PAGO_INICIAL'], 2).'%</td><td>'.self::numero($r['MONTO_PAGO_INICIAL']).'</td><td>$'.
                self::numero(round($r['MONTO_PAGO_INICIAL'] * $r['UTM']), 0).'</td></tr></table>'.
                '<h3>4) PLAN DE PAGO</h3><p>El saldo de la deuda lo reprogramaré en '.$e['CANT_CUOTA'].' cuotas anuales.</p>'.
                '<p>Monto cuota: '.self::numero($r['MONTO_CUOTA']).' UTM.</p>';
            $p2 = '<h3>5) PLAZO PARA HACER EFECTIVA LA REPROGRAMACIÓN</h3>'.
                '<p>Cualquiera sea la opción elegida, los montos informados para hacer efectiva su reprogramación sólo tendrán validez hasta el término del mes en que se solicitó la reprogramación individual.</p>'.
                '<h3>6) FIRMA PAGARÉ</h3><p>Junto con el pago del pie inicial, deberá firmar un pagaré que de cuenta de la obligación de pago que usted contrae con la UNIVERSIDAD DE SANTIAGO.</p>'.
                '<p>Firmo y me doy por notificado del saldo deudor, consolidado al '.$e['FECHA'].', correspondiente a deudas originadas por créditos provenientes de fondos solidarios de crédito universitario.</p>'.
                '<p><br><br>__________________________<br>(Firma)<br>'.$nombre.'<br>'.$rut.'</p>';
            return array($p1, $p2);
        }
        $total = 0;
        $tabla = '<table border="1" cellpadding="4"><tr><th>N° Cuota</th><th>Fecha Vencimiento</th><th>Monto en UTM</th></tr>';
        foreach ($cuotas as $c) {
            $total += (float)$c['MONTO'];
            $tabla .= '<tr><td>'.(int)$c['NRO_CUOTA'].'</td><td>'.self::h($c['VENCIMIENTO']).'</td><td>'.self::numero($c['MONTO']).'</td></tr>';
        }
        $tabla .= '</table>';
        $p1 = '<p>N°17BIS: '.$e['NRO_REPRO_RCS'].'</p>'.$cabecera.
            '<h3 style="text-align:center">FONDO SOLIDARIO CRÉDITO UNIVERSITARIO</h3>'.
            '<h3>PAGARÉ DE REPROGRAMACIÓN INDIVIDUAL SEGÚN LEY N°19287 ARTÍCULO 17 BIS<br>(MODIFICACIÓN DE LA LEY 20.572)</h3>'.
            '<p><b>FOLIO N° '.$e['FOLIO_PAGARE'].'</b></p>'.
            '<p>En '.$e['BENEFICIARIO_COMUNA'].', a '.$e['FECHA'].', yo '.$nombre.', Cédula de Identidad N° '.$rut.', chileno(a), domiciliado en '.$e['DIRECCION'].' - '.$e['NOM_COMUNA'].'. En conformidad al artículo 17 bis de la ley N° 19.287 y modificaciones realizadas por ley N° 20.572, normativas que declaro conocer y que me obligo aceptar en todas sus partes entendiendo que forma parte integrante del presente documento, para todos los efectos legales, declaro que:</p>'.
            '<p><b>1.-</b> DEBO Y PAGARÉ, a la '.$e['BENEFICIARIO_NOMBRE'].', Rol único Tributario número '.$e['BENEFICIARIO_RUT'].', domiciliada en '.$e['BENEFICIARIO_DIRECCION'].', a su orden o la de sus cesionarios, la suma de '.self::numero($r['MONTO_MONEDA']).' Unidades Tributarias Mensuales, en adelante UTM, o la unidad fijada por Ley que la reemplace, equivalente a la fecha de suscripción del presente pagaré a la suma en moneda nacional de $'.self::numero($r['MONTO_PESOS'], 0).', de acuerdo al siguiente detalle:</p>'.
            self::detallePagare($r,$detalle).
            '<p><b>2.-</b> La suma adeudada conforme al presente instrumento la pagaré en el equivalente en moneda nacional de curso legal, según el valor de la UTM vigente a la época del pago efectivo, devengando dicha suma un interés del 2% anual sobre el capital reajustado.</p>'.
            '<p><b>3.-</b> El pago de la obligación que asumo por el presente instrumento se realizará en '.$e['CANT_CUOTA'].' cuotas anuales y sucesivas, cada una por el monto indicado en la tabla siguiente:</p>'.
            '<p>Plan de Pago: '.self::numero($total).' UTM.</p>'.$tabla;
        $p2 = '<p><b>FOLIO N° '.$e['FOLIO_PAGARE'].'</b></p>'.
            '<p><b>4.-</b> En caso de mora o simple retardo en el pago de una o más cuotas, el beneficiario tendrá la facultad de exigir el pago de la(s) cuota(s) morosa(s), o bien, el pago anticipado del total de la obligación, según corresponda, como si fuere de plazo vencido.</p>'.
            '<p><b>5.-</b> En el caso de mora o simple retardo, la deuda está afecta a un interés penal mensual del 1% por cada mes o fracción de mes de retardo en el pago y hasta su pago efectivo, de acuerdo a lo dispuesto en el artículo 15 de la ley N° 19.287 de 1994, modificada por Ley N° 20.572 de 2012.</p>'.
            '<p><b>6.-</b> El pago deberá efectuarse en el domicilio correspondiente a la Universidad, o en los lugares que ésta expresamente haya señalado para dicho propósito.</p>'.
            '<p><b>7.-</b> Para todos los efectos legales derivados del presente pagaré, el beneficiario y el suscriptor fijan su domicilio en la comuna de '.$e['BENEFICIARIO_COMUNA'].' y ciudad de '.$e['BENEFICIARIO_CIUDAD'].', sometiéndose a la jurisdicción de sus Tribunales de Justicia.</p>'.
            '<p><b>8.-</b> Serán de cargo del suscriptor todos los gastos de cobranza en que se haya incurrido a fin de obtener el pago de la obligación vencida. El suscriptor libera en este acto a la Universidad de la obligación de protesto del presente documento respecto de todos los obligados a su pago, pero si se optare por hacerlo, el suscriptor se obliga a pagar todo gasto que dicha diligencia origine.</p>'.
            '<br>'.$firma.'<p>Exento de Ley de Timbre y estampillas D.L. 3475, Art. 23 N°3</p>';
        return array($p1, $p2);
    }
}
