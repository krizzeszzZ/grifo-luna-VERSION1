<?php
/**
 * Modelo de combustibles.
 */

declare(strict_types=1);

class CombustibleModel extends BaseModel
{
    public function listarActivos(): array
    {
        return $this->db->query(
            'SELECT id, codigo, nombre, unidad, color_hex, activo FROM combustibles WHERE activo = 1 ORDER BY id ASC'
        )->fetchAll();
    }
}
