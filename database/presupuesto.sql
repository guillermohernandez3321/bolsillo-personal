-- =====================================================================
--  Sistema de Presupuesto Salarial - Script de creación de la base de datos
--  Compatible con MySQL 5.7+ / 8.x y MariaDB 10.3+ (XAMPP)
-- =====================================================================
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS presupuesto_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE presupuesto_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS abonos, deudas, limites_categoria, gastos, categorias,
                     ingresos, config_salario, login_intentos, usuarios;
SET FOREIGN_KEY_CHECKS = 1;

-- Usuarios del sistema
CREATE TABLE usuarios (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre        VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  creado_en     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB;

-- Control de intentos de inicio de sesión (protección contra fuerza bruta)
CREATE TABLE login_intentos (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip        VARCHAR(45)  NOT NULL,
  email     VARCHAR(150) NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_intentos (ip, email, creado_en)
) ENGINE=InnoDB;

-- Configuración del salario y sus fechas de pago
CREATE TABLE config_salario (
  usuario_id     INT UNSIGNED PRIMARY KEY,
  sueldo_mensual DECIMAL(12,2) NOT NULL DEFAULT 0,
  frecuencia     ENUM('mensual','quincenal') NOT NULL DEFAULT 'mensual',
  dia_pago_1     TINYINT UNSIGNED NOT NULL DEFAULT 30,
  dia_pago_2     TINYINT UNSIGNED NULL,
  CONSTRAINT fk_config_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Ingresos: salario, adicionales y extraordinarios
CREATE TABLE ingresos (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id  INT UNSIGNED NOT NULL,
  tipo        ENUM('salario','adicional','extraordinario') NOT NULL,
  descripcion VARCHAR(200) NOT NULL,
  monto       DECIMAL(12,2) NOT NULL,
  fecha       DATE NOT NULL,
  creado_en   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ingresos_usuario_fecha (usuario_id, fecha),
  CONSTRAINT fk_ingresos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT chk_ingresos_monto CHECK (monto > 0)
) ENGINE=InnoDB;

-- Categorías de gastos (personales y del hogar) con límite mensual predeterminado
CREATE TABLE categorias (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id     INT UNSIGNED NOT NULL,
  nombre         VARCHAR(80) NOT NULL,
  ambito         ENUM('personal','hogar') NOT NULL DEFAULT 'personal',
  color          CHAR(7) NOT NULL DEFAULT '#4f46e5',
  limite_mensual DECIMAL(12,2) NULL,
  UNIQUE KEY uq_categoria_usuario (usuario_id, nombre),
  CONSTRAINT fk_categorias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Límite de una categoría para un mes concreto (sobrescribe el predeterminado)
CREATE TABLE limites_categoria (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id   INT UNSIGNED NOT NULL,
  categoria_id INT UNSIGNED NOT NULL,
  anio         SMALLINT UNSIGNED NOT NULL,
  mes          TINYINT UNSIGNED NOT NULL,
  limite       DECIMAL(12,2) NOT NULL,
  UNIQUE KEY uq_limite_mes (categoria_id, anio, mes),
  CONSTRAINT fk_limites_usuario   FOREIGN KEY (usuario_id)   REFERENCES usuarios(id)   ON DELETE CASCADE,
  CONSTRAINT fk_limites_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Gastos personales y del hogar (NO incluye pagos de deudas: esos van en "abonos")
CREATE TABLE gastos (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id   INT UNSIGNED NOT NULL,
  categoria_id INT UNSIGNED NOT NULL,
  tipo         ENUM('fijo','variable') NOT NULL DEFAULT 'variable',
  descripcion  VARCHAR(200) NOT NULL,
  monto        DECIMAL(12,2) NOT NULL,
  fecha        DATE NOT NULL,
  creado_en    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gastos_usuario_fecha (usuario_id, fecha),
  CONSTRAINT fk_gastos_usuario   FOREIGN KEY (usuario_id)   REFERENCES usuarios(id)   ON DELETE CASCADE,
  CONSTRAINT fk_gastos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
  CONSTRAINT chk_gastos_monto CHECK (monto > 0)
) ENGINE=InnoDB;

-- Tarjetas de crédito y préstamos
CREATE TABLE deudas (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id    INT UNSIGNED NOT NULL,
  tipo          ENUM('tarjeta','prestamo') NOT NULL,
  nombre        VARCHAR(100) NOT NULL,
  entidad       VARCHAR(100) NULL,
  saldo_inicial DECIMAL(12,2) NOT NULL,
  cuota_mensual DECIMAL(12,2) NOT NULL,
  tasa_interes  DECIMAL(6,2)  NOT NULL DEFAULT 0,   -- % anual
  dia_pago      TINYINT UNSIGNED NOT NULL,
  plazo_total   SMALLINT UNSIGNED NULL,           -- cuotas totales del contrato (opcional)
  cuotas_pagadas SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- cuotas ya pagadas antes de registrarla
  pagado_base   DECIMAL(12,2) NOT NULL DEFAULT 0,   -- pagos ya descontados en el último recálculo por abono a capital
  fecha_inicio  DATE NOT NULL,
  activa        TINYINT(1) NOT NULL DEFAULT 1,
  notas         VARCHAR(255) NULL,
  creado_en     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_deudas_usuario (usuario_id),
  CONSTRAINT fk_deudas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Abonos / pagos a deudas. "interes" es la parte del pago que no reduce capital.
CREATE TABLE abonos (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  deuda_id   INT UNSIGNED NOT NULL,
  monto      DECIMAL(12,2) NOT NULL,
  interes    DECIMAL(12,2) NOT NULL DEFAULT 0,
  tipo       ENUM('cuota','capital_plazo','capital_cuota') NOT NULL DEFAULT 'cuota',
  prev_cuota   DECIMAL(12,2) NULL,      -- valores de la deuda antes de un abono a capital (para deshacerlo)
  prev_plazo   SMALLINT UNSIGNED NULL,
  prev_pagadas SMALLINT UNSIGNED NULL,
  prev_base    DECIMAL(12,2) NULL,
  fecha      DATE NOT NULL,
  nota       VARCHAR(200) NULL,
  creado_en  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_abonos_deuda_fecha (deuda_id, fecha),
  KEY idx_abonos_usuario_fecha (usuario_id, fecha),
  CONSTRAINT fk_abonos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_abonos_deuda   FOREIGN KEY (deuda_id)   REFERENCES deudas(id)   ON DELETE CASCADE,
  CONSTRAINT chk_abonos_monto CHECK (monto > 0)
) ENGINE=InnoDB;
