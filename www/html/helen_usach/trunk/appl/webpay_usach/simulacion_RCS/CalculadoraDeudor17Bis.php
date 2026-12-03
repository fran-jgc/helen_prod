<?php
require_once(dirname(__FILE__).'/../../repro_rcs/local_dev/AmortizacionCri.php');
/** Simulacion exclusiva del portal del deudor: articulo 17 bis, Ley 19.287. */
class CalculadoraDeudor17Bis
{
    private static function numero($valor, $nombre)
    {
        // La interfaz envia decimales con punto, sin separador de miles.
        if (!is_scalar($valor) || !is_numeric($valor) || !is_finite((float)$valor)) {
            throw new InvalidArgumentException('Valor numérico inválido: '.$nombre);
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
            throw new InvalidArgumentException('Fecha inválida; use AAAA-MM-DD.');
        }
        $solicitado = self::numero($datos['pago'], 'pago');
        $minimoGeneral = max(4, $capital * 0.1);
        $opcionVeinte = $capital * 0.1 > 20;
        $minimo = $opcionVeinte ? 20 : $minimoGeneral;
        if ($capital < 4) {
            throw new InvalidArgumentException('La base sin intereses penales es inferior a 4 UTM. Solicite revisión al administrador del Fondo; no se aplica una excepción automática al mínimo legal.');
        }
        switch ($datos['modo']) {
            case 'minimo': $pago = $minimo; break;
            case 'general': $pago = $minimoGeneral; break;
            case 'veinte':
                if (!$opcionVeinte) throw new InvalidArgumentException('La opción de 20 UTM solo corresponde cuando el 10% de la base supera 20 UTM.');
                $pago = 20;
                break;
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
            throw new InvalidArgumentException('El pago inicial no puede superar el capital más intereses normales.');
        }
        $ajustado = false;
        if ($pago < $minimo) {
            throw new InvalidArgumentException('El pago inicial no puede ser inferior a '.number_format($minimo, 4, ',', '.').' UTM.');
        }
        $porcentaje = $pago * 100 / $capital;
        // Art. 17 bis: porcentaje pagado menos diez puntos, limitado entre 20% y 80%.
        $descuentoPorcentaje = min(80, max(20, $porcentaje - 10));
        $descuento = $multa * $descuentoPorcentaje / 100;
        $remanente = $capital + $multa - $pago - $descuento;
        $maxCuotas = $remanente <= 150 ? 10 : 15;
        $cuotas = self::numero($datos['cuotas'], 'cuotas');
        if (floor($cuotas) != $cuotas || $cuotas > $maxCuotas) {
            throw new InvalidArgumentException('El plazo debe ser entero entre 1 y '.$maxCuotas.' (0 = automático).');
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
            'minimo_general_utm' => $minimoGeneral,
            'opcion_20_utm' => $opcionVeinte,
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
