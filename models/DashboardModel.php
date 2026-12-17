<?php
/**
 * Modelo del Dashboard analítico con los 6 indicadores configurables y filtros dinámicos.
 */

declare(strict_types=1);

class DashboardModel extends BaseModel
{
    public function obtenerResumen(array $filtros): array
    {
        $desde = $filtros['desde'] ?? date('Y-m-d', strtotime('-7 days'));
        $hasta = $filtros['hasta'] ?? date('Y-m-d');
        $combustibleId = !empty($filtros['combustible_id']) ? (int) $filtros['combustible_id'] : null;
        $turnoId = !empty($filtros['turno_id']) ? (int) $filtros['turno_id'] : null;

        $paramModel = new ParametroModel();
        $umbralTanque = (float) $paramModel->obtenerValor('alerta_stock_tanque_pct', '20');
        $afectDefecto = $paramModel->obtenerAfectacionPorDefecto();

        $whereDesp = ['DATE(d.fecha_hora) BETWEEN :desde AND :hasta'];
        $paramsDesp = [':desde' => $desde, ':hasta' => $hasta];

        if ($combustibleId) {
            $whereDesp[] = 'd.combustible_id = :comb_id';
            $paramsDesp[':comb_id'] = $combustibleId;
        }
        if ($turnoId) {
            $whereDesp[] = 'd.turno_id = :turno_id';
            $paramsDesp[':turno_id'] = $turnoId;
        }
        $condDesp = implode(' AND ', $whereDesp);

        // 1A. Galones y soles por combustible (excluyendo comprobantes ANULADO; vales sin comprobante sí cuentan)
        $stmtComb = $this->db->prepare(
            "SELECT c.id, c.nombre, c.color_hex,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.galones ELSE 0 END), 0) AS galones,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.total ELSE 0 END), 0) AS soles,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN 1 ELSE 0 END), 0) AS operaciones
             FROM combustibles c
             LEFT JOIN despachos d ON d.combustible_id = c.id AND {$condDesp}
             LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
             WHERE c.activo = 1
             GROUP BY c.id, c.nombre, c.color_hex
             ORDER BY c.id ASC"
        );
        $stmtComb->execute($paramsDesp);
        $porCombustible = $stmtComb->fetchAll();

        // 1B. Galones por día
        $stmtDia = $this->db->prepare(
            "SELECT DATE(d.fecha_hora) AS fecha,
                    COALESCE(SUM(d.galones), 0) AS galones,
                    COALESCE(SUM(d.total), 0) AS soles
             FROM despachos d
             LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
             WHERE {$condDesp} AND (cp.id IS NULL OR cp.estado <> 'ANULADO')
             GROUP BY DATE(d.fecha_hora)
             ORDER BY fecha ASC"
        );
        $stmtDia->execute($paramsDesp);
        $porDia = $stmtDia->fetchAll();

        // 1C. Galones por turno
        $stmtTurno = $this->db->prepare(
            "SELECT t.id, t.codigo, t.fecha, t.numero_turno, t.estado,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.galones ELSE 0 END), 0) AS galones,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.total ELSE 0 END), 0) AS soles
             FROM turnos t
             LEFT JOIN despachos d ON d.turno_id = t.id" . ($combustibleId ? ' AND d.combustible_id = :comb_id' : '') . "
             LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
             WHERE t.fecha BETWEEN :desde AND :hasta" . ($turnoId ? ' AND t.id = :turno_id' : '') . "
             GROUP BY t.id, t.codigo, t.fecha, t.numero_turno, t.estado
             ORDER BY t.id DESC
             LIMIT 12"
        );
        $paramsTurno = [':desde' => $desde, ':hasta' => $hasta];
        if ($combustibleId) {
            $paramsTurno[':comb_id'] = $combustibleId;
        }
        if ($turnoId) {
            $paramsTurno[':turno_id'] = $turnoId;
        }
        $stmtTurno->execute($paramsTurno);
        $porTurno = $stmtTurno->fetchAll();

        // 2. Ventas en soles por medio de pago
        $stmtPago = $this->db->prepare(
            "SELECT d.medio_pago,
                    COALESCE(SUM(d.total), 0) AS soles,
                    COALESCE(SUM(d.galones), 0) AS galones,
                    COUNT(*) AS cantidad
             FROM despachos d
             LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
             WHERE {$condDesp} AND (cp.id IS NULL OR cp.estado <> 'ANULADO')
             GROUP BY d.medio_pago
             ORDER BY soles DESC"
        );
        $stmtPago->execute($paramsDesp);
        $porMedioPago = $stmtPago->fetchAll();

        // 3. Stock de cada tanque como % de capacidad con alerta bajo umbral
        $tanques = (new TanqueModel())->listarTodos($umbralTanque);

        // 4A. Faltantes y sobrantes por turno (diferencia contómetro vs despachos)
        $stmtDifTurnos = $this->db->prepare(
            "SELECT t.id, t.codigo, t.fecha, t.estado,
                    COALESCE(SUM(l.galones_contometro), 0) AS gal_contometro,
                    COALESCE(SUM(l.galones_despachados), 0) AS gal_despachados,
                    COALESCE(SUM(l.diferencia_galones), 0) AS diferencia_galones
             FROM turnos t
             LEFT JOIN lecturas l ON l.turno_id = t.id
             WHERE t.fecha BETWEEN :desde AND :hasta
             GROUP BY t.id, t.codigo, t.fecha, t.estado
             ORDER BY t.id DESC
             LIMIT 10"
        );
        $stmtDifTurnos->execute([':desde' => $desde, ':hasta' => $hasta]);
        $cuadreTurnos = $stmtDifTurnos->fetchAll();

        // 4B. Faltantes y sobrantes por grifero (arqueos de caja en soles)
        $stmtArq = $this->db->prepare(
            "SELECT a.turno_id, t.codigo AS turno_codigo, t.fecha,
                    u.nombre_completo AS grifero_nombre,
                    a.total_sistema, a.total_declarado, a.diferencia, a.estado_cuadre
             FROM arqueos_caja a
             INNER JOIN turnos t ON t.id = a.turno_id
             INNER JOIN usuarios u ON u.id = a.grifero_id
             WHERE t.fecha BETWEEN :desde AND :hasta
             ORDER BY a.id DESC
             LIMIT 12"
        );
        $stmtArq->execute([':desde' => $desde, ':hasta' => $hasta]);
        $arqueosGriferos = $stmtArq->fetchAll();

        // 4C. Faltantes y sobrantes en galones por grifero responsable
        $whereGalGrif = ['t.fecha BETWEEN :desde AND :hasta', 'l.grifero_responsable_id IS NOT NULL'];
        $paramsGalGrif = [':desde' => $desde, ':hasta' => $hasta];
        if ($turnoId) {
            $whereGalGrif[] = 'l.turno_id = :turno_id';
            $paramsGalGrif[':turno_id'] = $turnoId;
        }
        $stmtGalGrif = $this->db->prepare(
            'SELECT l.turno_id, t.codigo AS turno_codigo, t.fecha,
                    u.id AS grifero_id, u.nombre_completo AS grifero_nombre,
                    COALESCE(SUM(l.galones_contometro), 0) AS gal_contometro,
                    COALESCE(SUM(l.galones_despachados), 0) AS gal_despachados,
                    COALESCE(SUM(l.diferencia_galones), 0) AS diferencia_galones
             FROM lecturas l
             INNER JOIN turnos t ON t.id = l.turno_id
             INNER JOIN usuarios u ON u.id = l.grifero_responsable_id
             WHERE ' . implode(' AND ', $whereGalGrif) . '
             GROUP BY l.turno_id, t.codigo, t.fecha, u.id, u.nombre_completo
             ORDER BY l.turno_id DESC, u.nombre_completo ASC
             LIMIT 15'
        );
        $stmtGalGrif->execute($paramsGalGrif);
        $faltantesGalonesGriferos = $stmtGalGrif->fetchAll();

        // 5. Saldo de crédito usado por cliente frente a su límite
        $creditos = (new CreditoModel())->listarClientesCredito();

        // 6. Ventas de tienda vs. ventas de combustible (excluyendo comprobantes ANULADO)
        $stmtCombTotal = $this->db->prepare(
            "SELECT COALESCE(SUM(d.total), 0) AS total_soles, COALESCE(SUM(d.galones), 0) AS total_galones
             FROM despachos d
             LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
             WHERE {$condDesp} AND (cp.id IS NULL OR cp.estado <> 'ANULADO')"
        );
        $stmtCombTotal->execute($paramsDesp);
        $totComb = $stmtCombTotal->fetch();

        $whereTienda = ['DATE(vt.fecha_hora) BETWEEN :desde AND :hasta', "(cp.id IS NULL OR cp.estado <> 'ANULADO')"];
        $paramsTienda = [':desde' => $desde, ':hasta' => $hasta];
        if ($turnoId) {
            $whereTienda[] = 'vt.turno_id = :turno_id';
            $paramsTienda[':turno_id'] = $turnoId;
        }
        $stmtTiendaTotal = $this->db->prepare(
            'SELECT COALESCE(SUM(vt.total), 0) AS total_soles, COUNT(*) AS operaciones
             FROM ventas_tienda vt
             LEFT JOIN comprobantes cp ON cp.id = vt.comprobante_id
             WHERE ' . implode(' AND ', $whereTienda)
        );
        $stmtTiendaTotal->execute($paramsTienda);
        $totTienda = $stmtTiendaTotal->fetch();

        // 7. Anulaciones del período (Notas de Crédito emitidas)
        $whereNc = ['DATE(nc.fecha_emision) BETWEEN :desde AND :hasta'];
        $paramsNc = [':desde' => $desde, ':hasta' => $hasta];
        if ($combustibleId) {
            $whereNc[] = 'EXISTS (SELECT 1 FROM despachos d WHERE d.comprobante_id = nc.comprobante_afectado_id AND d.combustible_id = :comb_id)';
            $paramsNc[':comb_id'] = $combustibleId;
        }
        if ($turnoId) {
            $whereNc[] = '(EXISTS (SELECT 1 FROM despachos d WHERE d.comprobante_id = nc.comprobante_afectado_id AND d.turno_id = :turno_id_d)
                           OR EXISTS (SELECT 1 FROM ventas_tienda vt WHERE vt.comprobante_id = nc.comprobante_afectado_id AND vt.turno_id = :turno_id_v))';
            $paramsNc[':turno_id_d'] = $turnoId;
            $paramsNc[':turno_id_v'] = $turnoId;
        }
        $stmtNc = $this->db->prepare(
            'SELECT COUNT(*) AS cantidad, COALESCE(SUM(nc.total), 0) AS monto
             FROM notas_credito nc
             WHERE ' . implode(' AND ', $whereNc)
        );
        $stmtNc->execute($paramsNc);
        $totAnulaciones = $stmtNc->fetch();

        $combustiblesLista = (new CombustibleModel())->listarActivos();
        $turnosLista = (new TurnoModel())->listar(15);
        $productosBajoStock = (new TiendaModel())->listarBajoStockMinimo();

        return [
            'filtros' => [
                'desde'          => $desde,
                'hasta'          => $hasta,
                'combustible_id' => $combustibleId,
                'turno_id'       => $turnoId,
            ],
            'parametros' => [
                'umbral_alerta_tanque' => $umbralTanque,
                'afectacion_igv'       => $afectDefecto,
            ],
            'kpis' => [
                'total_galones'         => round((float) ($totComb['total_galones'] ?? 0), 3),
                'total_combustible_sol' => round((float) ($totComb['total_soles'] ?? 0), 2),
                'total_tienda_sol'      => round((float) ($totTienda['total_soles'] ?? 0), 2),
                'ventas_tienda_ops'     => (int) ($totTienda['operaciones'] ?? 0),
                'tanques_en_alerta'     => count(array_filter($tanques, static fn ($t) => $t['en_alerta'])),
                'anulaciones_cantidad'  => (int) ($totAnulaciones['cantidad'] ?? 0),
                'anulaciones_monto'     => round((float) ($totAnulaciones['monto'] ?? 0), 2),
                'tienda_bajo_stock'     => count($productosBajoStock),
            ],
            'productos_bajo_stock' => $productosBajoStock,
            'por_combustible'  => $porCombustible,
            'por_dia'          => $porDia,
            'por_turno'        => $porTurno,
            'por_medio_pago'   => $porMedioPago,
            'tanques'          => $tanques,
            'cuadre_turnos'             => $cuadreTurnos,
            'arqueos_griferos'          => $arqueosGriferos,
            'faltantes_galones_griferos'=> $faltantesGalonesGriferos,
            'creditos'         => $creditos,
            'tienda_vs_comb'   => [
                'combustible' => round((float) ($totComb['total_soles'] ?? 0), 2),
                'tienda'      => round((float) ($totTienda['total_soles'] ?? 0), 2),
            ],
            'catalogos' => [
                'combustibles' => $combustiblesLista,
                'turnos'       => $turnosLista,
            ],
        ];
    }
}
