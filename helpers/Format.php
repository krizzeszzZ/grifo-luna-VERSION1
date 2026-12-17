<?php
/**
 * Utilidades de formateo para moneda peruana (S/), galones, fechas y salida HTML segura.
 */

declare(strict_types=1);

class Format
{
    public static function esc(?string $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function moneda(float $monto): string
    {
        return 'S/ ' . number_format($monto, 2, '.', ',');
    }

    public static function galones(float $gln): string
    {
        return number_format($gln, 3, '.', ',');
    }

    public static function redondear(float $valor, int $decimales = 2): float
    {
        return round($valor, $decimales, PHP_ROUND_HALF_UP);
    }

    public static function numeroComprobante(string $serie, int $numero): string
    {
        return sprintf('%s-%08d', $serie, $numero);
    }
}
