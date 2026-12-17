<?php
/**
 * Modelo de usuarios y roles del sistema.
 */

declare(strict_types=1);

class UsuarioModel extends BaseModel
{
    public function buscarPorUsername(string $username): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.rol_id, u.username, u.password_hash, u.nombre_completo, u.dni, u.activo,
                    r.codigo AS rol_codigo, r.nombre AS rol_nombre
             FROM usuarios u
             INNER JOIN roles r ON r.id = u.rol_id
             WHERE u.username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function registrarLogin(int $usuarioId): void
    {
        $stmt = $this->db->prepare('UPDATE usuarios SET ultimo_login = NOW() WHERE id = :id');
        $stmt->execute([':id' => $usuarioId]);
    }

    public function listarTodos(): array
    {
        $stmt = $this->db->query(
            'SELECT u.id, u.rol_id, u.username, u.nombre_completo, u.dni, u.activo, u.ultimo_login, u.created_at,
                    r.codigo AS rol_codigo, r.nombre AS rol_nombre
             FROM usuarios u
             INNER JOIN roles r ON r.id = u.rol_id
             ORDER BY u.id ASC'
        );
        return $stmt->fetchAll();
    }

    public function listarGriferosActivos(): array
    {
        $stmt = $this->db->query(
            "SELECT u.id, u.username, u.nombre_completo, u.dni
             FROM usuarios u
             INNER JOIN roles r ON r.id = u.rol_id
             WHERE r.codigo = 'grifero' AND u.activo = 1
             ORDER BY u.nombre_completo ASC"
        );
        return $stmt->fetchAll();
    }

    public function listarRoles(): array
    {
        return $this->db->query('SELECT id, codigo, nombre, descripcion FROM roles ORDER BY id ASC')->fetchAll();
    }

    public function crear(array $datos): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO usuarios (rol_id, username, password_hash, nombre_completo, dni, activo)
             VALUES (:rol_id, :username, :password_hash, :nombre_completo, :dni, :activo)'
        );
        $stmt->execute([
            ':rol_id'          => (int) $datos['rol_id'],
            ':username'        => $datos['username'],
            ':password_hash'   => password_hash($datos['password'], PASSWORD_BCRYPT),
            ':nombre_completo' => $datos['nombre_completo'],
            ':dni'             => $datos['dni'],
            ':activo'          => (int) ($datos['activo'] ?? 1),
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function actualizar(int $id, array $datos): void
    {
        if (!empty($datos['password'])) {
            $stmt = $this->db->prepare(
                'UPDATE usuarios
                 SET rol_id = :rol_id, nombre_completo = :nombre_completo, dni = :dni,
                     activo = :activo, password_hash = :password_hash
                 WHERE id = :id'
            );
            $stmt->execute([
                ':rol_id'          => (int) $datos['rol_id'],
                ':nombre_completo' => $datos['nombre_completo'],
                ':dni'             => $datos['dni'],
                ':activo'          => (int) $datos['activo'],
                ':password_hash'   => password_hash($datos['password'], PASSWORD_BCRYPT),
                ':id'              => $id,
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE usuarios
             SET rol_id = :rol_id, nombre_completo = :nombre_completo, dni = :dni, activo = :activo
             WHERE id = :id'
        );
        $stmt->execute([
            ':rol_id'          => (int) $datos['rol_id'],
            ':nombre_completo' => $datos['nombre_completo'],
            ':dni'             => $datos['dni'],
            ':activo'          => (int) $datos['activo'],
            ':id'              => $id,
        ]);
    }
}
