# ADR 0008 -- Installaties en configureerbare categorieën

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 4 vraagt om installaties (assets) per woning, met categorie, merk, model, serienummer,
installatie- en garantiedatum. Acceptatiecriteria:

- een woning kan meerdere installaties hebben;
- alleen bevoegde gebruikers kunnen wijzigen;
- categorieën kunnen worden uitgebreid zonder schemawijziging voor elk nieuw veld.

`docs/ARCHITECTURE.md` noemt de tabellen `asset_categories`, `asset_category_fields`,
`asset_attribute_values` en `asset_organization_relations`.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Categorieën zijn een vaste platformlijst.** HomeFlow beheert ze in
   `config/asset_categories.php`. Bedrijven maken geen eigen categorieën. Een beheerscherm komt
   later met de platformadmin.
2. **Rechten volgen de woning.**
   - Wie de woning mag bewerken, mag installaties toevoegen, wijzigen en archiveren: eigenaars en
     organisaties met een grant *Bewerken* (owner, admin, manager).
   - Wie de woning mag bekijken, ziet de installaties: bewoners, grant *Bekijken*, viewer.
   - Technici krijgen pas toegang via werkorders (Sprint 8).
3. **Status:** *In gebruik* of *Buiten gebruik*. Een vervangen of verwijderd toestel wordt
   gearchiveerd.
4. **Archiveren valt binnen de scope.** Overdracht naar een andere woning valt erbuiten.

## Technische beslissingen

### Velden per categorie als JSONB, niet als EAV-tabel

De waarden van de extra velden staan in `assets.field_values` (JSONB-object, sleutel =
`field_key`). Er komt geen tabel `asset_attribute_values`.

- **Waarom:**
  - Eén installatie wordt altijd als geheel gelezen en geschreven.
  - Er zijn hooguit een handvol velden per installatie.
  - Er is (nog) geen zoekfunctie op technische waarden.
  - JSONB vermijdt een join per veld en het type-per-kolom-probleem van EAV.
  - Een GIN-index kan later bij nood aan zoeken.
- **Garanties:**
  - De server valideert elke waarde tegen de velddefinitie: type, keuzelijst, minimum,
    maximum en verplicht.
  - De server slaat de waarde getypeerd op.
  - Onbekende sleutels worden weggelaten.
  - Een CHECK verzekert dat `field_values` altijd een JSON-object is.
  - De frontend rendert de velden alleen en bevat geen eigen businessregels.
- **Gevolg:** bij een categoriewissel vallen de waarden van de oude categorie weg.

### Categorieën synchroniseren vanuit config

- `App\Domain\Assets\AssetCategorySync` brengt de database in lijn met de config. De sync is
  idempotent.
- Hij draait:
  - in de migration `2026_12_10_140200_sync_asset_categories`;
  - via `php artisan assets:sync-categories` na een wijziging van de config.
- Een categorie die uit de config verdwijnt, wordt **gedeactiveerd**:
  - bestaande installaties houden ze;
  - ze is niet meer kiesbaar voor nieuwe installaties.
- Een velddefinitie die verdwijnt, wordt verwijderd. Opgeslagen waarden blijven in JSON maar
  worden niet meer getoond. Regel: verwijder of hernoem nooit een `field_key` die in gebruik is.
- De config bevat alleen beschrijvende velden, geen wettelijke onderhoudsfrequenties
  (CLAUDE.md).

### Geen `asset_organization_relations` (nog niet)

- Een installatie geeft geen eigen toegang; toegang loopt altijd via de woning (ADR 0003).
- `created_by_organization_id` legt vast via welke organisatie een installatie werd toegevoegd.
  Dat is historiek, geen toegang.
- Een relatie zoals "onderhouden door" kan later komen met onderhoud en werkorders.

### Archiveren los van de status

- `archived_at` staat los van `status`, zodat herstellen de vorige status terugzet.
- Een gearchiveerde installatie is alleen-lezen.
- Bij een gearchiveerde woning zijn alle installaties alleen-lezen, omdat `canEdit` false is.

## Gevolgen

- **Nieuwe tabellen:** `asset_categories`, `asset_category_fields` en `assets`.
- **Nieuwe auditevents:** `asset.created`, `asset.updated` (alleen veldnamen),
  `asset.archived` en `asset.restored`.
- **Routes:** onder `/properties/{property}/assets/{asset}` met scoped bindings, dus een
  installatie van een andere woning geeft 404.
- **Open punten:**
  - beheerscherm voor categorieën (platformadmin);
  - overdracht van een installatie;
  - zoeken op technische gegevens;
  - koppelen aan documenten (Sprint 5), QR (Sprint 6), onderhoud (Sprint 7) en werkorders
    (Sprint 8).
