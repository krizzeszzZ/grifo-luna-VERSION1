<?php
/**
 * Modelo de auditoría para trazabilidad de operaciones de stock, dinero y seguridad.
 */

declare(strict_types=1);

class AuditoriaModel extends BaseModel
{
    public function registrar(?int $usuarioId, string $accion, string $tabla, string|int|null $registroId = null, array $detalle = []): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, detalle_json, ip_address)
             VALUES (:usuario_id, :accion, :tabla, :registro_id, :detalle_json, :ip)'
        );
        $stmt->execute([
            ':usuario_id'   => $usuarioId,
            ':accion'       => $accion,
            ':tabla'        => $tabla,
            ':registro_id'  => $registroId !== null ? (string) $registroId : null,
            ':detalle_json' => json_encode($detalle, JSON_UNESCAPED_UNICODE),
            ':ip'           => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);
    }

    public function listarRecientes(int $limite = 80): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.id, a.accion, a.tabla, a.registro_id, a.detalle_json, a.ip_address, a.created_at,
                    u.username, u.nombre_completo
             FROM auditoria a
             LEFT JOIN usuarios u ON u.id = a.usuario_id
             ORDER BY a.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
