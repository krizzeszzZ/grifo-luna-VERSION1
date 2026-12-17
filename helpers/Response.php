<?php
/**
 * Helper de respuestas JSON uniformes {ok, message, data}.
 */

declare(strict_types=1);

class Response
{
    public static function json(bool $ok, string $message, mixed $data = null, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }

        echo json_encode([
            'ok'      => $ok,
            'message' => $message,
            'data'    => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        exit;
    }

    public static function ok(string $message = 'Operación exitosa.', mixed $data = null): never
    {
        self::json(true, $message, $data, 200);
    }

    public static function error(string $message, int $status = 400, mixed $data = null): never
    {
        self::json(false, $message, $data, $status);
    }
}
