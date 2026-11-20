# SAMARITAN API

See `../RUNNING_GUIDE.md` for setup and `../SIRPJ_ALIGNMENT.md` for the course mapping.

Import `../database/samaritan_laravel.sql` before running migrations. The migration directory contains incremental migrations rather than a fresh schema for the complete legacy database. Do not run `migrate:fresh` on the imported database.

Run `composer install`, configure `.env`, generate the application/JWT keys, and run `php artisan migrate`. Generate API documentation with `php artisan scribe:generate`.

Run isolated regression tests with `php artisan test --filter=SirpjAlignmentTest` (requires pdo_sqlite); run all tests with `php artisan test`.
