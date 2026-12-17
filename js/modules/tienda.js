/**
 * Módulo SPA: Minimarket / Tienda (POS, compras, ajustes de stock y kardex de productos).
 */
window.Modules = window.Modules || {};

window.Modules.tienda = (function () {
  const TIPO_BADGE = {
    STOCK_INICIAL: 'badge-info',
    COMPRA: 'badge-success',
    VENTA: 'badge-neutral',
    AJUSTE: 'badge-warning',
    DEVOLUCION_NC: 'badge-info'
  };

  async function render(container) {
    const rol = window.GRIFO_CONFIG.user.rol_codigo;
    const esAdmin = rol === 'admin';
    const puedeComprar = rol === 'admin' || rol === 'supervisor';
    let cart = [];
    let tab = 'pos';
    let kardexFiltros = { producto_id: '' };

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando minimarket...');
      try {
        const [prodRes, ventRes, kxRes] = await Promise.all([
          Api.get('api/tienda/productos'),
          Api.get('api/tienda/ventas'),
          Api.get('api/tienda/kardex', kardexFiltros)
        ]);
        draw(prodRes.data, ventRes.data.ventas, kxRes.data);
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

    function draw(data, ventas, kxData) {
      const activos = data.productos.filter((p) => Number(p.activo) === 1);
      const bajoStock = activos.filter((p) => Number(p.stock_actual) <= Number(p.stock_minimo));

      container.innerHTML = `
        ${bajoStock.length ? `
          <div class="alert alert-warning">
            ${Icons.get('alert', 18)}
            <div>
              <strong>Productos bajo stock mínimo (${bajoStock.length}):</strong>
              ${bajoStock.map((p) => `${UI.esc(p.nombre)} (stock: ${p.stock_actual} / mín: ${p.stock_minimo})`).join(' | ')}
            </div>
          </div>
        ` : ''}

        <div class="card" style="margin-bottom:1rem;">
          <div class="tabs" style="margin-bottom:0;">
            <button type="button" class="tab-btn ${tab === 'pos' ? 'active' : ''}" data-tienda-tab="pos">Punto de Venta (POS)</button>
            ${puedeComprar ? `<button type="button" class="tab-btn ${tab === 'compras' ? 'active' : ''}" data-tienda-tab="compras">Registrar compra</button>` : ''}
            ${esAdmin ? `<button type="button" class="tab-btn ${tab === 'ajuste' ? 'active' : ''}" data-tienda-tab="ajuste">Ajuste de stock</button>` : ''}
            <button type="button" class="tab-btn ${tab === 'kardex' ? 'active' : ''}" data-tienda-tab="kardex">Kardex de producto</button>
          </div>
        </div>

        <div id="tienda-tab-body"></div>
      `;

      container.querySelectorAll('[data-tienda-tab]').forEach((b) => {
        b.addEventListener('click', () => {
          tab = b.dataset.tiendaTab;
          draw(data, ventas, kxData);
        });
      });

      const body = document.getElementById('tienda-tab-body');
      if (tab === 'pos') renderPos(body, data, activos, ventas);
      else if (tab === 'compras' && puedeComprar) renderCompras(body, data, kxData);
      else if (tab === 'ajuste' && esAdmin) renderAjuste(body, data);
      else renderKardex(body, data, kxData);
    }

    function openProductoModal(data, prod = null) {
      const esEdicion = Boolean(prod);
      const afectOpts = '<option value="">Heredar parámetro global (Zona de operación)</option>'
        + data.afectaciones.map((a) =>
          `<option value="${a.id}" ${esEdicion && Number(prod.tipo_afectacion_id) === Number(a.id) ? 'selected' : ''}>${UI.esc(a.nombre)}</option>`
        ).join('');

      const modal = UI.showModal(esEdicion ? `Editar Producto ${UI.esc(prod.codigo)}` : 'Registrar Producto de Tienda', `
        <form id="form-prod-tienda">
          <div class="form-grid">
            <div class="form-group"><label class="form-label">Código</label><input id="pt-cod" type="text" class="form-control mono" placeholder="TND-007" value="${esEdicion ? UI.esc(prod.codigo) : ''}" required></div>
            <div class="form-group"><label class="form-label">Categoría</label><input id="pt-cat" type="text" class="form-control" value="${esEdicion ? UI.esc(prod.categoria) : 'Bebidas'}" required></div>
          </div>
          <div class="form-group"><label class="form-label">Nombre</label><input id="pt-nom" type="text" class="form-control" value="${esEdicion ? UI.esc(prod.nombre) : ''}" required></div>
          <div class="form-grid">
            <div class="form-group"><label class="form-label">Precio (S/)</label><input id="pt-pre" type="number" step="0.01" min="0.1" class="form-control mono" value="${esEdicion ? Number(prod.precio_venta).toFixed(2) : ''}" required></div>
            ${esEdicion ? '' : `<div class="form-group"><label class="form-label">Stock Inicial</label><input id="pt-stk" type="number" min="0" class="form-control mono" value="20" required></div>`}
            <div class="form-group"><label class="form-label">Stock Mínimo</label><input id="pt-min" type="number" min="0" class="form-control mono" value="${esEdicion ? Number(prod.stock_minimo) : 5}" required></div>
          </div>
          ${esEdicion ? `<small class="form-hint" style="display:block; margin-bottom:0.75rem;">Stock actual: <strong>${prod.stock_actual}</strong>. El stock solo cambia por compras, ventas, devoluciones NC o ajustes.</small>` : ''}
          <div class="form-group"><label class="form-label">Afectación IGV</label><select id="pt-afect" class="form-control">${afectOpts}</select></div>
          <div class="modal-footer"><button type="submit" class="btn btn-primary">Guardar Producto</button></div>
        </form>
      `);

      modal.querySelector('#form-prod-tienda').addEventListener('submit', async (e) => {
        e.preventDefault();
        const submit = modal.querySelector('button[type="submit"]');
        await Api.withLock(submit, async () => {
          try {
            const payload = {
              ...(esEdicion ? { id: Number(prod.id) } : {}),
              codigo: modal.querySelector('#pt-cod').value.trim(),
              categoria: modal.querySelector('#pt-cat').value.trim(),
              nombre: modal.querySelector('#pt-nom').value.trim(),
              precio_venta: Number(modal.querySelector('#pt-pre').value),
              stock_minimo: Number(modal.querySelector('#pt-min').value),
              tipo_afectacion_id: modal.querySelector('#pt-afect').value ? Number(modal.querySelector('#pt-afect').value) : null,
              activo: esEdicion ? Number(prod.activo) : 1
            };
            if (!esEdicion) {
              payload.stock_actual = Number(modal.querySelector('#pt-stk').value);
            }
            await Api.post('api/tienda/productos/guardar', payload);
            UI.toast(esEdicion ? 'Producto actualizado.' : 'Producto guardado.');
            modal.remove();
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    function renderPos(body, data, activos, ventas) {
      const clienteOpts = renderClienteOptions(data.clientes, 'BOLETA');

      body.innerHTML = `
        <div class="grid-despacho">
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Catálogo de Minimarket</h2>
              ${esAdmin ? `<button type="button" id="btn-nuevo-prod" class="btn btn-primary btn-sm">+ Producto</button>` : ''}
            </div>
            <div class="touch-grid">
              ${activos.map((p) => {
                const alerta = Number(p.stock_actual) <= Number(p.stock_minimo);
                return `
                  <div style="display:flex; flex-direction:column; gap:0.25rem;">
                    <button type="button" class="touch-tile" data-add-prod="${p.id}" ${p.stock_actual <= 0 ? 'disabled' : ''}>
                      <span class="badge ${alerta ? 'badge-danger' : 'badge-neutral'}">${UI.esc(p.categoria)} · Stock: ${p.stock_actual}</span>
                      <strong>${UI.esc(p.nombre)}</strong>
                      <span class="mono" style="font-weight:800; color:var(--color-navy-900);">${UI.moneda(p.precio_venta)}</span>
                    </button>
                    ${esAdmin ? `<button type="button" class="btn btn-outline btn-sm" data-edit-prod="${p.id}">Editar</button>` : ''}
                  </div>
                `;
              }).join('')}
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

      body.querySelectorAll('[data-add-prod]').forEach((btn) => {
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
        btnProd.addEventListener('click', () => openProductoModal(data, null));
      }
      body.querySelectorAll('[data-edit-prod]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const p = data.productos.find((item) => Number(item.id) === Number(btn.dataset.editProd));
          if (p) openProductoModal(data, p);
        });
      });
    }

    function renderCompras(body, data, kxData) {
      const hoy = new Date().toISOString().slice(0, 10);
      const prodOpts = data.productos
        .filter((p) => Number(p.activo) === 1)
        .map((p) => `<option value="${p.id}">${UI.esc(p.codigo)} - ${UI.esc(p.nombre)} (Stock: ${p.stock_actual})</option>`)
        .join('');

      let lineas = [{ producto_id: data.productos[0]?.id || '', cantidad: 10, costo_unitario: 15.00 }];

      body.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">${Icons.get('truck', 20)}Registrar Compra de Minimarket</h2>
          </div>
          <form id="form-compra-tienda">
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label" for="cp-ruc">RUC Proveedor (11 dígitos)</label>
                <input id="cp-ruc" type="text" maxlength="11" class="form-control mono" placeholder="20100047218" required>
              </div>
              <div class="form-group">
                <label class="form-label" for="cp-nom">Razón Social Proveedor</label>
                <input id="cp-nom" type="text" class="form-control" placeholder="Distribuidora..." required>
              </div>
              <div class="form-group">
                <label class="form-label" for="cp-comp">Comprobante (Serie-Número)</label>
                <input id="cp-comp" type="text" maxlength="30" class="form-control mono" placeholder="F001-0001245" required>
              </div>
              <div class="form-group">
                <label class="form-label" for="cp-fecha">Fecha Compra</label>
                <input id="cp-fecha" type="date" class="form-control" value="${hoy}" required>
              </div>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; margin:0.65rem 0;">
              <h4 style="margin:0;">Detalle de Productos</h4>
              <button type="button" id="btn-add-linea-compra" class="btn btn-outline btn-sm">+ Agregar Línea</button>
            </div>
            <div class="table-wrap" style="margin-bottom:0.85rem;">
              <table class="table">
                <thead><tr><th>Producto</th><th>Cantidad</th><th>Costo Unit. (S/)</th><th class="text-right">Subtotal</th><th></th></tr></thead>
                <tbody id="compra-lineas-body"></tbody>
              </table>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem;">
              <strong class="mono" style="font-size:1.1rem;">Total Compra: <span id="compra-total-txt">S/ 0.00</span></strong>
              <button type="submit" id="btn-save-compra" class="btn btn-primary">Registrar Compra e Ingresar Stock</button>
            </div>
          </form>
        </div>

        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Últimas Compras Registradas</h3>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Fecha</th><th>Proveedor</th><th>Comprobante</th><th class="text-right">Ítems</th><th class="text-right">Total</th><th>Usuario</th></tr></thead>
              <tbody>
                ${(kxData.compras || []).length ? kxData.compras.map((c) => `
                  <tr>
                    <td class="mono">${UI.esc(c.fecha_compra)}</td>
                    <td>${UI.esc(c.proveedor_nombre)}<br><small class="mono text-muted">RUC ${UI.esc(c.proveedor_ruc)}</small></td>
                    <td class="mono">${UI.esc(c.comprobante_proveedor)}</td>
                    <td class="text-right mono">${c.total_items}</td>
                    <td class="text-right mono"><strong>${UI.moneda(c.total)}</strong></td>
                    <td>${UI.esc(c.usuario_nombre)}</td>
                  </tr>
                `).join('') : '<tr><td colspan="6" class="text-center text-muted">Sin compras registradas.</td></tr>'}
              </tbody>
            </table>
          </div>
        </div>
      `;

      const tbody = document.getElementById('compra-lineas-body');
      const totalTxt = document.getElementById('compra-total-txt');

      function drawLineas() {
        let total = 0;
        tbody.innerHTML = lineas.map((ln, idx) => {
          const sub = Math.round((Number(ln.cantidad || 0) * Number(ln.costo_unitario || 0)) * 100) / 100;
          total = Math.round((total + sub) * 100) / 100;
          return `
            <tr>
              <td>
                <select class="form-control cp-prod" data-idx="${idx}">${prodOpts}</select>
              </td>
              <td style="width:120px;">
                <input type="number" min="1" step="1" class="form-control mono cp-cant" data-idx="${idx}" value="${ln.cantidad}" required>
              </td>
              <td style="width:140px;">
                <input type="number" min="0.01" step="0.01" class="form-control mono cp-costo" data-idx="${idx}" value="${Number(ln.costo_unitario).toFixed(2)}" required>
              </td>
              <td class="text-right mono" style="vertical-align:middle;"><strong class="cp-sub" data-idx="${idx}">${UI.moneda(sub)}</strong></td>
              <td style="width:60px;">
                <button type="button" class="btn btn-outline btn-sm cp-del" data-idx="${idx}" ${lineas.length === 1 ? 'disabled' : ''}>✕</button>
              </td>
            </tr>
          `;
        }).join('');

        lineas.forEach((ln, idx) => {
          const sel = tbody.querySelector(`.cp-prod[data-idx="${idx}"]`);
          if (sel && ln.producto_id) sel.value = String(ln.producto_id);
        });
        totalTxt.textContent = UI.moneda(total);

        tbody.querySelectorAll('.cp-prod').forEach((s) => s.addEventListener('change', () => {
          lineas[Number(s.dataset.idx)].producto_id = Number(s.value);
        }));
        tbody.querySelectorAll('.cp-cant').forEach((inp) => inp.addEventListener('input', () => {
          const i = Number(inp.dataset.idx);
          lineas[i].cantidad = Number(inp.value || 0);
          recalcTotal();
        }));
        tbody.querySelectorAll('.cp-costo').forEach((inp) => inp.addEventListener('input', () => {
          const i = Number(inp.dataset.idx);
          lineas[i].costo_unitario = Number(inp.value || 0);
          recalcTotal();
        }));
        tbody.querySelectorAll('.cp-del').forEach((btn) => btn.addEventListener('click', () => {
          lineas.splice(Number(btn.dataset.idx), 1);
          drawLineas();
        }));
      }

      function recalcTotal() {
        let total = 0;
        lineas.forEach((ln, idx) => {
          const sub = Math.round((Number(ln.cantidad || 0) * Number(ln.costo_unitario || 0)) * 100) / 100;
          total = Math.round((total + sub) * 100) / 100;
          const el = tbody.querySelector(`.cp-sub[data-idx="${idx}"]`);
          if (el) el.textContent = UI.moneda(sub);
        });
        totalTxt.textContent = UI.moneda(total);
      }

      drawLineas();

      document.getElementById('btn-add-linea-compra').addEventListener('click', () => {
        lineas.push({ producto_id: data.productos[0]?.id || '', cantidad: 1, costo_unitario: 10.00 });
        drawLineas();
      });

      document.getElementById('form-compra-tienda').addEventListener('submit', async (e) => {
        e.preventDefault();
        const ruc = document.getElementById('cp-ruc').value.trim();
        if (!Validators.validarRuc(ruc)) {
          UI.toast('RUC inválido (debe tener 11 dígitos y dígito verificador SUNAT válido).', 'warning');
          return;
        }
        const btn = document.getElementById('btn-save-compra');
        await Api.withLock(btn, async () => {
          try {
            const res = await Api.post('api/tienda/compras', {
              proveedor_ruc: ruc,
              proveedor_nombre: document.getElementById('cp-nom').value.trim(),
              comprobante_proveedor: document.getElementById('cp-comp').value.trim(),
              fecha_compra: document.getElementById('cp-fecha').value,
              items: lineas.map((l) => ({
                producto_id: Number(l.producto_id),
                cantidad: Number(l.cantidad),
                costo_unitario: Number(l.costo_unitario)
              }))
            });
            UI.toast(`Compra registrada (${UI.moneda(res.data.total)}). Inventario actualizado.`);
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    function renderAjuste(body, data) {
      const prodOpts = data.productos
        .map((p) => `<option value="${p.id}">${UI.esc(p.codigo)} - ${UI.esc(p.nombre)} (Stock actual: ${p.stock_actual})</option>`)
        .join('');

      body.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">${Icons.get('sliders', 20)}Ajuste Manual de Stock de Tienda (Solo Admin)</h2>
          </div>
          <form id="form-ajuste-tienda">
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label" for="aj-prod">Producto</label>
                <select id="aj-prod" class="form-control">${prodOpts}</select>
              </div>
              <div class="form-group">
                <label class="form-label" for="aj-cant">Cantidad con signo (+ entrada / - salida)</label>
                <input id="aj-cant" type="number" step="1" class="form-control mono" placeholder="Ej. -2 o +5" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="aj-motivo">Motivo del ajuste (obligatorio, mínimo 10 caracteres)</label>
              <input id="aj-motivo" type="text" class="form-control" minlength="10" maxlength="255" placeholder="Ej. Merma por envase dañado en almacén" required>
            </div>
            <button type="submit" id="btn-save-ajuste" class="btn btn-primary">Registrar Ajuste en Kardex</button>
          </form>
        </div>
      `;

      document.getElementById('form-ajuste-tienda').addEventListener('submit', async (e) => {
        e.preventDefault();
        const cant = Number(document.getElementById('aj-cant').value || 0);
        const motivo = document.getElementById('aj-motivo').value.trim();
        if (!Number.isInteger(cant) || cant === 0) {
          UI.toast('Ingrese una cantidad entera distinta de cero.', 'warning');
          return;
        }
        if (motivo.length < 10) {
          UI.toast('El motivo debe tener al menos 10 caracteres.', 'warning');
          return;
        }

        const btn = document.getElementById('btn-save-ajuste');
        await Api.withLock(btn, async () => {
          try {
            const res = await Api.post('api/tienda/ajuste', {
              producto_id: Number(document.getElementById('aj-prod').value),
              cantidad: cant,
              motivo
            });
            UI.toast(`Ajuste aplicado en ${res.data.codigo}. Nuevo stock: ${res.data.stock_actual}.`);
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    function renderKardex(body, data, kxData) {
      const cons = kxData.consistencia || { todo_consistente: true, productos: [] };
      const prodOpts = (data.productos || [])
        .map((p) => `<option value="${p.id}" ${String(p.id) === String(kardexFiltros.producto_id) ? 'selected' : ''}>${UI.esc(p.codigo)} - ${UI.esc(p.nombre)}</option>`)
        .join('');

      body.innerHTML = `
        <div class="alert ${cons.todo_consistente ? 'alert-success' : 'alert-danger'}" style="justify-content:space-between; align-items:center; flex-wrap:wrap;">
          <div style="display:flex; align-items:center; gap:0.5rem;">
            ${Icons.get(cons.todo_consistente ? 'checkCircle' : 'alert', 18)}
            <span>
              <strong>Estado del Kardex de Tienda:</strong>
              ${cons.todo_consistente
                ? 'Todos los productos son consistentes (suma del kardex = stock_actual).'
                : 'Se detectaron inconsistencias entre el kardex y stock_actual.'}
            </span>
          </div>
          <span class="badge ${cons.todo_consistente ? 'badge-success' : 'badge-danger'}">
            ${cons.todo_consistente ? 'Kardex consistente' : 'Kardex inconsistente'}
          </span>
        </div>

        <div class="card">
          <div class="card-header">
            <h2 class="card-title">${Icons.get('inbox', 20)}Kardex de Productos de Tienda</h2>
          </div>

          <form id="f-kx-tienda" class="toolbar" style="margin-bottom:1rem;">
            <div class="form-group" style="margin:0;">
              <label class="form-label" for="kxt-prod">Producto</label>
              <select id="kxt-prod" class="form-control">
                <option value="">Todos los productos</option>
                ${prodOpts}
              </select>
            </div>
            <button type="submit" class="btn btn-primary">Filtrar</button>
          </form>

          <div class="table-wrap" style="margin-bottom:1rem;">
            <table class="table">
              <thead><tr><th>Código</th><th>Producto</th><th class="text-right">Stock Actual</th><th class="text-right">Suma Kardex</th><th>Estado</th></tr></thead>
              <tbody>
                ${(cons.productos || []).map((p) => `
                  <tr>
                    <td class="mono"><strong>${UI.esc(p.codigo)}</strong></td>
                    <td>${UI.esc(p.nombre)}</td>
                    <td class="text-right mono">${p.stock_actual}</td>
                    <td class="text-right mono">${p.suma_kardex}</td>
                    <td><span class="badge ${p.consistente ? 'badge-success' : 'badge-danger'}">${p.consistente ? 'consistente' : 'inconsistente'}</span></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>

          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Fecha / Hora</th>
                  <th>Producto</th>
                  <th>Tipo</th>
                  <th>Referencia</th>
                  <th class="text-right">Entrada (+)</th>
                  <th class="text-right">Salida (-)</th>
                  <th class="text-right">Saldo</th>
                  <th>Usuario</th>
                </tr>
              </thead>
              <tbody>
                ${(kxData.movimientos || []).length ? kxData.movimientos.map((m) => {
                  const cant = Number(m.cantidad || 0);
                  const esEntrada = cant > 0;
                  const refTxt = m.referencia_tabla
                    ? `${m.referencia_tabla}${m.referencia_id ? ` #${m.referencia_id}` : ''}`
                    : '-';
                  const badgeCls = TIPO_BADGE[m.tipo] || 'badge-neutral';
                  return `
                    <tr>
                      <td class="mono">${UI.esc(m.fecha_hora)}</td>
                      <td>
                        <strong class="mono">${UI.esc(m.producto_codigo)}</strong>
                        <br><small class="text-muted">${UI.esc(m.producto_nombre)}</small>
                      </td>
                      <td><span class="badge ${badgeCls}">${UI.esc(m.tipo)}</span></td>
                      <td>
                        <span class="mono">${UI.esc(refTxt)}</span>
                        ${m.costo_unitario !== null ? `<br><small class="mono text-muted">Costo: ${UI.moneda(m.costo_unitario)}</small>` : ''}
                        ${m.motivo ? `<br><small class="text-muted">${UI.esc(m.motivo)}</small>` : ''}
                      </td>
                      <td class="text-right mono" style="color:var(--color-success); font-weight:700;">${esEntrada ? `+${cant}` : '-'}</td>
                      <td class="text-right mono" style="color:var(--color-danger); font-weight:700;">${!esEntrada ? `-${Math.abs(cant)}` : '-'}</td>
                      <td class="text-right mono"><strong>${m.stock_resultante}</strong></td>
                      <td>${UI.esc(m.usuario_nombre)}</td>
                    </tr>
                  `;
                }).join('') : '<tr><td colspan="8" class="text-center text-muted">Sin movimientos registrados.</td></tr>'}
              </tbody>
            </table>
          </div>
        </div>
      `;

      document.getElementById('f-kx-tienda').addEventListener('submit', (e) => {
        e.preventDefault();
        kardexFiltros.producto_id = document.getElementById('kxt-prod').value;
        load();
      });
    }

    await load();
  }

  return { render };
})();
