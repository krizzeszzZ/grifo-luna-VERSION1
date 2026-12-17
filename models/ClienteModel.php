<?php
/**
 * Modelo de clientes y catálogo 06 SUNAT (tipos_documento).
 */

declare(strict_types=1);

class ClienteModel extends BaseModel
{
    public function listarTiposDocumento(): array
    {
        return $this->db->query(
            'SELECT id, codigo, nombre, abreviatura, longitud_min, longitud_max FROM tipos_documento ORDER BY id ASC'
        )->fetchAll();
    }

    public function listar(string $busqueda = ''): array
    {
        $sql = 'SELECT c.*, td.codigo AS tipo_doc_codigo, td.abreviatura AS tipo_doc_abrev
                FROM clientes c
                INNER JOIN tipos_documento td ON td.id = c.tipo_documento_id';
        $params = [];
        if ($busqueda !== '') {
            $sql .= ' WHERE c.numero_documento LIKE :q1 OR c.razon_social_nombre LIKE :q2';
            $params[':q1'] = '%' . $busqueda . '%';
            $params[':q2'] = '%' . $busqueda . '%';
        }
        $sql .= ' ORDER BY c.id DESC LIMIT 100';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function obtenerPorId(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, td.codigo AS tipo_doc_codigo, td.abreviatura AS tipo_doc_abrev
             FROM clientes c
             INNER JOIN tipos_documento td ON td.id = c.tipo_documento_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function buscarPorDocumento(int $tipoDocId, string $numeroDoc): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, td.codigo AS tipo_doc_codigo
             FROM clientes c
             INNER JOIN tipos_documento td ON td.id = c.tipo_documento_id
             WHERE c.tipo_documento_id = :tipo AND c.numero_documento = :num
             LIMIT 1'
        );
        $stmt->execute([':tipo' => $tipoDocId, ':num' => $numeroDoc]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function guardar(?int $id, array $datos, int $usuarioId): int
    {
        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE clientes
                 SET tipo_documento_id = :tipo, numero_documento = :num, razon_social_nombre = :nombre,
                     direccion = :dir, telefono = :tel, email = :email, activo = :activo, usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                ':tipo'       => (int) $datos['tipo_documento_id'],
                ':num'        => $datos['numero_documento'],
                ':nombre'     => $datos['razon_social_nombre'],
                ':dir'        => $datos['direccion'] ?? null,
                ':tel'        => $datos['telefono'] ?? null,
                ':email'      => $datos['email'] ?? null,
                ':activo'     => (int) ($datos['activo'] ?? 1),
                ':usuario_id' => $usuarioId,
                ':id'         => $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO clientes (tipo_documento_id, numero_documento, razon_social_nombre, direccion, telefono, email, activo, usuario_id)
             VALUES (:tipo, :num, :nombre, :dir, :tel, :email, :activo, :usuario_id)'
        );
        $stmt->execute([
            ':tipo'       => (int) $datos['tipo_documento_id'],
            ':num'        => $datos['numero_documento'],
            ':nombre'     => $datos['razon_social_nombre'],
            ':dir'        => $datos['direccion'] ?? null,
            ':tel'        => $datos['telefono'] ?? null,
            ':email'      => $datos['email'] ?? null,
            ':activo'     => (int) ($datos['activo'] ?? 1),
            ':usuario_id' => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
