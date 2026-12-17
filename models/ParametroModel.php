<?php
/**
 * Modelo de parámetros configurables y tipos de afectación IGV (SUNAT).
 */

declare(strict_types=1);

class ParametroModel extends BaseModel
{
    public function obtenerTodos(): array
    {
        $rows = $this->db->query('SELECT clave, valor, descripcion, tipo, updated_at FROM parametros_sistema ORDER BY clave')->fetchAll();
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[$r['clave']] = $r;
        }
        return $mapa;
    }

    public function obtenerValor(string $clave, string $default = ''): string
    {
        $stmt = $this->db->prepare('SELECT valor FROM parametros_sistema WHERE clave = :clave LIMIT 1');
        $stmt->execute([':clave' => $clave]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (string) $val : $default;
    }

    public function actualizar(string $clave, string $valor, int $usuarioId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE parametros_sistema SET valor = :valor, usuario_id = :usuario_id WHERE clave = :clave'
        );
        $stmt->execute([
            ':valor'      => $valor,
            ':usuario_id' => $usuarioId,
            ':clave'      => $clave,
        ]);
    }

    public function listarAfectacionesIgv(): array
    {
        return $this->db->query(
            'SELECT id, codigo_sunat, nombre, porcentaje_igv, es_gravado, activo
             FROM tipos_afectacion_igv
             WHERE activo = 1
             ORDER BY id ASC'
        )->fetchAll();
    }

    public function obtenerAfectacionPorDefecto(): array
    {
        $idDefecto = (int) $this->obtenerValor('tipo_afectacion_igv_defecto', '1');
        $stmt = $this->db->prepare(
            'SELECT id, codigo_sunat, nombre, porcentaje_igv, es_gravado
             FROM tipos_afectacion_igv
             WHERE id = :id AND activo = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $idDefecto]);
        $row = $stmt->fetch();

        if (!$row) {
            $row = $this->db->query(
                'SELECT id, codigo_sunat, nombre, porcentaje_igv, es_gravado
                 FROM tipos_afectacion_igv
                 WHERE activo = 1
                 ORDER BY id ASC
                 LIMIT 1'
            )->fetch();
        }

        if (!$row) {
            throw new DomainException('No existen tipos de afectación IGV activos configurados en la base de datos.');
        }

        return $row;
    }

    /**
     * Resuelve la afectación IGV efectiva para un producto de tienda:
     * NULL hereda el parámetro global 'tipo_afectacion_igv_defecto';
     * un ID explícito aplica esa afectación como excepción del producto.
     */
    public function resolverAfectacion(?int $afectacionProducto): array
    {
        if ($afectacionProducto !== null && $afectacionProducto > 0) {
            $propia = $this->obtenerAfectacionPorId($afectacionProducto);
            if (!$propia) {
                throw new DomainException('El tipo de afectación IGV asignado al producto no está activo.');
            }
            return $propia;
        }

        return $this->obtenerAfectacionPorDefecto();
    }

    public function obtenerAfectacionPorId(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, codigo_sunat, nombre, porcentaje_igv, es_gravado
             FROM tipos_afectacion_igv
             WHERE id = :id AND activo = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
