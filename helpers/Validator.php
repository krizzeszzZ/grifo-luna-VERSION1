<?php
/**
 * Validaciones de negocio y formato peruano (RUC 11 dígitos con dígito verificador, DNI, placas).
 */

declare(strict_types=1);

class Validator
{
    public static function limpiarTexto(?string $texto, int $maxLen = 255): string
    {
        $limpio = trim((string) $texto);
        $limpio = preg_replace('/\s+/u', ' ', $limpio) ?? '';
        if (mb_strlen($limpio, 'UTF-8') > $maxLen) {
            $limpio = mb_substr($limpio, 0, $maxLen, 'UTF-8');
        }
        return $limpio;
    }

    public static function validarDni(string $dni): bool
    {
        return (bool) preg_match('/^\d{8}$/', trim($dni));
    }

    /**
     * Valida RUC peruano de 11 dígitos: prefijo válido (10, 15, 16, 17, 20)
     * y algoritmo oficial SUNAT Módulo 11.
     */
    public static function validarRuc(string $ruc): bool
    {
        $ruc = trim($ruc);
        if (!preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc)) {
            return false;
        }

        $factores = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        for ($i = 0; $i < 10; $i++) {
            $suma += ((int) $ruc[$i]) * $factores[$i];
        }

        $resto = $suma % 11;
        $digito = 11 - $resto;
        if ($digito === 10) {
            $digito = 0;
        } elseif ($digito === 11) {
            $digito = 1;
        }

        return $digito === (int) $ruc[10];
    }

    public static function normalizarPlaca(string $placa): string
    {
        $limpia = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($placa)) ?? '');
        if (strlen($limpia) === 6) {
            return substr($limpia, 0, 3) . '-' . substr($limpia, 3, 3);
        }
        return $limpia;
    }

    public static function validarPlaca(string $placa): bool
    {
        $normalizada = str_replace('-', '', self::normalizarPlaca($placa));
        return (bool) preg_match('/^[A-Z0-9]{6,7}$/', $normalizada);
    }

    public static function validarFecha(?string $fecha): bool
    {
        if (!$fecha) {
            return false;
        }
        $d = DateTime::createFromFormat('Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha;
    }

    public static function validarDocumentoPorTipo(string $codigoSunat, string $numero): bool
    {
        $numero = trim($numero);
        return match ($codigoSunat) {
            '1' => self::validarDni($numero),
            '6' => self::validarRuc($numero),
            '4', '7' => (bool) preg_match('/^[A-Za-z0-9\-]{6,12}$/', $numero),
            default => false,
        };
    }
}
