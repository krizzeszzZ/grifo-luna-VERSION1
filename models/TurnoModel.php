<?php
/**
 * Modelo de turnos: apertura con lecturas iniciales, asignación de griferos,
 * cuadre de contómetros y arqueo de caja al cierre.
 */

declare(strict_types=1);

class TurnoModel extends BaseModel
{
    public function obtenerActivo(): ?array
    {
        $stmt = $this->db->query(
            "SELECT t.*, u.nombre_completo AS supervisor_nombre
             FROM turnos t
             INNER JOIN usuarios u ON u.id = t.supervisor_id
             WHERE t.estado = 'ABIERTO'
             ORDER BY t.id DESC
             LIMIT 1"
        );
        $turno = $stmt->fetch();
        return $turno ?: null;
    }

    public function listar(int $limite = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, u.nombre_completo AS supervisor_nombre,
                    (SELECT COALESCE(SUM(d.galones), 0) FROM despachos d WHERE d.turno_id = t.id) AS total_galones,
                    (SELECT COALESCE(SUM(d.total), 0) FROM despachos d WHERE d.turno_id = t.id) AS total_soles
             FROM turnos t
             INNER JOIN usuarios u ON u.id = t.supervisor_id
             ORDER BY t.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listarAsignaciones(int $turnoId): array
    {
        $stmtTg = $this->db->prepare(
            'SELECT tg.id, tg.grifero_id, u.nombre_completo AS grifero_nombre, u.username,
                    tg.surtidor_id, s.codigo AS surtidor_codigo, s.nombre AS surtidor_nombre
             FROM turno_griferos tg
             INNER JOIN usuarios u ON u.id = tg.grifero_id
             INNER JOIN surtidores s ON s.id = tg.surtidor_id
             WHERE tg.turno_id = :turno_id
             ORDER BY u.nombre_completo, s.id'
        );
        $stmtTg->execute([':turno_id' => $turnoId]);
        return $stmtTg->fetchAll();
    }

    public function obtenerDetalle(int $turnoId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, u.nombre_completo AS supervisor_nombre
             FROM turnos t
             INNER JOIN usuarios u ON u.id = t.supervisor_id
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $turnoId]);
        $turno = $stmt->fetch();
        if (!$turno) {
            throw new DomainException('Turno no encontrado.');
        }

        // Griferos y surtidores asignados
        $asignaciones = $this->listarAsignaciones($turnoId);

        // Lecturas por manguera con cálculo en vivo de despachos registrados
        $stmtLec = $this->db->prepare(
            'SELECT l.*, m.codigo AS manguera_codigo, m.surtidor_id, m.tanque_id,
                    s.nombre AS surtidor_nombre, c.nombre AS combustible_nombre,
                    u_resp.nombre_completo AS grifero_responsable_nombre,
                    COALESCE((SELECT SUM(d.galones) FROM despachos d WHERE d.turno_id = l.turno_id AND d.manguera_id = l.manguera_id), 0) AS despachado_vivo
             FROM lecturas l
             INNER JOIN mangueras m ON m.id = l.manguera_id
             INNER JOIN surtidores s ON s.id = m.surtidor_id
             INNER JOIN combustibles c ON c.id = m.combustible_id
             LEFT JOIN usuarios u_resp ON u_resp.id = l.grifero_responsable_id
             WHERE l.turno_id = :turno_id
             ORDER BY s.id, m.numero_manguera'
        );
        $stmtLec->execute([':turno_id' => $turnoId]);
        $lecturas = $stmtLec->fetchAll();

        // Varillajes registrados al cierre (si existen)
        $stmtVar = $this->db->prepare(
            'SELECT v.*, t.codigo AS tanque_codigo, t.nombre AS tanque_nombre, c.nombre AS combustible_nombre
             FROM varillajes_turno v
             INNER JOIN tanques t ON t.id = v.tanque_id
             INNER JOIN combustibles c ON c.id = t.combustible_id
             WHERE v.turno_id = :turno_id
             ORDER BY t.id ASC'
        );
        $stmtVar->execute([':turno_id' => $turnoId]);
        $varillajes = $stmtVar->fetchAll();

        // Tanques activos con stock en vivo (para modal de cierre)
        $tanquesActivos = $this->db->query(
            'SELECT t.id, t.codigo, t.nombre, t.capacidad_galones, t.stock_actual, c.nombre AS combustible_nombre
             FROM tanques t
             INNER JOIN combustibles c ON c.id = t.combustible_id
             WHERE t.activo = 1
             ORDER BY t.id ASC'
        )->fetchAll();

        // Totales vendidos por grifero (para arqueo; excluye comprobantes ANULADO mientras el turno sigue abierto)
        $stmtG = $this->db->prepare(
            "SELECT u.id AS grifero_id, u.nombre_completo AS grifero_nombre,
                    COALESCE(SUM(CASE WHEN d.medio_pago = 'EFECTIVO' AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.total ELSE 0 END), 0) AS efectivo_sistema,
                    COALESCE(SUM(CASE WHEN d.medio_pago IN ('TARJETA','YAPE_PLIN') AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.total ELSE 0 END), 0) AS tarjetas_sistema,
                    COALESCE(SUM(CASE WHEN d.medio_pago = 'VALE_CREDITO' AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.total ELSE 0 END), 0) AS vales_sistema,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.total ELSE 0 END), 0) AS total_sistema,
                    COALESCE(SUM(CASE WHEN d.id IS NOT NULL AND (cp.id IS NULL OR cp.estado <> 'ANULADO') THEN d.galones ELSE 0 END), 0) AS galones_sistema
             FROM (
                 SELECT DISTINCT grifero_id FROM turno_griferos WHERE turno_id = :t1
                 UNION
                 SELECT DISTINCT grifero_id FROM despachos WHERE turno_id = :t2
             ) g
             INNER JOIN usuarios u ON u.id = g.grifero_id
             LEFT JOIN despachos d ON d.turno_id = :t3 AND d.grifero_id = u.id
             LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
             GROUP BY u.id, u.nombre_completo
             ORDER BY u.nombre_completo"
        );
        $stmtG->execute([':t1' => $turnoId, ':t2' => $turnoId, ':t3' => $turnoId]);
        $resumenGriferos = $stmtG->fetchAll();

        // Arqueos ya guardados si el turno fue cerrado
        $stmtArq = $this->db->prepare(
            'SELECT a.*, u.nombre_completo AS grifero_nombre
             FROM arqueos_caja a
             INNER JOIN usuarios u ON u.id = a.grifero_id
             WHERE a.turno_id = :turno_id
             ORDER BY u.nombre_completo'
        );
        $stmtArq->execute([':turno_id' => $turnoId]);
        $arqueos = $stmtArq->fetchAll();

        return [
            'turno'           => $turno,
            'asignaciones'    => $asignaciones,
            'lecturas'        => $lecturas,
            'resumen_griferos'=> $resumenGriferos,
            'arqueos'         => $arqueos,
            'varillajes'      => $varillajes,
            'tanques'         => $tanquesActivos,
        ];
    }

    public function abrirTurno(array $datos, int $supervisorId): int
    {
        $this->beginTransaction();
        try {
            $abierto = $this->db->query("SELECT id FROM turnos WHERE estado = 'ABIERTO' FOR UPDATE")->fetch();
            if ($abierto) {
                throw new DomainException('Ya existe un turno abierto. Debe cerrarlo antes de abrir uno nuevo.');
            }

            $fecha = $datos['fecha'];
            $numTurno = (int) $datos['numero_turno'];
            $codigo = sprintf('T-%s-%02d', str_replace('-', '', $fecha), $numTurno);

            // Evitar colisión de código si se abre más de un turno mismo número/día
            $existeCod = $this->db->prepare('SELECT COUNT(*) FROM turnos WHERE codigo = :codigo');
            $existeCod->execute([':codigo' => $codigo]);
            if ((int) $existeCod->fetchColumn() > 0) {
                $codigo .= '-' . date('His');
            }

            $stmt = $this->db->prepare(
                "INSERT INTO turnos (codigo, fecha, numero_turno, supervisor_id, fecha_hora_apertura, estado, observaciones, usuario_id)
                 VALUES (:codigo, :fecha, :num, :sup, NOW(), 'ABIERTO', :obs, :usuario_id)"
            );
            $stmt->execute([
                ':codigo'     => $codigo,
                ':fecha'      => $fecha,
                ':num'        => $numTurno,
                ':sup'        => $supervisorId,
                ':obs'        => $datos['observaciones'] ?? null,
                ':usuario_id' => $supervisorId,
            ]);
            $turnoId = (int) $this->db->lastInsertId();

            // Asignar griferos a surtidores (un grifero puede atender varios surtidores)
            $stmtTg = $this->db->prepare(
                'INSERT INTO turno_griferos (turno_id, grifero_id, surtidor_id, usuario_id)
                 VALUES (:turno_id, :grifero_id, :surtidor_id, :usuario_id)'
            );
            foreach ($datos['asignaciones'] as $asig) {
                $stmtTg->execute([
                    ':turno_id'    => $turnoId,
                    ':grifero_id'  => (int) $asig['grifero_id'],
                    ':surtidor_id' => (int) $asig['surtidor_id'],
                    ':usuario_id'  => $supervisorId,
                ]);
            }

            // Registrar lecturas iniciales de todas las mangueras activas
            $lecturasInput = [];
            foreach (($datos['lecturas_iniciales'] ?? []) as $li) {
                $lecturasInput[(int) $li['manguera_id']] = round((float) $li['contometro_inicial'], 3);
            }

            $mangueras = (new SurtidorModel())->listarMangueras(true);
            $stmtLec = $this->db->prepare(
                'INSERT INTO lecturas (turno_id, manguera_id, contometro_inicial, usuario_id)
                 VALUES (:turno_id, :manguera_id, :inicial, :usuario_id)'
            );
            $surtidorModel = new SurtidorModel();

            foreach ($mangueras as $m) {
                $mId = (int) $m['id'];
                $inicial = $lecturasInput[$mId] ?? (float) $m['contometro_actual'];
                if ($inicial < (float) $m['contometro_actual']) {
                    throw new InvalidArgumentException("El contómetro inicial de {$m['codigo']} no puede ser menor al actual ({$m['contometro_actual']}).");
                }
                $stmtLec->execute([
                    ':turno_id'    => $turnoId,
                    ':manguera_id' => $mId,
                    ':inicial'     => $inicial,
                    ':usuario_id'  => $supervisorId,
                ]);
                if ($inicial > (float) $m['contometro_actual']) {
                    $surtidorModel->actualizarContometro($mId, $inicial, $supervisorId);
                }
            }

            (new AuditoriaModel())->registrar($supervisorId, 'ABRIR_TURNO', 'turnos', $turnoId, [
                'codigo' => $codigo,
            ]);

            $this->commit();
            return $turnoId;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function cerrarTurno(
        int $turnoId,
        array $lecturasFinales,
        array $varillajesInput,
        array $arqueosInput,
        string $observaciones,
        int $supervisorId
    ): array {
        $this->beginTransaction();
        try {
            $stmtT = $this->db->prepare('SELECT * FROM turnos WHERE id = :id FOR UPDATE');
            $stmtT->execute([':id' => $turnoId]);
            $turno = $stmtT->fetch();
            if (!$turno) {
                throw new DomainException('Turno no encontrado.');
            }
            if ($turno['estado'] !== 'ABIERTO') {
                throw new DomainException('Este turno ya se encuentra cerrado.');
            }

            // Mapa de lecturas finales enviadas
            $mapaFinales = [];
            foreach ($lecturasFinales as $lf) {
                $mapaFinales[(int) $lf['manguera_id']] = round((float) $lf['contometro_final'], 3);
            }

            // Asignaciones de griferos por surtidor en este turno (orden estable para atribuir diferencias)
            $asignaciones = $this->listarAsignaciones($turnoId);
            $griferosPorSurtidor = [];
            foreach ($asignaciones as $asig) {
                $griferosPorSurtidor[(int) $asig['surtidor_id']][] = $asig;
            }

            $stmtLecs = $this->db->prepare(
                'SELECT l.*, m.codigo AS manguera_codigo, m.tanque_id, m.surtidor_id, s.codigo AS surtidor_codigo
                 FROM lecturas l
                 INNER JOIN mangueras m ON m.id = l.manguera_id
                 INNER JOIN surtidores s ON s.id = m.surtidor_id
                 WHERE l.turno_id = :turno_id
                 FOR UPDATE'
            );
            $stmtLecs->execute([':turno_id' => $turnoId]);
            $lecturas = $stmtLecs->fetchAll();

            $surtidorModel = new SurtidorModel();
            $tanqueModel = new TanqueModel();
            $stmtUpdLec = $this->db->prepare(
                'UPDATE lecturas
                 SET contometro_final = :final,
                     galones_contometro = :gal_cont,
                     galones_despachados = :gal_desp,
                     diferencia_galones = :dif,
                     grifero_responsable_id = :grif_resp,
                     usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmtSumDesp = $this->db->prepare(
                'SELECT COALESCE(SUM(galones), 0) FROM despachos WHERE turno_id = :t AND manguera_id = :m'
            );

            $totalDiferenciaGalones = 0.0;
            $ajustesAplicados = [];
            $notasMultiGrifero = [];

            // 1. Procesar lecturas de contómetro y aplicar AJUSTE_CONTOMETRO por manguera
            foreach ($lecturas as $lec) {
                $mId = (int) $lec['manguera_id'];
                if (!array_key_exists($mId, $mapaFinales)) {
                    throw new InvalidArgumentException("Falta ingresar el contómetro final para la manguera {$lec['manguera_codigo']}.");
                }

                $inicial = (float) $lec['contometro_inicial'];
                $final = $mapaFinales[$mId];
                if ($final < $inicial) {
                    throw new InvalidArgumentException("El contómetro final de {$lec['manguera_codigo']} ({$final}) no puede ser menor al inicial ({$inicial}).");
                }

                $galCont = round($final - $inicial, 3);
                $stmtSumDesp->execute([':t' => $turnoId, ':m' => $mId]);
                $galDesp = round((float) $stmtSumDesp->fetchColumn(), 3);
                $dif = round($galDesp - $galCont, 3);
                $totalDiferenciaGalones = round($totalDiferenciaGalones + $dif, 3);

                $asigsSurt = $griferosPorSurtidor[(int) $lec['surtidor_id']] ?? [];
                $griferoRespId = !empty($asigsSurt) ? (int) $asigsSurt[0]['grifero_id'] : null;
                if (count($asigsSurt) > 1) {
                    $notasMultiGrifero[] = sprintf(
                        'Manguera %s (%s) con varios griferos; diferencia atribuida a %s.',
                        $lec['manguera_codigo'],
                        $lec['surtidor_codigo'],
                        $asigsSurt[0]['grifero_nombre']
                    );
                }

                $stmtUpdLec->execute([
                    ':final'      => $final,
                    ':gal_cont'   => $galCont,
                    ':gal_desp'   => $galDesp,
                    ':dif'        => $dif,
                    ':grif_resp'  => $griferoRespId,
                    ':usuario_id' => $supervisorId,
                    ':id'         => (int) $lec['id'],
                ]);

                $surtidorModel->actualizarContometro($mId, $final, $supervisorId);

                if (abs($dif) >= 0.001) {
                    try {
                        $tanqueRes = $tanqueModel->aplicarMovimiento(
                            (int) $lec['tanque_id'],
                            $dif,
                            'AJUSTE_CONTOMETRO',
                            'lecturas',
                            (int) $lec['id'],
                            "Cierre turno {$turno['codigo']}, manguera {$lec['manguera_codigo']}",
                            $supervisorId
                        );
                    } catch (DomainException $e) {
                        throw new DomainException("Error al ajustar por contómetro en manguera {$lec['manguera_codigo']}: {$e->getMessage()}");
                    }

                    $ajustesAplicados[] = [
                        'tipo'             => 'AJUSTE_CONTOMETRO',
                        'tanque_id'        => (int) $lec['tanque_id'],
                        'tanque_codigo'    => $tanqueRes['codigo'],
                        'referencia'       => $lec['manguera_codigo'],
                        'galones'          => $dif,
                        'stock_resultante' => $tanqueRes['stock_actual'],
                    ];
                }
            }

            // 2. Varillaje de cierre: después de los ajustes por contómetro, leer stock del sistema y aplicar AJUSTE_VARILLAJE
            $mapaVarillajes = [];
            foreach ($varillajesInput as $vi) {
                if (isset($vi['tanque_id']) && array_key_exists('stock_medido', $vi) && $vi['stock_medido'] !== '' && $vi['stock_medido'] !== null) {
                    $mapaVarillajes[(int) $vi['tanque_id']] = round((float) $vi['stock_medido'], 3);
                }
            }

            $tanquesActivos = $this->db->query(
                'SELECT id, codigo, nombre, capacidad_galones, stock_actual
                 FROM tanques
                 WHERE activo = 1
                 ORDER BY id ASC
                 FOR UPDATE'
            )->fetchAll();

            $stmtVar = $this->db->prepare(
                'INSERT INTO varillajes_turno (turno_id, tanque_id, stock_sistema, stock_medido, diferencia, usuario_id)
                 VALUES (:turno_id, :tanque_id, :stock_sis, :stock_med, :dif, :usuario_id)'
            );

            foreach ($tanquesActivos as $tk) {
                $tkId = (int) $tk['id'];
                if (!array_key_exists($tkId, $mapaVarillajes)) {
                    throw new InvalidArgumentException("Falta ingresar el varillaje de cierre para el tanque {$tk['codigo']} ({$tk['nombre']}).");
                }

                $stockMedido = $mapaVarillajes[$tkId];
                $capacidad = round((float) $tk['capacidad_galones'], 3);
                if ($stockMedido < 0 || $stockMedido > $capacidad) {
                    throw new InvalidArgumentException(sprintf(
                        'El varillaje del tanque %s (%s) debe estar entre 0 y %.3f gln.',
                        $tk['codigo'],
                        $tk['nombre'],
                        $capacidad
                    ));
                }

                $stockSistema = round((float) $tk['stock_actual'], 3);
                $difVar = round($stockMedido - $stockSistema, 3);

                $stmtVar->execute([
                    ':turno_id'   => $turnoId,
                    ':tanque_id'  => $tkId,
                    ':stock_sis'  => $stockSistema,
                    ':stock_med'  => $stockMedido,
                    ':dif'        => $difVar,
                    ':usuario_id' => $supervisorId,
                ]);
                $varillajeId = (int) $this->db->lastInsertId();

                if (abs($difVar) >= 0.001) {
                    try {
                        $tanqueRes = $tanqueModel->aplicarMovimiento(
                            $tkId,
                            $difVar,
                            'AJUSTE_VARILLAJE',
                            'varillajes_turno',
                            $varillajeId,
                            "Varillaje cierre turno {$turno['codigo']}, tanque {$tk['codigo']}",
                            $supervisorId
                        );
                    } catch (DomainException $e) {
                        throw new DomainException("Error al aplicar varillaje en tanque {$tk['codigo']}: {$e->getMessage()}");
                    }

                    $ajustesAplicados[] = [
                        'tipo'             => 'AJUSTE_VARILLAJE',
                        'tanque_id'        => $tkId,
                        'tanque_codigo'    => $tk['codigo'],
                        'referencia'       => $tk['codigo'],
                        'galones'          => $difVar,
                        'stock_resultante' => $tanqueRes['stock_actual'],
                    ];
                }
            }

            // 3. Arqueo de caja en soles por cada grifero involucrado en el turno
            $detalle = $this->obtenerDetalle($turnoId);
            $mapaArqueo = [];
            foreach ($arqueosInput as $aq) {
                $mapaArqueo[(int) $aq['grifero_id']] = $aq;
            }

            $stmtArq = $this->db->prepare(
                'INSERT INTO arqueos_caja
                 (turno_id, grifero_id, efectivo_declarado, tarjetas_declarado, vales_declarado, total_declarado,
                  efectivo_sistema, tarjetas_sistema, vales_sistema, total_sistema, diferencia, estado_cuadre, observaciones, usuario_id)
                 VALUES
                 (:turno_id, :grifero_id, :ef_dec, :ta_dec, :va_dec, :tot_dec,
                  :ef_sis, :ta_sis, :va_sis, :tot_sis, :dif, :estado, :obs, :usuario_id)'
            );

            foreach ($detalle['resumen_griferos'] as $rg) {
                $gId = (int) $rg['grifero_id'];
                $aq = $mapaArqueo[$gId] ?? [
                    'efectivo_declarado' => 0,
                    'tarjetas_declarado' => 0,
                    'vales_declarado'    => 0,
                    'observaciones'      => '',
                ];

                $efDec = round(max(0, (float) ($aq['efectivo_declarado'] ?? 0)), 2);
                $taDec = round(max(0, (float) ($aq['tarjetas_declarado'] ?? 0)), 2);
                $vaDec = round(max(0, (float) ($aq['vales_declarado'] ?? 0)), 2);
                $totDec = round($efDec + $taDec + $vaDec, 2);

                $efSis = round((float) $rg['efectivo_sistema'], 2);
                $taSis = round((float) $rg['tarjetas_sistema'], 2);
                $vaSis = round((float) $rg['vales_sistema'], 2);
                $totSis = round((float) $rg['total_sistema'], 2);

                $dif = round($totDec - $totSis, 2);
                $estadoCuadre = 'EXACTO';
                if ($dif < 0) {
                    $estadoCuadre = 'FALTANTE';
                } elseif ($dif > 0) {
                    $estadoCuadre = 'SOBRANTE';
                }

                $stmtArq->execute([
                    ':turno_id'   => $turnoId,
                    ':grifero_id' => $gId,
                    ':ef_dec'     => $efDec,
                    ':ta_dec'     => $taDec,
                    ':va_dec'     => $vaDec,
                    ':tot_dec'    => $totDec,
                    ':ef_sis'     => $efSis,
                    ':ta_sis'     => $taSis,
                    ':va_sis'     => $vaSis,
                    ':tot_sis'    => $totSis,
                    ':dif'        => $dif,
                    ':estado'     => $estadoCuadre,
                    ':obs'        => Validator::limpiarTexto($aq['observaciones'] ?? '', 255),
                    ':usuario_id' => $supervisorId,
                ]);
            }

            $obsFinal = $observaciones !== '' ? $observaciones : (string) ($turno['observaciones'] ?? '');
            if (!empty($notasMultiGrifero)) {
                $extra = implode(' ', $notasMultiGrifero);
                $obsFinal = $obsFinal !== '' ? "{$obsFinal} | {$extra}" : $extra;
            }
            $obsFinal = Validator::limpiarTexto($obsFinal, 255);

            $stmtCerrar = $this->db->prepare(
                "UPDATE turnos
                 SET estado = 'CERRADO',
                     fecha_hora_cierre = NOW(),
                     observaciones = :obs,
                     usuario_id = :usuario_id
                 WHERE id = :id"
            );
            $stmtCerrar->execute([
                ':obs'        => $obsFinal !== '' ? $obsFinal : null,
                ':usuario_id' => $supervisorId,
                ':id'         => $turnoId,
            ]);

            (new AuditoriaModel())->registrar($supervisorId, 'CERRAR_TURNO', 'turnos', $turnoId, [
                'diferencia_galones_total' => $totalDiferenciaGalones,
                'ajustes'                  => $ajustesAplicados,
            ]);

            $this->commit();
            return [
                'turno_id'           => $turnoId,
                'diferencia_galones' => $totalDiferenciaGalones,
                'ajustes'            => $ajustesAplicados,
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
