# ADR 0009 -- Documenten, zichtbaarheid en verwijderen

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 5 vraagt documenten met upload en download, metadata, koppelingen aan andere objecten,
autorisatie, validatie van grootte en type, en een basisvoorbeeld. Acceptatiecriteria:

- geen publieke opslag (ADR 0004);
- een download voert een policy-check uit aan de serverkant;
- tests voor onbevoegde downloads slagen.

`docs/DATABASE.md` stelde een tabel `document_entity_links` voor, met een polymorfe koppeling
(`entity_type`, `entity_id`).

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Types en grootte:** PDF, JPG, PNG, WEBP en HEIC (foto's van een iPhone), maximaal 20 MB.
   De inhoud wordt gecontroleerd, niet alleen de extensie.
2. **Rechten volgen de woning:**
   - wie de woning mag bewerken (eigenaars, organisaties met *Bewerken*), laadt op, wijzigt en
     archiveert;
   - bewoners en wie alleen mag bekijken, kunnen bekijken en downloaden.
3. **Afschermen per document:**
   - *Iedereen met toegang tot de woning*;
   - *Alleen eigenaars*: bewoners en bedrijven zien het niet;
   - uitzondering: een bedrijf ziet altijd wat het zelf opgeladen heeft, zolang het de woning
     nog mag zien.
4. **Archiveren en definitief verwijderen:**
   - archiveren is de standaard en kan ongedaan gemaakt worden;
   - definitief verwijderen wist het bestand, maar de metadata en het auditlog blijven;
   - alleen een eigenaar kan dat, en alleen voor een gearchiveerd document.

## Technische beslissingen

### Expliciete foreign keys in plaats van polymorfe links

- `documents.property_id` is verplicht; `documents.asset_id` is optioneel.
- Een samengestelde FK `(asset_id, property_id)` → `assets(id, property_id)` maakt het
  onmogelijk om een document aan een installatie van een andere woning te hangen.
- **Waarom:** autorisatie loopt dan altijd via één woning. Een polymorfe link vraagt per
  entiteitstype een aparte autorisatieregel en is makkelijk fout te doen (IDOR).
- Werkorders (Sprint 8) en onderhoud (Sprint 7) krijgen later elk een eigen nullable FK, met
  dezelfde samengestelde constraint.

### Zichtbaarheid in één klasse

- `App\Domain\Documents\DocumentAccess` beslist wie welk document ziet. Hij bouwt op
  `PropertyAccess` (ADR 0003):
  - `canView` voor één document;
  - `visible()` voor lijsten, met dezelfde regel als query.
- "Het eigen bedrijf" betekent `uploaded_by_organization_id` = de huidige organisatie van de
  gebruiker **en** die organisatie ziet de woning nog (`PropertyAccess::viewingOrganization`).
  Na het intrekken van de grant verdwijnen dus ook de eigen uploads.
- Een document dat je niet mag zien, geeft overal 404: detail, download, voorbeeld en acties.

### Archiveren en verwijderen

- `archived_at`: het document blijft zichtbaar (onderaan de lijst) en downloadbaar, maar is
  alleen-lezen tot het hersteld wordt.
- `purged_at` en `purged_by_user_id`: het bestand wordt na de commit van de opslag gewist. De
  rij blijft, met titel, type, grootte en checksum, zodat het auditlog naar iets blijft wijzen.
  Een verwijderd document wordt nergens meer getoond of geserveerd.
- Een gearchiveerde woning is alleen-lezen: documenten blijven downloadbaar, maar opladen,
  wijzigen, archiveren en verwijderen kan niet.

### Audit

- Events:
  - `document.uploaded` (met MIME-type, grootte en zichtbaarheid);
  - `document.updated` (alleen veldnamen en de nieuwe zichtbaarheid);
  - `document.downloaded` (ook voor een voorbeeld, met `inline`);
  - `document.archived`, `document.restored` en `document.purged`.
- Titels en bestandsnamen staan nooit in het auditlog: die kunnen persoonsgegevens bevatten.

## Gevolgen

- **Nieuwe tabel:** `documents`, plus een unieke index op `assets (id, property_id)`.
- **Geen tabel** `document_entity_links`.
- **Routes:** onder `/properties/{property}/documents/{document}` met scoped bindings, plus rate
  limits:
  - opladen: 100 per uur per gebruiker;
  - downloaden en voorbeeld: 120 per minuut per gebruiker.
- **Open punten:**
  - delen van één document met een bedrijf zonder woninggrant (valt buiten de MVP);
  - een nieuwe versie van een bestand opladen (nu: nieuw document);
  - zoeken in documenten;
  - malwarescan (ADR 0004);
  - bewaartermijnen.
