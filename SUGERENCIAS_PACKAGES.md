# Sugerencias para `seba1rx/exhaust` y `seba1rx/sessionadmin`

Origen: actualización del esqueleto `seba1rx/engeen` a exhaust 1.3 (rama `main`, commit `fa1c9dc`). Cada punto se
reprodujo contra las versiones de abajo; las rutas de archivo son relativas a la raíz de cada package.

| Package | Versión conocida | Commit |
|---|---|---|
| `seba1rx/exhaust` | **v1.3.0** | `eb29cb4ca19c2c8c16a42a84bd66e59b6170f70e` |
| `seba1rx/sessionadmin` | **v3.0.3** | `f1d1e7dffac1c503aa9591b5028715b6d765ce62` |

Entorno: PHP 8.4.11, `php -S`, Twig como motor de plantillas, sesiones en archivos.

---

## A. Entre los dos packages (prioridad alta)

### A1. `request.csrf => true` deja el login inutilizable: la sesión de invitado no conserva el token

- **Qué pasa:** `Exhaust\Security\Csrf::token()` guarda el token en `$_SESSION['_exhaust_csrf']`. Pero
  `SessionAdmin::activateSession()` llama a `configureGuestSession()` en cada request de un invitado, y ese método
  hace `$_SESSION = []` (`src/Session.php`, `configureGuestSession()`). El token que imprime la página nunca coincide
  con el que se verifica en el POST siguiente.
- **Consecuencia:** con `"request" => ["csrf" => true]`, todo `POST /login` responde **419**. Ningún invitado puede
  hacer un POST protegido (login, registro, recuperación de clave). El docblock de `Csrf` dice "the token survives
  login", pero no sobrevive ni entre dos requests de invitado.
- **Reproducción:** con la misma cookie, dos GET de navegación a `/` devuelven tokens distintos en
  `<meta name="csrf-token">`:
  ```bash
  id=$(curl -si http://127.0.0.1:8000/ -H 'Accept: text/html' | grep -o 'SESSION=[a-z0-9]*' | head -1)
  curl -s http://127.0.0.1:8000/ -H 'Accept: text/html' -H "Cookie: $id" | grep -o 'csrf-token" content="[^"]*'
  curl -s http://127.0.0.1:8000/ -H 'Accept: text/html' -H "Cookie: $id" | grep -o 'csrf-token" content="[^"]*'
  ```
- **Desde la app no hay salida:** `ExhaustSessionAdmin` es `final`, así que no se puede sobrescribir
  `configureGuestSession()`. Y `request.csrf` no tiene exclusión por ruta (`App.php`, chequeo antes de `isDirect()`).
- **Sugerencias**, de menor a mayor alcance:
  1. sessionadmin: que `configureGuestSession()` solo reinicie `$_SESSION['sessionadmin']` y no toque las demás claves.
     Otra opción es aceptar una lista de claves que conservar (`$guestPersistentKeys`).
  2. exhaust: que `ExhaustSessionAdmin` conserve `Csrf::SESSION_KEY` del invitado, mientras sessionadmin no cambie.
  3. exhaust: una exclusión por ruta (`->withoutCsrf()` o el atributo de grupo `'csrf' => false`), para casos
     puntuales.
- **Cómo quedó engeen:** `request.csrf => false`, con el middleware `csrf` solo en rutas autenticadas y en
  `POST /logout`. El login no lleva token; se apoya en que las rutas `spa` exigen `X-Requested-With`, que desde otro
  sitio requiere un preflight CORS.

### A2. `Secure` en la cookie de sesión detrás de un proxy TLS

- sessionadmin decide `Secure` con `$this->secure ??= isset($_SERVER['HTTPS'])` (`src/Session.php`). Detrás de un
  balanceador que termina TLS, `HTTPS` no existe y la cookie sale sin `Secure`, salvo que el servidor web lo defina a
  mano (`SetEnvIf X-Forwarded-Proto https HTTPS=on`).
- `ExhaustSessionAdmin::__construct()` solo lee `sessionLifetime`, y la clase es `final`. Desde exhaust no hay forma de
  fijar `secure` (ni `samesite`, `domain` o `path`).
- **Sugerencias:**
  - exhaust: pasar por la config `session.cookie` (`secure`, `samesite`, `domain`) a `ExhaustSessionAdmin`.
  - exhaust: usar `X-Forwarded-Proto` de un proxy listado en `request.trusted_proxies` (la misma lógica de
    `ClientIp`) para decidir `Secure`.
  - sessionadmin: aceptar `secure`/`samesite` en el constructor.

---

## B. `seba1rx/exhaust` v1.3.0

### B1. Las cortinas de mantenimiento y construcción fallan con Twig (500)

Este bug ya estaba en 1.2.1 y sigue en 1.3.0.

- `App::unavailableResponse()` hace `$this->render(CURTAINS . '/' . $curtain)` con una **ruta absoluta**. El
  `FilesystemLoader` de Twig solo acepta nombres relativos a sus rutas registradas y lanza:
  `Twig\Error\LoaderError: Unable to find template "/…/resources/html_curtains/maintainance.html"`.
  `maintenanceResponse()`, `constructionResponse()`, `enMantencion()` y `enConstruccion()` responden 500 con
  `template_engine.use = twig`.
- **Reproducción:** en una app con Twig, `app()->maintenanceResponse()->send();` después del bootstrap.
- **Sugerencia:** renderizar estas cortinas igual que las de error (`HtmlErrorRenderer`: archivo PHP incluido con
  variables en scope), sin pasar por el motor de plantillas. Otra opción es registrar `resources/html_curtains`
  como namespace del loader (`@curtains/maintainance.html`).
- **Detalle menor:** el loader del stub de Twig arma `"{$base_path}/{$pathToFrameworkTemplates}"` y queda
  `…//resources/engeen_templates` (doble barra). No rompe nada, pero aparece en los mensajes de error.

### B2. `RequireCredentialVersion` solo acepta un `Closure`

- Tal como está, no se puede usar como spec de texto en una ruta, y `route:cache` falla con closures.
- engeen lo envuelve en una clase propia (`App\Middlewares\RequireCurrentCredentials`) para registrarla como alias.
- **Sugerencia:** aceptar también el nombre de una clase invocable o de un método estático
  (`'credentials:App\Models\User::currentCredentialVersion'`). Otra opción es una interfaz
  `CredentialVersionResolver` que se pueda resolver como string.

### B3. `InteractsWithHttp` no pasa por `App::run()`

- `http()` llama a `Router::dispatch()` directamente. Por eso no aplica nada de lo que vive en `App`:
  - la diferencia navegación/async de las rutas `spa` (una navegación GET siempre renderiza el template principal);
  - `request.csrf`, `noStore()`/`no_store` y los hooks de `onResponse()`;
  - `applySessionMode()`.
- Un test puede pasar con `InteractsWithHttp` aunque en producción la misma ruta responda otra cosa. engeen tuvo que
  probar todo eso con `php -S` + curl.
- **Sugerencia:** un helper que use `App::handle()` con un `Request::create(...)` y devuelva el `Response` completo
  (o una opción `$throughApp = true`). Documentar en el README qué cubre cada uno.

### B4. `TestResponse` no expone las cabeceras como lectura

Solo existe `assertHeader()` (con igualdad exacta). Para comprobar `text/html; charset=utf-8` hay que pasar por
`$r->response->getHeader()`. **Sugerencia:** `header(string $name): ?string` y `assertHeaderContains()`.

### B5. `src/bootstrap.php` escribe en la salida en CLI

Imprime dos líneas `CliLog::info("Bootstrapping the app from CLI…")`. Una app que copie ese bootstrap ensucia la
salida de `bin/engeen` (y de cualquier comando cuya salida se parsee). **Sugerencia:** imprimir solo con `-v` o con
una variable de entorno (engeen usa `ENGEEN_VERBOSE`).

### B6. Documentar mejor que una navegación a una ruta `spa` nunca llega al controller

Es una decisión de diseño correcta, pero sorprende. En engeen 1.0 dejó guards que nunca corrían y un link a `/login`
que volvía a la landing.

- **Sugerencia:** destacarlo en el README y en `llms.txt` con un ejemplo de shell (la landing pide la vista con
  `fetch`).
- **Opcional:** un aviso en debug cuando una ruta `spa` con middlewares recibe una navegación GET.

### B7. Pendientes ya conocidos (solo como referencia)

- Carrera de la cookie de sesión en un login con requests en paralelo (la 1.2.2 está planificada y requiere
  sessionadmin ^3.0.3).

---

## C. `seba1rx/sessionadmin` v3.0.3

### C1. `configureGuestSession()` borra todo `$_SESSION` del invitado en cada request

Es la causa de A1, pero el efecto va más allá de CSRF:

- no funcionan los mensajes flash previos al login;
- no funciona un carrito de invitado;
- no funciona un estado de formulario multipaso antes de autenticarse;
- no funciona ningún token de un solo uso emitido a un invitado.

El CHANGELOG de 3.0.2 lo menciona como "existing behaviour" ("Guests start every request with an empty
`$_SESSION`"), pero no aparece en la documentación de uso.

- **Sugerencia:** reiniciar solo `$_SESSION['sessionadmin']` y dejar intactas las claves de la app.
- Si se mantiene el comportamiento actual, documentarlo de forma visible y ofrecer un punto de extensión que no
  dependa de heredar (exhaust usa una clase `final`).

### C2. `SameSite` depende solo de `ini_set`

La librería respeta `session.cookie_samesite` de PHP (bien: sale una sola cookie con ese atributo), pero no tiene
opción propia.

- **Sugerencia:** aceptar `samesite` (por defecto `Lax`) junto con `secure` (ver A2).
- Así una app que no haga el `ini_set` antes de `activateSession()` no queda sin `SameSite`.
