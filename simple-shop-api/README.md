# Simple Shop API

Learning-focused Laravel 12 REST API backed by PostgreSQL.

## Requirements

- PHP 8.3+
- Composer 2
- PostgreSQL 14+

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create a PostgreSQL database and user, then set the `DB_*` values in `.env`. Set a strong `SUPER_ADMIN_PASSWORD` containing at least 12 characters.

```bash
php artisan migrate:fresh --seed
php artisan serve
```

The API is available under `/api/v1`. Local uploads use `public/uploads`. To use Cloudinary, set `FILESYSTEM_DISK=cloudinary` and provide `CLOUDINARY_URL`.

## Verification

```bash
php artisan test
php artisan route:list --path=api/v1
```

Tests use SQLite by default. To run them against PostgreSQL, override the testing connection:

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=simple_shop_test DB_USERNAME=simple_shop DB_PASSWORD=your_password php artisan test
```
