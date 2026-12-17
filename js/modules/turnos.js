/**
 * Módulo SPA: Control de Turnos (apertura con contómetros, cuadre por manguera y arqueo por grifero).
 */
window.Modules = window.Modules || {};

window.Modules.turnos = (function () {
  async function render(container) {
    const rol = window.GRIFO_CONFIG.user.rol_codigo;
    const puedeGestionar = rol === 'admin' || rol === 'supervisor';

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando control de turnos...');
      try {
        const res = await Api.get('api/turnos');
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function draw(data) {
      const activo = data.activo;

      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">Gestión de Turnos, Contómetros y Arqueos</h2>
            ${puedeGestionar && !activo ? `<button type="button" id="btn-abrir-turno" class="btn btn-primary">+ Abrir Turno</button>` : ''}
            ${puedeGestionar && activo ? `<button type="button" id="btn-cerrar-turno-activo" class="btn btn-danger">Cerrar Turno Activo (${UI.esc(activo.codigo)})</button>` : ''}
          </div>

          ${activo ? `
            <div class="alert alert-success">
              <strong>Turno Abierto:</strong> ${UI.esc(activo.codigo)} · Fecha ${UI.esc(activo.fecha)} · Apertura: ${UI.esc(activo.fecha_hora_apertura)} · Supervisor: ${UI.esc(activo.supervisor_nombre)}
            </div>
          ` : `
            <div class="alert alert-warning">No hay turno abierto actualmente.</div>
          `}

          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Código</th><th>Fecha</th><th>Turno</th><th>Supervisor</th>
                  <th>Apertura</th><th>Cierre</th><th class="text-right">Galones</th>
                  <th class="text-right">Total S/</th><th>Estado</th><th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                ${data.turnos.map((t) => `
                  <tr>
                    <td class="mono"><strong>${UI.esc(t.codigo)}</strong></td>
                    <td>${UI.esc(t.fecha)}</td>
                    <td>${t.numero_turno === 1 ? '1 - Mañana' : (t.numero_turno === 2 ? '2 - Tarde' : '3 - Noche')}</td>
                    <td>${UI.esc(t.supervisor_nombre)}</td>
                    <td>${UI.esc((t.fecha_hora_apertura || '').slice(11, 16))}</td>
                    <td>${t.fecha_hora_cierre ? UI.esc(t.fecha_hora_cierre.slice(11, 16)) : '-'}</td>
                    <td class="text-right mono">${UI.galones(t.total_galones)}</td>
                    <td class="text-right mono">${UI.moneda(t.total_soles)}</td>
                    <td><span class="badge ${t.estado === 'ABIERTO' ? 'badge-success' : 'badge-neutral'}">${UI.esc(t.estado)}</span></td>
                    <td>
                      <button type="button" class="btn btn-outline btn-sm" data-ver-turno="${t.id}">Ver Cuadre</button>
                      ${puedeGestionar && t.estado === 'ABIERTO' ? `<button type="button" class="btn btn-danger btn-sm" data-cerrar-turno="${t.id}">Cerrar</button>` : ''}
                    </td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
        <div id="turno-detalle-panel"></div>
      `;

      const btnAbrir = document.getElementById('btn-abrir-turno');
      if (btnAbrir) {
        btnAbrir.addEventListener('click', () => openAbrirModal(data));
      }

      const btnCerrarTop = document.getElementById('btn-cerrar-turno-activo');
      if (btnCerrarTop && activo) {
        btnCerrarTop.addEventListener('click', () => openCerrarModal(activo.id));
      }

      container.querySelectorAll('[data-ver-turno]').forEach((b) => {
        b.addEventListener('click', () => verDetalle(Number(b.dataset.verTurno)));
      });
      container.querySelectorAll('[data-cerrar-turno]').forEach((b) => {
        b.addEventListener('click', () => openCerrarModal(Number(b.dataset.cerrarTurno)));
      });

      if (activo) {
        verDetalle(activo.id);
      }
    }

    async function verDetalle(turnoId) {
      const panel = document.getElementById('turno-detalle-panel');
      panel.innerHTML = UI.loadingHtml('Cargando lecturas y arqueo...');
      try {
        const res = await Api.get('api/turnos/detalle', { id: turnoId });
        const d = res.data;
        panel.innerHTML = `
          <div class="card">
            <div class="card-header">
              <h3 class="card-title">Detalle de Cuadre — ${UI.esc(d.turno.codigo)} (${UI.esc(d.turno.estado)})</h3>
            </div>

            <p><strong>Asignación Grifero ↔ Surtidor:</strong>
              ${d.asignaciones.map((a) => `<span class="badge badge-info" style="margin-right:0.35rem;">${UI.esc(a.grifero_nombre)} → ${UI.esc(a.surtidor_codigo)}</span>`).join('')}
            </p>

            <h4 style="margin:0.8rem 0 0.4rem;">Lecturas de Contómetros por Manguera</h4>
            <div class="table-wrap" style="margin-bottom:1rem;">
              <table class="table">
                <thead>
                  <tr>
                    <th>Manguera</th><th>Combustible</th><th>Grifero Resp.</th>
                    <th class="text-right">Contóm. Inicial</th><th class="text-right">Contóm. Final</th>
                    <th class="text-right">Gal. Contómetro</th><th class="text-right">Gal. Despachados</th>
                    <th class="text-right">Diferencia</th>
                  </tr>
                </thead>
                <tbody>
                  ${d.lecturas.map((l) => {
                    const galDesp = d.turno.estado === 'ABIERTO' ? Number(l.despachado_vivo) : Number(l.galones_despachados);
                    const dif = Number(l.diferencia_galones);
                    const cls = dif < 0 ? 'badge-danger' : (dif > 0 ? 'badge-warning' : 'badge-success');
                    return `
                      <tr>
                        <td class="mono">${UI.esc(l.manguera_codigo)} (${UI.esc(l.surtidor_nombre)})</td>
                        <td>${UI.esc(l.combustible_nombre)}</td>
                        <td>${UI.esc(l.grifero_responsable_nombre || '-')}</td>
                        <td class="text-right mono">${UI.galones(l.contometro_inicial)}</td>
                        <td class="text-right mono">${l.contometro_final !== null ? UI.galones(l.contometro_final) : 'En curso'}</td>
                        <td class="text-right mono">${UI.galones(l.galones_contometro)}</td>
                        <td class="text-right mono">${UI.galones(galDesp)}</td>
                        <td class="text-right"><span class="badge ${cls} mono">${dif > 0 ? '+' : ''}${UI.galones(dif)}</span></td>
                      </tr>
                    `;
                  }).join('')}
                </tbody>
              </table>
            </div>

            <h4 style="margin:0.8rem 0 0.4rem;">Resumen de Dinero y Arqueo por Grifero</h4>
            <div class="table-wrap">
              <table class="table">
                <thead>
                  <tr>
                    <th>Grifero</th><th class="text-right">Efectivo Sis.</th>
                    <th class="text-right">Tarj/Yape Sis.</th><th class="text-right">Vales Sis.</th>
                    <th class="text-right">Total Sistema</th><th class="text-right">Total Declarado</th>
                    <th class="text-right">Diferencia</th><th>Estado</th>
                  </tr>
                </thead>
                <tbody>
                  ${(d.arqueos.length ? d.arqueos : d.resumen_griferos).map((r) => {
                    const tieneArqueo = r.total_declarado !== undefined;
                    const dif = tieneArqueo ? Number(r.diferencia) : 0;
                    const cls = dif < 0 ? 'badge-danger' : (dif > 0 ? 'badge-info' : 'badge-success');
                    return `
                      <tr>
                        <td><strong>${UI.esc(r.grifero_nombre)}</strong></td>
                        <td class="text-right mono">${UI.moneda(r.efectivo_sistema)}</td>
                        <td class="text-right mono">${UI.moneda(r.tarjetas_sistema)}</td>
                        <td class="text-right mono">${UI.moneda(r.vales_sistema)}</td>
                        <td class="text-right mono"><strong>${UI.moneda(r.total_sistema)}</strong></td>
                        <td class="text-right mono">${tieneArqueo ? UI.moneda(r.total_declarado) : '-'}</td>
                        <td class="text-right mono">${tieneArqueo ? UI.moneda(dif) : '-'}</td>
                        <td>${tieneArqueo ? `<span class="badge ${cls}">${UI.esc(r.estado_cuadre)}</span>` : '<span class="badge badge-neutral">Pendiente cierre</span>'}</td>
                      </tr>
                    `;
                  }).join('')}
                </tbody>
              </table>
            </div>

            ${d.varillajes && d.varillajes.length ? `
              <h4 style="margin:0.9rem 0 0.4rem;">Varillaje de Tanques al Cierre</h4>
              <div class="table-wrap">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Tanque</th><th>Combustible</th>
                      <th class="text-right">Stock Sistema</th><th class="text-right">Stock Medido</th>
                      <th class="text-right">Diferencia</th>
                    </tr>
                  </thead>
                  <tbody>
                    ${d.varillajes.map((v) => {
                      const dv = Number(v.diferencia);
                      const cls = dv < 0 ? 'badge-danger' : (dv > 0 ? 'badge-info' : 'badge-success');
                      return `
                        <tr>
                          <td class="mono"><strong>${UI.esc(v.tanque_codigo)}</strong> (${UI.esc(v.tanque_nombre)})</td>
                          <td>${UI.esc(v.combustible_nombre)}</td>
                          <td class="text-right mono">${UI.galones(v.stock_sistema)}</td>
                          <td class="text-right mono">${UI.galones(v.stock_medido)}</td>
                          <td class="text-right"><span class="badge ${cls} mono">${dv > 0 ? '+' : ''}${UI.galones(dv)}</span></td>
                        </tr>
                      `;
                    }).join('')}
                  </tbody>
                </table>
              </div>
            ` : ''}
          </div>
        `;
      } catch (err) {
        panel.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function openAbrirModal(data) {
      const hoy = new Date().toISOString().slice(0, 10);
      const griferosOpts = data.griferos.map((g) => `<option value="${g.id}">${UI.esc(g.nombre_completo)}</option>`).join('');

      const asigHtml = data.surtidores.map((s) => `
        <div class="form-group" style="margin-bottom:0.5rem;">
          <label class="form-label">${UI.esc(s.codigo)} (${UI.esc(s.nombre)}) — Grifero asignado</label>
          <select class="form-control asig-surtidor" data-surtidor-id="${s.id}">${griferosOpts}</select>
        </div>
      `).join('');

      const lecHtml = data.mangueras.map((m) => `
        <div class="form-group" style="margin-bottom:0.45rem;">
          <label class="form-label">${UI.esc(m.codigo)} (${UI.esc(m.combustible_nombre)})</label>
          <input type="number" step="0.001" class="form-control mono lec-inicial" data-manguera-id="${m.id}" value="${Number(m.contometro_actual).toFixed(3)}">
        </div>
      `).join('');

      const modal = UI.showModal('Abrir Nuevo Turno', `
        <form id="form-abrir-turno">
          <div class="form-grid">
            <div class="form-group">
              <label class="form-label">Fecha</label>
              <input id="at-fecha" type="date" class="form-control" value="${hoy}" required>
            </div>
            <div class="form-group">
              <label class="form-label">Turno</label>
              <select id="at-num" class="form-control">
                <option value="1">1 - Mañana (06:00 - 14:00)</option>
                <option value="2">2 - Tarde (14:00 - 22:00)</option>
                <option value="3">3 - Noche (22:00 - 06:00)</option>
              </select>
            </div>
          </div>
          <h4>Asignación de Griferos por Surtidor</h4>
          <p class="form-hint">Un mismo grifero puede atender dos surtidores si se selecciona en ambos.</p>
          ${asigHtml}
          <h4 style="margin-top:0.85rem;">Lecturas Iniciales de Contómetros</h4>
          <div class="form-grid">${lecHtml}</div>
          <div class="form-group">
            <label class="form-label">Observaciones</label>
            <input id="at-obs" type="text" class="form-control" placeholder="Opcional">
          </div>
          <div class="modal-footer">
            <button type="submit" class="btn btn-primary">Confirmar Apertura de Turno</button>
          </div>
        </form>
      `);

      modal.querySelector('#form-abrir-turno').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = modal.querySelector('button[type="submit"]');
        await Api.withLock(btn, async () => {
          try {
            const asignaciones = [];
            modal.querySelectorAll('.asig-surtidor').forEach((sel) => {
              asignaciones.push({
                surtidor_id: Number(sel.dataset.surtidorId),
                grifero_id: Number(sel.value)
              });
            });
            const lecturas_iniciales = [];
            modal.querySelectorAll('.lec-inicial').forEach((inp) => {
              lecturas_iniciales.push({
                manguera_id: Number(inp.dataset.mangueraId),
                contometro_inicial: Number(inp.value)
              });
            });
            await Api.post('api/turnos/abrir', {
              fecha: modal.querySelector('#at-fecha').value,
              numero_turno: Number(modal.querySelector('#at-num').value),
              observaciones: modal.querySelector('#at-obs').value.trim(),
              asignaciones,
              lecturas_iniciales
            });
            UI.toast('Turno abierto correctamente.');
            modal.remove();
            if (window.App?.refreshTurnoPill) window.App.refreshTurnoPill();
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    async function openCerrarModal(turnoId) {
      let d;
      try {
        const res = await Api.get('api/turnos/detalle', { id: turnoId });
        d = res.data;
      } catch (err) {
        UI.toast(err.message, 'error');
        return;
      }

      const lecInputs = d.lecturas.map((l) => {
        const sugerido = (Number(l.contometro_inicial) + Number(l.despachado_vivo)).toFixed(3);
        return `
          <tr>
            <td class="mono">${UI.esc(l.manguera_codigo)}</td>
            <td class="text-right mono">${UI.galones(l.contometro_inicial)}</td>
            <td class="text-right mono">${UI.galones(l.despachado_vivo)}</td>
            <td>
              <input type="number" step="0.001" min="${Number(l.contometro_inicial)}"
                     class="form-control mono ct-final" data-manguera-id="${l.manguera_id}"
                     value="${sugerido}" required>
            </td>
          </tr>
        `;
      }).join('');

      const arqInputs = d.resumen_griferos.map((rg) => `
        <div class="card" style="padding:0.85rem; margin-bottom:0.75rem; background:var(--color-surface-alt);">
          <strong>${UI.esc(rg.grifero_nombre)}</strong>
          <small class="text-muted" style="display:block; margin-bottom:0.5rem;">
            Sistema: Efectivo ${UI.moneda(rg.efectivo_sistema)} · Tarj/Yape ${UI.moneda(rg.tarjetas_sistema)} · Vales ${UI.moneda(rg.vales_sistema)} · Total ${UI.moneda(rg.total_sistema)}
          </small>
          <div class="form-grid">
            <div class="form-group" style="margin:0;">
              <label class="form-label">Efectivo Declarado (S/)</label>
              <input type="number" step="0.01" min="0" class="form-control mono aq-ef" data-grifero-id="${rg.grifero_id}" value="${Number(rg.efectivo_sistema).toFixed(2)}">
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label">Tarjetas/Yape Declarado</label>
              <input type="number" step="0.01" min="0" class="form-control mono aq-ta" data-grifero-id="${rg.grifero_id}" value="${Number(rg.tarjetas_sistema).toFixed(2)}">
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label">Vales Declarado</label>
              <input type="number" step="0.01" min="0" class="form-control mono aq-va" data-grifero-id="${rg.grifero_id}" value="${Number(rg.vales_sistema).toFixed(2)}">
            </div>
          </div>
        </div>
      `).join('');

      const tanquesActivos = d.tanques || [];
      const varInputs = tanquesActivos.map((tk) => `
        <tr>
          <td>
            <strong class="mono">${UI.esc(tk.codigo)}</strong>
            <br><small class="text-muted">${UI.esc(tk.combustible_nombre)} (Cap: ${UI.galones(tk.capacidad_galones)})</small>
          </td>
          <td class="text-right mono var-sis" data-tanque-id="${tk.id}">${UI.galones(tk.stock_actual)}</td>
          <td>
            <input type="number" step="0.001" min="0" max="${Number(tk.capacidad_galones)}"
                   class="form-control mono var-medido" data-tanque-id="${tk.id}"
                   data-stock-base="${Number(tk.stock_actual)}"
                   value="${Number(tk.stock_actual).toFixed(3)}" required>
          </td>
          <td class="text-right">
            <span class="badge badge-success mono var-dif" data-tanque-id="${tk.id}">0.000</span>
          </td>
        </tr>
      `).join('');

      const modal = UI.showModal(`Cerrar Turno ${d.turno.codigo}`, `
        <form id="form-cerrar-turno">
          <h4>1. Lecturas Finales de Contómetros</h4>
          <div class="table-wrap" style="margin-bottom:0.9rem;">
            <table class="table">
              <thead><tr><th>Manguera</th><th class="text-right">Inicial</th><th class="text-right">Desp. Reg.</th><th>Contómetro Final</th></tr></thead>
              <tbody>${lecInputs}</tbody>
            </table>
          </div>
          <h4>2. Varillaje de Tanques</h4>
          <div class="table-wrap" style="margin-bottom:0.9rem;">
            <table class="table">
              <thead><tr><th>Tanque</th><th class="text-right">Stock Sistema</th><th>Stock Medido (gln)</th><th class="text-right">Diferencia</th></tr></thead>
              <tbody>${varInputs}</tbody>
            </table>
          </div>
          <h4>3. Arqueo de Caja por Grifero</h4>
          ${arqInputs}
          <div class="form-group">
            <label class="form-label">Observaciones de Cierre</label>
            <input id="ct-obs" type="text" class="form-control" placeholder="Novedades o justificación de diferencias">
          </div>
          <div class="modal-footer">
            <button type="submit" class="btn btn-danger">Confirmar Cierre Definitivo</button>
          </div>
        </form>
      `);

      function recalcularVarillajes() {
        const deltaPorTanque = {};
        d.lecturas.forEach((l) => {
          const inp = modal.querySelector(`.ct-final[data-manguera-id="${l.manguera_id}"]`);
          if (!inp) return;
          const finalVal = Number(inp.value || 0);
          const inicialVal = Number(l.contometro_inicial || 0);
          const galCont = Math.round((finalVal - inicialVal) * 1000) / 1000;
          const galDesp = Number(l.despachado_vivo || 0);
          const dif = Math.round((galDesp - galCont) * 1000) / 1000;
          const tId = Number(l.tanque_id);
          deltaPorTanque[tId] = Math.round(((deltaPorTanque[tId] || 0) + dif) * 1000) / 1000;
        });

        modal.querySelectorAll('.var-medido').forEach((inp) => {
          const tId = Number(inp.dataset.tanqueId);
          const stockBase = Number(inp.dataset.stockBase || 0);
          const stockSisEst = Math.round((stockBase + (deltaPorTanque[tId] || 0)) * 1000) / 1000;
          const medido = Number(inp.value || 0);
          const difVar = Math.round((medido - stockSisEst) * 1000) / 1000;

          const sisEl = modal.querySelector(`.var-sis[data-tanque-id="${tId}"]`);
          if (sisEl) sisEl.textContent = UI.galones(stockSisEst);

          const difEl = modal.querySelector(`.var-dif[data-tanque-id="${tId}"]`);
          if (difEl) {
            difEl.textContent = `${difVar > 0 ? '+' : ''}${UI.galones(difVar)}`;
            difEl.className = `badge mono var-dif ${difVar < 0 ? 'badge-danger' : (difVar > 0 ? 'badge-info' : 'badge-success')}`;
          }
        });
      }

      modal.querySelectorAll('.ct-final, .var-medido').forEach((inp) => {
        inp.addEventListener('input', recalcularVarillajes);
      });
      recalcularVarillajes();

      modal.querySelector('#form-cerrar-turno').addEventListener('submit', async (e) => {
        e.preventDefault();
        const ok = await UI.confirmModal(
          'Confirmar cierre de turno',
          '<p>Esta acción actualizará los contómetros finales, aplicará los ajustes de kardex por contómetro y varillaje, registrará el arqueo de caja y cerrará el turno. ¿Continuar?</p>',
          'Sí, cerrar turno',
          true
        );
        if (!ok) return;

        const btn = modal.querySelector('button[type="submit"]');
        await Api.withLock(btn, async () => {
          try {
            const lecturas_finales = [];
            modal.querySelectorAll('.ct-final').forEach((inp) => {
              lecturas_finales.push({
                manguera_id: Number(inp.dataset.mangueraId),
                contometro_final: Number(inp.value)
              });
            });

            const varillajes = [];
            modal.querySelectorAll('.var-medido').forEach((inp) => {
              varillajes.push({
                tanque_id: Number(inp.dataset.tanqueId),
                stock_medido: Number(inp.value)
              });
            });

            const arqueos = d.resumen_griferos.map((rg) => ({
              grifero_id: rg.grifero_id,
              efectivo_declarado: Number(modal.querySelector(`.aq-ef[data-grifero-id="${rg.grifero_id}"]`).value || 0),
              tarjetas_declarado: Number(modal.querySelector(`.aq-ta[data-grifero-id="${rg.grifero_id}"]`).value || 0),
              vales_declarado: Number(modal.querySelector(`.aq-va[data-grifero-id="${rg.grifero_id}"]`).value || 0)
            }));

            const res = await Api.post('api/turnos/cerrar', {
              turno_id: turnoId,
              lecturas_finales,
              varillajes,
              arqueos,
              observaciones: modal.querySelector('#ct-obs').value.trim()
            });

            UI.toast('Turno cerrado correctamente.');
            modal.remove();
            if (window.App?.refreshTurnoPill) window.App.refreshTurnoPill();
            await load();

            const ajustes = res.data?.ajustes || [];
            UI.showModal(`Resumen de Cierre — ${UI.esc(d.turno.codigo)}`, `
              <p>El turno fue cerrado y el kardex quedó conciliado.</p>
              ${ajustes.length ? `
                <div class="table-wrap">
                  <table class="table">
                    <thead><tr><th>Tipo Ajuste</th><th>Tanque</th><th>Referencia</th><th class="text-right">Galones</th><th class="text-right">Saldo Final</th></tr></thead>
                    <tbody>
                      ${ajustes.map((a) => `
                        <tr>
                          <td><span class="badge badge-warning">${UI.esc(a.tipo)}</span></td>
                          <td class="mono">${UI.esc(a.tanque_codigo)}</td>
                          <td class="mono">${UI.esc(a.referencia)}</td>
                          <td class="text-right mono"><strong>${a.galones > 0 ? '+' : ''}${UI.galones(a.galones)}</strong></td>
                          <td class="text-right mono">${UI.galones(a.stock_resultante)}</td>
                        </tr>
                      `).join('')}
                    </tbody>
                  </table>
                </div>
              ` : '<div class="alert alert-success">Sin diferencias de contómetro ni varillaje: no se requirieron ajustes de kardex.</div>'}
            `);
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    await load();
  }

  return { render };
})();
