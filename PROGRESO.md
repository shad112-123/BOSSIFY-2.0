# PROGRESO · módulo Requerimientos

Notas para continuar el trabajo de **gabito03xd** en la rama `feature/requerimientos`.
Léelas junto con `README.md`, que tiene la instalación, las convenciones y la guía de diseño.

## Reglas del equipo

- **No tocar el login ni la autenticación**: `modules/auth/`, `login()` y `logout()` de `core/auth.php`, `config/mail.php`, `database/crear_admin.php` y la migración `001_recuperaciones_password.sql`. Son de **dannav2004**.
- **No tocar el BOSS Copilot, el chatbot ni nada de IA**: el botón flotante y el panel de `core/layout/footer.php`, `modules/copilot/` y `config/ai_config.php`. Se va a quitar o cambiar al final.
- **No modificar `core/` sin preguntar antes.** Las reglas propias de un módulo van dentro de `modules/<módulo>/`.
- **RN03: nada se borra.** Requerimientos, avances, riesgos e incidencias solo cambian de estado; no hay botón ni consulta de eliminar.
- Cambios en la base de datos: nunca editar `database/bossyfi_db.sql`; crear `database/migraciones/00N_...sql` y avisar al equipo.
- Trabajar en una rama por módulo y no subir nada directamente a `main`. Pedir aprobación al usuario antes de cada commit.

## Roles

| Rol en el código | Nombre en pantalla | Usuario demo (contraseña `Bossify2026*`) |
|---|---|---|
| `administrador` | Administrador | `admin@bossify.demo` |
| `ibr` | Personal IBR (cliente) | `carla.mendoza@ibr.demo`, `jorge.salinas@ibr.demo` |
| `tecnico` | Equipo técnico | `luis.ramirez@waytech.demo`, `maria.quispe@waytech.demo`, `diego.huaman@waytech.demo` |
| `gerencia` | Gerencia Waytech | `patricia.vargas@waytech.demo` |

## Permisos aprobados en Requerimientos

| Acción | Administrador | IBR | Técnico | Gerencia |
|---|---|---|---|---|
| Ver (listado y detalle) | Sí | Sí | Sí | Sí |
| Crear | Sí | Sí | No | No |
| Editar y priorizar | Sí | Sí | No | No |
| Asignar responsable | **Sí (solo él)** | No | No | No |
| Cambiar estado | Cualquier cambio | Conformidad o devolver | Solo en los asignados a él | No |
| Cerrar | Sí | Sí | No | No |

### Cambios de estado permitidos

| Quién | De → a |
|---|---|
| Técnico responsable | Pendiente → En progreso |
| Técnico responsable | En progreso ↔ Bloqueado |
| Técnico responsable | En progreso → En revisión |
| IBR (conformidad) | En revisión → Completado (**el avance pasa a 100 %**) |
| IBR (observado) | En revisión → En progreso |
| IBR (cierre) | Completado → Cerrado |
| Administrador | Cualquier cambio, incluso reabrir uno cerrado |

- El porcentaje de avance **no se edita a mano**: lo cambian los avances del equipo técnico, salvo la conformidad, que lo fija en 100 %.
- `core/auth.php` tiene la **matriz única de permisos** (`PERMISOS`), incluidos `req.asignar` (solo administrador) y `req.cambiar_estado` (administrador, IBR y técnico). Las transiciones concretas de cada rol siguen en `RequerimientoRepo` (por ejemplo, el técnico solo en los asignados a él: `responsable_id === user_id()`). Ver la tabla completa en el README, sección "Roles y permisos".
- Cada permiso se aplica dos veces: se oculta el botón con `can()` y se valida en el servidor (`require_permiso()` o la comprobación del módulo), ignorando cualquier campo no permitido que llegue en el envío.

## Estado de Requerimientos

| Paso | Qué es | Estado |
|---|---|---|
| 1 | Listado (`index.php`) | Hecho, en `main` |
| 2 | Filtros: texto, estado, prioridad, responsable, solo abiertos, rango de `fecha_objetivo` | Hecho, en `main` |
| 3 | Detalle (`ver.php`): datos, avances en solo lectura e historial | Hecho, solo en `feature/requerimientos` |
| 4 | Crear (`form.php`): validación, código automático `REQ-NNN`, historial | Hecho, solo en `feature/requerimientos` |
| 5 | Editar datos y prioridad, asignar responsable, cambiar estado según las tablas | Hecho, solo en `feature/requerimientos` |
| 6 | Cerrar (desde Completado, con confirmación) | Hecho, solo en `feature/requerimientos` |
| 7 | Revisión final: permisos con los 4 roles, vista móvil (390 px), tema claro | Hecho, solo en `feature/requerimientos` |

Para los pasos 5 y 6: registrar cada cambio con `historial()` usando las acciones que ya existen en los datos (`cambiar_estado`, `cambiar_prioridad`, `cerrar_requerimiento`) y guardar el valor anterior y el nuevo. Al pasar a Completado, rellenar `fecha_completado`; al cerrar, `fecha_cierre`.

## Patrón de código

Archivos del módulo, en `modules/requerimientos/`:

- `RequerimientoRepo.php`: todas las consultas, filtradas por `proyecto_id()` y con sentencias preparadas (`db_all`, `db_one`, `db_value`, `db_exec`). Métodos: `listar($filtros)`, `buscar($id)`, `avances($id)`, `historial($id)`, `tecnicos()`, `crear($datos, $usuarioId)`, `actualizar(...)`, `asignarResponsable(...)`, `cambiarEstado(...)`, `cerrar(...)`, `responsables()` y reglas estáticas de permisos/transiciones.
- `index.php` (listado y filtros), `ver.php` (detalle, cambio de estado, asignación de responsable y cierre con confirmación) y `form.php` (crear y editar).

Estructura de cada página:

```php
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RequerimientoRepo.php';
require_login();                 // o require_permiso('req.crear')

// si es POST: csrf_check(), validar, guardar, historial(), flash() y redirect()

$pageTitle  = '...';
$activeMenu = 'requerimientos';
require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head('Título', 'Subtítulo', $botones);   // botones según can()
// contenido en .card
require ROOT_PATH . '/core/layout/footer.php';
```

- Componentes de `core/ui.php`: `ui_estado()`, `ui_prioridad()`, `ui_badge()`, `ui_chip()`, `ui_progress()`, `ui_avatar()`, `ui_empty()`, `ui_page_head()`. Catálogos `ESTADOS_REQ` y `PRIORIDADES`; nunca colores fijos.
- Imprimir siempre con `e()`. Todo formulario POST lleva `csrf_field()`.
- Botones: `btn-primary` para la acción principal (una por pantalla), `btn-soft` para las secundarias y `btn-ghost` para cancelar.
- Formularios: errores con `is-invalid` y `invalid-feedback`, conservando lo escrito.

## Módulos pendientes del proyecto

Están en el menú (`core/layout/sidebar.php`), pero sus carpetas aún no existen:

- **Avances y evidencias** (`modules/avances/`, `modules/evidencias/`): **Hecho en `feature/avances`**. Listado con filtros, detalle, registro de avances (RN01, RN02, permiso `avance.registrar`), adjunto y subida segura de archivos con `upload_guardar()` (`evidencia.subir`), entrega autenticada vía `archivo.php` y validación (`evidencia.validar`).
- **Riesgos** (`modules/riesgos/`): **Hecho en `feature/riesgos`**. Listado con filtros, detección automática de 4 reglas sin duplicados, detalle con cambio de estado, cierre con confirmación (RN03), formulario crear/editar y trazabilidad en historial (`riesgo.registrar`, `riesgo.gestionar`).
- **Incidencias** (`modules/incidencias/`): **Hecho en `feature/incidencias`**. Listado con filtros, detalle con asignación técnica, cambio de estado, cierre con confirmación (RN03), formulario reportar/editar e historial (`incidencia.registrar`, `incidencia.gestionar`).
- **Despliegues** (`modules/despliegues/`): **Hecho en `feature/despliegues`**. Listado con filtros, detalle con KPIs y comparación antes/después (contra estado actual o contra otro despliegue), registro con snapshot automático, edición, cambio de estado e historial (`despliegue.registrar`).

Confirmar con el equipo quién se encarga de cada uno antes de empezar.
