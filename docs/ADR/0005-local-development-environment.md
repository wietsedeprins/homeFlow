# ADR 0005 -- Lokale ontwikkelomgeving en stackversies

**Status:** Aanvaard, herzien · **Datum:** 10 december 2026 (Sprint 0)

## Context

Sprint 0 vraagt een reproduceerbare lokale omgeving met PostgreSQL en Redis via
Docker Compose. ARCHITECTURE.md §19 punt 1 vraagt de definitieve Laravel/PHP-versies
vast te leggen.

## Opties

1. Alles in containers (bv. Laravel Sail of eigen Dockerfile voor PHP/Node).
2. PHP en Node op de host; PostgreSQL en Redis in Docker Compose.

## Beslissing

Optie 1: alles in Docker, met een eigen dev-image (`docker/app/Dockerfile`, PHP 8.4 CLI,
Composer en Node 22) en een `Makefile` als enige interface (`make setup`, `make check`, ...).

**Herziening (10 december 2026):** oorspronkelijk was optie 2 gekozen. Op vraag van de
product owner is dit omgezet naar optie 1, zodat lokaal testen op macOS alleen Docker
vereist en elke sprint met dezelfde commando's getest kan worden
(zie `docs/RUNBOOK/SPRINT_TESTING.md`).

Containers: `app` (`php artisan serve`), `queue` (`queue:work`), `vite` (optioneel,
profiel `dev`), `pgsql` en `redis`. Alle poorten zijn alleen aan `127.0.0.1` gebonden.

De productie-image (reverse proxy, PHP-FPM of vergelijkbaar, worker, scheduler) wordt
apart uitgewerkt vóór staging (Sprint 11 / DEPLOYMENT.md).

Vastgelegde versies bij initialisatie:

| Component          | Versie                  |
| ------------------ | ----------------------- |
| PHP                | `^8.3`; dev-image 8.4; CI test 8.3 en 8.4 |
| Laravel            | 13.x                    |
| Inertia            | 3.x (server en `@inertiajs/vue3`) |
| Vue                | 3.5                     |
| TypeScript         | 6.x                     |
| Tailwind CSS       | 4.x                     |
| Vite               | 8.x                     |
| Pest               | 4.x                     |
| Larastan / PHPStan | 3.x / 2.x, level `max`  |
| PostgreSQL         | 17                      |
| Redis              | 7                       |
| Node               | 22 LTS                  |

Bewust **niet** gebruikt: de Laravel Vue starter kit. Die levert direct een volledige
auth-UI met integer user-ID's, wat Sprint 1-beslissingen (UUID's, rollen,
organisatiecontext) vooraf zou nemen.

## Gevolgen

- Op de host zijn alleen Docker en `make` nodig.
- Bind mounts op macOS zijn trager dan native; acceptabel voor deze projectgrootte.
- `php artisan serve` is single-threaded en alleen voor lokaal gebruik; de productie-image
  verschilt en moet in staging gevalideerd worden.
- Na `make dev` laat Vite `public/hot` achter; `make down` ruimt dit op.
- Static analysis draait met Larastan op level `max` over `app`, `config`, `database`,
  `routes` en `bootstrap/app.php`. Pest-tests worden niet geanalyseerd omdat PHPStan het
  gebonden `$this` in Pest-closures niet kent.
