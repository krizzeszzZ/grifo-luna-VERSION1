/**
 * Módulo SPA: Minimarket / Tienda (POS de venta + mantenimiento de productos).
 */
window.Modules = window.Modules || {};

window.Modules.tienda = (function () {
  async function render(container) {
    const esAdmin = window.GRIFO_CONFIG.user.rol_codigo === 'admin';
    let cart = [];

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando minimarket...');
      try {
        const [prodRes, ventRes] = await Promise.all([
          Api.get('api/tienda/productos'),
          Api.get('api/tienda/ventas')
        ]);
        draw(prodRes.data, ventRes.data.ventas);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function filtrarClientesPorComprobante(clientes, tipoComp) {
      if (tipoComp === 'FACTURA') {
        return clientes.filter((c) => String(c.tipo_doc_codigo) === '6');
      }
      return clientes.filter((c) => ['1', '4', '7'].includes(String(c.tipo_doc_codigo)));
    }

    function renderClienteOptions(clientes, tipoComp) {
      const lista = filtrarClientesPorComprobante(clientes, tipoComp);
      if (!lista.length) {
        return '<option value="">Sin clientes compatibles registrados</option>';
      }
      return lista.map((c) =>
        `<option value="${c.id}">${UI.esc(c.tipo_doc_abrev)} ${UI.esc(c.numero_documento)} - ${UI.esc(c.razon_social_nombre)}</option>`
      ).join('');
    }

    function draw(data, ventas) {
      const activos = data.productos.filter((p) => Number(p.activo) === 1);
      const clienteOpts = renderClienteOptions(data.clientes, 'BOLETA');

      container.innerHTML = `
        <div class="grid-despacho">
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Catálogo de Minimarket</h2>
              ${esAdmin ? `<button type="button" id="btn-nuevo-prod" class="btn btn-primary btn-sm">+ Producto</button>` : ''}
            </div>
            <div class="touch-grid">
              ${activos.map((p) => `
                <button type="button" class="touch-tile" data-add-prod="${p.id}" ${p.stock_actual <= 0 ? 'disabled' : ''}>
                  <span class="badge ${p.stock_actual <= p.stock_minimo ? 'badge-warning' : 'badge-neutral'}">${UI.esc(p.categoria)} · Stock: ${p.stock_actual}</span>
                  <strong>${UI.esc(p.nombre)}</strong>
                  <span class="mono" style="font-weight:800; color:var(--color-navy-900);">${UI.moneda(p.precio_venta)}</span>
                </button>
              `).join('')}
            </div>
          </div>

          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Carrito de Venta</h2>
            </div>
            <div id="tienda-cart-list"></div>
            <form id="form-venta-tienda" style="margin-top:0.85rem;">
              <div class="form-group">
                <label class="form-label">Medio de Pago</label>
                <select id="vt-medio" class="form-control">
                  <option value="EFECTIVO">Efectivo</option>
                  <option value="TARJETA">Tarjeta</option>
                  <option value="YAPE_PLIN">Yape / Plin</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Comprobante</label>
                <select id="vt-comp" class="form-control">
                  <option value="BOLETA">Boleta Electrónica (B001)</option>
                  <option value="FACTURA">Factura Electrónica (F001)</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Cliente</label>
                <select id="vt-cliente" class="form-control">${clienteOpts}</select>
              </div>
              <div class="form-group">
                <label class="form-label">Placa (requerida si emite Factura)</label>
                <input id="vt-placa" type="text" class="form-control mono" placeholder="Opcional en boleta">
              </div>
              <button type="submit" id="btn-cobrar-tienda" class="btn btn-success btn-lg" style="width:100%;">Cobrar Venta Tienda</button>
            </form>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Últimas Ventas de Tienda</h3>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th>Fecha/Hora</th><th>Cajero</th><th>Cliente</th><th>Medio Pago</th><th>Comprobante</th><th class="text-right">Total</th></tr>
              </thead>
              <tbody>
                ${ventas.map((v) => `
                  <tr>
                    <td>${UI.esc(v.fecha_hora)}</td>
                    <td>${UI.esc(v.cajero_nombre)}</td>
                    <td>${UI.esc(v.cliente_nombre || 'CLIENTES VARIOS')}</td>
                    <td>${UI.esc(v.medio_pago)}</td>
                    <td class="mono">${v.comp_serie ? `${UI.esc(v.comp_serie)}-${String(v.comp_numero).padStart(8, '0')}` : 'Ticket'}</td>
                    <td class="text-right mono"><strong>${UI.moneda(v.total)}</strong></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      `;

      function renderCart() {
        const listEl = document.getElementById('tienda-cart-list');
        if (!cart.length) {
          listEl.innerHTML = '<div class="empty-state" style="padding:1rem;">Seleccione productos del catálogo.</div>';
          return;
        }
        const total = cart.reduce((acc, it) => acc + it.precio * it.cantidad, 0);
        listEl.innerHTML = `
          <table class="table">
            <thead><tr><th>Producto</th><th class="text-center">Cant.</th><th class="text-right">Subtotal</th><th></th></tr></thead>
            <tbody>
              ${cart.map((it, idx) => `
                <tr>
                  <td>${UI.esc(it.nombre)}<br><small class="text-muted mono">${UI.moneda(it.precio)}</small></td>
                  <td class="text-center">
                    <button type="button" class="btn btn-outline btn-sm" data-dec="${idx}">-</button>
                    <strong class="mono" style="margin:0 0.35rem;">${it.cantidad}</strong>
                    <button type="button" class="btn btn-outline btn-sm" data-inc="${idx}">+</button>
                  </td>
                  <td class="text-right mono">${UI.moneda(it.precio * it.cantidad)}</td>
                  <td><button type="button" class="btn btn-outline btn-sm" data-del="${idx}">✕</button></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
          <div style="display:flex; justify-content:space-between; font-size:1.15rem; font-weight:800; padding:0.65rem 0; border-top:2px solid var(--color-border);">
            <span>Total a Cobrar:</span>
            <span class="mono">${UI.moneda(total)}</span>
          </div>
        `;

        listEl.querySelectorAll('[data-dec]').forEach((b) => b.addEventListener('click', () => {
          const i = Number(b.dataset.dec);
          if (cart[i].cantidad > 1) cart[i].cantidad--;
          else cart.splice(i, 1);
          renderCart();
        }));
        listEl.querySelectorAll('[data-inc]').forEach((b) => b.addEventListener('click', () => {
          const i = Number(b.dataset.inc);
          if (cart[i].cantidad < cart[i].stock) cart[i].cantidad++;
          else UI.toast('Stock máximo alcanzado.', 'warning');
          renderCart();
        }));
        listEl.querySelectorAll('[data-del]').forEach((b) => b.addEventListener('click', () => {
          cart.splice(Number(b.dataset.del), 1);
          renderCart();
        }));
      }

      renderCart();

      container.querySelectorAll('[data-add-prod]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const id = Number(btn.dataset.addProd);
          const prod = activos.find((p) => Number(p.id) === id);
          if (!prod) return;
          const existing = cart.find((c) => c.producto_id === id);
          if (existing) {
            if (existing.cantidad < prod.stock_actual) existing.cantidad++;
            else UI.toast('Stock insuficiente.', 'warning');
          } else {
            cart.push({
              producto_id: id,
              nombre: prod.nombre,
              precio: Number(prod.precio_venta),
              stock: Number(prod.stock_actual),
              cantidad: 1
            });
          }
          renderCart();
        });
      });

      const vtCompEl = document.getElementById('vt-comp');
      const vtClienteEl = document.getElementById('vt-cliente');
      if (vtCompEl && vtClienteEl) {
        vtCompEl.addEventListener('change', () => {
          vtClienteEl.innerHTML = renderClienteOptions(data.clientes, vtCompEl.value);
        });
      }

      document.getElementById('form-venta-tienda').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!cart.length) {
          UI.toast('Agregue al menos un producto al carrito.', 'warning');
          return;
        }
        const clienteIdVal = Number(document.getElementById('vt-cliente').value || 0);
        if (!clienteIdVal) {
          UI.toast('Seleccione un cliente válido para emitir el comprobante.', 'warning');
          return;
        }
        const btn = document.getElementById('btn-cobrar-tienda');
        await Api.withLock(btn, async () => {
          try {
            const res = await Api.post('api/tienda/vender', {
              items: cart.map((c) => ({ producto_id: c.producto_id, cantidad: c.cantidad })),
              medio_pago: document.getElementById('vt-medio').value,
              tipo_comprobante: document.getElementById('vt-comp').value,
              cliente_id: clienteIdVal,
              placa: document.getElementById('vt-placa').value.trim()
            });
            const compTxt = res.data.comprobante ? ` · ${res.data.comprobante.numero_completo}` : '';
            UI.toast(`Venta registrada (${UI.moneda(res.data.total)})${compTxt}`);
            cart = [];
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });

      const btnProd = document.getElementById('btn-nuevo-prod');
      if (btnProd) {
        btnProd.addEventListener('click', () => {
          const afectOpts = '<option value="">Heredar parámetro global (Zona de operación)</option>'
            + data.afectaciones.map((a) => `<option value="${a.id}">${UI.esc(a.nombre)}</option>`).join('');
          const modal = UI.showModal('Registrar Producto de Tienda', `
            <form id="form-prod-tienda">
              <div class="form-grid">
                <div class="form-group"><label class="form-label">Código</label><input id="pt-cod" type="text" class="form-control mono" placeholder="TND-007" required></div>
                <div class="form-group"><label class="form-label">Categoría</label><input id="pt-cat" type="text" class="form-control" value="Bebidas" required></div>
              </div>
              <div class="form-group"><label class="form-label">Nombre</label><input id="pt-nom" type="text" class="form-control" required></div>
              <div class="form-grid">
                <div class="form-group"><label class="form-label">Precio (S/)</label><input id="pt-pre" type="number" step="0.01" min="0.1" class="form-control mono" required></div>
                <div class="form-group"><label class="form-label">Stock Inicial</label><input id="pt-stk" type="number" min="0" class="form-control mono" value="20" required></div>
                <div class="form-group"><label class="form-label">Stock Mínimo</label><input id="pt-min" type="number" min="0" class="form-control mono" value="5" required></div>
              </div>
              <div class="form-group"><label class="form-label">Afectación IGV</label><select id="pt-afect" class="form-control">${afectOpts}</select></div>
              <div class="modal-footer"><button type="submit" class="btn btn-primary">Guardar Producto</button></div>
            </form>
          `);
          modal.querySelector('#form-prod-tienda').addEventListener('submit', async (e) => {
            e.preventDefault();
            const submit = modal.querySelector('button[type="submit"]');
            await Api.withLock(submit, async () => {
              try {
                await Api.post('api/tienda/productos/guardar', {
                  codigo: modal.querySelector('#pt-cod').value.trim(),
                  categoria: modal.querySelector('#pt-cat').value.trim(),
                  nombre: modal.querySelector('#pt-nom').value.trim(),
                  precio_venta: Number(modal.querySelector('#pt-pre').value),
                  stock_actual: Number(modal.querySelector('#pt-stk').value),
                  stock_minimo: Number(modal.querySelector('#pt-min').value),
                  tipo_afectacion_id: modal.querySelector('#pt-afect').value ? Number(modal.querySelector('#pt-afect').value) : null,
                  activo: 1
                });
                UI.toast('Producto guardado.');
                modal.remove();
                load();
              } catch (err) {
                UI.toast(err.message, 'error');
              }
            });
          });
        });
      }
    }

    await load();
  }

  return { render };
})();
