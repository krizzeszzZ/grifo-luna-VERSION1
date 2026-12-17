/**
 * Módulo SPA: Comprobantes Electrónicos SUNAT y Anulación con Nota de Crédito.
 */
window.Modules = window.Modules || {};

window.Modules.comprobantes = (function () {
  async function render(container) {
    const rol = window.GRIFO_CONFIG.user.rol_codigo;
    const puedeAnular = rol === 'admin' || rol === 'supervisor';
    let filtros = { tipo: '', estado: '' };

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando comprobantes SUNAT...');
      try {
        const res = await Api.get('api/comprobantes', filtros);
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function draw(data) {
      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">Comprobantes Electrónicos y Notas de Crédito</h2>
            <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
              ${data.series.map((s) => `<span class="badge badge-neutral mono">${UI.esc(s.serie)}: #${String(s.correlativo_actual).padStart(6, '0')}</span>`).join('')}
            </div>
          </div>

          <form id="comp-filtros" class="toolbar">
            <div class="form-group" style="margin:0;">
              <label class="form-label">Tipo</label>
              <select id="cf-tipo" class="form-control">
                <option value="">Todos</option>
                <option value="BOLETA" ${filtros.tipo === 'BOLETA' ? 'selected' : ''}>Boleta (B001)</option>
                <option value="FACTURA" ${filtros.tipo === 'FACTURA' ? 'selected' : ''}>Factura (F001)</option>
              </select>
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label">Estado</label>
              <select id="cf-estado" class="form-control">
                <option value="">Todos</option>
                <option value="EMITIDO" ${filtros.estado === 'EMITIDO' ? 'selected' : ''}>Emitido</option>
                <option value="ANULADO" ${filtros.estado === 'ANULADO' ? 'selected' : ''}>Anulado (con NC)</option>
              </select>
            </div>
            <button type="submit" class="btn btn-primary">Filtrar</button>
          </form>

          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Serie-Número</th><th>Tipo</th><th>Fecha</th><th>Cliente</th>
                  <th>Placa</th><th>Origen</th><th class="text-right">Op. Grav/Exo</th>
                  <th class="text-right">IGV</th><th class="text-right">Total</th>
                  <th>Estado / Nota Crédito</th><th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                ${data.comprobantes.length ? data.comprobantes.map((c) => `
                  <tr>
                    <td class="mono"><strong>${UI.esc(c.serie)}-${String(c.numero).padStart(8, '0')}</strong></td>
                    <td>${UI.esc(c.tipo_comprobante)}</td>
                    <td>${UI.esc(c.fecha_emision)}</td>
                    <td>${UI.esc(c.razon_social_nombre)}<br><small class="mono text-muted">${UI.esc(c.tipo_doc_abrev)} ${UI.esc(c.numero_documento)}</small></td>
                    <td class="mono">${UI.esc(c.placa_vehiculo || '-')}</td>
                    <td><span class="badge badge-neutral">${UI.esc(c.origen)}</span></td>
                    <td class="text-right mono">${UI.moneda(Number(c.op_gravadas) + Number(c.op_exoneradas))}</td>
                    <td class="text-right mono">${UI.moneda(c.igv)}</td>
                    <td class="text-right mono"><strong>${UI.moneda(c.total)}</strong></td>
                    <td>
                      <span class="badge ${c.estado === 'EMITIDO' ? 'badge-success' : 'badge-danger'}">${UI.esc(c.estado)}</span>
                      ${c.nc_serie ? `<br><small class="mono text-muted">NC: ${UI.esc(c.nc_serie)}-${String(c.nc_numero).padStart(8, '0')}</small>` : ''}
                    </td>
                    <td>
                      <button type="button" class="btn btn-outline btn-sm" data-ver-comp="${c.id}">Ver / Imprimir</button>
                      ${puedeAnular && c.estado === 'EMITIDO' ? `<button type="button" class="btn btn-danger btn-sm" data-anular-comp="${c.id}" data-num="${UI.esc(c.serie)}-${String(c.numero).padStart(8, '0')}">Anular (NC)</button>` : ''}
                    </td>
                  </tr>
                `).join('') : '<tr><td colspan="11" class="text-center text-muted">No hay comprobantes para mostrar.</td></tr>'}
              </tbody>
            </table>
          </div>
        </div>
      `;

      document.getElementById('comp-filtros').addEventListener('submit', (e) => {
        e.preventDefault();
        filtros.tipo = document.getElementById('cf-tipo').value;
        filtros.estado = document.getElementById('cf-estado').value;
        load();
      });

      container.querySelectorAll('[data-ver-comp]').forEach((b) => {
        b.addEventListener('click', () => verComprobante(Number(b.dataset.verComp)));
      });

      container.querySelectorAll('[data-anular-comp]').forEach((b) => {
        b.addEventListener('click', () => abrirAnularModal(Number(b.dataset.anularComp), b.dataset.num));
      });
    }

    async function verComprobante(id) {
      try {
        const res = await Api.get('api/comprobantes/detalle', { id });
        const { comprobante: c, items, empresa } = res.data;
        const numComp = `${c.serie}-${String(c.numero).padStart(8, '0')}`;

        const modal = UI.showModal(`Comprobante ${numComp}`, `
          <div style="border:1px solid var(--color-border); padding:1rem; border-radius:var(--radius-md); background:#fff;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; border-bottom:1px dashed var(--color-border-strong); padding-bottom:0.75rem; margin-bottom:0.75rem;">
              <div>
                <h3 style="margin:0;">${UI.esc(empresa.nombre)}</h3>
                <div class="mono">RUC: ${UI.esc(empresa.ruc)}</div>
                <small class="text-muted">${UI.esc(empresa.direccion)}</small>
              </div>
              <div style="border:2px solid var(--color-navy-900); padding:0.45rem 0.85rem; text-align:center; border-radius:8px;">
                <strong>${UI.esc(c.tipo_comprobante)} ELECTRÓNICA</strong><br>
                <span class="mono" style="font-size:1.05rem; font-weight:800;">${UI.esc(numComp)}</span>
              </div>
            </div>

            <div style="font-size:0.88rem; margin-bottom:0.75rem;">
              <div><strong>Cliente:</strong> ${UI.esc(c.razon_social_nombre)} (${UI.esc(c.tipo_doc_abrev)} ${UI.esc(c.numero_documento)})</div>
              <div><strong>Fecha Emisión:</strong> ${UI.esc(c.fecha_emision)} ${c.placa_vehiculo ? `· <strong>Placa:</strong> <span class="mono">${UI.esc(c.placa_vehiculo)}</span>` : ''}</div>
              <div><strong>Afectación IGV:</strong> ${UI.esc(c.afectacion_nombre)}</div>
              ${c.estado === 'ANULADO' ? `<div class="alert alert-danger" style="margin-top:0.5rem;">ANULADO mediante Nota de Crédito ${UI.esc(c.nc_serie)}-${String(c.nc_numero).padStart(8, '0')} (${UI.esc(c.nc_motivo)})</div>` : ''}
            </div>

            <table class="table" style="margin-bottom:0.75rem;">
              <thead><tr><th>Cant.</th><th>Descripción</th><th class="text-right">P.U.</th><th class="text-right">Subtotal</th></tr></thead>
              <tbody>
                ${items.map((it) => `
                  <tr>
                    <td class="mono">${Number(it.cantidad).toFixed(3).replace(/\.000$/, '')}</td>
                    <td>${UI.esc(it.descripcion)}</td>
                    <td class="text-right mono">${UI.moneda(it.precio_unitario)}</td>
                    <td class="text-right mono">${UI.moneda(it.subtotal)}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>

            <div style="display:flex; flex-direction:column; align-items:flex-end; gap:0.2rem; font-size:0.9rem;">
              <div>Op. Gravada: <strong class="mono">${UI.moneda(c.op_gravadas)}</strong></div>
              <div>Op. Exonerada: <strong class="mono">${UI.moneda(c.op_exoneradas)}</strong></div>
              <div>IGV (${c.tasa_igv}%): <strong class="mono">${UI.moneda(c.igv)}</strong></div>
              <div style="font-size:1.15rem;">TOTAL: <strong class="mono">${UI.moneda(c.total)}</strong></div>
            </div>
          </div>
          <div class="modal-footer no-print">
            <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir</button>
          </div>
        `);
        void modal;
      } catch (err) {
        UI.toast(err.message, 'error');
      }
    }

    function abrirAnularModal(compId, numComp) {
      const modal = UI.showModal(`Anular ${numComp} con Nota de Crédito`, `
        <form id="form-nc">
          <div class="alert alert-warning">
            En facturación SUNAT un comprobante emitido <strong>no se elimina</strong>; se anula emitiendo una Nota de Crédito correlativa.
          </div>
          <div class="form-group">
            <label class="form-label">Código Motivo SUNAT (Catálogo 09)</label>
            <select id="nc-cod" class="form-control">
              <option value="01">01 - Anulación de la operación</option>
              <option value="02">02 - Anulación por error en el RUC</option>
              <option value="06">06 - Devolución total</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Sustento / Motivo Detallado</label>
            <input id="nc-motivo" type="text" class="form-control" placeholder="Ej. Error en placa o datos del cliente" required>
          </div>
          <div class="modal-footer">
            <button type="submit" class="btn btn-danger">Emitir Nota de Crédito</button>
          </div>
        </form>
      `);

      modal.querySelector('#form-nc').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = modal.querySelector('button[type="submit"]');
        await Api.withLock(btn, async () => {
          try {
            const res = await Api.post('api/comprobantes/anular', {
              comprobante_id: compId,
              motivo_codigo: modal.querySelector('#nc-cod').value,
              motivo_descripcion: modal.querySelector('#nc-motivo').value.trim()
            });
            UI.toast(`Nota de Crédito ${res.data.nota_credito} emitida.`);
            modal.remove();
            load();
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
