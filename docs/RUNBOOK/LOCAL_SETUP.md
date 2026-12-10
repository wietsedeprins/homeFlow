# HomeFlow -- Lokale ontwikkelomgeving (Docker, macOS)

**Laatst bijgewerkt:** 10 december 2026

Alles draait in Docker. Op je Mac heb je alleen Docker en `make` nodig; PHP, Composer
en Node zitten in de app-container. Motivatie: [ADR 0005](../ADR/0005-local-development-environment.md).

## Overzicht

| Container | Doel                                   | Bereikbaar op              |
| --------- | -------------------------------------- | -------------------------- |
| `app`     | Laravel (PHP 8.4, Composer, Node 22)   | <http://localhost:8000>    |
| `queue`   | Queue worker (`queue:work`)            | --                         |
| `scheduler` | Laravel scheduler (`schedule:work`)  | --                         |
| `vite`    | Vite-devserver, optioneel (`make dev`) | <http://localhost:5173>    |
| `pgsql`   | PostgreSQL 17                          | `127.0.0.1:5432`           |
| `redis`   | Redis 7                                | `127.0.0.1:6379`           |
| `mailpit` | Vangt alle uitgaande mail op           | <http://localhost:8025>    |

Alle mail (verificatie, wachtwoordreset, uitnodigingen) gaat naar **Mailpit**; er wordt
niets echt verstuurd. Bestanden gaan naar de private lokale disk `storage/app/private`.

Demogebruikers (wachtwoord `password`) laad je met `make demo`, zie
[SPRINT_TESTING.md](SPRINT_TESTING.md).

## 1. Eenmalig: Docker installeren op macOS

1. Installeer **Docker Desktop** via <https://www.docker.com/products/docker-desktop/>
   (kies Apple Silicon of Intel, naargelang je Mac: Apple-menu → *Over deze Mac*).
   Alternatief: OrbStack (<https://orbstack.dev>); de commando's hieronder zijn identiek.
2. Start Docker Desktop en wacht tot het walvisicoon in de menubalk "running" toont.
3. Open **Terminal** en controleer:

   ```bash
   docker --version
   ```

   ```bash
   docker compose version
   ```

4. Controleer dat `make` beschikbaar is (anders stelt macOS voor de *Command Line
   Tools* te installeren; klik op *Installeren*):

   ```bash
   make --version
   ```

5. Zorg dat de poorten 8000, 5173, 5432 en 6379 vrij zijn. Draait er al een lokale
   PostgreSQL of Redis (bv. via Homebrew), stop die dan, of kies andere poorten in
   `.env` met `APP_PORT`, `VITE_PORT`, `FORWARD_DB_PORT` en `FORWARD_REDIS_PORT`.

## 2. Eenmalig: project ophalen en installeren

```bash
git clone https://github.com/wietsedeprins/homeFlow.git
```

```bash
cd homeFlow
```

```bash
make setup
```

`make setup` doet, in deze volgorde:

1. `.env` aanmaken uit `.env.example` (als die nog niet bestaat);
2. de app-image bouwen (eerste keer enkele minuten);
3. PostgreSQL en Redis starten;
4. `composer install` en `npm ci` in de container;
5. een `APP_KEY` genereren (alleen als die nog leeg is);
6. de frontend bouwen;
7. de migrations draaien;
8. alle containers starten.

Daarna draait HomeFlow op <http://localhost:8000>.

## 3. Dagelijks gebruik

| Commando       | Wat het doet                                                  |
| -------------- | ------------------------------------------------------------- |
| `make up`      | Omgeving starten                                              |
| `make down`    | Omgeving stoppen (data blijft bewaard)                        |
| `make restart` | Stoppen en opnieuw starten                                    |
| `make ps`      | Status van de containers                                      |
| `make logs`    | Logs volgen (stoppen met `Ctrl+C`)                            |
| `make shell`   | Shell in de app-container (bv. voor `php artisan ...`)        |
| `make dev`     | Vite-devserver met hot reload erbij starten                   |
| `make test`    | PHP-tests (Pest)                                              |
| `make check`   | Alle controles uit CI                                         |
| `make fresh`   | Database leegmaken en migrations opnieuw draaien              |
| `make destroy` | Alles weg, ook database- en Redis-data                        |
| `make help`    | Overzicht van alle commando's                                 |

Na een `git pull` met nieuwe dependencies of migrations:

```bash
make setup
```

`make setup` is veilig om opnieuw te draaien: het overschrijft `.env` en `APP_KEY` niet.

## 4. Controles (zelfde als CI)

```bash
make check
```

Dat draait achtereenvolgens Pint, Larastan, Pest, `vue-tsc`, ESLint, Prettier en de
productiebuild. De tests gebruiken een aparte database `homeflow_testing`, automatisch
aangemaakt bij de eerste start van de `pgsql`-container
(`docker/postgres/create-testing-database.sql`).

## 5. Health endpoints

| Endpoint  | Doel                                                                 |
| --------- | -------------------------------------------------------------------- |
| `/up`     | Liveness: Laravel antwoordt.                                         |
| `/health` | Readiness: database en cache bereikbaar. `200` of `503`, JSON met alleen `ok`/`fail` per check. |

## 6. Problemen oplossen

| Symptoom                                        | Oplossing                                                         |
| ----------------------------------------------- | ----------------------------------------------------------------- |
| `RedisException: Connection refused` of database-fout in de browser | In `.env` moet `DB_HOST=pgsql` en `REDIS_HOST=redis` staan (niet `127.0.0.1`). Daarna `make restart`. |
| `port is already allocated`                     | Andere poort in `.env` (zie stap 1.5) of het andere programma stoppen. |
| `Cannot connect to the Docker daemon`           | Docker Desktop starten en wachten tot het "running" is.           |
| Pagina blijft wit na `make dev`                 | `make down` en daarna `make up` (ruimt `public/hot` op).          |
| Tests: database `homeflow_testing` bestaat niet | `docker compose exec pgsql createdb -U homeflow homeflow_testing` |
| Alles opnieuw vanaf nul                         | `make destroy` en daarna `make setup`                             |

## 7. Regels

- Gebruik alleen synthetische testdata (`APP_FAKER_LOCALE=nl_BE`).
- Commit nooit `.env`, dumps of echte klantbestanden.
- De credentials in `.env.example` en `docker-compose.yml` zijn uitsluitend voor lokaal
  gebruik; poorten zijn enkel aan `127.0.0.1` gebonden.
- De dev-image (`docker/app/Dockerfile`) is geen productie-image.
