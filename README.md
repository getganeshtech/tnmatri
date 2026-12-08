# Matrimony Platform

The public matrimony website is rendered by Laravel and Blade, using the existing brand design and assets. Laravel also provides the API and Filament staff panel, backed by MySQL for Hostinger shared hosting. The Flutter app remains a separate client and is not needed to run the Laravel website. The existing XAMPP matrimony application has its own code and database.

## Run locally

Use PHP 8.2 or later with Composer, `pdo_mysql`, GD and Intl, plus MySQL 8 or later. On XAMPP, use `C:\xampp\php\php.exe`, enable `pdo_mysql`, GD and Intl in php.ini, and set `upload_max_filesize=4M` and `post_max_size=6M`.

Set `MYSQL_PASSWORD` and `MYSQL_ROOT_PASSWORD` in the repository-root `.env`; set `DB_PASSWORD` in `apps/backend/.env` to the same value as `MYSQL_PASSWORD` before running migrations.

In PowerShell, from this repository:

```powershell
Set-Location apps/backend
composer install
Copy-Item .env.example .env
php artisan key:generate
Set-Location ..\..
Copy-Item .env.example .env
docker compose up -d mysql
Set-Location apps/backend
php artisan migrate --seed
php artisan filament:assets
$uploadTemp = (Resolve-Path 'storage/framework').Path
$router = (Resolve-Path 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php').Path
Set-Location public
php -d "upload_tmp_dir=$uploadTemp" -d display_errors=Off -S 127.0.0.1:8000 $router
```

The backend `.env` uses MySQL at `127.0.0.1:3307`; set its `DB_PASSWORD` to the same local password as `MYSQL_PASSWORD` in the repository-root `.env`. The local server uses a workspace upload directory so PHP can write temporary files without adding startup notices to API responses. Open [the website](http://127.0.0.1:8000). With the example mail settings, registration codes go to `apps/backend/storage/logs/laravel.log`.

For a local moderator, use `php artisan matrimony:provision-moderator tamizhan` from the backend and visit [the staff panel](http://127.0.0.1:8000/admin). Enroll an authenticator at first sign-in. Profiles become searchable only after approval and when the member chooses to be discoverable.

Use `--role=finance`, `--role=support`, `--role=brand_admin`, or `--role=relationship_manager` to provision staff with specific duties. A finance reviewer can approve or reject offline references from the Offline Payments queue. Set the brand's transfer instructions in the backend environment to enable submission.

Use `MATRIMONY_BRAND=indianmatrimony` in the Laravel environment for the second seeded brand. Each website deployment selects one brand.

### Biodata and Porutham

PDF downloads use a local Chromium executable. Set `MATRIMONY_PDF_CHROMIUM` in the Laravel environment when Chromium is outside the server's path or Chrome uses a non-default Windows location. The Laravel service account needs a working browser sandbox and write access to its private storage directory.

Approved members enable 10 Porutham under My profile settings and supply a birth star and pada. Traditional checks and preference scores are computed locally. To enable AI-assisted ordering for the top suggestions, set `MATRIMONY_PORUTHAM_OLLAMA_MODEL` to a locally installed model served by Ollama on `127.0.0.1:11434`. Only anonymous scores and check counts are sent to the local service. The built-in order is used whenever the model is unavailable.

## Checks

- Backend from `apps/backend`: `php artisan test` with PHP's `intl` extension enabled for Filament. The test suite uses an in-memory SQLite database. If you enable Intl per command in XAMPP, use `C:\xampp\php\php.exe -d extension=intl vendor/bin/phpunit`.
- Mobile from `apps/mobile`: `flutter analyze` and `flutter test`.
