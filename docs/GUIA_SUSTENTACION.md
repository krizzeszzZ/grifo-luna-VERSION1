# Guía Rápida de Sustentación — GRIFO LUNA (Caso 3)

Referencia directa para ubicar en segundos cada regla de negocio, regla común y reto de diseño en el código fuente.

---

## 1. Las 9 Reglas de Negocio del Caso 3

| # | Regla de Negocio | Archivo | Función / Método | Explicación breve |
|---|---|---|---|---|
| 1 | **Control físico de tanques sin stock negativo y con kardex auditable** | `models/TanqueModel.php` | `aplicarMovimiento()` | Bloquea el tanque con `FOR UPDATE`, valida `0 <= stock <= capacidad`, actualiza `tanques.stock_actual` e inserta en `movimientos_tanque`. |
| 2 | **Precios históricos inmutables con fecha/hora de vigencia** | `models/PrecioModel.php` | `crear()`, `obtenerVigenteEnMomento()` | Exige vigencia no pasada (tolerancia 5 min) ni `<=` a la última registrada y siempre inserta una nueva fila sin `UPDATE`/`DELETE`. |
| 3 | **Recepción de cisternas por varillaje (merma/sobrante)** | `models/RecepcionModel.php` | `registrar()` | Calcula `galones_medidos = varillaje_final - varillaje_inicial`, compara contra `galones_guia` y suma stock en kardex (`RECEPCION`). |
| 4 | **Cierre de turno con contómetros, varillaje obligatorio y ajuste automático** | `models/TurnoModel.php` | `cerrarTurno()` | En una transacción aplica `AJUSTE_CONTOMETRO` (`despachados - contometro`), registra `varillajes_turno`, aplica `AJUSTE_VARILLAJE` y atribuye al grifero responsable. |
| 5 | **Atribución de despachos al grifero asignado y arqueo por grifero** | `models/DespachoModel.php` | `resolverYValidarGrifero()` | Fuerza el ID de sesión para rol `grifero`, exige `grifero_id` para `supervisor`/`admin` y valida `(turno_id, grifero_id, surtidor_id)` en `turno_griferos`. |
| 6 | **Cálculo galones ↔ soles con tarifa vigente y desglose IGV** | `models/DespachoModel.php` | `registrar()` | Toma el precio vigente del instante, calcula monto/galones a 3 decimales y desglosa `valor_venta`, `igv` y `total` con `SunatHelper::desglosarDesdeTotal()`. |
| 7 | **Crédito corporativo por placa, límite y bloqueo por morosidad** | `models/DespachoModel.php`, `models/CreditoModel.php` | `registrar()`, `buscarAutorizacionPorPlaca()` | Valida placa autorizada, verifica ausencia de facturas vencidas sin pagar (`fecha_vencimiento < CURDATE()`) y controla `(saldo_actual + total) <= limite_credito`. |
| 8 | **Facturación quincenal agrupada y cobranza con abonos** | `models/ValeModel.php`, `models/CreditoModel.php` | `facturarQuincena()`, `registrarPago()` | Emite una factura quincenal con `fecha_vencimiento` sin liberar deuda y descuenta `saldo_actual` solo al registrar pagos en `pagos_credito` (`PARCIAL`/`PAGADO`). |
| 9 | **Minimarket / Tienda con kardex, compras, ajustes y devolución NC** | `models/TiendaModel.php`, `models/ComprobanteModel.php` | `aplicarMovimiento()`, `registrarCompra()`, `registrarAjuste()`, `anularConNotaCredito()` | Registra `STOCK_INICIAL`, `COMPRA`, `VENTA`, `AJUSTE` (solo admin con motivo >= 10 chars) y reposición `DEVOLUCION_NC` al anular boleta/factura de tienda. |

---

## 2. Las 5 Reglas Comunes

| # | Regla Común | Archivo | Función / Método | Explicación breve |
|---|---|---|---|---|
| 1 | **Emisión estricta SUNAT (Boleta vs. Factura, sin ticket interno, regla S/ 700)** | `models/ComprobanteModel.php`, `models/DespachoModel.php`, `models/TiendaModel.php` | `generarEnTransaccion()`, `registrar()`, `registrarVenta()` | Exige `BOLETA` (DNI/CE/PAS; si `>= monto_boleta_identificacion` exige cliente identificado) o `FACTURA` (RUC válido + placa), rechazando `NINGUNO`. |
| 2 | **Correlativos sin saltos, RUC Módulo 11 y anulación solo vía Nota de Crédito** | `models/ComprobanteModel.php`, `helpers/Validator.php` | `generarEnTransaccion()`, `anularConNotaCredito()`, `validarRuc()` | Reserva serie con `FOR UPDATE`, valida RUC con dígito verificador SUNAT y anula únicamente generando Nota de Crédito (`BC01`/`FC01`), bloqueando facturas con pagos. |
| 3 | **Seguridad RBAC, CSRF, PDO preparado y auditoría** | `controllers/BaseController.php`, `models/AuditoriaModel.php` | `requireRoles()`, `requireCsrf()`, `registrar()` | Valida rol e identidad de sesión en cada endpoint, verifica token CSRF en `POST`, usa sentencias PDO preparadas y audita cada acción crítica. |
| 4 | **Trazabilidad total de stock y dinero con usuario, fecha y hora** | `models/TanqueModel.php`, `models/TiendaModel.php`, `models/CreditoModel.php` | `aplicarMovimiento()`, `registrarPago()` | Toda entrada/salida física (`movimientos_tanque`, `movimientos_tienda`) o abono (`pagos_credito`) guarda `usuario_id` y fecha/hora dentro de la transacción. |
| 5 | **Parametrización global del IGV (Gravado vs. Exonerado Amazonía)** | `models/ParametroModel.php`, `helpers/SunatHelper.php` | `obtenerAfectacionPorDefecto()`, `resolverAfectacion()`, `desglosarDesdeTotal()` | Lee `tipo_afectacion_igv_defecto` desde BD (`tipos_afectacion_igv`), calcula `valor_venta` e `igv` dinámicamente sin porcentajes fijos y congela la tasa en cada venta. |

---

## 3. Los 3 Retos de Diseño (Respuesta Corta)

1. **¿Por qué el precio no puede vivir solo como columna en `combustibles`?**
   Porque sobrescribirlo rompería la integridad histórica de despachos pasados, alteraría comprobantes SUNAT o vales pendientes de facturar e impediría programar vigencias futuras. Por eso `precios_combustible` es inmutable (`combustible_id`, `precio_galon`, `vigente_desde`) y `despachos` guarda la instantánea (`precio_combustible_id`, `precio_unitario`, `tipo_afectacion_id`, `tasa_igv`).
2. **¿Cómo se cuadra un turno si un grifero atendió dos surtidores?**
   Se separa el cuadre físico del financiero: `lecturas` cuadra galones por cada manguera (`contometro_final - contometro_inicial` vs. `despachos`), `turno_griferos` (`UNIQUE(turno_id, grifero_id, surtidor_id)`) permite asignar varios surtidores a un mismo grifero, y `arqueos_caja` consolida todo el dinero vendido por `grifero_id` sumando los surtidores que atendió.
3. **¿Qué pasa con el inventario si el contómetro dice 500 galones pero los despachos suman 492?**
   Al cerrar el turno, `TurnoModel::cerrarTurno()` y `TanqueModel::aplicarMovimiento()` ajustan automáticamente el tanque en una única transacción: primero aplican `AJUSTE_CONTOMETRO` por `492 - 500 = -8.000` galones (atribuyendo la diferencia en `lecturas.grifero_responsable_id`), luego leen el stock resultante y aplican `AJUSTE_VARILLAJE` según la medición física de `varillajes_turno`.
