# ADR 0002 -- PostgreSQL als database

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

HomeFlow is multi-tenant, heeft configureerbare installatiekenmerken (JSONB), strikte
constraints (bv. access grant met exact één ontvanger) en mogelijk later Row Level
Security als extra beveiligingslaag.

## Opties

1. MySQL/MariaDB.
2. PostgreSQL.
3. SQLite voor tests, PostgreSQL in productie.

## Beslissing

PostgreSQL, ook in de testsuite. Lokaal en in CI draait PostgreSQL 17.
Tests draaien niet op SQLite, zodat PostgreSQL-specifiek gedrag (JSONB, check
constraints, UUID-type, later RLS) echt getest wordt. Primary keys zijn UUID's.

## Gevolgen

- Tests vereisen een draaiende PostgreSQL (Docker Compose lokaal, service container in CI).
- Testsuite is iets trager dan met SQLite in-memory; acceptabel.
- RLS blijft een aparte beslissing (ARCHITECTURE.md §5.4, §19 punt 6).
