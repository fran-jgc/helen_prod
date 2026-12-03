<?php
require_once(dirname(__FILE__).'/AmortizacionCri.php');
/** Vista previa solamente. No genera folios, cuotas persistidas ni documentos. */
class CalculadoraCri
{
    private static function numero($valor, $nombre)
    {
        // La interfaz envia decimales con punto, sin separador de miles.
        if (!is_scalar($valor) || !is_numeric($valor) || !is_finite((float)$valor)) {
            throw new InvalidArgumentException('Valor numerico invalido: '.$nombre);
        }
        $valor = (float)$valor;
        if ($valor < 0) {
            throw new InvalidArgumentException('Valor negativo: '.$nombre);
        }
        return $valor;
    }

    public static function calcular($datos)
    {
        foreach (array('capital', 'multa', 'utm', 'fecha', 'modo', 'pago', 'cuotas') as $clave) {
            if (!isset($datos[$clave]) || !is_scalar($datos[$clave])) {
                throw new InvalidArgumentException('Falta el campo: '.$clave);
            }
        }
        $capital = self::numero($datos['capital'], 'capital');
        $multa = self::numero($datos['multa'], 'multa');
        $utm = self::numero($datos['utm'], 'utm');
        if ($capital <= 0 || $utm <= 0) {
            throw new InvalidArgumentException('Capital y valor UTM deben ser mayores que cero.');
        }
        $fecha = DateTime::createFromFormat('!Y-m-d', $datos['fecha']);
        if (!$fecha || $fecha->format('Y-m-d') !== $datos['fecha']) {
            throw new InvalidArgumentException('Fecha invalida; use AAAA-MM-DD.');
        }
        $solicitado = self::numero($datos['pago'], 'pago');
        $minimo = min($capital, max(4, min(20, round($capital * 0.1, 4))));
        switch ($datos['modo']) {
            case 'minimo': $pago = $minimo; break;
            case 'porcentaje':
                if ($solicitado > 100) {
                    throw new InvalidArgumentException('El porcentaje no puede superar 100.');
                }
                $pago = $capital * $solicitado / 100;
                break;
            case 'utm': $pago = $solicitado; break;
            case 'pesos': $pago = $solicitado / $utm; break;
            default: throw new InvalidArgumentException('Modo de pago no reconocido.');
        }
        if ($pago > $capital) {
            throw new InvalidArgumentException('El pago inicial no puede superar el capital.');
        }
        $ajustado = $pago < $minimo;
        $pago = max($minimo, $pago);
        $porcentaje = $pago * 100 / $capital;
        // Regla observada en ajax_repro_rcs.php. Pendiente validar con casos externos.
        $descuentoPorcentaje = min(80, max(20, $porcentaje - 10));
        $descuento = $multa * $descuentoPorcentaje / 100;
        $remanente = $capital + $multa - $pago - $descuento;
        $maxCuotas = $remanente <= 150 ? 10 : 15;
        $cuotas = self::numero($datos['cuotas'], 'cuotas');
        if (floor($cuotas) != $cuotas || $cuotas > $maxCuotas) {
            throw new InvalidArgumentException('El plazo debe ser entero entre 1 y '.$maxCuotas.' (0 = automatico).');
        }
        $cuotas = $cuotas == 0 ? $maxCuotas : (int)$cuotas;
        $meses = 12 - (int)$fecha->format('m');
        $capitalAjustado = $remanente * pow(1.02, $meses / 12);
        $factor = pow(1.02, $cuotas);
        $cuota = $capitalAjustado == 0 ? 0 : 0.02 * $factor * $capitalAjustado / ($factor - 1);
        if ($remanente == 0) {
            $cuotas = 0;
        }
        $plan = array();$deltaRedondeo=0;
        if($cuotas>0){
            $amortizacion=AmortizacionCri::construir(round($capitalAjustado,4),$cuotas,(int)$fecha->format('Y'));
            $cuota=$amortizacion['cuota'];$deltaRedondeo=$amortizacion['delta_redondeo_utm'];
            foreach($amortizacion['filas'] as $fila)$plan[]=array('ano'=>$fila['ANO_COBRO'],
                'cuota'=>$fila['MONTO'],'capital'=>$fila['MONTO_CAPITAL'],
                'interes'=>$fila['MONTO_INTERES'],'saldo'=>$fila['SALDO']);
        }
        return array(
            'plan_pago' => $plan,
            'politica_redondeo' => AmortizacionCri::POLITICA,
            'delta_redondeo_utm' => $deltaRedondeo,
            'fecha' => $fecha->format('Y-m-d'),
            'pago_minimo_utm' => round($minimo, 4),
            'pago_inicial_utm' => round($pago, 4),
            'pago_inicial_pesos' => round($pago * $utm),
            'porcentaje_pago_inicial' => round($porcentaje, 4),
            'pago_ajustado_al_minimo' => $ajustado,
            'porcentaje_descuento_multa' => round($descuentoPorcentaje, 4),
            'descuento_multa_utm' => round($descuento, 4),
            'remanente_utm' => round($remanente, 4),
            'meses_ajuste' => $meses,
            'capital_ajustado_utm' => round($capitalAjustado, 4),
            'maximo_cuotas' => $maxCuotas,
            'cantidad_cuotas' => $cuotas,
            'cuota_anual_utm' => round($cuota, 4),
            'cuota_anual_pesos' => round($cuota * $utm)
        );
    }
}
