# Modelo Entidad-Relación y Retos de Diseño — GRIFO LUNA

## 1. Diagrama Entidad-Relación (Mermaid)

```mermaid
erDiagram
    ROLES ||--o{ USUARIOS : tiene
    TIPOS_DOCUMENTO ||--o{ CLIENTES : identifica
    COMBUSTIBLES ||--o{ PRECIOS_COMBUSTIBLE : historial
    TIPOS_AFECTACION_IGV ||--o{ PRECIOS_COMBUSTIBLE : grava
    COMBUSTIBLES ||--o{ TANQUES : almacena
    TANQUES ||--o{ RECEPCIONES : recibe
    SURTIDORES ||--o{ MANGUERAS : contiene
    TANQUES ||--o{ MANGUERAS : alimenta
    COMBUSTIBLES ||--o{ MANGUERAS : expende

    USUARIOS ||--o{ TURNOS : supervisa
    TURNOS ||--o{ TURNO_GRIFEROS : asigna
    USUARIOS ||--o{ TURNO_GRIFEROS : atiende
    SURTIDORES ||--o{ TURNO_GRIFEROS : operado_en
    TURNOS ||--o{ LECTURAS : registra
    MANGUERAS ||--o{ LECTURAS : mide
    TURNOS ||--o{ ARQUEOS_CAJA : cuadra
    USUARIOS ||--o{ ARQUEOS_CAJA : declara

    CLIENTES ||--|| CLIENTES_CREDITO : habilita
    CLIENTES_CREDITO ||--o{ PLACAS_AUTORIZADAS : autoriza
    CLIENTES_CREDITO ||--o{ VALES : acumula
    PLACAS_AUTORIZADAS ||--o{ VALES : consume
    TURNOS ||--o{ VALES : emite

    SERIES_COMPROBANTE ||--o{ COMPROBANTES : numera
    CLIENTES ||--o{ COMPROBANTES : recibe
    COMPROBANTES ||--o| NOTAS_CREDITO : anulada_por
    COMPROBANTES ||--o{ VALES : factura_quincena

    TURNOS ||--o{ DESPACHOS : agrupa
    MANGUERAS ||--o{ DESPACHOS : despacha
    PRECIOS_COMBUSTIBLE ||--o{ DESPACHOS : aplica_tarifa
    COMPROBANTES ||--o| DESPACHOS : sustenta
    VALES ||--o| DESPACHOS : respalda

    TIPOS_AFECTACION_IGV ||--o{ PRODUCTOS_TIENDA : grava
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
3. **Imposibilidad de programar vigencias:** Con la tabla `precios_combustible(combustible_id, precio_galon, tipo_afectacion_id, vigente_desde)`, cada actualización inserta un nuevo registro inmutable, y `despachos` almacena tanto la llave `precio_combustible_id` como la instantánea `precio_unitario` aplicada al momento exacto de la venta.

### Reto 2: ¿Cómo se cuadra un turno si un grifero atendió dos surtidores?
El sistema separa explícitamente el **cuadre físico de combustible** del **cuadre financiero de dinero**:
- **Cuadre físico (por turno y manguera):** La tabla `lecturas` registra `contometro_inicial` y `contometro_final` por cada manguera (`galones_contometro = final - inicial`), comparándolo contra la suma de `despachos` realizados en esa manguera dentro del turno (`diferencia_galones`). Esto no depende de cuántos surtidores haya atendido cada persona.
- **Asignación múltiple:** La tabla puente `turno_griferos` tiene restricción `UNIQUE(turno_id, grifero_id, surtidor_id)`, permitiendo que un mismo grifero sea asignado a `SURT-01` y `SURT-02` simultáneamente.
- **Cuadre financiero (por grifero):** Cada despacho guarda `grifero_id`. Al cerrar el turno, `arqueos_caja` consolida todo lo vendido por ese `grifero_id` across todos los surtidores que atendió (`efectivo_sistema`, `tarjetas_sistema`, `vales_sistema`) y lo compara contra lo declarado por el grifero, registrando cualquier faltante o sobrante a su nombre.

### Reto 3: ¿Qué pasa con el inventario si el contómetro dice 500 galones pero los despachos suman 492?
Esa diferencia de **8 galones** indica que salieron físicamente 500 galones de la manguera (por ejemplo, despachos no digitados en caja, pruebas de calibración o fuga), mientras que el sistema solo descontó 492 al registrar los despachos:
1. Al cerrar el turno, el supervisor ingresa el `contometro_final` real observado en el surtidor (500 gln de diferencia).
2. El sistema guarda `galones_contometro = 500.000`, `galones_despachados = 492.000` y reporta `diferencia_galones = -8.000` (faltante en despachos frente al medidor físico) tanto en el detalle del turno como en el indicador 4 del Dashboard.
3. En lugar de alterar retroactivamente despachos cerrados o borrar el movimiento, la diferencia queda auditada y permite al supervisor/administrador emitir un ajuste de inventario o verificar en el siguiente varillaje físico del tanque (medición directa con wincha en `recepciones` / inspección) para conciliar el stock real del tanque sin ocultar la merma ni el faltante.
