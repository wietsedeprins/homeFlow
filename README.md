# HomeFlow

Alles rond je woning, op één plek. HomeFlow is een multi-tenant B2B2C SaaS-platform
voor woningdossiers, installaties, documenten, onderhoud en professionele
dienstverlening.

## Stack

Laravel 13 · PHP 8.3+ · Vue 3 + TypeScript · Inertia 3 · Tailwind CSS 4 ·
PostgreSQL 17 · Redis 7 · Pest 4. Zie [ADR 0005](docs/ADR/0005-local-development-environment.md).

## Snel starten

Vereist: alleen Docker (Docker Desktop of OrbStack op macOS) en `make`.

```bash
make setup
```

Open <http://localhost:8000>. Readiness check: <http://localhost:8000/health>.
`make help` toont alle commando's.

- Installatie en dagelijks gebruik: [docs/RUNBOOK/LOCAL_SETUP.md](docs/RUNBOOK/LOCAL_SETUP.md)
- Handmatig testen per sprint: [docs/RUNBOOK/SPRINT_TESTING.md](docs/RUNBOOK/SPRINT_TESTING.md)
- Staging en productie: [docs/RUNBOOK/DEPLOYMENT.md](docs/RUNBOOK/DEPLOYMENT.md), [back-up en herstel](docs/RUNBOOK/BACKUP_RESTORE.md), [incidenten](docs/RUNBOOK/INCIDENT_RESPONSE.md), [release-checklist](docs/RUNBOOK/RELEASE_CHECKLIST.md)

## Controles

```bash
make check
```

CI (`.github/workflows/ci.yml`) draait dezelfde controles op elke pull request en
op pushes naar `main`, met PostgreSQL en Redis als service containers.

## Documentatie

| Document | Inhoud |
| --- | --- |
| [CLAUDE.md](CLAUDE.md) | Werkwijze, regels en sprintplan |
| [docs/PRODUCT_SPEC.md](docs/PRODUCT_SPEC.md) | Productvereisten (PRD) |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Technische architectuur |
| [docs/DATABASE.md](docs/DATABASE.md) | Databaseontwerp |
| [docs/SECURITY.md](docs/SECURITY.md) | Security- en privacybaseline |
| [docs/MVP_SCOPE.md](docs/MVP_SCOPE.md) | MVP-scope |
| [docs/DEVELOPMENT_ROADMAP.md](docs/DEVELOPMENT_ROADMAP.md) | Roadmap |
| [docs/ADR/](docs/ADR) | Architecture Decision Records |
| [docs/RUNBOOK/](docs/RUNBOOK) | Operationele runbooks |
| [docs/PENTEST_REPORT.md](docs/PENTEST_REPORT.md) | Penetratietest (white-box, december 2026) |
| [marketing/README.md](marketing/README.md) | Marketingwebsite (apart gehost) |
