/**
 * Módulo SPA: Dashboard analítico configurable (6 indicadores + filtros + personalización de tarjetas).
 */
window.Modules = window.Modules || {};

window.Modules.dashboard = (function () {
  const STORAGE_PREFIX = 'grifo_luna_dash_prefs_v1_';
  const WIDGETS = [
    { id: 'w_combustible', label: '1. Galones por combustible, día y turno' },
    { id: 'w_medios', label: '2. Ventas por medio de pago' },
    { id: 'w_tanques', label: '3. Stock de tanques y alertas' },
    { id: 'w_diferencias', label: '4. Faltantes y sobrantes (turnos y griferos)' },
    { id: 'w_credito', label: '5. Saldo de crédito vs. límite' },
    { id: 'w_tienda_comb', label: '6. Ventas de tienda vs. combustible' }
  ];

  function getStorageKey() {
    const username = window.GRIFO_CONFIG?.user?.username || 'anonimo';
    return `${STORAGE_PREFIX}${username}`;
  }

  function defaultWidgetMap() {
    const def = {};
    WIDGETS.forEach((w) => { def[w.id] = true; });
    return def;
  }

  function getUserPrefs() {
    const defaults = { widgets: defaultWidgetMap(), desde: '', hasta: '' };
    try {
      const raw = localStorage.getItem(getStorageKey());
      if (raw) {
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
          const widgetsSrc = parsed.widgets && typeof parsed.widgets === 'object' ? parsed.widgets : parsed;
          const widgets = defaultWidgetMap();
          WIDGETS.forEach((w) => {
            if (typeof widgetsSrc[w.id] === 'boolean') {
              widgets[w.id] = widgetsSrc[w.id];
            }
          });
          return {
            widgets,
            desde: typeof parsed.desde === 'string' ? parsed.desde : '',
            hasta: typeof parsed.hasta === 'string' ? parsed.hasta : ''
          };
        }
      }
    } catch (_) {}
    return defaults;
  }

  function saveUserPrefs(partial) {
    const current = getUserPrefs();
    const merged = {
      widgets: partial.widgets ? { ...current.widgets, ...partial.widgets } : current.widgets,
      desde: partial.desde !== undefined ? partial.desde : current.desde,
      hasta: partial.hasta !== undefined ? partial.hasta : current.hasta
    };
    try {
      localStorage.setItem(getStorageKey(), JSON.stringify(merged));
    } catch (_) {}
    return merged;
  }

  function resetUserPrefs() {
    try {
      localStorage.removeItem(getStorageKey());
    } catch (_) {}
  }

  async function render(container) {
    const hoy = new Date();
    const hace7 = new Date(Date.now() - 7 * 86400000);
    const fmtDate = (d) => d.toISOString().slice(0, 10);
    const saved = getUserPrefs();

    let state = {
      desde: saved.desde || fmtDate(hace7),
      hasta: saved.hasta || fmtDate(hoy),
      combustible_id: '',
      turno_id: ''
    };

    async function loadAndDraw() {
      container.innerHTML = UI.loadingHtml('Cargando indicadores de GRIFO LUNA...');
      try {
        const res = await Api.get('api/dashboard', state);
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${Icons.get('xCircle', 18)}<span>${UI.esc(err.message)}</span></div>`;
      }
    }

    function draw(data) {
      const prefs = getUserPrefs().widgets;
      const k = data.kpis;
      const umbral = data.parametros.umbral_alerta_tanque;
      const afect = data.parametros.afectacion_igv;

      const combOptions = data.catalogos.combustibles.map((c) =>
        `<option value="${c.id}" ${String(state.combustible_id) === String(c.id) ? 'selected' : ''}>${UI.esc(c.nombre)}</option>`
      ).join('');

      const turnoOptions = data.catalogos.turnos.map((t) =>
        `<option value="${t.id}" ${String(state.turno_id) === String(t.id) ? 'selected' : ''}>${UI.esc(t.codigo)} (${UI.esc(t.fecha)})</option>`
      ).join('');

      const tanquesAlerta = data.tanques.filter((t) => t.en_alerta);

      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">${Icons.get('dashboard', 20)}Panel Gerencial y Operativo</h2>
              <small class="text-muted">Régimen IGV activo: <strong>${UI.esc(afect.nombre)}</strong> · Umbral alerta tanques: <strong>${umbral}%</strong></small>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
              <button type="button" id="dash-btn-config" class="btn btn-outline btn-sm">${Icons.get('sliders', 15)} Personalizar tarjetas</button>
              <button type="button" id="dash-btn-reset" class="btn btn-outline btn-sm">Restablecer vista</button>
            </div>
          </div>

          <form id="dash-filters" class="toolbar">
            <div class="form-group" style="margin:0;">
              <label class="form-label" for="df-desde">Desde</label>
              <input id="df-desde" type="date" class="form-control" value="${UI.esc(state.desde)}">
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label" for="df-hasta">Hasta</label>
              <input id="df-hasta" type="date" class="form-control" value="${UI.esc(state.hasta)}">
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label" for="df-comb">Combustible</label>
              <select id="df-comb" class="form-control">
                <option value="">Todos</option>
                ${combOptions}
              </select>
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label" for="df-turno">Turno</label>
              <select id="df-turno" class="form-control">
                <option value="">Todos</option>
                ${turnoOptions}
              </select>
            </div>
            <button type="submit" class="btn btn-primary">${Icons.get('chart', 16)} Aplicar filtros</button>
          </form>
        </div>

        ${tanquesAlerta.length ? `
          <div class="alert alert-danger">
            ${Icons.get('alert', 18)}
            <div>
              <strong>Alerta de Stock Bajo (&lt; ${umbral}%):</strong>
              ${tanquesAlerta.map((t) => `${UI.esc(t.nombre)} (${t.porcentaje_stock}% · ${UI.galones(t.stock_actual)} gln)`).join(' | ')}
            </div>
          </div>
        ` : ''}

        <section class="grid-kpi">
          <div class="kpi-card">
            <div class="kpi-head">
              <span class="kpi-label">Galones Vendidos</span>
              <span class="kpi-icon-circle">${Icons.get('droplet', 19)}</span>
            </div>
            <span class="kpi-value mono" data-count-to="${Number(k.total_galones || 0)}" data-decimals="3" data-suffix=" gln">${UI.galones(k.total_galones)} gln</span>
            <span class="kpi-sub">Volumen total del periodo</span>
          </div>
          <div class="kpi-card accent">
            <div class="kpi-head">
              <span class="kpi-label">Ventas Combustible</span>
              <span class="kpi-icon-circle">${Icons.get('fuel', 19)}</span>
            </div>
            <span class="kpi-value mono" data-count-to="${Number(k.total_combustible_sol || 0)}" data-decimals="2" data-prefix="S/ ">${UI.moneda(k.total_combustible_sol)}</span>
            <span class="kpi-sub">Incluye IGV según régimen</span>
          </div>
          <div class="kpi-card success">
            <div class="kpi-head">
              <span class="kpi-label">Ventas Minimarket</span>
              <span class="kpi-icon-circle">${Icons.get('store', 19)}</span>
            </div>
            <span class="kpi-value mono" data-count-to="${Number(k.total_tienda_sol || 0)}" data-decimals="2" data-prefix="S/ ">${UI.moneda(k.total_tienda_sol)}</span>
            <span class="kpi-sub">${k.ventas_tienda_ops} comprobantes / tickets</span>
          </div>
          <div class="kpi-card ${k.tanques_en_alerta > 0 ? 'danger' : 'success'}">
            <div class="kpi-head">
              <span class="kpi-label">Tanques en Alerta</span>
              <span class="kpi-icon-circle">${Icons.get('alert', 19)}</span>
            </div>
            <span class="kpi-value mono">${k.tanques_en_alerta} / ${data.tanques.length}</span>
            <span class="kpi-sub">Umbral bajo ${umbral}% de capacidad</span>
          </div>
          <div class="kpi-card ${Number(k.anulaciones_cantidad || 0) > 0 ? 'warning' : ''}">
            <div class="kpi-head">
              <span class="kpi-label">Anulaciones del Período</span>
              <span class="kpi-icon-circle">${Icons.get('xCircle', 19)}</span>
            </div>
            <span class="kpi-value mono">${Number(k.anulaciones_cantidad || 0)} · ${UI.moneda(k.anulaciones_monto || 0)}</span>
            <span class="kpi-sub">Notas de crédito emitidas</span>
          </div>
          <div class="kpi-card ${Number(k.tienda_bajo_stock || 0) > 0 ? 'warning' : 'success'}">
            <div class="kpi-head">
              <span class="kpi-label">Tienda Bajo Stock Mín.</span>
              <span class="kpi-icon-circle">${Icons.get('inbox', 19)}</span>
            </div>
            <span class="kpi-value mono">${Number(k.tienda_bajo_stock || 0)}</span>
            <span class="kpi-sub">${(data.productos_bajo_stock || []).length ? data.productos_bajo_stock.map((p) => UI.esc(p.codigo)).join(', ') : 'Stock de minimarket OK'}</span>
          </div>
        </section>

        <section class="grid-2">
          <div class="card ${prefs.w_combustible ? '' : 'hidden'}" id="card-w_combustible">
            <div class="card-header">
              <h3 class="card-title">${Icons.get('chart', 18)}1. Galones por Combustible y Día</h3>
            </div>
            <div class="chart-box" id="chart-combustible"></div>
            <div class="chart-box" id="chart-dia" style="margin-top:1rem;"></div>
            <h4 style="margin:1rem 0 0.45rem; font-size:0.9rem;">Resumen por Turno</h4>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Turno</th><th>Fecha</th><th class="text-right">Galones</th><th class="text-right">Soles</th></tr></thead>
                <tbody>
                  ${data.por_turno.length ? data.por_turno.map((t) => `
                    <tr>
                      <td class="mono"><strong>${UI.esc(t.codigo)}</strong></td>
                      <td>${UI.esc(t.fecha)}</td>
                      <td class="text-right mono">${UI.galones(t.galones)}</td>
                      <td class="text-right mono"><strong>${UI.moneda(t.soles)}</strong></td>
                    </tr>
                  `).join('') : '<tr><td colspan="4" class="text-center text-muted">Sin turnos en el rango</td></tr>'}
                </tbody>
              </table>
            </div>
          </div>

          <div class="card ${prefs.w_medios ? '' : 'hidden'}" id="card-w_medios">
            <div class="card-header">
              <h3 class="card-title">${Icons.get('wallet', 18)}2. Ventas en Soles por Medio de Pago</h3>
            </div>
            <div class="chart-box" id="chart-medios"></div>
            <div class="table-wrap" style="margin-top:0.85rem;">
              <table class="table">
                <thead><tr><th>Medio de Pago</th><th class="text-right">Ops</th><th class="text-right">Galones</th><th class="text-right">Total S/</th></tr></thead>
                <tbody>
                  ${data.por_medio_pago.length ? data.por_medio_pago.map((m) => `
                    <tr>
                      <td><strong>${UI.esc(m.medio_pago)}</strong></td>
                      <td class="text-right mono">${m.cantidad}</td>
                      <td class="text-right mono">${UI.galones(m.galones)}</td>
                      <td class="text-right mono"><strong>${UI.moneda(m.soles)}</strong></td>
                    </tr>
                  `).join('') : '<tr><td colspan="4" class="text-center text-muted">Sin ventas registradas</td></tr>'}
                </tbody>
              </table>
            </div>
          </div>

          <div class="card ${prefs.w_tanques ? '' : 'hidden'}" id="card-w_tanques">
            <div class="card-header">
              <h3 class="card-title">${Icons.get('gauge', 18)}3. Stock de Tanques (% Capacidad)</h3>
            </div>
            <div style="display:flex; flex-direction:column; gap:1rem;">
              ${data.tanques.map((t) => {
                const grad = t.en_alerta
                  ? 'linear-gradient(90deg, #dc2626, #ef4444)'
                  : (t.porcentaje_stock < 40
                    ? 'linear-gradient(90deg, #d97706, #fbbf24)'
                    : 'linear-gradient(90deg, #059669, #34d399)');
                const fKey = UI.fuelKey(t.combustible_nombre);
                return `
                  <div>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.32rem;">
                      <div style="display:flex; align-items:center; gap:0.45rem; flex-wrap:wrap;">
                        <strong>${UI.esc(t.codigo)}</strong>
                        <span class="badge badge-fuel-${fKey}">${UI.esc(t.combustible_nombre)}</span>
                      </div>
                      <span class="badge ${t.en_alerta ? 'badge-danger' : 'badge-success'}">${t.porcentaje_stock}% ${t.en_alerta ? '¡BAJO ' + umbral + '%!' : 'OK'}</span>
                    </div>
                    <div class="tank-bar">
                      <div class="tank-bar-fill" style="width:${Math.min(100, t.porcentaje_stock)}%; background:${grad};"></div>
                    </div>
                    <small class="text-muted mono">Stock: ${UI.galones(t.stock_actual)} / ${UI.galones(t.capacidad_galones)} gln (Libre: ${UI.galones(t.capacidad_libre)} gln)</small>
                  </div>
                `;
              }).join('')}
            </div>
          </div>

          <div class="card ${prefs.w_tienda_comb ? '' : 'hidden'}" id="card-w_tienda_comb">
            <div class="card-header">
              <h3 class="card-title">${Icons.get('store', 18)}6. Ventas Tienda vs. Combustible</h3>
            </div>
            <div class="chart-box" id="chart-tienda-comb"></div>
          </div>

          <div class="card ${prefs.w_diferencias ? '' : 'hidden'}" id="card-w_diferencias">
            <div class="card-header">
              <h3 class="card-title">${Icons.get('clock', 18)}4. Faltantes y Sobrantes (Turnos y Griferos)</h3>
            </div>
            <h4 style="margin:0 0 0.45rem; font-size:0.9rem;">Por Turno (Despachos vs. Contómetro)</h4>
            <div class="table-wrap" style="margin-bottom:0.95rem;">
              <table class="table">
                <thead><tr><th>Turno</th><th class="text-right">Contóm.</th><th class="text-right">Desp.</th><th class="text-right">Dif (gln)</th></tr></thead>
                <tbody>
                  ${data.cuadre_turnos.length ? data.cuadre_turnos.map((ct) => {
                    const d = Number(ct.diferencia_galones);
                    const cls = d < 0 ? 'badge-danger' : (d > 0 ? 'badge-warning' : 'badge-success');
                    return `
                      <tr>
                        <td class="mono">${UI.esc(ct.codigo)}</td>
                        <td class="text-right mono">${UI.galones(ct.gal_contometro)}</td>
                        <td class="text-right mono">${UI.galones(ct.gal_despachados)}</td>
                        <td class="text-right"><span class="badge ${cls} mono">${d > 0 ? '+' : ''}${UI.galones(d)}</span></td>
                      </tr>
                    `;
                  }).join('') : '<tr><td colspan="4" class="text-center text-muted">Sin lecturas en el rango</td></tr>'}
                </tbody>
              </table>
            </div>
            <h4 style="margin:0 0 0.45rem; font-size:0.9rem;">Arqueos por Grifero (Dinero)</h4>
            <div class="table-wrap" style="margin-bottom:0.95rem;">
              <table class="table">
                <thead><tr><th>Turno</th><th>Grifero</th><th class="text-right">Sistema</th><th class="text-right">Declarado</th><th class="text-right">Dif.</th></tr></thead>
                <tbody>
                  ${data.arqueos_griferos.length ? data.arqueos_griferos.map((a) => {
                    const d = Number(a.diferencia);
                    const cls = d < 0 ? 'badge-danger' : (d > 0 ? 'badge-info' : 'badge-success');
                    return `
                      <tr>
                        <td class="mono">${UI.esc(a.turno_codigo)}</td>
                        <td>${UI.esc(a.grifero_nombre)}</td>
                        <td class="text-right mono">${UI.moneda(a.total_sistema)}</td>
                        <td class="text-right mono">${UI.moneda(a.total_declarado)}</td>
                        <td class="text-right"><span class="badge ${cls} mono">${d > 0 ? '+' : ''}${UI.moneda(d)}</span></td>
                      </tr>
                    `;
                  }).join('') : '<tr><td colspan="5" class="text-center text-muted">Sin arqueos registrados</td></tr>'}
                </tbody>
              </table>
            </div>
            <h4 style="margin:0 0 0.45rem; font-size:0.9rem;">Faltantes / Sobrantes en Galones por Grifero</h4>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Turno</th><th>Grifero</th><th class="text-right">Contóm.</th><th class="text-right">Desp.</th><th class="text-right">Dif (gln)</th></tr></thead>
                <tbody>
                  ${(data.faltantes_galones_griferos || []).length ? data.faltantes_galones_griferos.map((g) => {
                    const dg = Number(g.diferencia_galones);
                    const cls = dg < 0 ? 'badge-danger' : (dg > 0 ? 'badge-warning' : 'badge-success');
                    return `
                      <tr>
                        <td class="mono">${UI.esc(g.turno_codigo)}</td>
                        <td>${UI.esc(g.grifero_nombre)}</td>
                        <td class="text-right mono">${UI.galones(g.gal_contometro)}</td>
                        <td class="text-right mono">${UI.galones(g.gal_despachados)}</td>
                        <td class="text-right"><span class="badge ${cls} mono">${dg > 0 ? '+' : ''}${UI.galones(dg)}</span></td>
                      </tr>
                    `;
                  }).join('') : '<tr><td colspan="5" class="text-center text-muted">Sin diferencias atribuidas por grifero</td></tr>'}
                </tbody>
              </table>
            </div>
          </div>

          <div class="card ${prefs.w_credito ? '' : 'hidden'}" id="card-w_credito">
            <div class="card-header">
              <h3 class="card-title">${Icons.get('credit', 18)}5. Saldo de Crédito Usado vs. Límite</h3>
            </div>
            <div style="display:flex; flex-direction:column; gap:0.85rem;">
              ${data.creditos.length ? data.creditos.map((cc) => {
                const tieneMora = Number(cc.facturas_vencidas || 0) > 0;
                const pct = Number(cc.limite_credito) > 0
                  ? Math.min(100, Math.round((Number(cc.saldo_actual) / Number(cc.limite_credito)) * 100))
                  : 0;
                const grad = (tieneMora || pct >= 85)
                  ? 'linear-gradient(90deg, #dc2626, #ef4444)'
                  : (pct >= 60 ? 'linear-gradient(90deg, #d97706, #f59e0b)' : 'linear-gradient(90deg, #1d4ed8, #3b82f6)');
                return `
                  <div>
                    <div style="display:flex; justify-content:space-between; gap:0.5rem; flex-wrap:wrap; align-items:center;">
                      <div>
                        <strong>${UI.esc(cc.razon_social_nombre)}</strong>
                        ${tieneMora ? `<span class="badge badge-danger" style="margin-left:0.35rem;">${cc.facturas_vencidas} factura(s) vencida(s)</span>` : ''}
                      </div>
                      <span class="mono">${UI.moneda(cc.saldo_actual)} / ${UI.moneda(cc.limite_credito)} (${pct}%)</span>
                    </div>
                    <div class="tank-bar" style="margin:0.32rem 0;">
                      <div class="tank-bar-fill" style="width:${pct}%; background:${grad};"></div>
                    </div>
                    <small class="${tieneMora ? 'text-danger' : 'text-muted'}" style="${tieneMora ? 'color:var(--color-danger); font-weight:600;' : ''}">
                      RUC ${UI.esc(cc.ruc)} · Disponible: ${UI.moneda(cc.saldo_disponible)} · Vales pend.: ${cc.vales_pendientes} · Facturas pend.: ${cc.facturas_pendientes || 0}
                    </small>
                  </div>
                `;
              }).join('') : UI.emptyState('Sin clientes de crédito', 'Habilita líneas de crédito desde el módulo Crédito y Vales.', 'credit')}
            </div>
          </div>
        </section>
      `;

      UI.animateCounters(container);

      UI.renderChartOrFallback(
        document.getElementById('chart-combustible'),
        'comb',
        'bar',
        data.por_combustible.map((c) => c.nombre),
        [{
          label: 'Galones vendidos',
          data: data.por_combustible.map((c) => Number(c.galones)),
          backgroundColor: data.por_combustible.map((c) => UI.fuelColor(c.nombre)),
          borderRadius: 6
        }]
      );

      UI.renderChartOrFallback(
        document.getElementById('chart-dia'),
        'dia',
        'line',
        data.por_dia.map((d) => d.fecha),
        [{
          label: 'Galones por día',
          data: data.por_dia.map((d) => Number(d.galones)),
          borderColor: '#f59e0b',
          backgroundColor: 'rgba(245, 158, 11, 0.2)',
          fill: true,
          tension: 0.3
        }]
      );

      UI.renderChartOrFallback(
        document.getElementById('chart-medios'),
        'medios',
        'doughnut',
        data.por_medio_pago.map((m) => m.medio_pago),
        [{
          label: 'Ventas (S/)',
          data: data.por_medio_pago.map((m) => Number(m.soles)),
          backgroundColor: ['#0f2744', '#f59e0b', '#10b981', '#7c3aed']
        }],
        'S/ '
      );

      UI.renderChartOrFallback(
        document.getElementById('chart-tienda-comb'),
        'tienda_comb',
        'bar',
        ['Combustible', 'Minimarket / Tienda'],
        [{
          label: 'Ventas en Soles (S/)',
          data: [data.tienda_vs_comb.combustible, data.tienda_vs_comb.tienda],
          backgroundColor: ['#0f2744', '#10b981'],
          borderRadius: 6
        }],
        'S/ '
      );

      document.getElementById('dash-filters').addEventListener('submit', (e) => {
        e.preventDefault();
        state.desde = document.getElementById('df-desde').value;
        state.hasta = document.getElementById('df-hasta').value;
        state.combustible_id = document.getElementById('df-comb').value;
        state.turno_id = document.getElementById('df-turno').value;
        saveUserPrefs({ desde: state.desde, hasta: state.hasta });
        loadAndDraw();
      });

      document.getElementById('dash-btn-reset').addEventListener('click', () => {
        resetUserPrefs();
        state = {
          desde: fmtDate(hace7),
          hasta: fmtDate(hoy),
          combustible_id: '',
          turno_id: ''
        };
        UI.toast('Vista del dashboard restablecida.');
        loadAndDraw();
      });

      document.getElementById('dash-btn-config').addEventListener('click', () => {
        const current = getUserPrefs().widgets;
        const checksHtml = WIDGETS.map((w) => `
          <label style="display:flex; align-items:center; gap:0.55rem; margin-bottom:0.6rem; cursor:pointer;">
            <input type="checkbox" class="dash-w-chk" value="${w.id}" ${current[w.id] ? 'checked' : ''}>
            <span>${UI.esc(w.label)}</span>
          </label>
        `).join('');

        const modal = UI.showModal('Personalizar Tarjetas del Dashboard', `
          <p class="text-muted">Seleccione los indicadores visibles en su pantalla:</p>
          <div>${checksHtml}</div>
          <div class="modal-footer">
            <button type="button" id="dash-save-prefs" class="btn btn-primary">Guardar preferencias</button>
          </div>
        `);

        modal.querySelector('#dash-save-prefs').addEventListener('click', () => {
          const next = {};
          modal.querySelectorAll('.dash-w-chk').forEach((chk) => {
            next[chk.value] = chk.checked;
          });
          saveUserPrefs({ widgets: next });
          modal.remove();
          draw(data);
          UI.toast('Preferencias de dashboard guardadas.');
        });
      });
    }

    await loadAndDraw();
  }

  return { render };
})();
