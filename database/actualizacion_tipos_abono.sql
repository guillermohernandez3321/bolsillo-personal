-- =====================================================================
--  Actualización: tipos de abono (cuota normal / abono a capital)
--  Requiere haber ejecutado antes actualizacion_plazo.sql.
--  Ejecuta este script UNA SOLA VEZ en MySQL Workbench. No borra ningún dato:
--  los abonos que ya tienes quedan como "Pago de cuota normal".
-- =====================================================================
USE presupuesto_db;

ALTER TABLE deudas
  ADD COLUMN pagado_base DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER cuotas_pagadas;

ALTER TABLE abonos
  ADD COLUMN tipo ENUM('cuota','capital_plazo','capital_cuota') NOT NULL DEFAULT 'cuota' AFTER interes,
  ADD COLUMN prev_cuota   DECIMAL(12,2)     NULL AFTER tipo,
  ADD COLUMN prev_plazo   SMALLINT UNSIGNED NULL AFTER prev_cuota,
  ADD COLUMN prev_pagadas SMALLINT UNSIGNED NULL AFTER prev_plazo,
  ADD COLUMN prev_base    DECIMAL(12,2)     NULL AFTER prev_pagadas;
