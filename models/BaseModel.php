<?php
/**
 * Modelo base con acceso a PDO singleton y manejo de transacciones.
 */

declare(strict_types=1);

abstract class BaseModel
{
    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    protected function beginTransaction(): bool
    {
        if ($this->db->inTransaction()) {
            return false;
        }
        return $this->db->beginTransaction();
    }

    protected function commit(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->commit();
        }
    }

    protected function rollBack(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }
}
