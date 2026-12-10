# ADR 0011 -- Onderhoudsplannen, taken en herinneringen

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 7 vraagt onderhoudsplannen, herhaling voor beperkte MVP-scenario's, onderhoudstaken, een
scheduler, e-mailherinneringen en een afrondingsflow. Acceptatiecriteria:

- een taak wordt correct aangemaakt;
- een herhaalde schedulerrun maakt geen dubbele taken;
- de gebruiker kan onderhoud afsluiten;
- er staan geen onbevestigde wettelijke claims in de app.

Uit `PRODUCT_SPEC.md` (MAINT-001 tot MAINT-007) en `CLAUDE.md`: geen hardcoded wettelijke
onderhoudsfrequenties, en geen wettelijke verplichtingen zonder gevalideerde bron.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Herhaling:** elke N maanden of elke N jaren (N van 1 tot 120), of eenmalig. Geen weken, geen
   vaste weekdagen of seizoensregels (MAINT-008 blijft P1).
2. **Volgende datum:** vanaf de datum waarop het onderhoud werkelijk uitgevoerd is. Annuleren
   slaat de beurt over: de volgende datum telt dan vanaf de geplande datum.
3. **Wie beheert:** wie de woning mag bewerken (eigenaars, organisaties met grant *Bewerken* en
   een rol die mag bewerken). Die maakt en wijzigt plannen, rondt taken af, annuleert en zet stop.
   Bewoners en kijkers zien het onderhoud alleen.
4. **Herinneringen:** naar de eigenaars, 14 dagen vóór de datum, plus één opvolgmail als de taak
   7 dagen te laat is. Beide aantallen zijn instelbaar via `config/homeflow.php`.

## Technische beslissingen

### Model

- `maintenance_plans` hoort bij een woning, optioneel bij een installatie van dezelfde woning
  (samengestelde FK). De frequentie is door de gebruiker gekozen; HomeFlow vult nooit een
  wettelijke frequentie in. Het formulier zegt dat ook.
- `maintenance_tasks` is één beurt van een plan. Status: `planned`, `completed` of `cancelled`.
- Een plan heeft altijd hoogstens één open taak. Na afronden of annuleren maakt dezelfde
  transactie de volgende taak aan. Een eenmalig plan wordt dan inactief.
- Stopzetten annuleert de open taak en zet het plan inactief. De historiek blijft.
- Documenten (factuur, keuringsverslag) hangen aan een taak via `documents.maintenance_task_id`
  met een samengestelde FK, zoals bij installaties (ADR 0009).
- Datumrekening zonder overloop: 31 januari + 1 maand = 28 februari.

### Idempotentie

- Een partiële unieke index `maintenance_tasks_one_open` op `maintenance_plan_id WHERE status =
  'planned'` maakt een tweede open taak onmogelijk, ook bij gelijktijdige requests of een
  herhaalde schedulerrun.
- Afronden en annuleren vergrendelen de taakrij. Een dubbele klik is een no-op (403 bij de
  tweede request).
- Een herinnering wordt eerst "geclaimd" met een voorwaardelijke update
  (`reminder_sent_at IS NULL`), pas daarna verstuurd. Twee runs versturen dus nooit tweemaal
  dezelfde mail. Wordt de datum verschoven, dan worden de vlaggen gewist en volgt er een nieuwe
  herinnering.

### Scheduler

- `php artisan maintenance:run` maakt ontbrekende open taken aan (vangnet) en verstuurt de
  herinneringen. Het draait dagelijks om 07:00 Brusselse tijd, met `withoutOverlapping` en
  `onOneServer`.
- Lokaal draait een aparte container `scheduler` met `schedule:work`.
- Mails gaan via de queue (`afterCommit`).
- Geen herinneringen voor gearchiveerde woningen, gearchiveerde installaties of stopgezette
  plannen.

### Privacy

- De mail bevat de titel van het onderhoud, de datum, de naam van de woning en een link. Geen
  adres en geen wettelijke claim.
- Het auditlog bevat alleen ids, datums en de namen van gewijzigde velden: geen titels en geen
  notities.

## Gevolgen

- Plannen per installatie of per woning werken nu. Werkorders (Sprint 8) kunnen later naar een
  onderhoudstaak verwijzen.
- Een productieomgeving heeft een scheduler nodig (cron `schedule:run` elke minuut of
  `schedule:work`). Dat staat in het deployment-runbook als open punt.
- Een bibliotheek met standaardfrequenties per categorie of regio kan later, maar alleen met een
  gevalideerde bron per regel (MAINT-007).
- Herinneringen naar bewoners of bedrijven zijn nog niet mogelijk.
