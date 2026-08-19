# Engeen

Opinionated SPA-oriented PHP framework built on [Exhaust](https://packagist.org/packages/seba1rx/exhaust).

All HTTP communication is JSON. The frontend drives navigation via XHR; the backend responds with **Commands** that the JS client executes (inject HTML, run scripts, show dialogs, etc.).

**Requirements:** PHP >= 8.4

---

## Installation

```bash
git clone https://github.com/seba1rx/engeen.git my-project
cd my-project
composer install
php bin/publish-assets.php   # copies engeen.js + dialog drivers into public/assets/js
```

`public/assets/*` ships as an empty scaffold. `bin/publish-assets.php` publishes the framework's own JS client (`engeen.js` and its dialog drivers) from the `seba1rx/exhaust` package into `public/assets/js`. Everything else the bundled templates in `resources/engeen_templates/` reference — jQuery, a Bootstrap admin theme under `assets/tpl/`, SweetAlert2, Icomoon icons — is third-party and not published by this script; supply it yourself or trim those templates.

---

## Directory structure

```
App/
  Controllers/      # Application controllers
  Middlewares/      # Invokable middleware classes
  Models/           # Eloquent models
Database/
  Migration.php     # Schema up() / down()
bin/
  migrate.php       # Run migrations from CLI
  seed.php          # Seed the database from CLI
config/
  config.php        # Main configuration
  routes.php        # Route definitions
  constants.php     # Global constants
  eloquent.php      # DB connection bootstrap
  templating/       # One file per template engine
public/
  index.php         # Entry point
  assets/           # CSS, JS, images, libraries
resources/
  templates/        # App views
  engeen_templates/ # Framework views (landing, login, main, demos)
  html_curtains/    # Static HTML error pages
storage/
  logs/
  templates_compile/
  templates_cache/
bootstrap.php       # Framework bootstrap (loaded by index.php and bin/)
```

---

## Bootstrap

`public/index.php` is the HTTP entry point. It delegates everything to `bootstrap.php` at the project root, which loads the autoloader, config, Eloquent, and the session manager.

```php
// public/index.php
require_once __DIR__ . '/../bootstrap.php';
set_exception_handler('globalExceptionHandler');
date_default_timezone_set('America/Santiago');
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');
app()->run();
```

CLI scripts (`bin/`) do the same: `require_once __DIR__ . '/../bootstrap.php'`.

---

## Routing

Defined in `config/routes.php`. Routes are fluent and support named routes and middleware.

```php
use Exhaust\Routing\Route;

$routes = new Route();

$routes
    ->registerGetRoute('/', [App\Controllers\Wellcome::class, 'showLandingPage'])
    ->name('base');

$routes
    ->registerPostRoute('/login', [App\Controllers\Authentication\Authenticate::class, 'verifyCredentials'])
    ->name('attempt_login');

$routes
    ->registerGetRoute('/start', [App\Controllers\Wellcome::class, 'showStartPage'])
    ->name('start')
    ->middlewares(['Authentication']);

return $routes->all();
```

Supported methods: `registerGetRoute`, `registerPostRoute`, `registerPutRoute`, `registerDeleteRoute`.

Route parameters use curly braces: `/users/{id}/edit`.

---

## Controllers

Controllers extend `App\Controllers\Controller` and return `Commands::all()`.

```php
namespace App\Controllers;

use Exhaust\Response\Commands;

class ExampleController extends Controller
{
    public function index(): array
    {
        $html = app()->render('main/starter.html.twig', ['user' => $user]);

        Commands::echo(html: $html);
        return Commands::all();
    }
}
```

The base `Controller` constructor receives the route's middleware list and runs them before the action.

---

## Middlewares

Middleware classes must be invokable and live in `App\Middlewares\`.

```php
namespace App\Middlewares;

final class Authentication
{
    public function __invoke(): void
    {
        if (!isset($_SESSION['isUser']) || !$_SESSION['isUser']) {
            header('Location: /login');
        }
    }
}
```

---

## Response — Commands

Controllers communicate with the frontend by queuing commands and returning them as JSON.

| Method | Effect on the client |
|---|---|
| `Commands::echo(html: $html)` | Replace the full page body |
| `Commands::html($nodeId, $html)` | Inject HTML into a DOM node |
| `Commands::script($js)` | Execute arbitrary JS |
| `Commands::dialog($type, $options)` | Show a SweetAlert2 dialog |
| `Commands::log($type, $text)` | `console.log` with label |
| `Commands::assignValue($var, $value)` | Assign a JS variable |
| `Commands::apiResponse($data)` | Return plain data |
| `Commands::includeScript($src)` | Dynamically load a JS file |
| `Commands::includeCss($src)` | Dynamically load a CSS file |
| `Commands::all()` | Return the queued commands array |

---

## Models

Eloquent-based. Models live in `App\Models\` and extend `Illuminate\Database\Eloquent\Model`.

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    protected $table = 'users';
    protected $fillable = ['email', 'password', 'person_id'];
    protected $hidden  = ['password'];
}
```

---

## Template engines

Configured in `config/config.php` under `template_engine.use`. Supported engines:

| Key | Engine |
|---|---|
| `twig` | Twig (default) |
| `blade` | Jenssegers Blade |
| `smarty` | Smarty |
| `plates` | League Plates |
| `piston` | Built-in Piston |

Each engine has its own config file in `config/templating/`. App templates go in `resources/templates/`, framework templates in `resources/engeen_templates/`.

Render from a controller:

```php
$html = app()->render('landing/landing.html.twig', ['key' => $value]);
```

---

## Configuration

`config/config.php` returns an array with these top-level keys:

| Key | Purpose |
|---|---|
| `debug` | Frontend / backend / database debug flags |
| `exception` | Show detail and stack trace in responses |
| `session` | `sessionLifetime` in seconds |
| `request.ignore` | Paths skipped by the router (e.g. `assets`) |
| `access` | IP whitelist for remote request validation |
| `template_engine` | Engine selection and paths |
| `DB` | Driver, host, credentials per environment |
| `mailing` | PHPMailer account definitions |
| `website` | App name, language, copyright |
| `constants` | Arbitrary constants loaded into global scope |

---

## CLI

```bash
php bin/migrate.php          # Drop and recreate all tables
php bin/seed.php             # Populate tables with base data
php bin/publish-assets.php   # Copy engeen.js + dialog drivers into public/assets/js
```

---

## Dependency

This framework depends on [seba1rx/exhaust](https://packagist.org/packages/seba1rx/exhaust) for the core engine (router, request/response, session, logging, DB, template facades).

---

## AI-assisted / agentic development

See [`llms.txt`](llms.txt) for a guide aimed at LLM coding agents — request lifecycle, copy-paste recipes for common tasks (routes, controllers, middlewares, models, Commands), and known framework gotchas. The engine-level equivalent lives at [`vendor/seba1rx/exhaust/llms.txt`](vendor/seba1rx/exhaust/llms.txt).

[`to_fix.txt`](to_fix.txt) tracks known bugs that live in the `seba1rx/exhaust` package itself (not in this repo) — kept at this project's root rather than inside `vendor/`, since anything written there is wiped on the next `composer install`/`update`.
