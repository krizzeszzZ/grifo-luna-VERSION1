# Modelo Entidad-Relación y Retos de Diseño — GRIFO LUNA

## 1. Diagrama Entidad-Relación (Mermaid)

```mermaid
erDiagram
    ROLES ||--o{ USUARIOS : tiene
    TIPOS_DOCUMENTO ||--o{ CLIENTES : identifica
    COMBUSTIBLES ||--o{ PRECIOS_COMBUSTIBLE : historial
    COMBUSTIBLES ||--o{ TANQUES : almacena
    TANQUES ||--o{ MOVIMIENTOS_TANQUE : kardex
    TANQUES ||--o{ RECEPCIONES : recibe
    TANQUES ||--o{ VARILLAJES_TURNO : varilla_cierre
    SURTIDORES ||--o{ MANGUERAS : contiene
    TANQUES ||--o{ MANGUERAS : alimenta
    COMBUSTIBLES ||--o{ MANGUERAS : expende

    USUARIOS ||--o{ TURNOS : supervisa
    TURNOS ||--o{ TURNO_GRIFEROS : asigna
    USUARIOS ||--o{ TURNO_GRIFEROS : atiende
    SURTIDORES ||--o{ TURNO_GRIFEROS : operado_en
    TURNOS ||--o{ LECTURAS : registra
    MANGUERAS ||--o{ LECTURAS : mide
    TURNOS ||--o{ VARILLAJES_TURNO : mide_tanques
    TURNOS ||--o{ ARQUEOS_CAJA : cuadra
    USUARIOS ||--o{ ARQUEOS_CAJA : declara

    CLIENTES ||--|| CLIENTES_CREDITO : habilita
    CLIENTES_CREDITO ||--o{ PLACAS_AUTORIZADAS : autoriza
    CLIENTES_CREDITO ||--o{ VALES : acumula
    CLIENTES_CREDITO ||--o{ PAGOS_CREDITO : abona
    PLACAS_AUTORIZADAS ||--o{ VALES : consume
    TURNOS ||--o{ VALES : emite

    SERIES_COMPROBANTE ||--o{ COMPROBANTES : numera
    CLIENTES ||--o{ COMPROBANTES : recibe
    COMPROBANTES ||--o| NOTAS_CREDITO : anulada_por
    COMPROBANTES ||--o{ VALES : factura_quincena
    COMPROBANTES ||--o{ PAGOS_CREDITO : recibe_pago

    TURNOS ||--o{ DESPACHOS : agrupa
    MANGUERAS ||--o{ DESPACHOS : despacha
    PRECIOS_COMBUSTIBLE ||--o{ DESPACHOS : aplica_tarifa
    COMPROBANTES ||--o| DESPACHOS : sustenta
    VALES ||--o| DESPACHOS : respalda

    TIPOS_AFECTACION_IGV ||--o{ PRODUCTOS_TIENDA : grava
    PRODUCTOS_TIENDA ||--o{ MOVIMIENTOS_TIENDA : kardex
    COMPRAS_TIENDA ||--|{ DETALLE_COMPRAS_TIENDA : detalla
    PRODUCTOS_TIENDA ||--o{ DETALLE_COMPRAS_TIENDA : ingresa
    TURNOS ||--o{ VENTAS_TIENDA : registra
    VENTAS_TIENDA ||--|{ DETALLE_VENTAS_TIENDA : detalla
    PRODUCTOS_TIENDA ||--o{ DETALLE_VENTAS_TIENDA : vende
    COMPROBANTES ||--o| VENTAS_TIENDA : sustenta
```

---

## 2. Respuestas a los Retos de Diseño

### Reto 1: ¿Por qué el precio no puede vivir solo como columna en la tabla `combustibles`?
Si el precio se guardara únicamente en `combustibles.precio_actual` y se sobrescribiera al subir o bajar la tarifa, ocurrirían tres fallas graves:
1. **Pérdida de integridad histórica:** Los reportes, auditorías y reimpresiones de ventas pasadas mostrarían montos recalculados con el precio nuevo en vez del precio real al que se vendió en ese instante.
2. **Inconsistencia tributaria SUNAT:** Un despacho ya facturado o un vale pendiente de facturación quincenal no puede cambiar retroactivamente de precio unitario ni de base imponible.
3. **Imposibilidad de programar vigencias:** Con la tabla `precios_combustible(combustible_id, precio_galon, vigente_desde)`, cada actualización inserta un nuevo registro inmutable (sin fechas pasadas ni sobrescritura), mientras el IGV vigente se toma del parámetro global `parametros_sistema.tipo_afectacion_igv_defecto` y `despachos` almacena la instantánea de `precio_combustible_id`, `precio_unitario`, `tipo_afectacion_id` y `tasa_igv` aplicada al momento exacto de la venta.

### Reto 2: ¿Cómo se cuadra un turno si un grifero atendió dos surtidores?
El sistema separa explícitamente el **cuadre físico de combustible** del **cuadre financiero de dinero**:
- **Cuadre físico (por turno y manguera):** La tabla `lecturas` registra `contometro_inicial` y `contometro_final` por cada manguera (`galones_contometro = final - inicial`), comparándolo contra la suma de `despachos` realizados en esa manguera dentro del turno (`diferencia_galones`). Esto no depende de cuántos surtidores haya atendido cada persona.
- **Asignación múltiple:** La tabla puente `turno_griferos` tiene restricción `UNIQUE(turno_id, grifero_id, surtidor_id)`, permitiendo que un mismo grifero sea asignado a `SURT-01` y `SURT-02` simultáneamente.
- **Cuadre financiero (por grifero):** Cada despacho guarda `grifero_id`. Al cerrar el turno, `arqueos_caja` consolida todo lo vendido por ese `grifero_id` across todos los surtidores que atendió (`efectivo_sistema`, `tarjetas_sistema`, `vales_sistema`) y lo compara contra lo declarado por el grifero, registrando cualquier faltante o sobrante a su nombre.

### Reto 3: ¿Qué pasa con el inventario si el contómetro dice 500 galones pero los despachos suman 492?
Esa diferencia de **8 galones** indica que salieron físicamente 500 galones de la manguera (por ejemplo, despachos no digitados en caja, pruebas de calibración o fuga), mientras que los despachos registrados solo descontaron 492. **El sistema SÍ ajusta automáticamente el stock del tanque al cerrar el turno**, en una única transacción atómica, siguiendo dos etapas en `TurnoModel::cerrarTurno` y `TanqueModel::aplicarMovimiento`:
1. **Ajuste automático por contómetro (`AJUSTE_CONTOMETRO`):** Al ingresar el `contometro_final` de cada manguera, `TurnoModel::cerrarTurno` calcula `diferencia = galones_despachados - galones_contometro` (`492 - 500 = -8.000`), atribuye la diferencia en `lecturas.grifero_responsable_id` al grifero asignado al surtidor en `turno_griferos` e invoca a `TanqueModel::aplicarMovimiento()` con signo `-8.000` (referencia `lecturas.id`). El stock del tanque baja automáticamente esos 8 galones para reflejar la verdad física del contómetro sin alterar retroactivamente los despachos emitidos.
2. **Conciliación por varillaje de cierre (`AJUSTE_VARILLAJE`):** Una vez aplicados todos los ajustes por contómetro, `TurnoModel::cerrarTurno` lee el `stock_actual` resultante de cada tanque activo, lo compara contra la medición física ingresada en `varillajes_turno` y, si existe diferencia (`stock_medido - stock_sistema != 0`), ejecuta otro movimiento automático `AJUSTE_VARILLAJE` mediante `TanqueModel::aplicarMovimiento()` (referencia `varillajes_turno.id`). Si cualquiera de los ajustes fallara (por ejemplo, stock negativo), toda la transacción se revierte y el turno permanece abierto.

### Decisión de Diseño (Reto 4): Anulación de comprobantes con Nota de Crédito vs. inventario físico de tanques
Cuando se anula una boleta o factura emitida por un despacho de combustible (`ComprobanteModel::anularConNotaCredito`), **los galones del despacho NO retornan al tanque** (`tanques.stock_actual` ni `movimientos_tanque`):
- **Razón física y OSINERGMIN:** La nota de crédito corrige el aspecto tributario/financiero (emisión de comprobante erróneo, cambio de datos del cliente, etc.), pero el combustible ya salió físicamente por la manguera y quedó registrado en el contómetro del surtidor.
- **Consistencia contable y operativa:** El monto del comprobante `ANULADO` deja de sumarse en los indicadores de ventas del Dashboard y en el arqueo en soles de los turnos aún abiertos (mientras que los arqueos ya cerrados se conservan inmutables), y el inventario físico en tanques y contómetros permanece cuadrado con la salida real del combustible.

### Decisión de Diseño (Reto 5): ¿Por qué se mantiene `stock_actual` si existe el kardex (`movimientos_tanque` / `movimientos_tienda`)?
1. **`stock_actual` actúa como caché de saldo en tiempo real:** Consultar y bloquear con `SELECT ... FOR UPDATE` un solo registro en `tanques` o `productos_tienda` durante cada despacho o venta garantiza respuesta O(1) y evita recalcular `SUM(...)` sobre miles de movimientos en cada transacción concurrente.
2. **El kardex es la fuente de verdad auditable:** Ninguna operación de venta, compra, recepción, cierre o ajuste puede modificar `stock_actual` directamente; todo cambio pasa exclusivamente por `TanqueModel::aplicarMovimiento()` o `TiendaModel::aplicarMovimiento()` dentro de la misma transacción ACID, actualizando el saldo cacheado e insertando el movimiento inmutable de forma atómica.
3. **Verificación permanente (`verificarConsistencia`):** Tanto `TanqueModel::verificarConsistencia()` como `TiendaModel::verificarConsistencia()` comparan en todo momento `SUM(movimientos)` contra `stock_actual` para demostrar matemáticamente la integridad del inventario ante cualquier auditoría de OSINERGMIN o gerencia.
