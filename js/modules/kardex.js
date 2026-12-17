/**
 * Módulo SPA: Kardex de Combustible por Tanque (trazabilidad OSINERGMIN y consistencia).
 */
window.Modules = window.Modules || {};

window.Modules.kardex = (function () {
  const TIPO_BADGE = {
    STOCK_INICIAL: 'badge-info',
    RECEPCION: 'badge-success',
    DESPACHO: 'badge-neutral',
    AJUSTE_CONTOMETRO: 'badge-warning',
    AJUSTE_VARILLAJE: 'badge-warning'
  };

  async function render(container) {
    let filtros = { tanque_id: '', desde: '', hasta: '' };

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando kardex de tanques...');
      try {
        const res = await Api.get('api/tanques/kardex', filtros);
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${Icons.get('xCircle', 18)}<span>${UI.esc(err.message)}</span></div>`;
      }
    }

    function draw(data) {
      const cons = data.consistencia || { todo_consistente: true, tanques: [] };
      const tanqueOpts = (data.tanques || []).map((t) =>
        `<option value="${t.id}" ${String(t.id) === String(filtros.tanque_id) ? 'selected' : ''}>${UI.esc(t.codigo)} - ${UI.esc(t.nombre)} (${UI.esc(t.combustible_nombre)})</option>`
      ).join('');

      container.innerHTML = `
        <div class="alert ${cons.todo_consistente ? 'alert-success' : 'alert-danger'}" style="justify-content:space-between; align-items:center; flex-wrap:wrap;">
          <div style="display:flex; align-items:center; gap:0.5rem;">
            ${Icons.get(cons.todo_consistente ? 'checkCircle' : 'alert', 18)}
            <span>
              <strong>Estado del Kardex:</strong>
              ${cons.todo_consistente
                ? 'Kardex consistente (la suma de movimientos coincide exactamente con el stock actual de los tanques).'
                : 'Kardex inconsistente: se detectó diferencia entre la suma de movimientos y el stock actual.'}
            </span>
          </div>
          <span class="badge ${cons.todo_consistente ? 'badge-success' : 'badge-danger'}">
            ${cons.todo_consistente ? 'Kardex consistente' : 'Kardex inconsistente'}
          </span>
        </div>

        <section class="grid-3" style="margin-bottom:1.1rem;">
          ${cons.tanques.map((t) => `
            <div class="kpi-card" style="border-left-color:${t.consistente ? 'var(--color-success)' : 'var(--color-danger)'};">
              <div style="display:flex; justify-content:space-between; align-items:center;">
                <span class="kpi-label">${UI.esc(t.codigo)} · ${UI.esc(t.combustible_nombre)}</span>
                <span class="badge ${t.consistente ? 'badge-success' : 'badge-danger'}">
                  ${t.consistente ? 'Consistente' : 'Inconsistente'}
                </span>
              </div>
              <span class="kpi-value mono">${UI.galones(t.stock_actual)} <small style="font-size:0.8rem;">gln</small></span>
              <span class="kpi-sub mono">Suma kardex: ${UI.galones(t.suma_kardex)} gln · Dif: ${UI.galones(t.diferencia)}</span>
            </div>
          `).join('')}
        </section>

        <div class="card">
          <div class="card-header">
            <h2 class="card-title">${Icons.get('inbox', 20)}Kardex de Movimientos por Tanque</h2>
          </div>

          <form id="f-kardex-filtros" class="form-grid" style="margin-bottom:1rem;">
            <div class="form-group">
              <label class="form-label" for="kx-tanque">Tanque</label>
              <select id="kx-tanque" class="form-control">
                <option value="">Todos los tanques</option>
                ${tanqueOpts}
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="kx-desde">Desde</label>
              <input id="kx-desde" type="date" class="form-control" value="${UI.esc(filtros.desde)}">
            </div>
            <div class="form-group">
              <label class="form-label" for="kx-hasta">Hasta</label>
              <input id="kx-hasta" type="date" class="form-control" value="${UI.esc(filtros.hasta)}">
            </div>
            <div class="form-group" style="justify-content:flex-end; display:flex; gap:0.5rem; align-items:flex-end; flex-direction:row;">
              <button type="submit" class="btn btn-primary">Filtrar</button>
              <button type="button" id="kx-limpiar" class="btn btn-outline">Limpiar</button>
            </div>
          </form>

          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Fecha / Hora</th>
                  <th>Tanque</th>
                  <th>Tipo</th>
                  <th>Referencia</th>
                  <th class="text-right">Entrada (+)</th>
                  <th class="text-right">Salida (-)</th>
                  <th class="text-right">Saldo</th>
                  <th>Usuario</th>
                </tr>
              </thead>
              <tbody>
                ${data.movimientos.length ? data.movimientos.map((m) => {
                  const gal = Number(m.galones || 0);
                  const esEntrada = gal > 0;
                  const refTxt = m.referencia_tabla
                    ? `${m.referencia_tabla}${m.referencia_id ? ` #${m.referencia_id}` : ''}`
                    : '-';
                  const badgeCls = TIPO_BADGE[m.tipo] || 'badge-neutral';
                  return `
                    <tr>
                      <td class="mono">${UI.esc(m.fecha_hora)}</td>
                      <td>
                        <strong class="mono">${UI.esc(m.tanque_codigo)}</strong>
                        <br><small class="text-muted">${UI.esc(m.combustible_nombre)}</small>
                      </td>
                      <td><span class="badge ${badgeCls}">${UI.esc(m.tipo)}</span></td>
                      <td>
                        <span class="mono">${UI.esc(refTxt)}</span>
                        ${m.motivo ? `<br><small class="text-muted">${UI.esc(m.motivo)}</small>` : ''}
                      </td>
                      <td class="text-right mono" style="color:var(--color-success); font-weight:700;">
                        ${esEntrada ? `+${UI.galones(gal)}` : '-'}
                      </td>
                      <td class="text-right mono" style="color:var(--color-danger); font-weight:700;">
                        ${!esEntrada ? `-${UI.galones(Math.abs(gal))}` : '-'}
                      </td>
                      <td class="text-right mono"><strong>${UI.galones(m.stock_resultante)}</strong></td>
                      <td>${UI.esc(m.usuario_nombre)}</td>
                    </tr>
                  `;
                }).join('') : `<tr><td colspan="8">${UI.emptyState('Sin movimientos en el rango seleccionado', 'Ajusta los filtros o registra una recepción/despacho.', 'inbox')}</td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
      `;

      document.getElementById('f-kardex-filtros').addEventListener('submit', (e) => {
        e.preventDefault();
        filtros = {
          tanque_id: document.getElementById('kx-tanque').value,
          desde: document.getElementById('kx-desde').value,
          hasta: document.getElementById('kx-hasta').value
        };
        load();
      });

      document.getElementById('kx-limpiar').addEventListener('click', () => {
        filtros = { tanque_id: '', desde: '', hasta: '' };
        load();
      });
    }

    await load();
  }

  return { render };
})();
