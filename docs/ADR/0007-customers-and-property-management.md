# ADR 0007 -- Klanten, woningbeheer en archiveren

**Status:** Aanvaard voor Sprint 3 · aannames ter bevestiging door de productverantwoordelijke
**Datum:** 10 december 2026

## Context

Sprint 3 vraagt om customer CRUD, property CRUD met adresvalidatie, customer-property relaties,
een woningoverzicht en archiveren. Acceptatie: een bedrijf kan een klant en een woning
registreren, een eigenaar beheert de woning en organisatiegrenzen blijven gerespecteerd.

Het woningmodel uit ADR 0003 kent alleen toegang via eigenaarschap, lidmaatschap of een grant
die een eigenaar gaf. "Een bedrijf registreert een woning" bestond nog niet. Een aantal
productbeslissingen ontbrak. De sprint is autonoom uitgevoerd, dus voor elke open vraag is de
meest conservatieve optie gekozen. Die keuzes staan hieronder als **aanname** en kunnen worden
aangepast.

## Beslissingen

### 1. Klanten zijn tenantdata van één organisatie

- Tabel `customers` met een verplichte `organization_id`. Die wordt altijd uit de
  organisatiecontext gezet en is nooit mass assignable.
- Soorten: particulier (`private`) en bedrijf (`business`, bedrijfsnaam verplicht, btw-nummer
  optioneel).
- Adres optioneel, maar volledig als het ingevuld wordt.
- Statussen `active` en `archived`. Er is geen delete: archiveren en herstellen worden geaudit.
- Zoeken (naam, bedrijf, e-mail, telefoon, gemeente), filters (soort, status), 25 per pagina.
- **Aanname:** dezelfde persoon kan bij twee bedrijven klant zijn als twee losse records. Er is
  geen koppeling met een HomeFlow-gebruikersaccount en geen ontdubbeling.

### 2. Rechten op klanten (aanname)

| Rol        | Klanten zien | Klanten beheren | Woning registreren voor klant |
| ---------- | :----------: | :-------------: | :---------------------------: |
| owner      |      ✅      |       ✅        |              ✅               |
| admin      |      ✅      |       ✅        |              ✅               |
| manager    |      ✅      |       ✅        |              ✅               |
| viewer     |      ✅      |       ❌        |              ❌               |
| technician |      ❌      |       ❌        |              ❌               |

Nieuwe permissies: `customers.view`, `customers.manage`, `properties.create`. Een klant van een
andere organisatie geeft altijd 404.

### 3. Een klantkoppeling geeft geen toegang

- `customer_properties` is administratie van de organisatie.
- Koppelen kan alleen met woningen waartoe de organisatie **op dat moment** toegang heeft.
  Een onbekende en een niet-toegankelijke woning geven dezelfde foutmelding.
- De klantpagina toont alleen gekoppelde woningen die nog toegankelijk zijn. Na het intrekken
  van een grant blijft de koppeling bestaan, maar ze is onzichtbaar en geeft niets prijs.
- Een eigenaar ziet de klantrecords van bedrijven niet.

### 4. Een bedrijf registreert een woning (aanname)

- Een lid met `properties.create` en `properties.edit_shared` (owner, admin, manager) kiest bij
  het aanmaken "voor een klant van <organisatie>".
- De woning krijgt **geen eigenaar**. De organisatie krijgt een meteen aanvaarde grant
  *Bewerken* zonder einddatum. Daarbij wordt geen mail verstuurd; de token is willekeurig en
  wordt nooit getoond.
- Zolang er geen eigenaar is, is de organisatie **beheerder (steward)**. Ze mag:
  - de eerste eigenaar uitnodigen via de bestaande woninguitnodiging met rol *Eigenaar*;
  - die uitnodiging intrekken;
  - de woning archiveren en herstellen.
- De steward kan geen bewoners uitnodigen en geen andere bedrijven toegang geven.
- Zodra een eigenaar aanvaardt, eindigt de steward-rol. De grant blijft bestaan en de eigenaar
  beslist erover zoals over elke andere grant (intrekken werkt meteen).
- Hierdoor geldt de regel "een woning heeft altijd minstens één eigenaar" niet meer. Ze wordt:
  een woning heeft een eigenaar **of** een beheerder-organisatie. Een eigenaar kan nog steeds
  niet als laatste eigenaar vertrekken.

### 5. Archiveren (aanname)

- Een eigenaar (of de steward bij een woning zonder eigenaar) archiveert of herstelt. Niets wordt
  verwijderd.
- Een gearchiveerde woning:
  - is alleen-lezen voor iedereen, ook voor de eigenaar;
  - kan niet gedeeld worden en er kunnen geen mensen voor uitgenodigd worden;
  - blijft zichtbaar voor eigenaars en bewoners;
  - is **onzichtbaar voor organisaties**, behalve voor de steward van een woning zonder eigenaar.
- Bij herstel krijgen bestaande actieve grants hun werking terug. Er is bewust geen automatische
  intrekking, zodat herstellen geen data verliest. Een eigenaar die dat niet wil, trekt de grant
  vóór of na het archiveren in.

### 6. Woninggegevens en adresvalidatie

- Nieuwe velden: `property_type` (huis, appartement, ander gebouw), `construction_year`
  (1000 tot huidig jaar + 5) en `living_area_m2` (1 tot 100 000).
- **Aanname:** alleen landen uit de Benelux.
  - BE: 4 cijfers, niet beginnend met 0.
  - NL: `1234 AB`, genormaliseerd vanuit `1234ab`.
  - LU: 4 cijfers, `L-` wordt verwijderd.
- Het huisnummer begint met een cijfer (`12`, `12A`, `12-14`). Spaties en hoofdletters worden
  genormaliseerd.
- Er is geen controle tegen een officieel adresregister (CRAB/BAG). Dat is een latere uitbreiding
  en vraagt een externe dienst.

## Gevolgen

- `PropertyAccess` kent nu `isSteward`, `canInviteOwner`, `canArchive`, `canRestore`,
  `canRegisterFor` en `archivedStewardedBy`. `sharedWith` sluit gearchiveerde woningen uit.
- Nieuwe auditevents:
  - `customer.created`, `customer.updated` (alleen veldnamen), `customer.archived`,
    `customer.restored`;
  - `customer.property_linked`, `customer.property_unlinked`;
  - `property.archived` en `property.restored` (met organisatie als de steward handelt).
- Open vragen voor de productverantwoordelijke:
  1. Mag een manager klanten beheren en woningen registreren, of alleen owner en admin?
  2. Moet archiveren door de eigenaar alle grants automatisch intrekken?
  3. Moet de steward-rol ophouden na een termijn als er nooit een eigenaar aanvaardt?
  4. Is uitbreiding buiten de Benelux nodig voor de MVP?
  5. Moeten klanten later aan een HomeFlow-account gekoppeld worden, bijvoorbeeld als
     consumentenportal-invite?
