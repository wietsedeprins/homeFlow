# ADR 0001 -- Modulaire monoliet

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

HomeFlow wordt ontwikkeld door één ontwikkelaar met Claude Code. Het platform heeft
meerdere domeinen (Identity, Organizations, Properties, Access, Assets, Documents,
Maintenance, WorkOrders, Billing, ...) die sterk aan elkaar gekoppeld zijn via de woning.

## Opties

1. Microservices per domein.
2. Eén Laravel-applicatie met duidelijke domeingrenzen (modulaire monoliet).

## Beslissing

Optie 2. Eén Laravel-applicatie, één PostgreSQL-database, domeinlogica onder
`app/Domain/<Domein>` zodra een domein businesslogica krijgt (zie ARCHITECTURE.md §7).
Domeinen communiceren via expliciete services/events, niet via willekeurige
cross-module databasebewerkingen.

## Gevolgen

- Lage operationele complexiteit: één deployment, één database, één CI-pipeline.
- Discipline nodig om domeingrenzen te bewaken; dit gebeurt via code review.
- Later opsplitsen blijft mogelijk als een domein aantoonbaar apart moet schalen.
