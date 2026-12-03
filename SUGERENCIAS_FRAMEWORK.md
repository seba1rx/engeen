# Sugerencias para el framework Engeen (etapa posterior a exhaust 1.3.0)

Origen: `vesubio/info/sugerencias_framework.md`. Lo que correspondía al package `seba1rx/exhaust` ya está en la rama
`feat/1.3.0` (commits `78dcd6d`, `cec032b`, `f57bd0e`, `3c65340`, `06323ba`). Aquí queda solo lo que corresponde al
esqueleto `seba1rx/engeen` o a las apps (Vesubio), con cómo adoptar cada pieza nueva de exhaust.

Antes de empezar: publicar exhaust 1.3.0 y subir el requisito en `composer.json` (`"seba1rx/exhaust": "^1.3"`). Leer
`UPGRADE.md` de exhaust, sección "1.2 → 1.3": todo cambio de comportamiento está en "Changed — check when upgrading".

---

## A. Esqueleto engeen

### A1. Adoptar los stubs de 1.3 (#3, #20)
- `config/eloquent.php`: registrar el dispatcher, como el stub de exhaust:
  `$capsule->setEventDispatcher(new Illuminate\Events\Dispatcher(new Illuminate\Container\Container()));`
  Sin él, los eventos de modelo y los observers nunca corren.
- `config/config.php`: agregar `request.csrf` (false hasta hacer A3) y `request.trusted_proxies` (`[]`, o los CIDR del
  balanceador en producción). `debug.frontend` y `debug.database` ya están en false.

### A2. Login con las piezas nuevas (#13, #19, #21)
`App/Controllers/Authentication/Authenticate.php` y `App/Models/User.php`:
- Leer la contraseña con `Request::rawString('password')`. `App/Support/RawInput` queda obsoleto: exhaust trae
  `input()` y `rawString()`. Borrarlo o dejarlo como alias deprecado.
- Usar `Exhaust\Security\Password::verify()`/`hash()`/`needsRehash()` en vez de `password_verify`/`password_hash`. Así se
  rechazan las contraseñas de más de 72 bytes en lugar de truncarlas.
- Throttle: `$attempt = (new LoginThrottle(5, 900))->attempt($email, app()->request->clientIp());`. Si es `null`,
  responder 429 con `retryAfter()`. Después de un login válido, `$attempt->succeeded()`. El intento se cuenta ANTES de
  verificar la contraseña.
- Versión de credenciales: columna `credential_version` en `users`, que se incrementa al cambiar la contraseña.
  `CredentialVersion::remember($user->credential_version)` al hacer login, y el middleware
  `new RequireCredentialVersion(fn ($id) => User::query()->whereKey($id)->value('credential_version'))` en el grupo
  autenticado.
- Pendiente ya conocido: el bug de `Authenticate` del esqueleto (está en el prompt de engeen).

### A3. CSRF en la SPA (#16)
- En el `<head>` de `resources/engeen_templates/main/starter.html.twig` (y de `login.html.twig`), agregar el meta tag de
  `Exhaust\Security\Csrf::metaTag()`. Lo más simple es pasarlo como variable de contexto (`csrf_meta`) y usar
  `{{ csrf_meta|raw }}`. El token necesita una sesión activa.
- Copiar `resources/js/engeen.js` de exhaust 1.3 a `public/`: manda `X-CSRF-Token` en todo lo que no sea GET.
- Activar `"request" => ["csrf" => true]`. Las rutas `api`/`raw` no se verifican; para un webhook con sesión, usar el
  middleware `csrf` explícito.
- Después de `Csrf::rotate()` (por ejemplo, al hacer login), enviar el token nuevo:
  `Commands::script('Engeen.setCsrfToken(' . json_encode($token) . ')')`.

### A4. Errores y reporters (#28)
- En `bootstrap.php`, reemplazar cualquier `reportUsing()` o `set_exception_handler()` por
  `ErrorResponder::addReporter(fn (Throwable $e, Request $r, array $ctx) => ...)`.
- Llamar a `ErrorResponder::convertPhpErrors()` para que los warnings se vuelvan excepciones; respeta `@`.
- `ErrorResponder::withContext(fn () => ['user' => ..., 'tenant' => Tenant::id()])` para que cada línea de error lleve
  usuario y tenant.

### A5. Controller legado y gates (#1, #2)
- `App/Controllers/Controller.php` todavía ejecuta `->middlewares()` (forma legada, `Class:arg` a mano). El pipeline de
  exhaust ya admite `'Clase:a,b'` y `->middleware()` también en rutas SPA. Migrar `RequireAuth` y los demás gates a
  `->middleware()` y dejar `->middlewares()` solo por compatibilidad.
- Los gates que hoy arman la respuesta a mano deben lanzar una `HttpException` o devolver `Commands::toResponse($status)`.
  Con 1.3, `terminate_session` ya envía los comandos encolados, así que el diálogo de "sesión expirada" llega.

### A6. Receta #1 de `llms.txt` del esqueleto (#6)
La receta de la ruta Navigation con su controller no coincide con `App::run()`. Una navegación SPA renderiza el template
principal; para un HTML propio por ruta, usar `->raw()` y devolver `Response::html(...)`. Corregir la receta y dar un
ejemplo que funcione.

### A7. Cabeceras y no-store (#15)
- Rutas con datos sensibles (perfil, administración, reportes): `->noStore()`, o el grupo `'no_store' => true`.
- Cabeceras globales (CSP, `X-Frame-Options`...): `app()->onResponse(fn (Response $r) => $r->header(...))` en el bootstrap.
  Por ruta: `Commands::header()`.

### A8. Multiempresa en el esqueleto (opcional)
El esqueleto no es multiempresa. Si se agrega un ejemplo, que use `BelongsToTenant`, `ScopedViaParent` para tablas
hijas, `Tenant::withoutIsolation()` con motivo para el trabajo entre empresas, y migraciones con
`TenantSchema::parentKey()`/`foreignKey()`.

---

## B. Vesubio (la app)

### B1. Reemplazar la tenancy propia por la de exhaust 1.3 (#9–#12, E4b, E4c)
- `BelongsToVesubio` → `Exhaust\Tenancy\BelongsToTenant` con `const TENANT_COLUMN = 'id_vesubio'`, o
  `TenantScope::$defaultColumn = 'id_vesubio'` en el bootstrap.
- `ScopedViaPadre` / `ViaPadreScope` / `HijaQueryBuilder` → `ScopedViaParent` con `const TENANT_PARENT = '<relación>'`.
- `VesubioQueryBuilder` → `TenantQueryBuilder`, que ya viene incluido en el trait. `BelongsToManyDelPadre` →
  `ParentScopedBelongsToMany`, que también cubre `morphToMany` y pivotes con `using()`.
- `Support/Tenant` de la app → `Exhaust\Tenancy\Tenant`. Ojo: dentro de `withoutIsolation()`, `Tenant::run()` vuelve a
  aislar.
- Migrar una tabla por vez y correr los tests de aislamiento de la app en cada paso. Lo que exhaust NO cubre y sigue en
  la app: la config `tenant_tables`, su auditoría y las reglas de negocio de cada tabla (`id_vesubio`).
- FKs compuestas: correr `TenantSchema::crossTenantRows()` y luego `foreignKey()` por cada tabla hija. No usar
  `SET NULL`; revisar `EXPLAIN` por `index_merge` en los `SELECT ... FOR UPDATE`.
- Validar en la app los ids relacionados que llegan en el payload a `sync()`: exhaust solo verifica que el padre sea
  propio.

### B2. Errores (#28, #14)
Quitar el wrapper de `set_error_handler` y `reportUsing()`; usar `addReporter()` + `convertPhpErrors()` (ver A4). Revisar
parsers o alertas que lean el nombre completo de la clase en el `error_log`: ahora va el nombre corto.

### B3. Cookies de sesión (#26)
Medido: con la config de Vesubio, exhaust emite 1 sola cookie en rutas normales y readonly, con strict 0 y 1. Las cookies
extra salen de la app: su `header_register_callback`, que todavía agrega `SameSite`. Quitarlo y fijar `SameSite` con
`session.cookie_samesite` en php.ini o en la config de sessionadmin.

### B4. Dashboard readonly (#24)
Agrupar las llamadas a `sessionManager->write()` del dashboard readonly en una sola por request.

### B5. Login, CSRF y versión de credenciales (#13, #16, #18, #19, #21)
Las mismas piezas que A2 y A3, aplicadas al login de Vesubio. Con proxy, poner sus CIDR en `request.trusted_proxies`;
si no, `RateLimit` y `LoginThrottle` agrupan a todos los usuarios bajo la IP del proxy.

---

## C. Pendiente del package (no es de esta etapa, como referencia)
- exhaust 1.2.2: la carrera de la cookie de sesión (diseño en `exhaust/.claude/plans/carrera-sesion/`; requiere
  sessionadmin ^3.0.3). Todavía no está implementado.
