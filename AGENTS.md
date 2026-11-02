# AGENTS.md

Zap is a lightweight PHP framework. `core/` and `CLI/` contain reusable framework code; `app/` is a minimal starter application whose only web route is `/`. The homepage welcomes users and links to the hosted documentation at https://zap.zainurrahman.my.id. Keep the starter app minimal unless asked to add examples or features. Treat `README.md` as user-facing setup documentation.

## Setup and commands

```powershell
composer install
Copy-Item .env.example .env
php -S localhost:8000 dev-server.php
```

Open `http://localhost:8000`. The PHP built-in server must be started from the project root using `dev-server.php`.

Vite is optional. `vite.config.js` imports `@tailwindcss/vite`, which is not declared in `package.json`; install that development dependency before running Vite:

```powershell
npm install
npm install -D @tailwindcss/vite
npm run dev
npm run build
```

Tests are plain PHP scripts:

```powershell
php tests/smoke.php
php tests/utils-smoke.php
php tests/cache-smoke.php
```

## Request flow and structure

- Boot flow: `public/index.php` -> `bootstrap/boot.php` -> `bootstrap/app.php` -> `app/Routes/main.php` -> route files in `app/Routes/`.
- Add web routes in `app/Routes/web.php`; add other route files to `$routeFiles` in `app/Routes/main.php`.
- Routes can reference controllers using short names such as `'HomeController@index'`, which resolve under `Zap\App\Controllers`.
- Controllers extend `Zap\Core\Base\BaseController`; constructor and action dependencies are container-injected. Return a `Response` from `$this->view()`, `$this->json()`, `$this->xml()`, or another response helper.
- Views use BladeOne, not Laravel Blade. The shared layout is `app/Views/layouts/app.blade.php`; controller `view()` accepts data, assets, and optional partials.
- Framework assets are registered in `config/css.php` and `config/js.php`; optional assets should be requested only by pages that use them.

## Gotchas

- `APP_ENV=production` (also the default when `.env` is missing) enables route and controller caches. Run `php console clear cache` after changing routes/controllers, or define `ZAP_DISABLE_ROUTE_CACHE` before booting when debugging.
- The app currently registers only the named `/` route. The documentation site is hosted separately; do not recreate its pages or navigation in this starter app unless requested.
- Do not hardcode the checkout directory or absolute local paths. Use `BASE_PATH` and Composer namespaces (`Zap\App`, `Zap\Core`, `Zap\CLI`).
