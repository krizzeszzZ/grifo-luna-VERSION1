<?php
/**
 * Registro de errores internos en archivo de log.
 * Evita exponer trazas PHP o SQL al usuario final.
 */

declare(strict_types=1);

class Logger
{
    public static function error(string $contexto, Throwable $e): void
    {
        $dir = BASE_PATH . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $archivo = $dir . '/app-' . date('Y-m-d') . '.log';
        $linea = sprintf(
            "[%s] [%s] %s (%s:%d)\n",
            date('Y-m-d H:i:s'),
            $contexto,
            $e->getMessage(),
            basename($e->getFile()),
            $e->getLine()
        );

        @file_put_contents($archivo, $linea, FILE_APPEND | LOCK_EX);
    }
}
