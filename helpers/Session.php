<?php
/**
 * Gestión segura de sesiones PHP (HttpOnly, SameSite, expiración por inactividad).
 */

declare(strict_types=1);

class Session
{
    public static function init(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::verificarExpiracion();
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443);

        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => BASE_URL !== '' ? BASE_URL . '/' : '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        session_start();
        self::verificarExpiracion();
    }

    private static function verificarExpiracion(): void
    {
        if (!isset($_SESSION['user'])) {
            return;
        }

        $ultimoAcceso = $_SESSION['last_activity'] ?? time();
        if ((time() - (int) $ultimoAcceso) > SESSION_TIMEOUT) {
            self::destroy();
            return;
        }

        $_SESSION['last_activity'] = time();
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'              => (int) $user['id'],
            'username'        => $user['username'],
            'nombre_completo' => $user['nombre_completo'],
            'rol_id'          => (int) $user['rol_id'],
            'rol_codigo'      => $user['rol_codigo'],
            'rol_nombre'      => $user['rol_nombre'],
        ];
        $_SESSION['last_activity'] = time();
        Csrf::regenerate();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function isAuthenticated(): bool
    {
        return isset($_SESSION['user']['id']);
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function userId(): int
    {
        return (int) ($_SESSION['user']['id'] ?? 0);
    }

    public static function role(): string
    {
        return (string) ($_SESSION['user']['rol_codigo'] ?? '');
    }

    public static function hasRole(array $rolesPermitidos): bool
    {
        return self::isAuthenticated() && in_array(self::role(), $rolesPermitidos, true);
    }
}
