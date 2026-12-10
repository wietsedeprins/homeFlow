# HomeFlow -- Claude Code Development Pack

**Versie:** 1.0\
**Datum:** 10 december 2026\
**Doel:** Claude Code gecontroleerd inzetten voor de ontwikkeling van
HomeFlow.

------------------------------------------------------------------------

## 1. Werkwijze

Claude Code is de ontwikkelassistent. De productdocumenten zijn de bron
van waarheid.

Lees vóór implementatie: - `docs/PRODUCT_SPEC.md` -
`docs/ARCHITECTURE.md` - `docs/DEVELOPMENT_ROADMAP.md` -
`docs/SECURITY.md` - `docs/DATABASE.md` - `docs/MVP_SCOPE.md`

Als documenten nog niet bestaan, maak ze aan vanuit dit pack of vraag om
bevestiging. Verzin geen ontbrekende productbeslissingen.

### Werkcyclus per sprint

1.  Lees relevante documentatie en bestaande code.
2.  Vat de huidige architectuur samen.
3.  Maak een implementatieplan.
4.  Benoem aannames en open beslissingen.
5.  Implementeer in kleine, controleerbare stappen.
6.  Voeg tests toe.
7.  Voer tests, linting en build uit.
8.  Herstel fouten.
9.  Werk documentatie bij.
10. Rapporteer gewijzigde bestanden, migrations, tests en resterende
    risico's.

Geen grote refactors zonder voorafgaand voorstel.

------------------------------------------------------------------------

## 2. CLAUDE.md -- permanente projectinstructies

Plaats onderstaande inhoud in de root van de repository als `CLAUDE.md`.

### Project

HomeFlow is een multi-tenant B2B2C SaaS-platform voor woningdossiers,
installaties, documenten, onderhoud en professionele dienstverlening.

### Productprincipes

-   De woning is het centrale object.
-   Eigenaarschap, toegang en werkrelatie zijn afzonderlijke concepten.
-   Eén gebruiker kan meerdere rollen en organisaties hebben.
-   Bedrijven mogen alleen expliciet toegestane gegevens zien.
-   De MVP bevat Home, Pro en een beperkte consumentenportal.
-   Connect, AI, white-label en native apps vallen buiten de eerste
    release tenzij expliciet opgedragen.

### Technische principes

-   Backend: Laravel.
-   Frontend: Vue 3 + TypeScript + Inertia.
-   Database: PostgreSQL.
-   Cache/queues: Redis.
-   Styling: Tailwind CSS.
-   Tests: Pest/PHPUnit en browser tests.
-   Volg bestaande Laravel-conventies.
-   Houd domeinmodules duidelijk gescheiden.
-   Gebruik migrations voor schemawijzigingen.
-   Gebruik policies voor autorisatie.
-   Gebruik Form Requests voor validatie.
-   Gebruik services/actions voor use cases met businesslogica.
-   Gebruik jobs voor asynchrone taken.
-   Gebruik transactions voor samengestelde mutaties.

### Securityregels -- niet onderhandelbaar

1.  Vertrouw nooit op frontend-verberging als toegangscontrole.
2.  Autoriseer iedere read- en write-operatie server-side.
3.  Test tenant-isolatie expliciet.
4.  Geen publieke URL's voor privébestanden.
5.  Gebruik willekeurige tokens voor QR-codes; nooit database-ID's.
6.  Log gevoelige acties.
7.  Sla geen secrets op in Git.
8.  Gebruik geen echte persoonsgegevens in testfixtures.
9.  Geen productieacties of destructieve migrations zonder expliciete
    goedkeuring.
10. Een organisatie krijgt geen algemene woningtoegang door enkel een
    werkorder.
11. Trek ingetrokken toegang onmiddellijk in voor nieuwe requests.
12. Gebruik veilige, idempotente webhookverwerking.

### Codekwaliteit

-   Voeg tests toe voor nieuwe businessregels.
-   Gebruik duidelijke namen.
-   Vermijd onnodige abstracties.
-   Geen dubbele businesslogica in frontend en backend.
-   Geen hardcoded planlimieten.
-   Geen hardcoded wettelijke onderhoudsfrequenties.
-   Valideer uploads.
-   Werk documentatie bij.
-   Behoud backward compatibility waar redelijk.
-   Meld twijfel en ontbrekende requirements.

### Verwachte opleverrapportage

Na elke taak: - Samenvatting. - Gewijzigde bestanden. - Nieuwe
migrations. - Uitgevoerde tests en resultaten. - Beveiligingsimpact. -
Openstaande punten. - Handmatige stappen voor de gebruiker.

Na elke sprint: voeg een sectie toe aan `docs/RUNBOOK/SPRINT_TESTING.md`
met stapsgewijze instructies om de sprint lokaal in Docker op macOS te
testen (voorbereiden, `make check`, handmatige tests met verwacht
resultaat, negatieve tests, opruimen) en geef die stappen ook in de
opleverrapportage.

------------------------------------------------------------------------

## 3. Projectdocumentatie die in Git moet staan

``` text
docs/
├── PRODUCT_SPEC.md
├── ARCHITECTURE.md
├── DATABASE.md
├── ERD.md
├── PERMISSIONS.md
├── SECURITY.md
├── API.md
├── MVP_SCOPE.md
├── DEVELOPMENT_ROADMAP.md
├── ADR/
│   ├── 0001-modular-monolith.md
│   ├── 0002-postgresql.md
│   ├── 0003-property-access-model.md
│   └── 0004-private-object-storage.md
└── RUNBOOK/
    ├── LOCAL_SETUP.md
    ├── DEPLOYMENT.md
    ├── BACKUP_RESTORE.md
    └── INCIDENT_RESPONSE.md
```

Bewaar beslissingen als ADR (Architecture Decision Records), met
context, opties, beslissing en gevolgen.

------------------------------------------------------------------------

## 4. Sprintplan

### Sprint 0 -- Repository en ontwikkelomgeving

**Doel:** reproduceerbare lokale omgeving.

Taken: - Laravel-project initialiseren. -
Vue/Inertia/TypeScript/Tailwind configureren. - PostgreSQL en Redis via
Docker Compose. - `.env.example` maken zonder secrets. - CI-workflow
toevoegen. - README en lokale setup. - Testframework configureren. -
Health endpoint.

Acceptatie: - Nieuwe ontwikkelaar kan lokaal starten met gedocumenteerde
commando's. - Database migrations draaien. - Frontend build slaagt. -
Basistests slagen. - CI draait bij pull request.

### Sprint 1 -- Identity en organisaties

Taken: - Registratie/login/logout. - E-mailverificatie. - Password
reset. - Users en profiles. - Organizations. - Organization
memberships. - Uitnodigingen. - Basisrollen. - Organisatiecontext
kiezen.

Acceptatie: - Gebruiker kan organisatie aanmaken. - Gebruiker kan
medewerker uitnodigen. - Uitnodiging verloopt veilig. - Gebruiker zonder
lidmaatschap krijgt geen organisatiegegevens.

### Sprint 2 -- Rollen, policies en woningtoegang

Taken: - Rollen en permissies. - Property ownership model. - Property
membership. - Access grants. - Scope en vervaldatum. - Intrekken en
aanvaarden. - Audit logging.

Acceptatie: - Eigenaarschap is niet hetzelfde als toegang. -
Organisaties zien alleen expliciet gedeelde woningen. - Ingetrokken
grants blokkeren nieuwe requests. - Negatieve autorisatietests slagen.

### Sprint 3 -- Klanten en woningen

Taken: - Customer CRUD. - Property CRUD. - Adresvalidatie. -
Customer-property relaties. - Woningoverzicht en detail. - Archiveren.

Acceptatie: - Bedrijf kan klant en woning registreren. - Eigenaar kan
woning beheren. - Organisatiegrenzen worden gerespecteerd.

### Sprint 4 -- Installaties

Taken: - Asset categories. - Assets. - Configurable attributes basis. -
Merk/model/serienummer. - Installatie- en garantiedatum. - Asset
detail. - Asset-property relatie.

Acceptatie: - Meerdere installaties per woning. - Alleen bevoegde
gebruikers kunnen wijzigen. - Categorieën kunnen worden uitgebreid
zonder schemawijziging voor elk nieuw veld.

### Sprint 5 -- Documenten

Taken: - Private object storage. - Upload/download. - Metadata. - Entity
links. - Autorisatie. - Bestandsgrootte/type validatie. - Basis preview.

Acceptatie: - Geen publieke opslag. - Download voert server-side policy
check uit. - Onbevoegde downloadtests slagen.

### Sprint 6 -- QR-codes

Taken: - Token generation. - Token hash storage. - QR rendering. -
Public safe landing page. - Revocation/rotation. - Rate limiting.

Acceptatie: - Token is niet voorspelbaar. - QR-pagina lekt geen
privégegevens. - Ingetrokken token werkt niet meer.

### Sprint 7 -- Onderhoud

Taken: - Maintenance plans. - Recurrence rules voor beperkte
MVP-scenario's. - Maintenance tasks. - Scheduler. -
E-mailherinneringen. - Completion workflow.

Acceptatie: - Taak wordt correct gegenereerd. - Geen dubbele taken bij
scheduler retries. - Gebruiker kan onderhoud afsluiten. - Geen
onbevestigde wettelijke claims.

### Sprint 8 -- Werkorders

Taken: - Work orders. - Statussen. - Toewijzing technicus. -
Werkorderlogs. - Foto's en documenten. - Technicusweergave.

Acceptatie: - Manager kan werkorder maken en toewijzen. - Technicus ziet
alleen toegewezen werk. - Afronding werkt en wordt gelogd.

### Sprint 9 -- Home-portaal

Taken: - Woningdashboard. - Installatielijst en detail. - Documenten. -
Onderhoud. - Uitnodiging aanvaarden. - Toegang intrekken. - Responsive
mobiele ervaring.

Acceptatie: - Consument kan dossier bekijken zonder Pro-interface. -
Alleen gedeelde gegevens zijn zichtbaar. - Belangrijkste mobiele flows
werken.

### Sprint 10 -- Billing

Taken: - Plans en features. - Subscription records. - Provider
checkout. - Webhook endpoint. - Idempotency. - Entitlement service. -
Upgrade/cancel flow. - Grace period.

Acceptatie: - Provider-webhook is leidend. - Dubbele webhook veroorzaakt
geen dubbele verwerking. - Planlimieten worden server-side
gecontroleerd. - Opzegging en exportbeleid werken.

### Sprint 11 -- Hardening en release

Taken: - Security review. - Tenant-isolation tests. - Performance
basiscontrole. - Back-up en restore. - Monitoring. -
E-maildeliverability. - Staging UAT. - Deployment runbook.

Acceptatie: - Geen open kritieke beveiligingsproblemen. - Restore
succesvol getest. - Release checklist afgevinkt. - Pilotgebruikers
kunnen starten.

------------------------------------------------------------------------

## 5. Promptbibliotheek

### Prompt A -- Projectanalyse vóór implementatie

``` text
Je werkt aan HomeFlow. Lees CLAUDE.md en alle relevante docs.
Analyseer de huidige repository en rapporteer:
1. huidige architectuur;
2. bestaande implementatie;
3. ontbrekende onderdelen voor de gevraagde sprint;
4. risico's en afhankelijkheden;
5. voorgesteld implementatieplan;
6. tests die nodig zijn.

Wijzig nog geen bestanden. Stel vragen als een noodzakelijke productbeslissing ontbreekt.
```

### Prompt B -- Een sprint implementeren

``` text
Implementeer Sprint [NUMMER] uit docs/DEVELOPMENT_ROADMAP.md.

Lees eerst CLAUDE.md en de relevante product-, architectuur-, database- en securitydocumenten.
Maak eerst een concreet plan met bestanden, migrations, policies, UI en tests.
Voer daarna de implementatie in kleine stappen uit.

Vereisten:
- Respecteer bestaande architectuur.
- Voeg migrations en tests toe waar nodig.
- Autoriseer iedere read- en write-operatie server-side.
- Voeg negatieve tests toe voor ongeoorloofde toegang.
- Werk documentatie bij.
- Voer tests, linting en build uit.
- Rapporteer resultaten en resterende risico's.

Breid de scope niet uit zonder toestemming.
```

### Prompt C -- Security review

``` text
Voer een gerichte security review uit op de huidige HomeFlow-wijzigingen.

Controleer:
- cross-tenant toegang;
- IDOR;
- woningtoegangsrechten;
- documentdownloads;
- QR-tokenveiligheid;
- mass assignment;
- inputvalidatie;
- CSRF/XSS;
- webhookvalidatie en idempotency;
- logging van persoonsgegevens.

Wijzig nog niets. Geef bevindingen met ernst, bestand/locatie, scenario en hersteladvies.
```

### Prompt D -- Test review

``` text
Beoordeel de testdekking van de huidige HomeFlow-module.
Identificeer ontbrekende positieve, negatieve, autorisatie-, validatie- en regressietests.
Voeg geen tests toe die niet bij de afgesproken requirements horen.
Geef eerst een testplan en voer het na goedkeuring uit.
```

### Prompt E -- Release readiness

``` text
Beoordeel of HomeFlow klaar is voor een staging- of productie-release.
Controleer migrations, tests, build, configuratie, secrets, logging, monitoring, back-ups,
restoreprocedure, privacy, toegangscontrole, foutafhandeling en deploymentdocumentatie.
Voer geen productieacties uit.
Geef een go/no-go met blockers en concrete herstelacties.
```

------------------------------------------------------------------------

## 6. Git- en branchstrategie

Voor een solo-ontwikkelaar: - `main` bevat altijd releasable code. -
Korte feature branches. - Pull request of self-review voor merge. - CI
moet slagen voor merge. - Releases krijgen tags.

Voorbeeld: - `feature/identity-organizations` -
`feature/property-access` - `feature/assets` -
`fix/document-authorization`

Commitberichten: - `feat(properties): add property creation` -
`fix(access): enforce revoked grant checks` -
`test(assets): cover organization isolation` -
`docs(security): document QR token policy`

Geen secrets, `.env`, dumps of echte klantbestanden committen.

------------------------------------------------------------------------

## 7. Definition of Ready

Een sprint is klaar om te starten wanneer: - De requirements duidelijk
zijn. - Afhankelijkheden bekend zijn. - Datamodel en rechten duidelijk
zijn. - Acceptatiecriteria bestaan. - Onopgeloste productbeslissingen
benoemd zijn.

## 8. Definition of Done

Een sprint is klaar wanneer: - Functionaliteit geïmplementeerd is. -
Validatie en autorisatie bestaan. - Tests slagen. - Security-impact
beoordeeld is. - Frontend responsive is. - Documentatie bijgewerkt is. -
CI slaagt. - Geen onopgeloste kritieke defecten bestaan.

------------------------------------------------------------------------

## 9. Eerste opdracht aan Claude Code

Gebruik deze prompt pas nadat de repository is aangemaakt en de drie
hoofddocumenten in `docs/` staan.

``` text
We starten HomeFlow.

Lees CLAUDE.md en:
- docs/PRODUCT_SPEC.md
- docs/ARCHITECTURE.md
- docs/DEVELOPMENT_ROADMAP.md
- docs/SECURITY.md
- docs/MVP_SCOPE.md

Voer nog geen volledige productontwikkeling uit.

Doel van deze eerste opdracht:
1. Controleer of de lokale ontwikkelomgeving en repositorystructuur overeenkomen met de architectuur.
2. Identificeer ontbrekende beslissingen die Sprint 0 blokkeren.
3. Maak een concreet plan voor Sprint 0.
4. Stel de minimale Docker Compose-omgeving voor Laravel, PostgreSQL en Redis voor.
5. Stel de CI-checks voor.
6. Geef de exacte lokale setup- en startcommando's.

Wijzig pas bestanden nadat het plan duidelijk is. Maak geen productieomgeving aan en gebruik geen echte secrets.
```

------------------------------------------------------------------------

## 10. Werkafspraken voor de samenwerking

-   Productwijzigingen worden eerst in de PRD vastgelegd.
-   Architectuurwijzigingen krijgen een ADR.
-   Databasewijzigingen krijgen migrations en tests.
-   Rechtenwijzigingen krijgen negatieve securitytests.
-   Nieuwe functies worden niet stilzwijgend toegevoegd.
-   Claude Code rapporteert aannames.
-   Productiegegevens worden beschermd.
-   Elke sprint eindigt met een werkende, testbare toestand.
