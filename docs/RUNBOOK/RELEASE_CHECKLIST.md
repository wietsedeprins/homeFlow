# Release-checklist

**Versie:** Sprint 11 · **Datum:** 10 december 2026

Kopieer deze lijst per release naar het releaselog (bijvoorbeeld de beschrijving van de git-tag
of een notitie) en vink af. **Een open ❌ in de blokkerende delen = niet releasen.**

## A. Code (blokkerend)

- [ ] De pull request is gemerged in `main`, en de CI is groen: backend (PHP 8.3 en 8.4),
      frontend en productie-image.
- [ ] Geen open kritieke of hoge securitybevindingen (SECURITY.md §10, laatste review).
- [ ] `composer audit` en `npm audit --audit-level=high` zijn schoon (zit in de CI).
- [ ] Nieuwe migrations zijn backward-compatible, of de rollback is beschreven
      (DEPLOYMENT.md §8).
- [ ] Er is een tag gemaakt, bijvoorbeeld `v1.0.0`.

## B. Staging (blokkerend)

- [ ] Dezelfde tag staat op staging (DEPLOYMENT.md §7).
- [ ] `php artisan homeflow:release-check` op staging: alles ✅.
- [ ] `/health/details` op staging: alles `ok`.
- [ ] Hersteltest van de **productie**back-up is geslaagd (BACKUP_RESTORE.md §3). Datum:
      ________
- [ ] UAT-scenario's zijn doorlopen en zonder blokkerende fouten (UAT.md). Door: ________
- [ ] Testmail (registratie of uitnodiging) komt aan in Gmail en Outlook, niet in spam.
- [ ] Mollie-testbetaling (test_-sleutel) activeert een abonnement via de echte webhook.

## C. Productie (blokkerend)

- [ ] Een handmatige back-up vlak vóór de release is geslaagd.
- [ ] `homeflow:release-check` op productie: alles ✅ (live-sleutel, S3, back-ups, SMTP).
- [ ] Uitgerold volgens DEPLOYMENT.md §7; `/health` en `/health/details` zijn ok.
- [ ] Smoke test: aanmelden, een woning openen, een document downloaden, de abonnementspagina.
- [ ] Uptime-controles zijn actief en sturen alarm (eenmalig getest: een fout token geeft 404,
      en de controle gaat in alarm).

## D. Eerste productie-release (eenmalig, blokkerend)

- [ ] DNS, HTTPS en de SPF-, DKIM- en DMARC-records zijn ingesteld en gecontroleerd.
- [ ] Documentbucket: privé, versioning aan, geen publieke toegang.
- [ ] Back-upbucket: apart, met retentie of lifecycle, en de sleutel zonder verwijderrecht waar
      mogelijk.
- [ ] De age-privésleutel en `APP_KEY` staan op twee veilige plekken buiten de server.
- [ ] Een volledig herstel is minstens één keer geoefend op een lege server
      (BACKUP_RESTORE.md §4), binnen de RTO.
- [ ] Privacy en contract: privacyverklaring, algemene voorwaarden en verwerkersovereenkomst
      voor bedrijven zijn klaar (SECURITY.md §10: "Ontbrekende privacy- en contractuele basis").
- [ ] Prijzen en btw zijn gevalideerd met de boekhouder (ADR 0014, open punt).

## E. Na de release

- [ ] De eerste nachtelijke back-up is geslaagd (de dag erna, `/health/details`).
- [ ] Na 24 uur: geen nieuwe fouten in de logs, en geen mislukte jobs.
- [ ] De pilotgebruikers zijn geïnformeerd (wat is nieuw, hoe melden ze problemen).
