# ADR 0003 -- Woningtoegang: eigenaarschap, lidmaatschap en access grants

**Status:** Aanvaard · **Datum:** 10 december 2026 (Sprint 2)

## Context

De woning is het centrale object en behoort tot geen enkele organisatie (ARCHITECTURE §5.1).
Eigenaarschap, toegang en werkrelatie zijn afzonderlijke concepten (PRD §3.2). Een organisatie
mag alleen expliciet gedeelde woningen zien, en ingetrokken toegang moet meteen stoppen
(CLAUDE.md, regels 10 en 11).

Productbeslissingen van de product owner (10 december 2026), die de open punten 2 en 3 van
PRD §10 voor de MVP invullen:

- **Minimale woning in Sprint 2** (naam en adres). Type, kenmerken, adresvalidatie, archiveren
  en woningen aangemaakt door een bedrijf volgen in Sprint 3.
- **Gelijke eigenaars.** Een woning kan meerdere eigenaars hebben, allemaal met dezelfde
  rechten: beheren, toegang geven en intrekken, eigenaars en bewoners uitnodigen. Er blijft
  altijd minstens één eigenaar. Gezinsleden, bewoners en huurders hebben alleen-lezen-toegang.
- **Rechten voor bedrijven: Bekijken of Bewerken**, voor de hele woning, met een optionele
  einddatum. Delen per installatie of document volgt in Sprint 4 en 5.
- **Een bedrijf kiezen via e-mail.** De eigenaar vult het adres van een contactpersoon in. Een
  eigenaar of beheerder van het bedrijf aanvaardt voor zijn organisatie. Er is geen
  doorzoekbare bedrijvenlijst.

## Opties

1. Eén tabel met "rollen op een woning" voor iedereen (personen en organisaties).
2. Drie afzonderlijke relaties: `property_ownerships`, `property_memberships` (personen) en
   `property_access_grants` (organisaties), samen beoordeeld door één service.
3. PostgreSQL Row Level Security als primaire controle.

## Beslissing

Optie 2, zoals ARCHITECTURE §6.1 voorziet.

- `App\Domain\Access\PropertyAccess` is de enige plek die beslist wie een woning mag zien,
  wijzigen of de toegang mag beheren. `PropertyPolicy` gebruikt die service. Elke controle leest
  de relaties opnieuw uit de database; er is geen cache over requests heen.
- **Eigenaar:** alle rechten. **Lid** (gezinslid, bewoner, huurder): alleen lezen.
- **Organisatie:** alleen via een *actieve* grant aan de organisatie waarin de gebruiker op dat
  moment werkt (de organisatiecontext uit ADR 0006). Actief betekent: aanvaard, niet
  ingetrokken en de einddatum niet voorbij. Daarbovenop telt de organisatierol (zie
  `docs/PERMISSIONS.md`): beheerders en managers mogen bewerken als de grant dat toelaat,
  alleen-lezen-leden mogen alleen bekijken, en **technici krijgen geen toegang via een grant**;
  zij krijgen later alleen toegang via toegewezen werkorders (Sprint 8).
- Een organisatie ziet de woninggegevens, maar niet de namen of e-mailadressen van eigenaars
  en bewoners (dataminimalisatie).
- Wie helemaal geen toegang heeft, krijgt **404** (geen bestaanslek). Wie de woning mag zien
  maar een actie niet mag uitvoeren, krijgt 403.
- Grants zijn alleen voor organisaties (`grantee_organization_id`). Toegang voor personen loopt
  via eigenaarschap en lidmaatschap. Een grant begint als uitnodiging (token-hash, 72 uur
  geldig) en krijgt pas een organisatie bij aanvaarding; een CHECK-constraint dwingt af dat een
  aanvaarde grant altijd een organisatie heeft. Per woning en organisatie is er hoogstens één
  niet-ingetrokken grant.
- Historiek blijft bewaard: een beëindigd eigenaarschap krijgt `valid_until`, een verwijderd lid
  `status = removed`, een ingetrokken grant `revoked_at`. Alles wordt in `audit_logs` gelogd.
- RLS (optie 3) blijft een mogelijke extra laag voor later (ARCHITECTURE §5.4), met een apart
  ticket.

## Gevolgen

- Een gebruiker die bij twee bedrijven werkt, ziet gedeelde woningen alleen in de context van
  het bedrijf dat de grant kreeg.
- Een bedrijf kan zelf geen toegang opgeven; alleen de eigenaar trekt in. Dit kan later
  toegevoegd worden.
- Rechten wijzigen gebeurt voorlopig door in te trekken en opnieuw te delen.
- Voor de lijst van gedeelde woningen bestaat een query-scope (`PropertyAccess::sharedWith`)
  die dezelfde regels toepast als de policy. Beide worden getest.
