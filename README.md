# Mi Presupuesto: sistema de control del presupuesto salarial

Aplicación web en **HTML5, CSS3, JavaScript, PHP 8 y MySQL** para administrar el presupuesto mensual: ingresos, gastos, deudas y tarjetas, límites por categoría, dashboard, reportes y exportación a Excel/PDF.

## 1. Requisitos
- **XAMPP** con PHP 8.0 o superior (incluye Apache, MySQL/MariaDB y phpMyAdmin).
- Extensión `pdo_mysql` (activada por defecto en XAMPP).
- No necesita Composer, internet ni librerías externas: las gráficas y el PDF se generan con código propio.

## 2. Instalación en XAMPP
1. Copia la carpeta `presupuesto` en:
   - Windows: `C:\xampp\htdocs\presupuesto`
   - macOS: `/Applications/XAMPP/htdocs/presupuesto`
   - Linux: `/opt/lampp/htdocs/presupuesto`
2. Abre el **XAMPP Control Panel** e inicia **Apache** y **MySQL**.
3. Crea la base de datos (elige una opción):
   - **phpMyAdmin:** entra en http://localhost/phpmyadmin → pestaña **Importar** → selecciona `database/presupuesto.sql` → **Continuar**.
   - **Consola:** `C:\xampp\mysql\bin\mysql -u root < database\presupuesto.sql`
4. *(Opcional)* Importa `database/datos_demo.sql` para tener datos de ejemplo de los últimos 3 meses.
   Usuario demo: **demo@presupuesto.local** · contraseña **Demo1234**
5. Si tu MySQL tiene contraseña o usa otro puerto, edita `config/config.php`  o (`DB_USER`, `DB_PASS`, `DB_PORT`).
   Ahí también puedes cambiar el símbolo de moneda (`MONEDA`) y la zona horaria (`ZONA_HORARIA`).
6. Abre **http://localhost/presupuesto** y crea tu cuenta.
7. " O copia `config/config.example.php` como config/config.php y pon tus datos de MySQL"

> Si usas MySQL Server instalado aparte (no el de XAMPP), solo ajusta usuario, contraseña y puerto en `config/config.php`.

## 3. Uso rápido
1. **Ingresos** → configura tu sueldo mensual, la frecuencia (mensual o quincenal) y los días de pago. Pulsa **Registrar salario del mes** y añade ingresos adicionales o extraordinarios.
2. **Categorías** → ajusta las categorías (personales u hogar) y su límite mensual predeterminado.
3. **Gastos** → registra cada gasto con categoría, tipo fijo o variable, monto, fecha y descripción. Con **Copiar fijos del mes anterior** repites la renta, el internet y otros gastos recurrentes.
4. **Deudas** → registra tarjetas y préstamos (saldo, cuota, tasa anual y día de pago) y anota cada **abono**. El sistema calcula el saldo pendiente, los intereses y las cuotas que faltan.
5. **Presupuesto** → define o ajusta los límites del mes y compara lo planificado con lo real. Aquí aparecen las alertas.
6. **Reportes** → reporte mensual y resumen anual, con exportación a **Excel**, **PDF** o impresión.

El selector de **mes y año** de la barra superior cambia el periodo en todos los módulos.

## 4. Cómo se calcula el presupuesto
```
Ingresos del mes   = salario + adicionales + extraordinarios
Gastos del mes     = gastos personales y del hogar (NO incluye pagos de deudas)
Cuotas de deuda    = por cada deuda activa: máx(cuota del mes, lo abonado en el mes)
Dinero disponible  = Ingresos − Gastos − Cuotas de deuda
% del ingreso usado = (Gastos + Cuotas) / Ingresos × 100
Déficit            = cuando el disponible es negativo
```
**Sin doble conteo:** los pagos de tarjetas y préstamos se registran solo como *abonos* en el módulo Deudas, nunca como gastos. Así un pago no se cuenta dos veces.
Cada abono puede indicar qué parte fue de **intereses**. Solo la parte de capital reduce el saldo pendiente.

**Alertas:** una categoría se marca en naranja cuando llega al 80 % de su límite y en rojo cuando lo supera. Las alertas aparecen en el dashboard, en Presupuesto, en el menú lateral y en el momento de registrar el gasto.

## 5. Seguridad implementada
- **PDO con consultas preparadas reales** (`ATTR_EMULATE_PREPARES = false`) en todas las consultas → protección contra inyección SQL.
- **Escapado de toda la salida** con `htmlspecialchars` → protección contra XSS. Además, cabecera *Content‑Security‑Policy* sin scripts en línea.
- **Token CSRF** en todos los formularios POST. Las eliminaciones se hacen solo por POST.
- **Sesiones seguras:** cookie `HttpOnly` y `SameSite`, `use_strict_mode`, regeneración del ID al iniciar sesión y cada 15 minutos, cierre por inactividad (30 min) y vínculo con el navegador.
- Contraseñas con `password_hash()` / `password_verify()`. **Bloqueo temporal** tras 5 intentos fallidos.
- Cada consulta filtra por `usuario_id`: un usuario no puede ver ni modificar los datos de otro.
- **Validación doble:** en el navegador (JavaScript) y en el servidor (PHP).
- Las carpetas `config/`, `includes/` y `database/` están bloqueadas para acceso web con `.htaccess`.

## 6. Estructura de carpetas
```
presupuesto/
├── index.php             Redirección inicial
├── login.php, registro.php, logout.php
├── dashboard.php         Panel principal
├── ingresos.php          Sueldo, fechas de pago e ingresos
├── gastos.php            Gastos (CRUD, filtros, copiar fijos)
├── categorias.php        Categorías y límites predeterminados
├── deudas.php            Tarjetas, préstamos y abonos
├── presupuesto.php       Límites del mes, planificado vs. real y alertas
├── reportes.php          Reporte mensual y resumen anual
├── exportar.php          Exportación a Excel (.xls) y PDF
├── config/config.php     Conexión y ajustes
├── includes/             bootstrap, db (PDO), sesión, funciones, cálculos,
│                         layout, reportes y generador de PDF
├── assets/css/styles.css Diseño responsivo (claro/oscuro, impresión)
├── assets/js/app.js      Validaciones, cálculos en vivo y gráficas
└── database/             presupuesto.sql (estructura) y datos_demo.sql
```

## 7. Base de datos
| Tabla | Contenido |
|---|---|
| `usuarios` | Cuentas de acceso |
| `config_salario` | Sueldo mensual, frecuencia y días de pago |
| `ingresos` | Salario, adicionales y extraordinarios |
| `categorias` | Categorías personales u hogar, color y límite predeterminado |
| `limites_categoria` | Límite de una categoría para un mes concreto |
| `gastos` | Gastos fijos y variables |
| `deudas` | Tarjetas y préstamos: saldo, cuota, tasa y día de pago |
| `abonos` | Pagos a deudas (monto e intereses) |
| `login_intentos` | Control de fuerza bruta |

## 8. Notas
- El archivo Excel usa el formato XML de Excel (`.xls`, con 6 hojas). Al abrirlo, Excel puede avisar de que *"el formato y la extensión no coinciden"*. Elige **Sí** y se abrirá normalmente.
- El nombre del mes en el selector depende del idioma de tu navegador.
- Para un uso en producción, activa HTTPS. La cookie de sesión se marca como `Secure` automáticamente.

## Actualización: plazo del préstamo y saldo total con intereses
Si ya tenías la base de datos creada, ejecuta **una sola vez** en MySQL Workbench el script
`database/actualizacion_plazo.sql` (agrega dos columnas a `deudas` sin borrar datos).

- **Plazo total (cuotas)** y **Cuotas ya pagadas**: opcionales al registrar una deuda.
  Con plazo, el saldo total = cuota × (plazo − cuotas pagadas), y cada abono lo reduce.
  Sin plazo, el total se calcula con la tabla de amortización (saldo, cuota y tasa).
- La tarjeta de cada deuda muestra **Total con intereses**, **Saldo capital** e **Intereses por pagar**.
- El Panel, los Reportes, el Excel y el PDF incluyen el total de deudas con intereses.

## Actualización: tipos de abono
Ejecuta **una sola vez** en MySQL Workbench `database/actualizacion_tipos_abono.sql`
(después de `actualizacion_plazo.sql`). Tus abonos anteriores quedan como "Pago de cuota normal".

Al registrar un abono eliges el **Tipo de abono**:
- **Pago de cuota normal:** una parte va a intereses y otra a capital.
- **Abono a capital · reducir plazo:** todo el monto reduce el capital; la cuota sigue igual y bajan las cuotas restantes.
- **Abono a capital · reducir cuota:** todo el monto reduce el capital; el plazo sigue igual y la cuota mensual baja.

Antes de guardar se muestra la comparación antes/después y el ahorro estimado en intereses.
Si la deuda tiene plazo, el recálculo usa la tasa que corresponde a ese plazo (la del banco).
Un abono a capital solo se puede eliminar si es el último abono de la deuda; al eliminarlo se restauran la cuota y el plazo anteriores. 
