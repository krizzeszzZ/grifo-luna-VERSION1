<?php
/**
 * Protección CSRF por sesión para todas las operaciones que modifican datos.
 */

declare(strict_types=1);

class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function regenerate(): string
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }

    public static function verify(?string $provided = null): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if ($sessionToken === '') {
            return false;
        }

        if ($provided === null) {
            $headers = function_exists('getallheaders') ? getallheaders() : [];
            $provided = $headers['X-CSRF-TOKEN']
                ?? $headers['x-csrf-token']
                ?? $_SERVER['HTTP_X_CSRF_TOKEN']
                ?? $_POST['csrf_token']
                ?? '';
        }

        return is_string($provided) && $provided !== '' && hash_equals($sessionToken, $provided);
    }
}
