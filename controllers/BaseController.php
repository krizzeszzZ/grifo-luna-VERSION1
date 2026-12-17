<?php
/**
 * Controlador base: autenticación, RBAC por rol, CSRF, lectura JSON y manejo de errores.
 */

declare(strict_types=1);

abstract class BaseController
{
    protected function requireAuth(): array
    {
        if (!Session::isAuthenticated()) {
            Response::error('Sesión expirada o no iniciada. Inicie sesión nuevamente.', 401);
        }
        return Session::user();
    }

    protected function requireRoles(array $rolesPermitidos): array
    {
        $user = $this->requireAuth();
        if (!in_array($user['rol_codigo'], $rolesPermitidos, true)) {
            Response::error('No tiene permisos suficientes para realizar esta acción.', 403);
        }
        return $user;
    }

    protected function requireMethod(string $method): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== strtoupper($method)) {
            Response::error('Método HTTP no permitido.', 405);
        }
    }

    protected function requireCsrf(): void
    {
        if (!Csrf::verify()) {
            Response::error('Token de seguridad inválido o expirado. Recargue la página e intente nuevamente.', 403);
        }
    }

    protected function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return $_POST;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Formato de solicitud JSON inválido.');
        }

        return $decoded;
    }

    protected function execute(string $contexto, callable $callback): never
    {
        try {
            $callback();
            Response::ok('Operación completada.');
        } catch (InvalidArgumentException | DomainException $e) {
            Response::error($e->getMessage(), 422);
        } catch (PDOException $e) {
            Logger::error($contexto, $e);
            $msg = 'Ocurrió un problema al procesar la operación en base de datos.';
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                $msg = 'Ya existe un registro con los mismos datos únicos (código, documento o placa).';
            } elseif (str_contains($e->getMessage(), 'chk_tanque_stock_no_negativo')) {
                $msg = 'Stock insuficiente en el tanque para completar la operación.';
            } elseif (str_contains($e->getMessage(), 'chk_tanque_stock_maximo')) {
                $msg = 'La cantidad ingresada supera la capacidad disponible del tanque.';
            }
            Response::error($msg, 400);
        } catch (Throwable $e) {
            Logger::error($contexto, $e);
            Response::error('Error interno del servidor. Contacte al administrador.', 500);
        }
    }
}
