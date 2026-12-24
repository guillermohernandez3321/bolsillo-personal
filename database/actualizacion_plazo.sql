-- =====================================================================
--  Actualización: plazo del préstamo y saldo total con intereses
--  Ejecuta este script UNA SOLA VEZ en MySQL Workbench sobre tu base existente.
--  No borra ningún dato.
-- =====================================================================
USE presupuesto_db;

ALTER TABLE deudas
  ADD COLUMN plazo_total    SMALLINT UNSIGNED NULL              AFTER dia_pago,
  ADD COLUMN cuotas_pagadas SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER plazo_total;
