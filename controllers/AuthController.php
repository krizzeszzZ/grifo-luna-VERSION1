<?php
/**
 * Controlador de autenticación: login, logout y consulta de sesión activa.
 */

declare(strict_types=1);

class AuthController extends BaseController
{
    public function showLogin(): never
    {
        if (Session::isAuthenticated()) {
            header('Location: ' . BASE_URL . '/dashboard');
            exit;
        }

        $csrfToken = Csrf::token();
        require BASE_PATH . '/views/login.php';
        exit;
    }

    public function login(): never
    {
        $this->execute('AuthController::login', function (): void {
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $username = Validator::limpiarTexto($input['username'] ?? '', 50);
            $password = (string) ($input['password'] ?? '');

            if ($username === '' || $password === '') {
                throw new InvalidArgumentException('Ingrese usuario y contraseña.');
            }

            $usuarioModel = new UsuarioModel();
            $user = $usuarioModel->buscarPorUsername($username);

            if (!$user || !password_verify($password, $user['password_hash'])) {
                throw new InvalidArgumentException('Usuario o contraseña incorrectos.');
            }

            if ((int) $user['activo'] !== 1) {
                throw new DomainException('El usuario se encuentra inactivo. Contacte al administrador.');
            }

            Session::login($user);
            $usuarioModel->registrarLogin((int) $user['id']);

            $auditoria = new AuditoriaModel();
            $auditoria->registrar((int) $user['id'], 'LOGIN', 'usuarios', (int) $user['id'], [
                'username' => $user['username'],
                'rol'      => $user['rol_codigo'],
            ]);

            Response::ok('Bienvenido a Grifo Luna.', [
                'user'       => Session::user(),
                'csrf_token' => Csrf::token(),
                'redirect'   => BASE_URL . '/dashboard',
            ]);
        });
    }

    public function logout(): never
    {
        $this->execute('AuthController::logout', function (): void {
            $this->requireMethod('POST');
            $this->requireCsrf();

            $userId = Session::userId();
            if ($userId > 0) {
                $auditoria = new AuditoriaModel();
                $auditoria->registrar($userId, 'LOGOUT', 'usuarios', $userId);
            }

            Session::destroy();
            Response::ok('Sesión cerrada correctamente.', [
                'redirect' => BASE_URL . '/login',
            ]);
        });
    }

    public function me(): never
    {
        $this->execute('AuthController::me', function (): void {
            $user = $this->requireAuth();
            Response::ok('Sesión activa.', [
                'user'       => $user,
                'csrf_token' => Csrf::token(),
            ]);
        });
    }
}
