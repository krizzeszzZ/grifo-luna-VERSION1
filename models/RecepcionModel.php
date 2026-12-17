<?php
/**
 * Modelo de recepción de combustible por cisterna con control de varillaje y merma/sobrante.
 */

declare(strict_types=1);

class RecepcionModel extends BaseModel
{
    public function listar(int $limite = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, t.codigo AS tanque_codigo, t.nombre AS tanque_nombre,
                    c.nombre AS combustible_nombre, u.nombre_completo AS usuario_nombre
             FROM recepciones r
             INNER JOIN tanques t ON t.id = r.tanque_id
             INNER JOIN combustibles c ON c.id = t.combustible_id
             INNER JOIN usuarios u ON u.id = r.usuario_id
             ORDER BY r.fecha_recepcion DESC, r.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function registrar(array $datos, int $usuarioId): array
    {
        $this->beginTransaction();
        try {
            $tanqueModel = new TanqueModel();
            $tanqueId = (int) $datos['tanque_id'];
            $galonesGuia = round((float) $datos['galones_guia'], 3);
            $varillajeInicial = round((float) $datos['varillaje_inicial'], 3);
            $varillajeFinal = round((float) $datos['varillaje_final'], 3);

            if ($varillajeFinal <= $varillajeInicial) {
                throw new InvalidArgumentException('El varillaje final debe ser mayor al varillaje inicial.');
            }

            // Stock ingresado real según medición física por varillaje
            $galonesMedidos = round($varillajeFinal - $varillajeInicial, 3);
            $diferencia = round($galonesMedidos - $galonesGuia, 3);
            $tipoDif = 'EXACTO';
            if ($diferencia < 0) {
                $tipoDif = 'MERMA';
            } elseif ($diferencia > 0) {
                $tipoDif = 'SOBRANTE';
            }

            // Aumentar stock del tanque con bloqueo FOR UPDATE (valida capacidad libre) y registrar kardex
            $tanqueActualizado = $tanqueModel->aumentarStock(
                $tanqueId,
                $galonesMedidos,
                $usuarioId,
                'RECEPCION',
                'recepciones',
                null,
                "Recepción cisterna Guía {$datos['guia_remision']}"
            );

            $stmt = $this->db->prepare(
                'INSERT INTO recepciones
                 (tanque_id, proveedor_nombre, proveedor_ruc, guia_remision, fecha_recepcion,
                  galones_guia, varillaje_inicial, varillaje_final, galones_medidos,
                  diferencia_galones, tipo_diferencia, observaciones, usuario_id)
                 VALUES
                 (:tanque_id, :prov_nombre, :prov_ruc, :guia, :fecha,
                  :galones_guia, :v_ini, :v_fin, :galones_medidos,
                  :diferencia, :tipo_dif, :obs, :usuario_id)'
            );
            $stmt->execute([
                ':tanque_id'       => $tanqueId,
                ':prov_nombre'     => $datos['proveedor_nombre'],
                ':prov_ruc'        => $datos['proveedor_ruc'],
                ':guia'            => $datos['guia_remision'],
                ':fecha'           => $datos['fecha_recepcion'],
                ':galones_guia'    => $galonesGuia,
                ':v_ini'           => $varillajeInicial,
                ':v_fin'           => $varillajeFinal,
                ':galones_medidos' => $galonesMedidos,
                ':diferencia'      => $diferencia,
                ':tipo_dif'        => $tipoDif,
                ':obs'             => $datos['observaciones'] ?? null,
                ':usuario_id'      => $usuarioId,
            ]);

            $recepcionId = (int) $this->db->lastInsertId();
            $tanqueModel->asignarReferenciaMovimiento((int) $tanqueActualizado['movimiento_id'], $recepcionId);
            (new AuditoriaModel())->registrar($usuarioId, 'RECEPCION_CISTERNA', 'recepciones', $recepcionId, [
                'tanque_id'       => $tanqueId,
                'guia_remision'   => $datos['guia_remision'],
                'galones_guia'    => $galonesGuia,
                'galones_medidos' => $galonesMedidos,
                'diferencia'      => $diferencia,
                'tipo'            => $tipoDif,
            ]);

            $this->commit();

            return [
                'id'              => $recepcionId,
                'galones_medidos' => $galonesMedidos,
                'diferencia'      => $diferencia,
                'tipo_diferencia' => $tipoDif,
                'stock_tanque'    => $tanqueActualizado['stock_actual'],
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
