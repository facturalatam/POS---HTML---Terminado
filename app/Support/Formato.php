<?php

namespace App\Support;

class Formato
{
    // $ 39.270 o $ 1.234,50 si tiene centavos
    public static function pesos(mixed $valor): string
    {
        $numero = (float) $valor;
        $decimales = fmod(abs($numero), 1) >= 0.005 ? 2 : 0;

        return '$ '.number_format($numero, $decimales, ',', '.');
    }

    // 39270,00: número para CSV que Excel en español reconoce
    public static function numero(mixed $valor): string
    {
        return number_format((float) $valor, 2, ',', '');
    }
}
