# Matrimony Platform

The public matrimony website, API, and Filament staff panel are a Laravel application rooted in this repository. The Flutter member client remains under `apps/mobile`.

## Run locally

Use PHP 8.2 or later with Composer, `pdo_mysql`, GD, and Intl, plus MySQL 8 or later. On XAMPP, use `C:\xampp\php\php.exe`, enable `pdo_mysql`, GD, and Intl in `php.ini`, and set `upload_max_filesize=4M` and `post_max_size=6M`.

In PowerShell, from this repository. On XAMPP, add its PHP directory to this session's `PATH` so Composer and the `php` commands use it:

```powershell
$env:Path = "C:\xampp\php;$env:Path"
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Select-String -Path .env -Pattern '^APP_KEY=.+$' -Quiet)) {
    php artisan key:generate
}
```

For the local MySQL container, set `MYSQL_PASSWORD` and `MYSQL_ROOT_PASSWORD` in `.env`; keep `DB_PASSWORD` the same as `MYSQL_PASSWORD`. The sample uses port `3307`.

```powershell
docker compose up -d mysql
php artisan migrate --seed
php artisan filament:assets
$uploadTemp = (Resolve-Path 'storage/framework').Path
$router = (Resolve-Path 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php').Path
Set-Location public
php -d "upload_tmp_dir=$uploadTemp" -d display_errors=Off -S 127.0.0.1:8000 $router
```

Open [the website](http://127.0.0.1:8000). With the example mail settings, registration codes go to `storage/logs/laravel.log`.

For a local moderator, use `php artisan matrimony:provision-moderator tamizhan` from the repository root and visit [the staff panel](http://127.0.0.1:8000/admin). Enroll an authenticator at first sign-in. Profiles become searchable only after approval and when the member chooses to be discoverable.

Use `--role=finance`, `--role=support`, `--role=brand_admin`, or `--role=relationship_manager` to provision staff with specific duties. A finance reviewer can approve or reject offline references from the Offline Payments queue. Set the brand's transfer instructions in the Laravel environment to enable submission.

Signed-in staff can use **Change password** in the admin sidebar; changing a password requires the current password and a new 14–72 character printable ASCII password. Brand admins can add, update, and disable staff under **Administration → Staff management**. Staff records are brand-scoped, brand-admin accounts cannot be edited there, and access is disabled rather than deleting staff history.

Use `MATRIMONY_BRAND=indianmatrimony` in the Laravel environment for the second seeded brand. Each website deployment selects one brand.

### Biodata and Porutham

PDF downloads use a local Chromium executable. Set `MATRIMONY_PDF_CHROMIUM` in the Laravel environment when Chromium is outside the server's path or Chrome uses a non-default Windows location. The Laravel service account needs a working browser sandbox and write access to its private storage directory.

Approved members enable 10 Porutham under My profile settings and supply a birth star and pada. Traditional checks and preference scores are computed locally. To enable AI-assisted ordering for the top suggestions, set `MATRIMONY_PORUTHAM_OLLAMA_MODEL` to a locally installed model served by Ollama on `127.0.0.1:11434`. Only anonymous scores and check counts are sent to the local service. The built-in order is used whenever the model is unavailable.

## Hostinger deployment

Deploy the repository root to `public_html`. The root `.htaccess` routes requests through Laravel's `public` directory and denies direct web access to application source, dependencies, and environment files. Install production dependencies on the server with `composer install --no-dev --optimize-autoloader`; keep the production `.env` on the server and out of Git. Configure MySQL, enable PHP `intl`, `pdo_mysql`, and GD, then run `php artisan migrate --force`.

## Checks

- Backend from the repository root: `php artisan test`. The suite uses in-memory SQLite; Filament requires PHP's `intl` extension.
- Mobile from `apps/mobile`: `flutter analyze` and `flutter test`.
