# BOSSIFY

Trazabilidad de requerimientos en tiempo real para el proyecto **BOSS** (Waytech Perú → cliente IBR).
1.er Hackathon de Sistemas UAI 2026 · categoría WEB ARCHITECT PRO.

Reemplaza el seguimiento manual en Excel (avances, incidencias, mapa de calor, pendientes) por una app web con tres perfiles: **personal de IBR** (crea y prioriza), **equipo técnico** (registra avances y evidencias) y **gerencia Waytech** (supervisa). Incluye **BOSS Copilot**, un asistente que responde preguntas sobre el proyecto consultando solo datos reales.

## Requisitos

- XAMPP con PHP 8.1+ (probado con PHP 8.2.12 y MariaDB 10.4)
- Extensiones PHP: `pdo_mysql`, `fileinfo`, `curl`, `zip`, `gd`, `xml`, `mbstring` (vienen activas en XAMPP)
- [Composer](https://getcomposer.org/)

## Instalación en XAMPP

1. **Clonar** dentro de `htdocs` con el nombre `BOSSIFY`:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/shad112-123/BOSSIFY.git
   ```
2. **Iniciar** Apache y MySQL desde el panel de XAMPP.
3. **Base de datos** (phpMyAdmin → http://localhost/phpmyadmin → pestaña *Importar*), en este orden:
   1. `database/bossyfi_db.sql` (crea `bossify_db` con todas las tablas y roles)
   2. `database/seed.sql` (datos de demo; las fechas son relativas al día de importación)
   3. Las migraciones de `database/migraciones/`, en orden numérico:
      - `001_recuperaciones_password.sql` (códigos para recuperar la contraseña)

   Para reiniciar los datos de demo: elimina la base `bossify_db` y vuelve a importar todo en el mismo orden.
4. **Dependencias**:
   ```bash
   cd C:\xampp\htdocs\BOSSIFY
   composer install
   ```
   Instala PhpSpreadsheet (Excel) y PHPMailer (correo). La carpeta `vendor/` **no se sube a Git**: cada uno la genera con este comando.
5. **Configuración** (todo está en `config/`):
   - `config/config.php`: copia `config/config.example.php` y ajusta lo necesario (BD, `BASE_URL`, `APP_DEBUG`). **No se sube a Git.**
   - `config/mail.php`: copia `config/mail.example.php` y completa `MAIL_USERNAME`, `MAIL_PASSWORD` (contraseña de aplicación de Google) y `MAIL_FROM`. **No se sube a Git.**
   - `config/ai_config.php`: copia `config/ai_config.example.php` y coloca tu `GROQ_API_KEY` (o usa la variable de entorno). Sin clave, el Copilot funciona en modo sin conexión. **No se sube a Git.**
6. Abrir **http://localhost/BOSSIFY**

> Para subir videos grandes, aumenta en `C:\xampp\php\php.ini`: `upload_max_filesize = 64M` y `post_max_size = 70M`, y reinicia Apache.

## Usuarios de demo

Contraseña de todos: `Bossify2026*`

| Rol | Correo |
|---|---|
| Personal IBR | carla.mendoza@ibr.demo · jorge.salinas@ibr.demo |
| Equipo técnico | luis.ramirez@waytech.demo · maria.quispe@waytech.demo · diego.huaman@waytech.demo |
| Gerencia Waytech | patricia.vargas@waytech.demo |
| Administrador | admin@bossify.demo |

## Acceso y recuperación de contraseña

- Login: `modules/auth/login.php` (diseño de Danna). `index.php` redirige ahí si no hay sesión y, después de ingresar, al dashboard. Respeta el tema oscuro/claro del sistema.
- **¿Olvidaste tu contraseña?** → se envía un código de 6 dígitos al correo (Gmail, `config/mail.php`). El código se guarda cifrado en `recuperaciones_password`, vence en 10 minutos, admite 5 intentos y se puede pedir uno por minuto.
- **Modo demo:** con `APP_DEBUG = true`, los usuarios del seed (`@*.demo`, que no son correos reales) no reciben el mensaje: el código se muestra en la pantalla de verificación.
- Si el correo no se puede enviar, la pantalla muestra el error y el código se descarta.

### Crear un administrador

Script de consola (no se abre desde el navegador):
```bash
C:\xampp\php\php.exe database\crear_admin.php --correo=ana@empresa.com --nombres=Ana --apellidos=Torres --password=Secreta123
```
Sin parámetros crea el administrador original de Danna.

## BOSS Copilot (Groq)

Asistente en lenguaje natural que responde **solo con datos reales** de `bossify_db`. Se abre desde el menú (**BOSS Copilot**, página completa con historial de conversaciones) o desde el botón flotante de cualquier pantalla (panel lateral).

- **API:** Groq, compatible con OpenAI y con *function calling* (`https://api.groq.com/openai/v1/chat/completions`). La configuración está en `config/ai_config.php`: `GROQ_API_KEY` (también puede venir de la variable de entorno del mismo nombre), `GROQ_MODEL`, `GROQ_ENDPOINT` y `GROQ_TIMEOUT`.
- **El modelo nunca escribe SQL.** Elige entre 10 herramientas de `modules/copilot/Tools.php`, cada una con una consulta fija y preparada, filtrada por el proyecto activo y por el permiso del rol (`copilot.usar`): `listar_requerimientos`, `pendientes_despues_ultimo_despliegue`, `resumen_avances`, `requerimientos_con_riesgo`, `buscar_evidencias`, `informe_ejecutivo`, `comparar_despliegues`, `historial_requerimiento`, `detalle_requerimiento` y `listar_despliegues`.
- **Hasta 5 vueltas** de herramientas por pregunta. El system prompt le prohíbe inventar datos y le pide decir cuándo no hay resultados.
- **Modo sin conexión:** sin API key, si Groq falla o si se alcanza el límite gratuito de Groq (8000 tokens por minuto, unas 2 o 3 preguntas por minuto), `Fallback.php` detecta la intención por palabras clave, usa las mismas herramientas y responde con plantillas. Se muestra el aviso "Modo sin conexión".
- **Trazabilidad:** todo queda en `conversaciones_ia`, `mensajes_ia` (usuario, asistente y herramienta, con los requerimientos citados en `referencias`) y `acciones_ia` (cada herramienta con parámetros, resultado y estado `ejecutada` o `error`). Archivar una conversación no la borra.
- **Límites:** 1000 caracteres por pregunta y 8 preguntas por minuto por usuario.

**Abrir el Copilot desde otra pantalla** (por ejemplo, desde el detalle de un requerimiento):
```php
<button type="button" class="btn btn-soft btn-sm" data-copilot-open
        data-copilot-ctx="<?= e($req['codigo']) ?>" data-copilot-title="<?= e($req['titulo']) ?>">
    <i class="bi bi-stars"></i> Analizar con Copilot
</button>
```
En JS: `BossCopilot.open({ codigo: 'REQ-004', titulo: '…', pregunta: '¿Qué riesgos tiene?' })`.

## Roles y permisos

La matriz única está en `core/auth.php` (`PERMISOS`). Se aplica en cada página (`require_permiso()`), en cada acción POST y en cada herramienta del Copilot; el menú lateral y el dashboard se arman a partir de ella. Una URL sin permiso muestra una página **403** con el diseño del sistema. Si el administrador cambia el rol de alguien o lo desactiva, rige en la siguiente petición (no hace falta volver a entrar).

| Acción | Administrador | IBR | Técnico | Gerencia |
|---|:-:|:-:|:-:|:-:|
| Ver dashboard, requerimientos, avances, evidencias, riesgos, despliegues | ✔ | ✔ | ✔ | ✔ |
| Ver incidencias | ✔ | — | ✔ | ✔ |
| Crear, editar, priorizar requerimientos y adjuntar imágenes/videos | ✔ | ✔ | — | — |
| Dar conformidad y cerrar requerimientos completados | ✔ | ✔ | — | — |
| Cambiar estado de trabajo (en sus asignados) | ✔ | — | ✔ | — |
| Asignar responsable | ✔ | — | — | — |
| Registrar avances con evidencias | ✔ | — | ✔ | — |
| Validar o rechazar evidencias | ✔ | ✔ | — | — |
| Registrar y gestionar riesgos e incidencias | ✔ | — | ✔ | — |
| Registrar despliegues | ✔ | — | ✔ | — |
| Reportes y exportación a Excel | ✔ | ✔ | — | ✔ |
| BOSS Copilot | ✔ | ✔ | ✔ | ✔ |
| Informe ejecutivo del Copilot | ✔ | — | — | ✔ |
| Usuarios y roles | ✔ | — | — | — |

**Dashboard por rol:** IBR ve sus requerimientos y lo que espera su validación (conformidad, cierre y evidencias); Técnico ve lo asignado a él, lo vencido y sus incidencias; Gerencia ve los KPIs globales, gráficos, mapa de calor y riesgos; Administrador ve lo mismo que Gerencia más el resumen de usuarios.

**Usuarios** (`modules/usuarios/`, solo administrador): listar con filtros, crear, editar, cambiar rol, activar/desactivar (nunca borrar), restablecer contraseña (se genera una temporal que se muestra una sola vez) y asignar proyectos. Todo queda en `historial_cambios`. Un administrador no puede quitarse su propio acceso y siempre debe quedar al menos un administrador activo.

## Estructura

```
config/        config.example.php · mail.example.php (Gmail) · ai_config.example.php (Groq) — las copias locales sin .example están ignoradas
core/          bootstrap, PDO, auth y permisos, CSRF, helpers, historial, subida de archivos, layout
modules/
  auth/            login, logout y recuperación de contraseña (diseño de Danna)
  dashboard/       indicadores por rol (_global, _tecnico, _ibr, _usuarios)
  requerimientos/  CRUD con adjuntos, detalle (avances, evidencias, riesgos, incidencias, historial), cierre
  avances/         registro de avances (RN01, RN02)
  evidencias/      subida y visualización de archivos
  riesgos/         riesgos manuales y detección automática
  incidencias/
  despliegues/     snapshot y comparación antes/después
  reportes/        exportación a Excel con los filtros de pantalla (PhpSpreadsheet) e historial de exportaciones
  usuarios/        gestión de usuarios, roles y proyectos (solo administrador)
  copilot/         BOSS Copilot: index (página), api (JSON), CopilotService, LlmClient (Groq), Tools, Fallback, CopilotRepo
assets/        css, js
uploads/       archivos subidos (no se versionan; acceso web bloqueado)
database/      bossyfi_db.sql (esquema) · seed.sql (demo) · migraciones/ · crear_admin.php (consola)
```

## Convenciones del equipo

- Cada página empieza con `require __DIR__ . '/../../core/bootstrap.php';` y luego `require_permiso('...')` con el permiso de la matriz de `core/auth.php` (`req.ver`, `avance.registrar`, …). Las acciones POST vuelven a comprobar el permiso en el servidor: ocultar el botón no basta.
- Los archivos `*Repo.php` y los parciales `_algo.php` no se abren desde el navegador (`.htaccess` de la raíz).
- **SQL solo con sentencias preparadas**: `db_all()`, `db_one()`, `db_value()`, `db_exec()` de `core/db.php`. Las consultas de cada módulo van en su `*Repo.php`.
- Imprimir siempre con `e()`. Todo formulario POST lleva `<?= csrf_field() ?>` y el script que lo procesa llama a `csrf_check()`.
- Todo cambio importante se registra con `historial(...)` (`core/historial.php`).
- **Nada se borra** (RN03): requerimientos, avances, riesgos e incidencias solo cambian de estado.
- Archivos: `upload_guardar()` (`core/upload.php`) valida el tipo MIME real y el tamaño.
- Cambios a la BD: nunca edites `bossyfi_db.sql`; crea un archivo nuevo en `database/migraciones/` con el siguiente número (`002_...sql`), usa `CREATE TABLE IF NOT EXISTS` / `ALTER TABLE` y avisa al equipo para que lo importe.
- Layout: definir `$pageTitle` y `$activeMenu`, incluir `core/layout/header.php` y `core/layout/footer.php`.
- `core/` es compartido: avisa al equipo antes de cambiarlo. Trabaja cada módulo en su propia rama y abre un PR hacia `main`.

## Guía de diseño

Antes de maquetar, abre **Componentes UI** (menú lateral → Equipo, o `modules/ui/index.php`): ahí está cada componente con su código para copiar.

**Base**
- Bootstrap 5.3, Bootstrap Icons, Chart.js 4 e Inter/Plus Jakarta Sans, todo por CDN. No hay nada que instalar con npm.
- Tema oscuro por defecto y claro opcional (botón de luna en la barra superior). Se guarda en `localStorage`.
- Todos los colores, espacios, radios, sombras y tiempos son **tokens CSS** en `assets/css/app.css`. Para cambiar el look, cambia los tokens, no las páginas.

**Reglas**
1. **Nunca uses colores fijos** (`#ef4444`, `text-bg-danger`, `bg-warning`) para estados o prioridades. Usa los componentes:
   - PHP: `ui_estado($r['estado'])`, `ui_prioridad($r['prioridad'])`, `ui_badge(NIVELES_RIESGO, $nivel)`…
   - CSS: `var(--c-estado-bloqueado)`, `var(--c-prioridad-alta)`…
   - JS/Chart.js: `cssVar('--c-estado-completado')`
   - Así un estado tiene el mismo color en chips, gráficos, mapa de calor y en ambos temas.
2. **Catálogos únicos** en `core/ui.php` (`ESTADOS_REQ`, `PRIORIDADES`, `NIVELES_RIESGO`, `ESTADOS_RIESGO`, `ESTADOS_INCIDENCIA`, `ESTADOS_DESPLIEGUE`, `ESTADOS_EVIDENCIA`). Para el texto plano (Excel, Copilot) usa `label(CATALOGO, $valor)`.
3. **Componentes disponibles** (`core/ui.php`):

   | Función | Uso |
   |---|---|
   | `ui_estado()` / `ui_prioridad()` / `ui_badge()` / `ui_chip()` | Badges |
   | `ui_progress($pct, 'sm'\|'md'\|'lg')` | Barra de avance (el color depende del %) |
   | `ui_kpi([...])` | Tarjeta de indicador con contador animado y variación |
   | `ui_avatar($nombre, $tamaño)` | Avatar de iniciales con color fijo por persona |
   | `ui_empty($icono, $titulo, $texto, $accion)` | Estado vacío (toda lista debe tener uno) |
   | `ui_page_head($titulo, $subtitulo, $acciones)` | Cabecera de página |
   | `tiempo_relativo($fecha)` | "hace 3 h", "ayer" (en `core/helpers.php`) |

4. **Estructura de página:** `$pageTitle`, `$activeMenu`, `header.php`, luego `ui_page_head()`, el contenido en `.card` y al final `footer.php`. Para agregar una página al menú, añade una línea en `core/layout/sidebar.php`.
5. **Tarjetas:** `.card` con `.card-header` (ícono + título + `<span class="card-sub">`). Usa `.card-hover` si es clicable y `.list-x` / `.timeline` para listas.
6. **Botones:** `btn-primary` para la acción principal (una por pantalla), `btn-soft` para las secundarias, `btn-ghost` para acciones de icono, `btn-icon` para botones cuadrados con solo icono (siempre con `aria-label`).
7. **Íconos:** solo Bootstrap Icons (`<i class="bi bi-...">`).
8. **Responsive:** prueba cada pantalla a 390 px de ancho. Las tablas van dentro de `.table-responsive`.
9. **Gráficos:** escucha el evento `bossify:theme` para repintar con los colores del tema (ver `assets/js/dashboard.js`).
10. **Peticiones AJAX:** usa `apiFetch(ruta, datos)` (`assets/js/app.js`), que ya envía el token CSRF.

## Requisitos del reto

| Criterio | Qué se verifica | Dónde se demuestra |
|---|---|---|
| **CA01** (RF01) | Crear un requerimiento y registrar evidencia multimedia | IBR: *Requerimientos → Nuevo* con adjuntos (imagen/video/PDF). Técnico: *Avances → Registrar avance* con imágenes y videos. El detalle muestra la vista previa (el video se puede adelantar). |
| **CA02** (RF02) | Consultar el % de avance registrado | Barra de progreso en el listado, el detalle, los dashboards y el Copilot; cada avance muestra % anterior → nuevo (RN02: 0–100). |
| **CA03** (RF03) | Ver los riesgos y el cierre de un requerimiento | Detalle del requerimiento: sección *Riesgos* (manuales y automáticos, también los cerrados, RN03) y aviso de cierre con fecha, quién y nota. Ej.: REQ-004 (riesgos) y REQ-001 (cerrado). |
| **CA04** (RF04) | Mostrar solo los registros del rango de fechas | *Requerimientos* o *Reportes*: filtros "Objetivo desde/hasta"; también en Avances, Evidencias, Riesgos e Incidencias. |
| **CA05** (RF05) | Abrir en Excel el seguimiento exportado | *Requerimientos → Exportar Excel* o *Reportes*: `.xlsx` con las hojas Seguimiento, Avances, Evidencias y Riesgos, con los mismos datos y filtros que la pantalla (RNF03). |
| RNF01 | Consultar un avance desde la misma solución | Lo registrado aparece al instante en el detalle, los dashboards y el Copilot. |
| RNF02 | Vínculo requerimiento → avance → evidencias | Detalle del requerimiento (miniaturas bajo cada avance) y hojas Avances/Evidencias del Excel. |
| RNF03 | Datos del seguimiento conservados al exportar | La exportación usa la misma consulta y los mismos filtros que el listado. |
