# HomeFlow -- Lokale ontwikkelomgeving

**Laatst bijgewerkt:** 10 december 2026 (Sprint 0)

## Overzicht

| Onderdeel    | Waar het draait            | Versie                     |
| ------------ | -------------------------- | -------------------------- |
| PHP/Laravel  | Host                       | PHP 8.3+ · Laravel 13      |
| Node/Vite    | Host                       | Node 22 LTS · Vite 8       |
| PostgreSQL   | Docker Compose (`pgsql`)   | 17                         |
| Redis        | Docker Compose (`redis`)   | 7                          |
| Mail         | Laravel log (`MAIL_MAILER=log`) | --                    |
| Bestanden    | Private lokale disk (`storage/app/private`) | --         |

Zie [ADR 0005](../ADR/0005-local-development-environment.md) voor de motivatie.

## Vereisten

- PHP 8.3 of hoger met de extensies `pdo_pgsql`, `redis` (phpredis), `intl`, `mbstring`.
  Zonder phpredis: zet `REDIS_CLIENT=predis` en installeer `predis/predis`.
- Composer 2.
- Node.js 22 LTS en npm.
- Docker met Docker Compose v2.

## Eerste keer opzetten

```bash
git clone <repository-url> homeflow && cd homeflow
cp .env.example .env
docker compose up -d
composer run setup
```

`composer run setup` installeert PHP- en npm-dependencies, genereert een `APP_KEY`
(alleen als die nog leeg is), draait de migrations en bouwt de frontend.

## Dagelijks starten

```bash
docker compose up -d
composer run dev
```

`composer run dev` start de Laravel-server, de queue worker, de log viewer en Vite.
De app draait op <http://localhost:8000>.

## Controles (zelfde als CI)

```bash
composer run lint        # Pint, PHP code style
composer run analyse     # Larastan/PHPStan, level max
php artisan test         # Pest, tegen PostgreSQL-database homeflow_testing
npm run typecheck        # vue-tsc
npm run lint             # ESLint
npm run format:check     # Prettier
npm run build            # productiebuild
```

De tests gebruiken een aparte database `homeflow_testing`. Die wordt automatisch
aangemaakt bij de eerste start van de `pgsql`-container
(`docker/postgres/create-testing-database.sql`). Bestond je volume al vóór dit script:

```bash
docker compose exec pgsql createdb -U homeflow homeflow_testing
```

## Health endpoints

| Endpoint  | Doel                                                        |
| --------- | ----------------------------------------------------------- |
| `/up`     | Liveness: Laravel antwoordt.                                |
| `/health` | Readiness: database en cache bereikbaar. `200` of `503`, JSON met alleen `ok`/`fail` per check. |

`/health` draait zonder sessie, cookies of CSRF en geeft nooit foutdetails terug;
details staan in `storage/logs/laravel.log`.

## Opnieuw beginnen

```bash
php artisan migrate:fresh
```

Volledig wissen van lokale databases (verwijdert alle lokale data):

```bash
docker compose down -v
```

## Regels

- Gebruik alleen synthetische testdata (`APP_FAKER_LOCALE=nl_BE`).
- Commit nooit `.env`, dumps of echte klantbestanden.
- De credentials in `.env.example` en `docker-compose.yml` zijn uitsluitend voor lokaal
  gebruik; poorten zijn enkel aan `127.0.0.1` gebonden.
