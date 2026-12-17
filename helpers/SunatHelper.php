<?php
/**
 * Cálculos tributarios SUNAT parametrizables (Gravado 18% o Exonerado Amazonía 0%).
 * Nunca fija el porcentaje en código; recibe el registro de tipos_afectacion_igv.
 */

declare(strict_types=1);

class SunatHelper
{
    /**
     * Desglosa un monto final (precio incluye IGV) en operaciones gravadas/exoneradas + IGV.
     */
    public static function desglosarDesdeTotal(float $total, float $porcentajeIgv, bool $esGravado): array
    {
        $total = round($total, 2, PHP_ROUND_HALF_UP);

        if ($esGravado && $porcentajeIgv > 0) {
            $factor = 1 + ($porcentajeIgv / 100);
            $valorVenta = round($total / $factor, 2, PHP_ROUND_HALF_UP);
            $igv = round($total - $valorVenta, 2, PHP_ROUND_HALF_UP);

            return [
                'op_gravadas'   => $valorVenta,
                'op_exoneradas' => 0.00,
                'valor_venta'   => $valorVenta,
                'igv'           => $igv,
                'total'         => $total,
            ];
        }

        return [
            'op_gravadas'   => 0.00,
            'op_exoneradas' => $total,
            'valor_venta'   => $total,
            'igv'           => 0.00,
            'total'         => $total,
        ];
    }

    /**
     * Calcula el código de quincena (ej. 2026-12-Q1 o 2026-12-Q2).
     */
    public static function periodoQuincena(?string $fechaHora = null): string
    {
        $ts = $fechaHora ? strtotime($fechaHora) : time();
        $dia = (int) date('j', $ts);
        $ym = date('Y-m', $ts);
        return $ym . ($dia <= 15 ? '-Q1' : '-Q2');
    }
}
