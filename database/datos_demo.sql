-- =====================================================================
--  Datos de demostración (OPCIONAL). Ejecutar después de presupuesto.sql
--  Usuario: demo@presupuesto.local   Contraseña: Demo1234
--  Las fechas se generan relativas al mes actual.
-- =====================================================================
SET NAMES utf8mb4;
USE presupuesto_db;

INSERT INTO usuarios (nombre, email, password_hash) VALUES ('Usuario Demo', 'demo@presupuesto.local', '$2y$10$L.RfEt0cA38Bc3Cv/4WX2e0oKCEXO5bmkT1Es7YmEhPhOClJxEu/.');
SET @u = LAST_INSERT_ID();
SET @m0 = DATE_FORMAT(CURDATE(), '%Y-%m-01');                       -- mes actual
SET @m1 = DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01');    -- mes anterior
SET @m2 = DATE_FORMAT(CURDATE() - INTERVAL 2 MONTH, '%Y-%m-01');

INSERT INTO config_salario (usuario_id, sueldo_mensual, frecuencia, dia_pago_1, dia_pago_2) VALUES (@u, 28000, 'quincenal', 15, 30);

INSERT INTO categorias (usuario_id, nombre, ambito, color, limite_mensual) VALUES
 (@u, 'Vivienda', 'hogar', '#6366f1', 8500), (@u, 'Servicios (luz, agua, internet)', 'hogar', '#0ea5e9', 1800),
 (@u, 'Alimentación', 'hogar', '#22c55e', 5000), (@u, 'Transporte', 'personal', '#f59e0b', 2000),
 (@u, 'Salud', 'personal', '#ef4444', 1000), (@u, 'Educación', 'personal', '#8b5cf6', NULL),
 (@u, 'Entretenimiento', 'personal', '#ec4899', 1200), (@u, 'Ropa y cuidado personal', 'personal', '#14b8a6', 800),
 (@u, 'Otros', 'personal', '#64748b', NULL);
SET @viv = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre='Vivienda');
SET @ser = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre LIKE 'Servicios%');
SET @ali = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre='Alimentación');
SET @tra = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre='Transporte');
SET @sal = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre='Salud');
SET @ent = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre='Entretenimiento');
SET @rop = (SELECT id FROM categorias WHERE usuario_id=@u AND nombre LIKE 'Ropa%');

INSERT INTO ingresos (usuario_id, tipo, descripcion, monto, fecha) VALUES
 (@u,'salario','Salario - 1ª quincena',14000, @m2 + INTERVAL 14 DAY), (@u,'salario','Salario - 2ª quincena',14000, LAST_DAY(@m2)),
 (@u,'salario','Salario - 1ª quincena',14000, @m1 + INTERVAL 14 DAY), (@u,'salario','Salario - 2ª quincena',14000, LAST_DAY(@m1)),
 (@u,'adicional','Proyecto freelance',3500, @m1 + INTERVAL 20 DAY),
 (@u,'salario','Salario - 1ª quincena',14000, @m0 + INTERVAL 14 DAY), (@u,'salario','Salario - 2ª quincena',14000, LAST_DAY(@m0)),
 (@u,'extraordinario','Bono de productividad',2500, @m0 + INTERVAL 2 DAY);

INSERT INTO gastos (usuario_id, categoria_id, tipo, descripcion, monto, fecha) VALUES
 (@u,@viv,'fijo','Renta del departamento',8500, @m2 + INTERVAL 1 DAY), (@u,@ser,'fijo','Internet y teléfono',650, @m2 + INTERVAL 4 DAY),
 (@u,@ali,'variable','Supermercado',4700, @m2 + INTERVAL 9 DAY), (@u,@tra,'variable','Gasolina',1900, @m2 + INTERVAL 11 DAY),
 (@u,@ent,'variable','Cine y cenas',1500, @m2 + INTERVAL 19 DAY),
 (@u,@viv,'fijo','Renta del departamento',8500, @m1 + INTERVAL 1 DAY), (@u,@ser,'fijo','Internet y teléfono',650, @m1 + INTERVAL 4 DAY),
 (@u,@ser,'variable','Recibo de luz',780, @m1 + INTERVAL 7 DAY), (@u,@ali,'variable','Supermercado',5300, @m1 + INTERVAL 9 DAY),
 (@u,@tra,'variable','Gasolina',1650, @m1 + INTERVAL 12 DAY), (@u,@rop,'variable','Ropa',950, @m1 + INTERVAL 22 DAY),
 (@u,@viv,'fijo','Renta del departamento',8500, @m0 + INTERVAL 1 DAY), (@u,@ser,'fijo','Internet y teléfono',650, @m0 + INTERVAL 4 DAY),
 (@u,@ali,'variable','Supermercado semana 1',2300, @m0 + INTERVAL 2 DAY), (@u,@ali,'variable','Mercado',1950, @m0 + INTERVAL 3 DAY),
 (@u,@tra,'variable','Gasolina',900, @m0 + INTERVAL 2 DAY), (@u,@ent,'variable','Concierto',1450, @m0 + INTERVAL 1 DAY),
 (@u,@sal,'variable','Farmacia',420, @m0 + INTERVAL 3 DAY);

INSERT INTO deudas (usuario_id, tipo, nombre, entidad, saldo_inicial, cuota_mensual, tasa_interes, dia_pago, fecha_inicio, activa) VALUES
 (@u,'tarjeta','Tarjeta Visa Oro','Banco Nacional',18000,2500,42.00,10,@m2,1),
 (@u,'prestamo','Préstamo automotriz','Financiera Auto',96000,4200,14.50,25,@m2,1);
SET @d1 = (SELECT id FROM deudas WHERE usuario_id=@u AND tipo='tarjeta');
SET @d2 = (SELECT id FROM deudas WHERE usuario_id=@u AND tipo='prestamo');

INSERT INTO abonos (usuario_id, deuda_id, monto, interes, fecha, nota) VALUES
 (@u,@d1,2500,630,@m2 + INTERVAL 9 DAY,'Pago mensual'), (@u,@d2,4200,1160,@m2 + INTERVAL 24 DAY,'Pago mensual'),
 (@u,@d1,2500,565,@m1 + INTERVAL 9 DAY,'Pago mensual'), (@u,@d2,4200,1123,@m1 + INTERVAL 24 DAY,'Pago mensual'),
 (@u,@d1,2500,497,@m0 + INTERVAL 3 DAY,'Pago mensual');
