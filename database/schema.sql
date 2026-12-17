-- ============================================================================
-- GRIFO LUNA S.A.C. - Estación de Servicio Jacintillo (Leoncio Prado, Huánuco)
-- Esquema de Base de Datos MySQL 8.x / MariaDB 10.4+ (InnoDB, utf8mb4)
-- Ejecutar sobre la base de datos seleccionada (en local o phpMyAdmin cPanel)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '-05:00';
SET FOREIGN_KEY_CHECKS = 0;

-- Limpieza ordenada para ejecución limpia desde cero
DROP TABLE IF EXISTS auditoria;
DROP TABLE IF EXISTS arqueos_caja;
DROP TABLE IF EXISTS varillajes_turno;
DROP TABLE IF EXISTS movimientos_tienda;
DROP TABLE IF EXISTS detalle_compras_tienda;
DROP TABLE IF EXISTS compras_tienda;
DROP TABLE IF EXISTS detalle_ventas_tienda;
DROP TABLE IF EXISTS ventas_tienda;
DROP TABLE IF EXISTS productos_tienda;
DROP TABLE IF EXISTS despachos;
DROP TABLE IF EXISTS vales;
DROP TABLE IF EXISTS pagos_credito;
DROP TABLE IF EXISTS notas_credito;
DROP TABLE IF EXISTS comprobantes;
DROP TABLE IF EXISTS series_comprobante;
DROP TABLE IF EXISTS placas_autorizadas;
DROP TABLE IF EXISTS clientes_credito;
DROP TABLE IF EXISTS lecturas;
DROP TABLE IF EXISTS turno_griferos;
DROP TABLE IF EXISTS turnos;
DROP TABLE IF EXISTS recepciones;
DROP TABLE IF EXISTS movimientos_tanque;
DROP TABLE IF EXISTS mangueras;
DROP TABLE IF EXISTS surtidores;
DROP TABLE IF EXISTS tanques;
DROP TABLE IF EXISTS precios_combustible;
DROP TABLE IF EXISTS combustibles;
DROP TABLE IF EXISTS parametros_sistema;
DROP TABLE IF EXISTS tipos_afectacion_igv;
DROP TABLE IF EXISTS clientes;
DROP TABLE IF EXISTS tipos_documento;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS roles;

-- ----------------------------------------------------------------------------
-- 1. Seguridad: Roles y Usuarios
-- ----------------------------------------------------------------------------
CREATE TABLE roles (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(60) NOT NULL,
    descripcion VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rol_id TINYINT UNSIGNED NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(120) NOT NULL,
    dni CHAR(8) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_login DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (rol_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Catálogos SUNAT y Parámetros del Sistema
-- ----------------------------------------------------------------------------
CREATE TABLE tipos_documento (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo CHAR(1) NOT NULL UNIQUE COMMENT 'Catálogo 06 SUNAT: 1=DNI, 4=CE, 6=RUC, 7=Pasaporte',
    nombre VARCHAR(60) NOT NULL,
    abreviatura VARCHAR(15) NOT NULL,
    longitud_min TINYINT UNSIGNED NOT NULL DEFAULT 8,
    longitud_max TINYINT UNSIGNED NOT NULL DEFAULT 12
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tipos_afectacion_igv (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_sunat CHAR(2) NOT NULL UNIQUE COMMENT 'Catálogo 07 SUNAT: 10=Gravado, 20=Exonerado, 30=Inafecto',
    nombre VARCHAR(100) NOT NULL,
    porcentaje_igv DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    es_gravado TINYINT(1) NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parametros_sistema (
    clave VARCHAR(60) PRIMARY KEY,
    valor VARCHAR(255) NOT NULL,
    descripcion VARCHAR(255) NOT NULL,
    tipo ENUM('TEXTO','NUMERO','BOOLEANO','ENTERO') NOT NULL DEFAULT 'TEXTO',
    usuario_id INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_parametros_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo_documento_id TINYINT UNSIGNED NOT NULL,
    numero_documento VARCHAR(15) NOT NULL,
    razon_social_nombre VARCHAR(160) NOT NULL,
    direccion VARCHAR(220) NULL,
    telefono VARCHAR(20) NULL,
    email VARCHAR(120) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cliente_doc (tipo_documento_id, numero_documento),
    INDEX idx_cliente_nombre (razon_social_nombre),
    CONSTRAINT fk_clientes_tipodoc FOREIGN KEY (tipo_documento_id) REFERENCES tipos_documento(id),
    CONSTRAINT fk_clientes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Combustibles, Precios Históricos, Tanques, Surtidores y Mangueras
-- ----------------------------------------------------------------------------
CREATE TABLE combustibles (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(60) NOT NULL,
    unidad VARCHAR(10) NOT NULL DEFAULT 'GLN',
    color_hex CHAR(7) NOT NULL DEFAULT '#1E3A8A',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE precios_combustible (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    combustible_id TINYINT UNSIGNED NOT NULL,
    precio_galon DECIMAL(10,3) NOT NULL,
    vigente_desde DATETIME NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_precio_vigencia (combustible_id, vigente_desde),
    CONSTRAINT chk_precio_positivo CHECK (precio_galon > 0),
    CONSTRAINT fk_precios_combustible FOREIGN KEY (combustible_id) REFERENCES combustibles(id),
    CONSTRAINT fk_precios_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tanques (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    combustible_id TINYINT UNSIGNED NOT NULL,
    capacidad_galones DECIMAL(12,3) NOT NULL,
    stock_actual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    alerta_minima_pct DECIMAL(5,2) NOT NULL DEFAULT 20.00,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_tanque_capacidad CHECK (capacidad_galones > 0),
    CONSTRAINT chk_tanque_stock_no_negativo CHECK (stock_actual >= 0),
    CONSTRAINT chk_tanque_stock_maximo CHECK (stock_actual <= capacidad_galones),
    CONSTRAINT fk_tanques_combustible FOREIGN KEY (combustible_id) REFERENCES combustibles(id),
    CONSTRAINT fk_tanques_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE movimientos_tanque (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanque_id INT UNSIGNED NOT NULL,
    tipo ENUM('STOCK_INICIAL','RECEPCION','DESPACHO','AJUSTE_CONTOMETRO','AJUSTE_VARILLAJE') NOT NULL,
    galones DECIMAL(12,3) NOT NULL,
    stock_anterior DECIMAL(12,3) NOT NULL,
    stock_resultante DECIMAL(12,3) NOT NULL,
    referencia_tabla VARCHAR(40) NULL,
    referencia_id INT UNSIGNED NULL,
    motivo VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mov_tanque_fecha (tanque_id, fecha_hora),
    CONSTRAINT fk_mov_tanque FOREIGN KEY (tanque_id) REFERENCES tanques(id),
    CONSTRAINT fk_mov_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE surtidores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(60) NOT NULL,
    isla VARCHAR(30) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mangueras (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    surtidor_id INT UNSIGNED NOT NULL,
    tanque_id INT UNSIGNED NOT NULL,
    combustible_id TINYINT UNSIGNED NOT NULL,
    numero_manguera TINYINT UNSIGNED NOT NULL,
    codigo VARCHAR(25) NOT NULL UNIQUE,
    contometro_actual DECIMAL(14,3) NOT NULL DEFAULT 0.000,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_surtidor_num (surtidor_id, numero_manguera),
    CONSTRAINT chk_contometro_no_negativo CHECK (contometro_actual >= 0),
    CONSTRAINT fk_mangueras_surtidor FOREIGN KEY (surtidor_id) REFERENCES surtidores(id),
    CONSTRAINT fk_mangueras_tanque FOREIGN KEY (tanque_id) REFERENCES tanques(id),
    CONSTRAINT fk_mangueras_combustible FOREIGN KEY (combustible_id) REFERENCES combustibles(id),
    CONSTRAINT fk_mangueras_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Recepción de Cisterna
-- ----------------------------------------------------------------------------
CREATE TABLE recepciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanque_id INT UNSIGNED NOT NULL,
    proveedor_nombre VARCHAR(140) NOT NULL,
    proveedor_ruc CHAR(11) NOT NULL,
    guia_remision VARCHAR(30) NOT NULL,
    fecha_recepcion DATETIME NOT NULL,
    galones_guia DECIMAL(12,3) NOT NULL,
    varillaje_inicial DECIMAL(12,3) NOT NULL,
    varillaje_final DECIMAL(12,3) NOT NULL,
    galones_medidos DECIMAL(12,3) NOT NULL,
    diferencia_galones DECIMAL(12,3) NOT NULL COMMENT 'medidos - guia (+ sobrante, - merma)',
    tipo_diferencia ENUM('EXACTO','MERMA','SOBRANTE') NOT NULL,
    observaciones VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_recepcion_guia_tanque (guia_remision, tanque_id),
    INDEX idx_recepcion_fecha (fecha_recepcion),
    CONSTRAINT chk_recepcion_galones CHECK (galones_guia > 0 AND galones_medidos > 0),
    CONSTRAINT fk_recepciones_tanque FOREIGN KEY (tanque_id) REFERENCES tanques(id),
    CONSTRAINT fk_recepciones_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Turnos, Asignación de Griferos y Lecturas de Contómetros
-- ----------------------------------------------------------------------------
CREATE TABLE turnos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    fecha DATE NOT NULL,
    numero_turno TINYINT UNSIGNED NOT NULL COMMENT '1=Mañana, 2=Tarde, 3=Noche',
    supervisor_id INT UNSIGNED NOT NULL,
    fecha_hora_apertura DATETIME NOT NULL,
    fecha_hora_cierre DATETIME NULL,
    estado ENUM('ABIERTO','CERRADO') NOT NULL DEFAULT 'ABIERTO',
    observaciones VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_turnos_fecha_estado (fecha, estado),
    CONSTRAINT fk_turnos_supervisor FOREIGN KEY (supervisor_id) REFERENCES usuarios(id),
    CONSTRAINT fk_turnos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE turno_griferos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NOT NULL,
    grifero_id INT UNSIGNED NOT NULL,
    surtidor_id INT UNSIGNED NOT NULL,
    asignado_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_turno_grifero_surtidor (turno_id, grifero_id, surtidor_id),
    CONSTRAINT fk_tg_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_tg_grifero FOREIGN KEY (grifero_id) REFERENCES usuarios(id),
    CONSTRAINT fk_tg_surtidor FOREIGN KEY (surtidor_id) REFERENCES surtidores(id),
    CONSTRAINT fk_tg_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lecturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NOT NULL,
    manguera_id INT UNSIGNED NOT NULL,
    contometro_inicial DECIMAL(14,3) NOT NULL,
    contometro_final DECIMAL(14,3) NULL,
    galones_contometro DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    galones_despachados DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    diferencia_galones DECIMAL(12,3) NOT NULL DEFAULT 0.000 COMMENT 'despachados - contometro (- faltante, + sobrante)',
    grifero_responsable_id INT UNSIGNED NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lectura_turno_manguera (turno_id, manguera_id),
    CONSTRAINT fk_lecturas_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_lecturas_manguera FOREIGN KEY (manguera_id) REFERENCES mangueras(id),
    CONSTRAINT fk_lecturas_grifero_resp FOREIGN KEY (grifero_responsable_id) REFERENCES usuarios(id),
    CONSTRAINT fk_lecturas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE varillajes_turno (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NOT NULL,
    tanque_id INT UNSIGNED NOT NULL,
    stock_sistema DECIMAL(12,3) NOT NULL,
    stock_medido DECIMAL(12,3) NOT NULL,
    diferencia DECIMAL(12,3) NOT NULL COMMENT 'stock_medido - stock_sistema',
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_varillaje_turno_tanque (turno_id, tanque_id),
    CONSTRAINT fk_var_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_var_tanque FOREIGN KEY (tanque_id) REFERENCES tanques(id),
    CONSTRAINT fk_var_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Clientes de Crédito, Placas Autorizadas, Series y Comprobantes SUNAT
-- ----------------------------------------------------------------------------
CREATE TABLE clientes_credito (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL UNIQUE,
    limite_credito DECIMAL(12,2) NOT NULL,
    saldo_actual DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    dias_credito SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_credito_limite CHECK (limite_credito > 0),
    CONSTRAINT chk_credito_saldo CHECK (saldo_actual >= 0),
    CONSTRAINT fk_cc_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    CONSTRAINT fk_cc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE placas_autorizadas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_credito_id INT UNSIGNED NOT NULL,
    placa VARCHAR(10) NOT NULL,
    vehiculo_descripcion VARCHAR(100) NULL,
    conductor_habitual VARCHAR(100) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cliente_placa (cliente_credito_id, placa),
    INDEX idx_placa_busqueda (placa),
    CONSTRAINT fk_placas_cc FOREIGN KEY (cliente_credito_id) REFERENCES clientes_credito(id),
    CONSTRAINT fk_placas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE series_comprobante (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo_comprobante ENUM('BOLETA','FACTURA','NOTA_CREDITO') NOT NULL,
    serie CHAR(4) NOT NULL UNIQUE,
    correlativo_actual INT UNSIGNED NOT NULL DEFAULT 0,
    tipo_doc_afectado ENUM('BOLETA','FACTURA') NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE comprobantes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    serie_id TINYINT UNSIGNED NOT NULL,
    tipo_comprobante ENUM('BOLETA','FACTURA') NOT NULL,
    serie CHAR(4) NOT NULL,
    numero INT UNSIGNED NOT NULL,
    cliente_id INT UNSIGNED NOT NULL,
    placa_vehiculo VARCHAR(10) NULL,
    tipo_afectacion_id TINYINT UNSIGNED NOT NULL,
    tasa_igv DECIMAL(5,2) NOT NULL,
    op_gravadas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    op_exoneradas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    igv DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(12,2) NOT NULL,
    origen ENUM('DESPACHO','TIENDA','VALES_QUINCENA') NOT NULL,
    estado ENUM('EMITIDO','ANULADO') NOT NULL DEFAULT 'EMITIDO',
    fecha_emision DATETIME NOT NULL,
    fecha_vencimiento DATE NULL,
    estado_pago ENUM('NO_APLICA','PENDIENTE','PARCIAL','PAGADO') NOT NULL DEFAULT 'NO_APLICA',
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_comprobante_serie_num (serie, numero),
    INDEX idx_comprobante_fecha (fecha_emision),
    INDEX idx_comp_pago_venc (cliente_id, estado_pago, fecha_vencimiento),
    CONSTRAINT fk_comp_serie FOREIGN KEY (serie_id) REFERENCES series_comprobante(id),
    CONSTRAINT fk_comp_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    CONSTRAINT fk_comp_afectacion FOREIGN KEY (tipo_afectacion_id) REFERENCES tipos_afectacion_igv(id),
    CONSTRAINT fk_comp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pagos_credito (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_credito_id INT UNSIGNED NOT NULL,
    comprobante_id INT UNSIGNED NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    medio_pago ENUM('EFECTIVO','TRANSFERENCIA','DEPOSITO','YAPE_PLIN') NOT NULL,
    numero_operacion VARCHAR(40) NULL,
    fecha_pago DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pagos_cc_fecha (cliente_credito_id, fecha_pago),
    INDEX idx_pagos_comp (comprobante_id),
    CONSTRAINT chk_pago_monto_positivo CHECK (monto > 0),
    CONSTRAINT fk_pago_cc FOREIGN KEY (cliente_credito_id) REFERENCES clientes_credito(id),
    CONSTRAINT fk_pago_comp FOREIGN KEY (comprobante_id) REFERENCES comprobantes(id),
    CONSTRAINT fk_pago_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notas_credito (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    comprobante_afectado_id INT UNSIGNED NOT NULL UNIQUE,
    serie_id TINYINT UNSIGNED NOT NULL,
    serie CHAR(4) NOT NULL,
    numero INT UNSIGNED NOT NULL,
    motivo_codigo CHAR(2) NOT NULL DEFAULT '01',
    motivo_descripcion VARCHAR(220) NOT NULL,
    op_gravadas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    op_exoneradas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    igv DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(12,2) NOT NULL,
    fecha_emision DATETIME NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nc_serie_num (serie, numero),
    CONSTRAINT fk_nc_comp FOREIGN KEY (comprobante_afectado_id) REFERENCES comprobantes(id),
    CONSTRAINT fk_nc_serie FOREIGN KEY (serie_id) REFERENCES series_comprobante(id),
    CONSTRAINT fk_nc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Vales de Crédito y Despachos de Combustible
-- ----------------------------------------------------------------------------
CREATE TABLE vales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    numero_vale VARCHAR(25) NOT NULL UNIQUE,
    cliente_credito_id INT UNSIGNED NOT NULL,
    placa_autorizada_id INT UNSIGNED NOT NULL,
    turno_id INT UNSIGNED NOT NULL,
    conductor VARCHAR(100) NOT NULL,
    fecha_emision DATETIME NOT NULL,
    galones_total DECIMAL(10,3) NOT NULL,
    monto_total DECIMAL(12,2) NOT NULL,
    estado ENUM('PENDIENTE','FACTURADO','ANULADO') NOT NULL DEFAULT 'PENDIENTE',
    comprobante_id INT UNSIGNED NULL,
    periodo_quincena VARCHAR(20) NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_vales_estado_cliente (estado, cliente_credito_id),
    CONSTRAINT chk_vale_positivo CHECK (galones_total > 0 AND monto_total > 0),
    CONSTRAINT fk_vales_cc FOREIGN KEY (cliente_credito_id) REFERENCES clientes_credito(id),
    CONSTRAINT fk_vales_placa FOREIGN KEY (placa_autorizada_id) REFERENCES placas_autorizadas(id),
    CONSTRAINT fk_vales_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_vales_comp FOREIGN KEY (comprobante_id) REFERENCES comprobantes(id),
    CONSTRAINT fk_vales_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE despachos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NOT NULL,
    manguera_id INT UNSIGNED NOT NULL,
    grifero_id INT UNSIGNED NOT NULL,
    combustible_id TINYINT UNSIGNED NOT NULL,
    precio_combustible_id INT UNSIGNED NOT NULL,
    precio_unitario DECIMAL(10,3) NOT NULL,
    tipo_afectacion_id TINYINT UNSIGNED NOT NULL,
    tasa_igv DECIMAL(5,2) NOT NULL,
    galones DECIMAL(10,3) NOT NULL,
    valor_venta DECIMAL(12,2) NOT NULL,
    igv DECIMAL(12,2) NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    medio_pago ENUM('EFECTIVO','TARJETA','YAPE_PLIN','VALE_CREDITO') NOT NULL,
    placa VARCHAR(10) NULL,
    comprobante_id INT UNSIGNED NULL,
    vale_id INT UNSIGNED NULL,
    fecha_hora DATETIME NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_despachos_turno (turno_id),
    INDEX idx_despachos_fecha (fecha_hora),
    INDEX idx_despachos_combustible (combustible_id),
    CONSTRAINT chk_despacho_valores CHECK (galones > 0 AND total > 0),
    CONSTRAINT fk_desp_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_desp_manguera FOREIGN KEY (manguera_id) REFERENCES mangueras(id),
    CONSTRAINT fk_desp_grifero FOREIGN KEY (grifero_id) REFERENCES usuarios(id),
    CONSTRAINT fk_desp_combustible FOREIGN KEY (combustible_id) REFERENCES combustibles(id),
    CONSTRAINT fk_desp_precio FOREIGN KEY (precio_combustible_id) REFERENCES precios_combustible(id),
    CONSTRAINT fk_desp_afectacion FOREIGN KEY (tipo_afectacion_id) REFERENCES tipos_afectacion_igv(id),
    CONSTRAINT fk_desp_comp FOREIGN KEY (comprobante_id) REFERENCES comprobantes(id),
    CONSTRAINT fk_desp_vale FOREIGN KEY (vale_id) REFERENCES vales(id),
    CONSTRAINT fk_desp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Minimarket / Tienda
-- ----------------------------------------------------------------------------
CREATE TABLE productos_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(25) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    categoria VARCHAR(60) NOT NULL,
    precio_venta DECIMAL(10,2) NOT NULL,
    stock_actual INT NOT NULL DEFAULT 0,
    stock_minimo INT NOT NULL DEFAULT 5,
    tipo_afectacion_id TINYINT UNSIGNED NULL DEFAULT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_producto_precio CHECK (precio_venta > 0),
    CONSTRAINT chk_producto_stock CHECK (stock_actual >= 0),
    CONSTRAINT fk_prod_afectacion FOREIGN KEY (tipo_afectacion_id) REFERENCES tipos_afectacion_igv(id),
    CONSTRAINT fk_prod_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ventas_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NULL,
    cajero_id INT UNSIGNED NOT NULL,
    cliente_id INT UNSIGNED NULL,
    comprobante_id INT UNSIGNED NULL,
    medio_pago ENUM('EFECTIVO','TARJETA','YAPE_PLIN') NOT NULL,
    op_gravadas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    op_exoneradas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    igv DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(12,2) NOT NULL,
    fecha_hora DATETIME NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_vt_fecha (fecha_hora),
    CONSTRAINT fk_vt_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_vt_cajero FOREIGN KEY (cajero_id) REFERENCES usuarios(id),
    CONSTRAINT fk_vt_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    CONSTRAINT fk_vt_comp FOREIGN KEY (comprobante_id) REFERENCES comprobantes(id),
    CONSTRAINT fk_vt_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE detalle_ventas_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    venta_tienda_id INT UNSIGNED NOT NULL,
    producto_id INT UNSIGNED NOT NULL,
    cantidad INT UNSIGNED NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    valor_venta DECIMAL(12,2) NOT NULL,
    igv DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_dvt_cantidad CHECK (cantidad > 0),
    CONSTRAINT fk_dvt_venta FOREIGN KEY (venta_tienda_id) REFERENCES ventas_tienda(id),
    CONSTRAINT fk_dvt_prod FOREIGN KEY (producto_id) REFERENCES productos_tienda(id),
    CONSTRAINT fk_dvt_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE compras_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proveedor_ruc CHAR(11) NOT NULL,
    proveedor_nombre VARCHAR(160) NOT NULL,
    comprobante_proveedor VARCHAR(30) NOT NULL,
    fecha_compra DATE NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    observaciones VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ct_fecha (fecha_compra),
    CONSTRAINT chk_ct_total CHECK (total > 0),
    CONSTRAINT fk_ct_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE detalle_compras_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    compra_id INT UNSIGNED NOT NULL,
    producto_id INT UNSIGNED NOT NULL,
    cantidad INT UNSIGNED NOT NULL,
    costo_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_dct_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_dct_costo CHECK (costo_unitario > 0),
    CONSTRAINT fk_dct_compra FOREIGN KEY (compra_id) REFERENCES compras_tienda(id),
    CONSTRAINT fk_dct_prod FOREIGN KEY (producto_id) REFERENCES productos_tienda(id),
    CONSTRAINT fk_dct_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE movimientos_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    producto_id INT UNSIGNED NOT NULL,
    tipo ENUM('STOCK_INICIAL','COMPRA','VENTA','AJUSTE','DEVOLUCION_NC') NOT NULL,
    cantidad INT NOT NULL,
    stock_anterior INT NOT NULL,
    stock_resultante INT NOT NULL,
    costo_unitario DECIMAL(10,2) NULL,
    referencia_tabla VARCHAR(40) NULL,
    referencia_id INT UNSIGNED NULL,
    motivo VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mov_tienda_prod_fecha (producto_id, fecha_hora),
    CONSTRAINT fk_mt_prod FOREIGN KEY (producto_id) REFERENCES productos_tienda(id),
    CONSTRAINT fk_mt_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Arqueos de Caja y Auditoría
-- ----------------------------------------------------------------------------
CREATE TABLE arqueos_caja (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NOT NULL,
    grifero_id INT UNSIGNED NOT NULL,
    efectivo_declarado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tarjetas_declarado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    vales_declarado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_declarado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    efectivo_sistema DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tarjetas_sistema DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    vales_sistema DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_sistema DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    diferencia DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'declarado - sistema (- faltante, + sobrante)',
    estado_cuadre ENUM('EXACTO','FALTANTE','SOBRANTE') NOT NULL,
    observaciones VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_arqueo_turno_grifero (turno_id, grifero_id),
    CONSTRAINT fk_arq_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_arq_grifero FOREIGN KEY (grifero_id) REFERENCES usuarios(id),
    CONSTRAINT fk_arq_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NULL,
    accion VARCHAR(60) NOT NULL,
    tabla VARCHAR(60) NOT NULL,
    registro_id VARCHAR(40) NULL,
    detalle_json TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auditoria_fecha (created_at),
    INDEX idx_auditoria_tabla (tabla, accion),
    CONSTRAINT fk_aud_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATOS SEMILLA DE PRUEBA (GRIFO LUNA - JACINTILLO)
-- Contraseña de todos los usuarios de prueba: Luna2026!
-- ============================================================================

INSERT INTO roles (id, codigo, nombre, descripcion) VALUES
(1, 'admin', 'Administrador', 'Gestión integral: precios, tanques, surtidores, crédito, usuarios y parámetros'),
(2, 'supervisor', 'Supervisor de Turno', 'Apertura/cierre de turnos, lecturas, varillaje, recepciones y facturación quincenal'),
(3, 'grifero', 'Grifero (Playero)', 'Despacho de combustible y cobro durante su turno asignado'),
(4, 'cajero_tienda', 'Cajero de Tienda', 'Venta de productos del minimarket y emisión de comprobantes de tienda');

INSERT INTO usuarios (id, rol_id, username, password_hash, nombre_completo, dni, activo) VALUES
(1, 1, 'admin',      '$2y$10$QYXGrdF4Ukx8XUGAdaBqPu6b32FqDzUGL1tRPaIrhRq88HG.gjfne', 'Carlos Mendoza Luna',      '41258963', 1),
(2, 2, 'supervisor', '$2y$10$QYXGrdF4Ukx8XUGAdaBqPu6b32FqDzUGL1tRPaIrhRq88HG.gjfne', 'Lucía Vargas Paredes',     '43561278', 1),
(3, 3, 'grifero1',   '$2y$10$QYXGrdF4Ukx8XUGAdaBqPu6b32FqDzUGL1tRPaIrhRq88HG.gjfne', 'Jhonatan Quispe Huamán',   '71234568', 1),
(4, 3, 'grifero2',   '$2y$10$QYXGrdF4Ukx8XUGAdaBqPu6b32FqDzUGL1tRPaIrhRq88HG.gjfne', 'María Elena Ríos Tello',   '72345689', 1),
(5, 4, 'cajero1',    '$2y$10$QYXGrdF4Ukx8XUGAdaBqPu6b32FqDzUGL1tRPaIrhRq88HG.gjfne', 'Pedro Pablo Rojas Silva',  '45678912', 1);

INSERT INTO tipos_documento (id, codigo, nombre, abreviatura, longitud_min, longitud_max) VALUES
(1, '1', 'Documento Nacional de Identidad', 'DNI', 8, 8),
(2, '4', 'Carné de Extranjería', 'CE', 9, 12),
(3, '6', 'Registro Único de Contribuyentes', 'RUC', 11, 11),
(4, '7', 'Pasaporte', 'PAS', 8, 12);

INSERT INTO tipos_afectacion_igv (id, codigo_sunat, nombre, porcentaje_igv, es_gravado, activo) VALUES
(1, '10', 'Gravado - Operación Onerosa (18%)', 18.00, 1, 1),
(2, '20', 'Exonerado - Amazonía Ley N° 27037 (0%)', 0.00, 0, 1),
(3, '30', 'Inafecto - Operación Onerosa (0%)', 0.00, 0, 1);

INSERT INTO parametros_sistema (clave, valor, descripcion, tipo, usuario_id) VALUES
('tipo_afectacion_igv_defecto', '1', 'ID de tipo_afectacion_igv por defecto (1=Gravado 18%, 2=Exonerado Amazonía 0%)', 'ENTERO', 1),
('alerta_stock_tanque_pct', '20', 'Porcentaje mínimo de stock en tanque para disparar alerta en dashboard', 'NUMERO', 1),
('nombre_empresa', 'GRIFO LUNA S.A.C.', 'Razón social para comprobantes electrónicos', 'TEXTO', 1),
('ruc_empresa', '20601234565', 'RUC de la estación de servicio', 'TEXTO', 1),
('direccion_empresa', 'Av. Jacintillo Km 2.5, Rupa Rupa, Leoncio Prado, Huánuco', 'Dirección fiscal de la estación', 'TEXTO', 1),
('moneda_simbolo', 'S/', 'Símbolo monetario por defecto', 'TEXTO', 1),
('monto_boleta_identificacion', '700.00', 'Monto mínimo en soles para exigir identificación de cliente en boleta de venta (SUNAT)', 'NUMERO', 1);

INSERT INTO combustibles (id, codigo, nombre, unidad, color_hex, activo) VALUES
(1, 'DIESEL_B5',  'Diésel B5',   'GLN', '#0F172A', 1),
(2, 'GASOHOL_90', 'Gasohol 90',  'GLN', '#F59E0B', 1),
(3, 'GASOHOL_95', 'Gasohol 95',  'GLN', '#2563EB', 1);

-- Historial de precios (muestra cambio de tarifa y vigencia actual)
INSERT INTO precios_combustible (id, combustible_id, precio_galon, vigente_desde, usuario_id) VALUES
(1, 1, 16.200, DATE_SUB(NOW(), INTERVAL 15 DAY), 1),
(2, 2, 17.500, DATE_SUB(NOW(), INTERVAL 15 DAY), 1),
(3, 3, 19.300, DATE_SUB(NOW(), INTERVAL 15 DAY), 1),
(4, 1, 16.500, DATE_SUB(NOW(), INTERVAL 3 DAY),  1),
(5, 2, 17.800, DATE_SUB(NOW(), INTERVAL 3 DAY),  1),
(6, 3, 19.600, DATE_SUB(NOW(), INTERVAL 3 DAY),  1);

-- 3 Tanques (TK-03 Gasohol 95 intencionalmente en 18% para evidenciar alerta bajo 20%)
INSERT INTO tanques (id, codigo, nombre, combustible_id, capacidad_galones, stock_actual, alerta_minima_pct, activo, usuario_id) VALUES
(1, 'TK-01', 'Tanque Principal Diésel B5',  1, 5000.000, 3250.000, 20.00, 1, 1),
(2, 'TK-02', 'Tanque Principal Gasohol 90', 2, 4000.000, 2480.000, 20.00, 1, 1),
(3, 'TK-03', 'Tanque Gasohol 95 Premium',   3, 3000.000,  540.000, 20.00, 1, 1);

-- 2 Surtidores y 4 Mangueras (2 por surtidor)
INSERT INTO surtidores (id, codigo, nombre, isla, activo) VALUES
(1, 'SURT-01', 'Surtidor 01 - Isla Norte', 'Isla A', 1),
(2, 'SURT-02', 'Surtidor 02 - Isla Sur',   'Isla B', 1);

INSERT INTO mangueras (id, surtidor_id, tanque_id, combustible_id, numero_manguera, codigo, contometro_actual, activo, usuario_id) VALUES
(1, 1, 1, 1, 1, 'M1-DB5', 14250.500, 1, 1),
(2, 1, 2, 2, 2, 'M2-G90', 21890.250, 1, 1),
(3, 2, 2, 2, 1, 'M3-G90', 18410.000, 1, 1),
(4, 2, 3, 3, 2, 'M4-G95',  9640.750, 1, 1);

-- Clientes generales y corporativos (RUCs con dígito verificador SUNAT válido)
INSERT INTO clientes (id, tipo_documento_id, numero_documento, razon_social_nombre, direccion, telefono, email, activo, usuario_id) VALUES
(1, 1, '00000000',    'CLIENTES VARIOS',                           'Jacintillo - Leoncio Prado', NULL, NULL, 1, 1),
(2, 1, '44128975',    'JUAN CARLOS ALVARADO TUESTA',               'Jr. Tingo María 320, Rupa Rupa', '962451120', 'j.alvarado@correo.pe', 1, 1),
(3, 3, '20489123453', 'TRANSPORTES SELVA ALTA S.A.C.',             'Carretera Central Km 4, Jacintillo', '062561122', 'facturacion@selvaalta.pe', 1, 1),
(4, 3, '20512345671', 'AGROINDUSTRIAL ALTO HUALLAGA E.I.R.L.',     'Av. Alameda Perú 512, Tingo María', '062562344', 'logistica@altohuallaga.pe', 1, 1),
(5, 3, '20604567891', 'CONSTRUCTORA RUPA RUPA S.R.L.',             'Jr. Callao 188, Leoncio Prado', '962889900', 'compras@ruparupa.pe', 1, 1);

INSERT INTO clientes_credito (id, cliente_id, limite_credito, saldo_actual, dias_credito, activo, usuario_id) VALUES
(1, 3, 8000.00, 1485.00, 15, 1, 1),
(2, 4, 5000.00,  712.00, 15, 1, 1),
(3, 5, 3500.00,  500.00, 15, 1, 1);

INSERT INTO placas_autorizadas (id, cliente_credito_id, placa, vehiculo_descripcion, conductor_habitual, activo, usuario_id) VALUES
(1, 1, 'W4K-812', 'Camión Volvo FH16 Blanco',       'Segundo Ramírez', 1, 1),
(2, 1, 'F8T-904', 'Camioneta Toyota Hilux 4x4',     'Luis Alberto Peña', 1, 1),
(3, 2, 'C3M-441', 'Furgón Isuzu NPR',               'Marco Antonio Cruz', 1, 1),
(4, 3, 'B9P-772', 'Volquete Hino 500',              'Elmer Soto', 1, 1);

INSERT INTO series_comprobante (id, tipo_comprobante, serie, correlativo_actual, tipo_doc_afectado, activo) VALUES
(1, 'BOLETA',       'B001', 4, NULL, 1),
(2, 'FACTURA',      'F001', 3, NULL, 1),
(3, 'NOTA_CREDITO', 'BC01', 0, 'BOLETA', 1),
(4, 'NOTA_CREDITO', 'FC01', 0, 'FACTURA', 1);

-- Recepción de cisterna de ejemplo (ayer)
INSERT INTO recepciones (id, tanque_id, proveedor_nombre, proveedor_ruc, guia_remision, fecha_recepcion, galones_guia, varillaje_inicial, varillaje_final, galones_medidos, diferencia_galones, tipo_diferencia, observaciones, usuario_id) VALUES
(1, 1, 'PETRÓLEOS DEL PERÚ - PETROPERÚ S.A.', '20100047218', 'T001-00045821', DATE_SUB(NOW(), INTERVAL 1 DAY), 2000.000, 1480.000, 3474.500, 1994.500, -5.500, 'MERMA', 'Descarga normal; merma dentro de tolerancia térmica.', 2);

-- Turno 1 (CERRADO - Ayer) con lecturas, despachos, comprobantes y arqueo
INSERT INTO turnos (id, codigo, fecha, numero_turno, supervisor_id, fecha_hora_apertura, fecha_hora_cierre, estado, observaciones, usuario_id) VALUES
(1, CONCAT('T-', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '%Y%m%d'), '-01'), DATE_SUB(CURDATE(), INTERVAL 1 DAY), 1, 2,
 CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 06:00:00'),
 CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 14:00:00'),
 'CERRADO', 'Turno mañana cerrado con cuadre de caja verificado.', 2);

INSERT INTO turno_griferos (turno_id, grifero_id, surtidor_id, usuario_id) VALUES
(1, 3, 1, 2),
(1, 3, 2, 2);

INSERT INTO comprobantes (id, serie_id, tipo_comprobante, serie, numero, cliente_id, placa_vehiculo, tipo_afectacion_id, tasa_igv, op_gravadas, op_exoneradas, igv, total, origen, estado, fecha_emision, usuario_id) VALUES
(1, 1, 'BOLETA',  'B001', 1, 2, 'A1B-234', 1, 18.00, 139.83, 0.00, 25.17, 165.00, 'DESPACHO', 'EMITIDO', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 08:15:00'), 3),
(2, 2, 'FACTURA', 'F001', 1, 3, 'W4K-812', 1, 18.00, 452.54, 0.00, 81.46, 534.00, 'DESPACHO', 'EMITIDO', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 10:30:00'), 3),
(3, 1, 'BOLETA',  'B001', 2, 1, NULL,      1, 18.00,  71.19, 0.00, 12.81,  84.00, 'TIENDA',   'EMITIDO', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 11:45:00'), 5);

INSERT INTO vales (id, numero_vale, cliente_credito_id, placa_autorizada_id, turno_id, conductor, fecha_emision, galones_total, monto_total, estado, comprobante_id, periodo_quincena, usuario_id) VALUES
(1, 'VAL-2026-0001', 1, 1, 1, 'Segundo Ramírez',   CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 09:20:00'), 90.000, 1485.00, 'PENDIENTE', NULL, CONCAT(DATE_FORMAT(CURDATE(), '%Y-%m'), IF(DAY(CURDATE()) <= 15, '-Q1', '-Q2')), 3),
(2, 'VAL-2026-0002', 2, 3, 1, 'Marco Antonio Cruz', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 12:10:00'), 40.000,  712.00, 'PENDIENTE', NULL, CONCAT(DATE_FORMAT(CURDATE(), '%Y-%m'), IF(DAY(CURDATE()) <= 15, '-Q1', '-Q2')), 3);

INSERT INTO despachos (turno_id, manguera_id, grifero_id, combustible_id, precio_combustible_id, precio_unitario, tipo_afectacion_id, tasa_igv, galones, valor_venta, igv, total, medio_pago, placa, comprobante_id, vale_id, fecha_hora, usuario_id) VALUES
(1, 1, 3, 1, 4, 16.500, 1, 18.00, 10.000, 139.83, 25.17, 165.00, 'EFECTIVO',     'A1B-234', 1, NULL, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 08:15:00'), 3),
(1, 1, 3, 1, 4, 16.500, 1, 18.00, 90.000, 1258.47, 226.53, 1485.00, 'VALE_CREDITO', 'W4K-812', NULL, 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 09:20:00'), 3),
(1, 2, 3, 2, 5, 17.800, 1, 18.00, 30.000, 452.54, 81.46, 534.00, 'TARJETA',      'W4K-812', 2, NULL, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 10:30:00'), 3),
(1, 3, 3, 2, 5, 17.800, 1, 18.00, 40.000, 603.39, 108.61, 712.00, 'VALE_CREDITO', 'C3M-441', NULL, 2, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 12:10:00'), 3),
(1, 4, 3, 3, 6, 19.600, 1, 18.00, 15.000, 249.15, 44.85, 294.00, 'YAPE_PLIN',    'P2R-510', NULL, NULL, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 13:05:00'), 3);

-- Lecturas del Turno 1 (M1 muestra pequeña diferencia de 0.500 gln entre contómetro y despachos)
INSERT INTO lecturas (id, turno_id, manguera_id, contometro_inicial, contometro_final, galones_contometro, galones_despachados, diferencia_galones, grifero_responsable_id, usuario_id) VALUES
(1, 1, 1, 14120.000, 14220.500, 100.500, 100.000, -0.500, 3, 2),
(2, 1, 2, 21840.250, 21870.250,  30.000,  30.000,  0.000, 3, 2),
(3, 1, 3, 18355.000, 18395.000,  40.000,  40.000,  0.000, 3, 2),
(4, 1, 4,  9615.750,  9630.750,  15.000,  15.000,  0.000, 3, 2);

INSERT INTO varillajes_turno (turno_id, tanque_id, stock_sistema, stock_medido, diferencia, usuario_id) VALUES
(1, 1, 3280.000, 3280.000, 0.000, 2),
(1, 2, 2515.000, 2515.000, 0.000, 2),
(1, 3,  550.000,  550.000, 0.000, 2);

-- Arqueo del Turno 1 para grifero1 (efectivo + tarjeta/yape + vales)
INSERT INTO arqueos_caja (turno_id, grifero_id, efectivo_declarado, tarjetas_declarado, vales_declarado, total_declarado, efectivo_sistema, tarjetas_sistema, vales_sistema, total_sistema, diferencia, estado_cuadre, observaciones, usuario_id) VALUES
(1, 3, 160.00, 828.00, 2197.00, 3185.00, 165.00, 828.00, 2197.00, 3190.00, -5.00, 'FALTANTE', 'Faltante menor de S/ 5.00 asumido en cierre.', 2);

-- Turno 2 (ABIERTO - Hoy) para pruebas inmediatas de despacho, tienda y cierre
INSERT INTO turnos (id, codigo, fecha, numero_turno, supervisor_id, fecha_hora_apertura, fecha_hora_cierre, estado, observaciones, usuario_id) VALUES
(2, CONCAT('T-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-01'), CURDATE(), 1, 2,
 CONCAT(CURDATE(), ' 06:00:00'), NULL, 'ABIERTO', 'Turno activo en curso.', 2);

INSERT INTO turno_griferos (turno_id, grifero_id, surtidor_id, usuario_id) VALUES
(2, 3, 1, 2),
(2, 4, 2, 2);

INSERT INTO lecturas (id, turno_id, manguera_id, contometro_inicial, contometro_final, galones_contometro, galones_despachados, diferencia_galones, grifero_responsable_id, usuario_id) VALUES
(5, 2, 1, 14220.500, NULL, 0.000, 30.000, 0.000, NULL, 2),
(6, 2, 2, 21870.250, NULL, 0.000, 20.000, 0.000, NULL, 2),
(7, 2, 3, 18395.000, NULL, 0.000, 15.000, 0.000, NULL, 2),
(8, 2, 4,  9630.750, NULL, 0.000, 10.000, 0.000, NULL, 2);

INSERT INTO comprobantes (id, serie_id, tipo_comprobante, serie, numero, cliente_id, placa_vehiculo, tipo_afectacion_id, tasa_igv, op_gravadas, op_exoneradas, igv, total, origen, estado, fecha_emision, fecha_vencimiento, estado_pago, usuario_id) VALUES
(4, 1, 'BOLETA',  'B001', 3, 1, 'M4N-102', 1, 18.00, 419.49, 0.00,  75.51, 495.00, 'DESPACHO',       'EMITIDO', CONCAT(CURDATE(), ' 07:40:00'), NULL, 'NO_APLICA', 3),
(5, 2, 'FACTURA', 'F001', 2, 5, 'B9P-772', 1, 18.00, 301.69, 0.00,  54.31, 356.00, 'DESPACHO',       'EMITIDO', CONCAT(CURDATE(), ' 08:50:00'), NULL, 'NO_APLICA', 3),
(6, 1, 'BOLETA',  'B001', 4, 1, NULL,      1, 18.00,  59.32, 0.00,  10.68,  70.00, 'TIENDA',         'EMITIDO', CONCAT(CURDATE(), ' 09:15:00'), NULL, 'NO_APLICA', 5),
(7, 2, 'FACTURA', 'F001', 3, 5, 'B9P-772', 1, 18.00, 762.71, 0.00, 137.29, 900.00, 'VALES_QUINCENA', 'EMITIDO', CONCAT(DATE_SUB(CURDATE(), INTERVAL 5 DAY), ' 18:00:00'), DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 5 DAY), INTERVAL 15 DAY), 'PARCIAL', 2);

-- Vale histórico facturado vinculado a F001-00000003 y pago parcial de S/ 400.00 (deuda restante S/ 500.00)
INSERT INTO vales (id, numero_vale, cliente_credito_id, placa_autorizada_id, turno_id, conductor, fecha_emision, galones_total, monto_total, estado, comprobante_id, periodo_quincena, usuario_id) VALUES
(3, 'VAL-2026-0000', 3, 4, 1, 'Elmer Soto', CONCAT(DATE_SUB(CURDATE(), INTERVAL 5 DAY), ' 11:00:00'), 50.000, 900.00, 'FACTURADO', 7, CONCAT(DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '%Y-%m'), IF(DAY(DATE_SUB(CURDATE(), INTERVAL 5 DAY)) <= 15, '-Q1', '-Q2')), 3);

INSERT INTO pagos_credito (id, cliente_credito_id, comprobante_id, monto, medio_pago, numero_operacion, fecha_pago, usuario_id) VALUES
(1, 3, 7, 400.00, 'TRANSFERENCIA', 'OP-004512', CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 10:30:00'), 2);

INSERT INTO despachos (turno_id, manguera_id, grifero_id, combustible_id, precio_combustible_id, precio_unitario, tipo_afectacion_id, tasa_igv, galones, valor_venta, igv, total, medio_pago, placa, comprobante_id, vale_id, fecha_hora, usuario_id) VALUES
(2, 1, 3, 1, 4, 16.500, 1, 18.00, 30.000, 419.49, 75.51, 495.00, 'EFECTIVO',  'M4N-102', 4, NULL, CONCAT(CURDATE(), ' 07:40:00'), 3),
(2, 2, 3, 2, 5, 17.800, 1, 18.00, 20.000, 301.69, 54.31, 356.00, 'TARJETA',   'B9P-772', 5, NULL, CONCAT(CURDATE(), ' 08:50:00'), 3),
(2, 3, 4, 2, 5, 17.800, 1, 18.00, 15.000, 226.27, 40.73, 267.00, 'EFECTIVO',  'T1Y-330', NULL, NULL, CONCAT(CURDATE(), ' 09:30:00'), 4),
(2, 4, 4, 3, 6, 19.600, 1, 18.00, 10.000, 166.10, 29.90, 196.00, 'YAPE_PLIN', 'K8L-991', NULL, NULL, CONCAT(CURDATE(), ' 10:05:00'), 4);

-- Productos y ventas de Minimarket (tipo_afectacion_id = NULL hereda el parámetro global)
INSERT INTO productos_tienda (id, codigo, nombre, categoria, precio_venta, stock_actual, stock_minimo, tipo_afectacion_id, activo, usuario_id) VALUES
(1, 'TND-001', 'Aceite Motor 20W-50 1L',      'Lubricantes', 28.00, 24, 6, NULL, 1, 1),
(2, 'TND-002', 'Refrigerante Verde 1 Galón',   'Lubricantes', 35.00, 12, 4, NULL, 1, 1),
(3, 'TND-003', 'Agua Mineral Sin Gas 625ml',   'Bebidas',      3.00, 60, 12, NULL, 1, 1),
(4, 'TND-004', 'Bebida Energizante 473ml',     'Bebidas',      8.50, 30, 8, NULL, 1, 1),
(5, 'TND-005', 'Ambientador Auto Pino',        'Accesorios',  10.00, 18, 5, NULL, 1, 1),
(6, 'TND-006', 'Galletas Integrales Pack',     'Snacks',       4.50, 40, 10, NULL, 1, 1);

INSERT INTO ventas_tienda (id, turno_id, cajero_id, cliente_id, comprobante_id, medio_pago, op_gravadas, op_exoneradas, igv, total, fecha_hora, usuario_id) VALUES
(1, 1, 5, 1, 3, 'EFECTIVO',  71.19, 0.00, 12.81, 84.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 11:45:00'), 5),
(2, 2, 5, 1, 6, 'YAPE_PLIN', 59.32, 0.00, 10.68, 70.00, CONCAT(CURDATE(), ' 09:15:00'), 5);

INSERT INTO detalle_ventas_tienda (venta_tienda_id, producto_id, cantidad, precio_unitario, valor_venta, igv, subtotal, usuario_id) VALUES
(1, 1, 3, 28.00, 71.19, 12.81, 84.00, 5),
(2, 2, 2, 35.00, 59.32, 10.68, 70.00, 5);

INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, detalle_json, ip_address) VALUES
(1, 'SEED_INICIAL', 'sistema', '1', '{"mensaje":"Carga inicial de datos de prueba Grifo Luna"}', '127.0.0.1');

-- Kardex semilla coherente con stock_actual de cada tanque (STOCK_INICIAL + RECEPCION - DESPACHOS)
INSERT INTO movimientos_tanque (tanque_id, tipo, galones, stock_anterior, stock_resultante, referencia_tabla, referencia_id, motivo, usuario_id, fecha_hora) VALUES
-- TK-01 (Diésel B5): 1386.000 + 1994.500 - 10.000 - 90.000 - 0.500 - 30.000 = 3250.000
(1, 'STOCK_INICIAL',     1386.000,    0.000, 1386.000, 'tanques',     1, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(1, 'RECEPCION',         1994.500, 1386.000, 3380.500, 'recepciones', 1, 'Descarga cisterna PETROPERU Guía T001-00045821', 2, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 05:30:00')),
(1, 'DESPACHO',           -10.000, 3380.500, 3370.500, 'despachos',   1, 'Despacho M1-DB5 Turno 1', 3, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 08:15:00')),
(1, 'DESPACHO',           -90.000, 3370.500, 3280.500, 'despachos',   2, 'Despacho M1-DB5 Turno 1', 3, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 09:20:00')),
(1, 'AJUSTE_CONTOMETRO',   -0.500, 3280.500, 3280.000, 'lecturas',    1, 'Cierre turno 1, manguera M1-DB5', 2, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 14:00:00')),
(1, 'DESPACHO',           -30.000, 3280.000, 3250.000, 'despachos',   6, 'Despacho M1-DB5 Turno 2', 3, CONCAT(CURDATE(), ' 07:40:00')),
-- TK-02 (Gasohol 90): 2585.000 - 30.000 - 40.000 - 20.000 - 15.000 = 2480.000
(2, 'STOCK_INICIAL', 2585.000,    0.000, 2585.000, 'tanques',     2, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(2, 'DESPACHO',       -30.000, 2585.000, 2555.000, 'despachos',   3, 'Despacho M2-G90 Turno 1', 3, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 10:30:00')),
(2, 'DESPACHO',       -40.000, 2555.000, 2515.000, 'despachos',   4, 'Despacho M3-G90 Turno 1', 3, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 12:10:00')),
(2, 'DESPACHO',       -20.000, 2515.000, 2495.000, 'despachos',   7, 'Despacho M2-G90 Turno 2', 3, CONCAT(CURDATE(), ' 08:50:00')),
(2, 'DESPACHO',       -15.000, 2495.000, 2480.000, 'despachos',   8, 'Despacho M3-G90 Turno 2', 4, CONCAT(CURDATE(), ' 09:30:00')),
-- TK-03 (Gasohol 95): 565.000 - 15.000 - 10.000 = 540.000
(3, 'STOCK_INICIAL',  565.000,    0.000,  565.000, 'tanques',     3, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(3, 'DESPACHO',       -15.000,  565.000,  550.000, 'despachos',   5, 'Despacho M4-G95 Turno 1', 3, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 13:05:00')),
(3, 'DESPACHO',       -10.000,  550.000,  540.000, 'despachos',   9, 'Despacho M4-G95 Turno 2', 4, CONCAT(CURDATE(), ' 10:05:00'));

-- Kardex semilla de Minimarket / Tienda coherente con productos_tienda.stock_actual
INSERT INTO movimientos_tienda (producto_id, tipo, cantidad, stock_anterior, stock_resultante, costo_unitario, referencia_tabla, referencia_id, motivo, usuario_id, fecha_hora) VALUES
-- TND-001: 27 - 3 = 24
(1, 'STOCK_INICIAL', 27,  0, 27, NULL, 'productos_tienda', 1, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(1, 'VENTA',         -3, 27, 24, NULL, 'ventas_tienda',    1, 'Venta tienda BOLETA B001-00000002', 5, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 11:45:00')),
-- TND-002: 14 - 2 = 12
(2, 'STOCK_INICIAL', 14,  0, 14, NULL, 'productos_tienda', 2, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(2, 'VENTA',         -2, 14, 12, NULL, 'ventas_tienda',    2, 'Venta tienda BOLETA B001-00000004', 5, CONCAT(CURDATE(), ' 09:15:00')),
-- Resto de productos sin ventas semilla
(3, 'STOCK_INICIAL', 60,  0, 60, NULL, 'productos_tienda', 3, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(4, 'STOCK_INICIAL', 30,  0, 30, NULL, 'productos_tienda', 4, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(5, 'STOCK_INICIAL', 18,  0, 18, NULL, 'productos_tienda', 5, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00')),
(6, 'STOCK_INICIAL', 40,  0, 40, NULL, 'productos_tienda', 6, 'Saldo inicial de apertura del sistema', 1, CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 06:00:00'));

SET FOREIGN_KEY_CHECKS = 1;
