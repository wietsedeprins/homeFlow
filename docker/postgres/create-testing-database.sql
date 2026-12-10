-- Runs once, when the pgsql volume is first initialised.
-- The test suite uses its own database so `php artisan test` never touches development data.
SELECT 'CREATE DATABASE homeflow_testing'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'homeflow_testing')\gexec
