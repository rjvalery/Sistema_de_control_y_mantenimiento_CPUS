# Documentación Técnica del Sistema

**Proyecto:** Sistema de Control y Mantenimiento de CPUs  
**Versión de referencia:** Diciembre 2026  
**Tipo de aplicación:** Monolito Web MVC (Laravel)

---

## 1. Visión General y Stack Tecnológico

El sistema gestiona el ciclo completo de recepción, diagnóstico técnico, mantenimiento preventivo (soplado), garantías, trazabilidad histórica y control de inventario de equipos de cómputo y periféricos (CPUs, Portátiles, Monitores y Diademas).

### 1.1 Stack Principal

| Capa | Tecnología / Versión | Propósito |
|---|---|---|
| **Backend Web** | PHP `^8.3` · Laravel `13.17` | Lógica de negocio, enrutamiento, ORM Eloquent, RBAC, streaming CSV y vistas Blade |
| **Base de Datos** | MySQL / MariaDB (`diagnostico_cpus`) | Persistencia relacional de inventario, bitácoras operativas, RBAC y auditoría |
| **Frontend Server-Rendered** | Blade + Bootstrap `5.3.2` + Font Awesome `6.4.2` + Vanilla JS | Interfaz operativa, formularios dinámicos, búsqueda AJAX y captura de evidencias (`backend/public/assets/js/`) |
| **Entorno Local / Servidor** | Laragon (Apache / Nginx + PHP + MySQL en Windows) | Ejecución en red local (`America/Bogota`, `-05:00`) |
| **Pruebas** | PHPUnit `12.5` + Mockery | Pruebas unitarias y funcionales (`backend/tests`) |

---

## 2. Estructura del Repositorio

```text
Sistema_de_control_y_mantenimiento_CPUS/
├── DOCUMENTACION_FUNCIONAL_MODULOS.md    # Especificación funcional por módulo
├── DOCUMENTACION_TECNICA_SISTEMA.md      # Este documento
├── index.php / .htaccess                 # Redirección hacia backend/public
├── backend/                              # Aplicación principal Laravel
│   ├── app/
│   │   ├── Console/Commands/             # Comandos Artisan (mantenimiento y migración)
│   │   ├── Http/
│   │   │   ├── Controllers/              # 12 controladores de módulo y sistema
│   │   │   ├── Middleware/               # CheckRole
│   │   │   └── Requests/                 # FormRequests de validación
│   │   ├── Models/                       # 12 modelos Eloquent
│   │   ├── Observers/                    # InventarioGeneralObserver (auditoría)
│   │   ├── Providers/                    # AppServiceProvider (Gates RBAC)
│   │   ├── Services/                     # 7 servicios de dominio
│   │   └── Traits/                       # FiltraPorPeriodoYPermiso
│   ├── bootstrap/app.php                 # Routing, middleware, CSRF y excepciones
│   ├── config/                           # Configuración Laravel (db, auth, services...)
│   ├── database/migrations/              # 21 migraciones de esquema y datos
│   ├── public/assets/js/                 # JS modular por formulario operativo
│   ├── resources/views/                  # Vistas Blade + componentes reutilizables
│   └── routes/web.php                    # Definición completa de rutas web/AJAX
```

---

## 3. Arquitectura del Sistema

El sistema implementa una arquitectura por capas basada en **Controladores delgados + FormRequests + Servicios de Dominio + Modelos Eloquent**:

```mermaid
flowchart TD
    U["Navegador (Analista / Admin)"] --> R["routes/web.php + Middleware auth / can"]
    R --> C["Controladores HTTP + FormRequests"]
    C --> S["Capa de Servicios (app/Services)"]
    S --> M["Modelos Eloquent + Observers"]
    M --> DB[("MySQL: diagnostico_cpus")]
    C --> UP["UploadService / EvidenciaController"]
    UP --> FS[("Sistema de Archivos Local\nEVIDENCIAS_PATH")]
```

### Principios clave de diseño
- **Separación de bitácoras y maestra de inventario:** Cada estación de trabajo escribe en su propia tabla operativa (`equipos`, `soplado_registros`, `garantias_portatiles`, `monitores_registros`, `diademas_lotes`) y sincroniza el estado vigente del activo en `inventario_general` a través de `InventarioService::marcarComoIntervenido()`.
- **Transacciones atómicas:** Los registros de `EquiposController`, `SopladoController`, `PortatilesController`, `MonitoresController` y `DiademasController` ejecutan `DB::transaction(...)` para garantizar consistencia entre la bitácora y la maestra de inventario.
- **Exportación en streaming:** Las descargas CSV/Excel utilizan `StreamedResponse` con `chunk()` y precarga liviana de inventario para evitar desbordamientos de memoria (RAM) y timeouts.

---

## 4. Modelo de Datos (`diagnostico_cpus`)

### 4.1 Diagrama Entidad-Relación (Lógico)

```mermaid
erDiagram
    USUARIOS ||--o{ USUARIO_ROL : "tiene"
    ROLES ||--o{ USUARIO_ROL : "asignado_a"
    ROLES ||--o{ ROL_PERMISO : "incluye"
    PERMISOS ||--o{ ROL_PERMISO : "pertenece"
    USUARIOS ||--o{ USUARIO_PERMISO : "permiso_directo"
    PERMISOS ||--o{ USUARIO_PERMISO : "otorgado"

    INVENTARIO_GENERAL ||--o{ EQUIPOS : "placa_id / serial"
    INVENTARIO_GENERAL ||--o{ SOPLADO_REGISTROS : "placa_id / serial"
    INVENTARIO_GENERAL ||--o{ GARANTIAS_PORTATILES : "placa_id_equipo / serial"
    INVENTARIO_GENERAL ||--o{ MONITORES_REGISTROS : "placa / serial"
    INVENTARIO_GENERAL ||--o{ HISTORIAL_AUDITORIAS : "polimorfica"

    DIADEMAS_LOTES ||--o{ DIADEMAS_ITEMS : "lote_id"
```

### 4.2 Diccionario de Tablas Principales

#### 1. `inventario_general` (Maestra de activos / Cubic)
- **Modelo:** `App\Models\InventarioGeneral` (`timestamps = false`)
- **Columnas clave:** `id`, `identificador_1`, `identificador_2`, `placa_id`, `serial`, `num_traslado`, `ref_principal`, `descripcion`, `zona_origen`, `ubicacion_origen`, `verificado`, `observaciones`, `tipo_equipo`, `marca`, `modelo`, `ubicacion`, `estado`, `datos_adicionales` (JSON), `archivo_origen`, `usuario_cargue`, `intervenido` (0/1), `fecha_intervencion`, `modulo_intervencion`, `analista_intervencion`, `created_at`.
- **Observer:** `InventarioGeneralObserver` registra cambios en `estado`, `serial`, `placa_id`, `marca`, `modelo`, `ubicacion` y `analista_intervencion` dentro de `historial_auditorias`.

#### 2. `equipos` (Bitácora de Diagnóstico e Intervención de CPUs)
- **Modelo:** `App\Models\Equipo` (`timestamps = false`, fecha principal: `fecha_creacion`)
- **Columnas:** `id`, `timestamp_registro`, `nombre_analista`, `num_traslado`, `placa_id`, `serial`, `tipo_gestion` (`Diagnostico`, `Intervencion`, `Novedad`, `Baja`, `IT`), `energiza`, `da_video`, `estado_actual`, `que_va_intervenir` (`Disco`, `RAM`, `Pila de BIOS`, `Disco;RAM`), `origen_pieza` (`Nuevo`, `Garantía`, `Reacondicionado`), `motivo_baja`, `descripcion_novedad`, `novedad_it`, `solucion_garantias`, `ubicacion_destino`, `foto_equipo`, `fecha_creacion`.

#### 3. `soplado_registros` (Bitácora de Mantenimiento Preventivo y Soplado)
- **Modelo:** `App\Models\SopladoRegistro` (`timestamps = false`, fecha real: `COALESCE(fecha_registro, created_at)`)
- **Columnas:** `id`, `nombre_analista`, `num_traslado`, `placa_id`, `serial`, `energiza`, `da_video`, `detecta_disco`, `ingreso_bios`, `pasta_termica`, `maquina_contenia`, `gel_cucarachas`, `foto_ruta`, `fecha_registro`, `created_at`.

#### 4. `garantias_portatiles` (Bitácora de Portátiles y Garantías)
- **Modelo:** `App\Models\GarantiaPortatil` (`timestamps = false`, fecha principal: `created_at`)
- **Columnas:** `id`, `created_at`, `nombre_analista`, `numero_traslado`, `placa_id_equipo`, `serial`, `tipo_gestion`, `energiza`, `da_video`, `realizo_test_lenovo`, `estado_actual_equipo`, `diagnostico_laptop_intervenido`, `garantia`, `porque_solicita_garantia`, `numero_ticket`, `estado_final_equipo`, `indique_pieza`, `indique_fru`, `pieza_intervenida`, `origen_pieza`, `motivo_baja`, `descripcion_baja`, `serial_disco`, `foto_ruta`.

#### 5. `monitores_registros` (Bitácora de Reacondicionamiento de Monitores)
- **Modelo:** `App\Models\MonitorRegistro` (`timestamps = true`, fecha operativa: `COALESCE(fecha_ingreso, created_at)`)
- **Columnas:** `id`, `user_id`, `nombre_analista`, `serial`, `placa`, `numero_traslado`, `tipo_gestion` (`diagnostico`, `novedad`, `baja`), `energiza` (bool), `da_video` (bool), `motivo_novedad`, `estado_actual` (`funcional`, `garantia`, `baja`), `observaciones`, `fecha_ingreso`, `created_at`, `updated_at`.

#### 6. `diademas_lotes` y `diademas_items` (Recepción de Diademas por Lote)
- **Modelos:** `App\Models\DiademaLote`, `App\Models\DiademaItem`
- **`diademas_lotes`:** `id`, `user_id`, `nombre_analista`, `numero_traslado`, `total_funcionales`, `total_garantia`, `total_baja`, `total_unidades`, `fecha_ingreso`, `observaciones`, `created_at`, `updated_at`.
- **`diademas_items`:** `id`, `lote_id` (FK), `identificador`, `marca_modelo`, `estado` (`funcional`, `garantia`, `baja`), `motivo`, `created_at`, `updated_at`.

#### 7. Tablas de Seguridad y Auditoría
- **`usuarios`:** `id`, `nombre`, `usuario`, `password`, `rol` (compatibilidad legada), `permisos`, `activo`, `created_at`.
- **`roles`, `permisos`, `usuario_rol`, `rol_permiso`, `usuario_permiso`:** Esquema RBAC relacional gestionado por `RbacService`.
- **`historial_auditorias`:** Registro polimórfico (`auditable_type`, `auditable_id`, `event`, `user_id`, `old_values`, `new_values`, `ip_address`).

### 4.3 Cotejamiento (*Collation*) en MySQL

Toda la base de datos `diagnostico_cpus` (esquema, tablas y columnas de texto) se encuentra homologada en **`utf8mb4` / `utf8mb4_unicode_ci`**, coincidiendo con `config/database.php` (`'collation' => 'utf8mb4_unicode_ci'`). Esto permite ejecutar consultas `UNION` / `UNION ALL` y filtros entre `inventario_general` y las bitácoras operativas sin conversiones manuales de *collation*.

---

## 5. Mapa de Rutas y Endpoints (`backend/routes/web.php`)

### 5.1 Rutas Públicas y Sesión

| Método | URI | Controlador / Acción | Descripción |
|---|---|---|---|
| `GET` | `/` | Redirect | Redirige a `/login` |
| `GET` | `/login` | `AuthController@index` | Formulario de inicio de sesión |
| `POST` | `/login` | `AuthController@authenticate` | Autenticación con `RateLimiter` (10 intentos / 3 min) |
| `POST` | `/logout` | `AuthController@logout` | Cierre e invalidación de sesión |
| `GET` | `/refresh-csrf` | Closure JSON | Heartbeat y renovación de token CSRF |
| `GET` | `/up` | Health Laravel | Endpoint de salud del framework |

### 5.2 Rutas Protegidas (`middleware: auth`)

| Módulo | Método | URI | Acción | Permiso / Middleware |
|---|---|---|---|---|
| **Dashboard** | `GET` | `/dashboard` | `DashboardController@index` | `auth` |
| **Dashboard** | `GET` | `/dashboard/metricas` | `DashboardController@metricas` | `auth` (JSON) |
| **Dashboard** | `GET` | `/dashboard/exportar-bitacora` | `DashboardController@exportarBitacora` | `auth` (CSV stream) |
| **Inventario** | `GET` | `/inventario/buscar-equipo` | `InventarioController@buscarEquipo` | `auth` (AJAX) |
| **Inventario** | `GET` | `/inventario` | `InventarioController@index` | `can:inventario.ver` |
| **Inventario** | `GET` | `/inventario/sincronizar` | `InventarioController@sincronizar` | `can:inventario.ver` |
| **Inventario** | `GET` | `/inventario/{id}` | `InventarioController@show` | `can:inventario.ver` |
| **Cargue Masivo** | `GET` | `/cargue-masivo` | `CargueMasivoController@index` | `can:cargue_masivo.ejecutar` |
| **Cargue Masivo** | `POST` | `/cargue-masivo/procesar` | `CargueMasivoController@procesar` | `can:cargue_masivo.ejecutar` |
| **Cargue Masivo** | `GET` | `/cargue-masivo/plantilla` | `CargueMasivoController@descargarPlantilla` | `can:cargue_masivo.ejecutar` |
| **Evidencias** | `GET` | `/evidencias/ver/{modulo}/{anio}/{mes}/{dia}/{archivo}` | `EvidenciaController@ver` | `auth` |
| **Evidencias** | `GET` | `/evidencias/{path}` | `EvidenciaController@show` | `auth` (legacy) |
| **CPUs** | `GET` | `/equipos/bitacora` | `EquiposController@index` | `can:cpus.ver_bitacora` |
| **CPUs** | `GET` / `POST` | `/equipos/formulario` · `/equipos/guardar` | `EquiposController@create` / `store` | `can:cpus.registrar` |
| **Soplado** | `GET` | `/soplado/bitacora` | `SopladoController@index` | `can:soplado.ver_bitacora` |
| **Soplado** | `GET` / `POST` | `/soplado/formulario` · `/soplado/ultimo-registro` · `/soplado/guardar` | `SopladoController@create` / `ultimoRegistro` / `store` | `can:soplado.registrar` |
| **Portátiles** | `GET` | `/portatiles/bitacora` | `PortatilesController@index` | `can:portatiles.ver_bitacora` |
| **Portátiles** | `GET` / `POST` | `/portatiles/formulario` · `/portatiles/guardar` · `/portatiles/evidencia` · `/portatiles/guardar-evidencia` · `/portatiles/ultimo-registro` | `PortatilesController` | `can:portatiles.registrar` |
| **Monitores** | `GET` / `POST` | `/monitores` · `/monitores/create` · `/monitores/store` · `/monitores/buscar/{serial}` | `MonitoresController` | `auth` |
| **Diademas** | `GET` / `POST` | `/diademas` · `/diademas/create` · `/diademas/store` | `DiademasController` | `auth` |
| **Trazabilidad** | `GET` | `/trazabilidad` · `/trazabilidad/buscar` | `TrazabilidadController@index` / `buscar` | `can:trazabilidad.ver` |
| **Usuarios** | `GET` / `POST` / `DELETE` | `/usuarios`, `/usuarios/crear`, `/usuarios/editar`, `/usuarios/{id}/eliminar`, `/usuarios/{id}/permisos` | `UsuariosController` | `can:usuarios.*` |
| **Perfil** | `POST` | `/usuarios/cambiar-password` | `UsuariosController@cambiarPasswordPropia` | `auth` |

---

## 6. Capa de Servicios (`backend/app/Services`)

| Servicio | Responsabilidad Técnica |
|---|---|
| **`DashboardMetricasService`** | Consolida KPIs de los 5 módulos (totales y equipos únicos/lotes), delta semanal, analistas activos hoy, efectividad global del inventario, resolución de períodos (`dia`, `semana`, `mes`, `anio`, `todos` y rango `fecha_desde`/`fecha_hasta`) y matriz unificada paginada (`UNION ALL`) con filtro por módulo y analista. |
| **`BitacoraExportService`** | Genera respuestas `StreamedResponse` CSV con BOM UTF-8 (`\xEF\xBB\xBF`), delimitador `;` (estándar Excel en español), saneamiento de saltos de línea/tabulaciones y `set_time_limit(0)`. Soporta tanto `exportarCsvStream()` (cursor único) como `exportarCsvDesdeCallback()` (multi-tabla por lotes). |
| **`InventarioService`** | Marca equipos como intervenidos en `inventario_general` (`marcarComoIntervenido`), auto-incorpora máquinas huérfanas que no vinieron de cargue masivo y ejecuta la conciliación masiva bidireccional (`conciliarInventarioCompleto`). |
| **`TrazabilidadService`** | Normaliza variantes de placa (`B123`, `BR123`, `123`), resuelve el último traslado vigente entre todas las tablas, evalúa alertas en tiempo real al digitar placa/serial (`evaluarAlertaPorModulo`: alerta verde/amarilla) y compila la línea de tiempo completa (`obtenerHistorialTimeline`) combinando inventario, auditorías, soplado, CPUs y portátiles. |
| **`ExcelParserService`** | Motor nativo sin dependencias externas pesadas para leer `.xlsx` (vía `ZipArchive` + `sharedStrings.xml` + `sheet1.xml`), `.xls` (XML Spreadsheet 2003 / tablas HTML / texto delimitado), `.csv` y `.txt`. Detecta delimitadores automáticamente, mapea columnas por diccionario de sinónimos y filtra encabezados/pies de página. |
| **`UploadService`** | Centraliza la persistencia física de fotografías en `{EVIDENCIAS_PATH}/{modulo}/{Año}/{Mes_Español}/{Dia}/{PLACA}.{ext}`, genera URLs seguras (`routeEvidencia`), provee placeholder SVG cuando falta un archivo y ejecuta migraciones de evidencias legadas. |
| **`RbacService`** | Define el catálogo canónico de permisos por módulo y ejecuta `sincronizarCatalogo()` para crear permisos faltantes, migrar slugs obsoletos y sincronizar al rol `admin`. |

### Trait transversal
- **`FiltraPorPeriodoYPermiso`:** Usado en las bitácoras de `EquiposController`, `SopladoController` y `PortatilesController`. Aplica búsqueda multi-campo, filtrado `fecha_desde` / `fecha_hasta` en `America/Bogota` y restricción automática de registros propios si el usuario posee `dashboard.ver_solo_propio`.

---

## 7. Seguridad, Autenticación y RBAC

### 7.1 Autenticación (`AuthController`)
- Modelo de autenticación: `App\Models\Usuario` (tabla `usuarios`, configurado en `config/auth.php`).
- Permite iniciar sesión por `usuario` (case-insensitive) o por `nombre` completo.
- Verifica contraseñas con `Hash::check()` (Bcrypt, `BCRYPT_ROUNDS=12`) y soporta migración transparente de contraseñas legadas en texto plano o MD5 hacia Bcrypt en el primer ingreso.
- Bloqueo por fuerza bruta con `RateLimiter` por IP (máximo 10 intentos fallidos, ventana de 3 minutos).
- Bloqueo de cuentas con `activo = 0` y regeneración de ID de sesión al autenticar.

### 7.2 Control de Acceso Basado en Roles y Permisos (RBAC)
En `AppServiceProvider::boot()`:
- `Gate::before` concede acceso total a usuarios con rol `admin` (o alias `administrador`, `superadmin`).
- Para los demás usuarios evalúa dinámicamente `Usuario::hasPermission($slug)`, que revisa permisos directos (`usuario_permiso`) y permisos heredados por roles (`usuario_rol` → `rol_permiso`).
- Mantiene compatibilidad con aliases legados (`cpus.ver` → `cpus.ver_bitacora`, `portatiles.ver` → `portatiles.ver_bitacora`, `soplado.ver` → `soplado.ver_bitacora`).

### 7.3 Catálogo Canónico de Permisos (`RbacService::getCatalogo`)
- **Diagnóstico CPUs:** `cpus.ver_bitacora`, `cpus.registrar`, `cpus.editar`, `cpus.eliminar`
- **Diagnóstico Portátiles:** `portatiles.ver_bitacora`, `portatiles.registrar`, `portatiles.editar`, `portatiles.eliminar`
- **Mantenimiento / Soplado:** `soplado.ver_bitacora`, `soplado.registrar`, `soplado.editar`, `soplado.eliminar`
- **Inventario:** `inventario.ver`, `inventario.consultar`, `inventario.traslados`
- **Cargue Masivo:** `cargue_masivo.ejecutar`
- **Trazabilidad:** `trazabilidad.ver`
- **Usuarios y Roles:** `usuarios.ver`, `usuarios.crear`, `usuarios.editar`, `usuarios.eliminar`, `usuarios.permisos`
- **Dashboard / Privacidad:** `dashboard.ver_solo_propio`, `dashboard.metricas_globales`

### 7.4 Manejo Global de Excepciones y CSRF (`backend/bootstrap/app.php`)
- Errores `419` (`TokenMismatchException`) y `403` (`AuthorizationException`) retornan JSON estructurado cuando el cliente espera JSON (`expectsJson()` o `api/*`), o redirigen amigablemente a `login` / `dashboard` con mensaje flash.
- **Validación CSRF estricta activa en todas las rutas web:** Los formularios AJAX de CPUs, Soplado, Portátiles y Evidencia de Portátiles utilizan `public/assets/js/csrf_helper.js` para enviar `_token`, `X-CSRF-TOKEN` y `Accept: application/json`, mantener la sesión viva con `/refresh-csrf` (cada 10 minutos y al regresar a la pestaña) y reintentar automáticamente 1 vez ante respuestas `419`.

---

## 8. Gestión de Evidencias Fotográficas

1. **Almacenamiento físico:** Las imágenes subidas desde formularios o cámara (`x-captura-evidencia`) se guardan fuera del webroot público mediante `UploadService::procesarSubidaFisica()`:
   ```text
   {EVIDENCIAS_PATH}\{modulo}\{YYYY}\{NombreMesEspañol}\{DD}\{PLACA}.{ext}
   ```
   Valor por defecto de `EVIDENCIAS_PATH`: `C:\Users\LENOVO\Pictures\fotos`.
2. **Visualización segura (`EvidenciaController@ver`):**
   - Solo accesible tras autenticación (`middleware: auth`).
   - Busca en orden prioritario: subcarpeta del módulo (y sus alias), ruta directa por fecha `{anio}/{mes}/{dia}/{archivo}`, y directorios de respaldo (`public/fotos`, `public/uploads`, `storage/app/public`).
   - Si el archivo físico no existe, entrega un **SVG placeholder** (`UploadService::retornarPlaceholder()`) en lugar de un error 404 roto.

---

## 9. Exportación de Bitácora Completa (Excel / CSV)

Implementada en `DashboardController::exportarBitacora()` sobre `BitacoraExportService::exportarCsvDesdeCallback()`:

- **Fuentes:** Recorre por lotes (`chunk(1000)`) las 5 tablas operativas (`equipos`, `soplado_registros`, `garantias_portatiles`, `monitores_registros` y `diademas_lotes` con sus `diademas_items`).
- **Enriquecimiento sin N+1 ni errores de collation:** Construye un mapa liviano en memoria de `inventario_general` (`marca`, `modelo`, `placa_id`, `serial`, `num_traslado`) en una sola lectura secuencial por cursor y resuelve variantes (`B`, `BR`, numérico).
- **Filtros soportados:** `periodo`, `fecha_desde`, `fecha_hasta`, `analista_id` (o analista restringido) y `modulo`.
- **Desglose técnico inteligente (`formatearDetalleIntervencion`):** Interpreta y normaliza cambios de **Pila de BIOS**, **Disco Duro / SSD**, **Memoria RAM**, **Disco y RAM (Ambas cosas)** y combinaciones múltiples junto con el origen de la pieza.
- **Estructura de salida (33 columnas):**
  1. `ID REGISTRO` · 2. `FECHA INTERVENCIÓN` · 3. `MÓDULO` · 4. `ANALISTA` · 5. `TRASLADO` · 6. `PLACA` · 7. `SERIAL` · 8. `MARCA` · 9. `MODELO` · 10. `TIPO DE GESTIÓN` · 11. `ESTADO ACTUAL` · 12. `ESTADO FINAL` · 13. `INTERVENCIÓN REALIZADA` · 14. `PIEZA / COMPONENTE INTERVENIDO` · 15. `ORIGEN PIEZA` · 16. `FRU` · 17. `ENERGIZA` · 18. `DA VIDEO` · 19. `DETECTA DISCO` · 20. `INGRESO BIOS` · 21. `PASTA TÉRMICA` · 22. `MÁQUINA CONTENÍA` · 23. `GEL CUCARACHAS` · 24. `TEST LENOVO` · 25. `GARANTÍA` · 26. `MOTIVO / SOLUCIÓN GARANTÍA` · 27. `NÚMERO TICKET` · 28. `SERIAL DISCO` · 29. `NOVEDAD / DIAGNÓSTICO / OBSERVACIONES` · 30. `GESTIÓN IT` · 31. `MOTIVO BAJA` · 32. `UBICACIÓN DESTINO` · 33. `EVIDENCIA (FOTO)`.

---

## 10. Configuración, Despliegue y Comandos Artisan

### 10.1 Variables de Entorno Clave (`backend/.env`)

```dotenv
APP_NAME=Laravel
APP_ENV=local
APP_DEBUG=true
APP_URL=http://<IP_SERVIDOR>/Sistema_de_control_y_mantenimiento_CPUS/backend/public
APP_LOCALE=es
APP_TIMEZONE="America/Bogota"

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=diagnostico_cpus
DB_USERNAME=root
DB_PASSWORD=
DB_TIMEZONE="-05:00"

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync

# Opcionales del dominio
EVIDENCIAS_PATH="C:\Users\LENOVO\Pictures\fotos"
DASHBOARD_META_DIARIA_LINEA=10
```

### 10.2 Instalación y Puesta en Marcha (Backend)

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
```

### 10.3 Comandos Artisan Personalizados

| Comando | Clase | Propósito |
|---|---|---|
| `php artisan inventario:sanear-fechas` | `SanearFechasInventario` | Rellena `fecha_intervencion` con `created_at` en registros marcados como `intervenido = 1` con fecha nula |
| `php artisan evidencias:migrar` | `MigrarEvidenciasFotos` | Migra y regulariza fotos previas desde `storage/app/public` y `public/uploads` hacia `EVIDENCIAS_PATH` |
| `php artisan fix:migrations` | `FixMigrationsTable` | Utilidad de migración desde CodeIgniter 4: renombra la tabla vieja a `ci4_migrations` y registra el historial en Laravel |

---

## 11. Consideraciones Operativas y Deuda Técnica Conocida

1. **Permisos RBAC para Monitores y Diademas:** Actualmente `/monitores/*` y `/diademas/*` están protegidas solo con `auth`. Conviene agregar sus slugs dedicados (`monitores.*`, `diademas.*`) en `RbacService::getCatalogo()` y aplicar middleware `can:`.
2. **Trazabilidad para Monitores y Diademas:** `TrazabilidadService::obtenerHistorialTimeline()` consolida actualmente inventario, auditorías, soplado, CPUs y portátiles; se puede extender para incluir también eventos de `monitores_registros` y `diademas_items`.
