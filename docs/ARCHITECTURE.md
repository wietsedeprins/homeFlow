# HomeFlow -- Technical Architecture Document

**Versie:** 1.0\
**Datum:** 10 december 2026\
**Status:** Technisch ontwerp -- te valideren tijdens implementatie

------------------------------------------------------------------------

## 1. Architectuurdoelen

De technische architectuur moet:

-   Een veilige multi-tenant SaaS ondersteunen.
-   Meerdere organisaties aan één woning kunnen koppelen.
-   Eigenaarschap, toegangsrechten en werkrelaties scheiden.
-   Een webapp en PWA ondersteunen.
-   Later een externe API en mobiele clients toelaten.
-   Documenten veilig opslaan.
-   Abonnementen en betalingen integreren.
-   Door één ontwikkelaar met Claude Code beheersbaar blijven.

## 2. Architectuurkeuze

### 2.1 Aanbevolen stack

  -----------------------------------------------------------------------
  Laag                                Technologie
  ----------------------------------- -----------------------------------
  Backend                             Laravel, actuele stabiele release

  Taal                                PHP, actuele ondersteunde versie

  Frontend                            Vue 3 + TypeScript

  Server/client bridge                Inertia.js

  Styling                             Tailwind CSS

  Database                            PostgreSQL

  Cache/queues                        Redis

  Bestanden                           S3-compatibele objectopslag

  Auth                                Laravel-auth stack, Sanctum voor
                                      API-token/session use cases

  Autorisatie                         Policies, Gates en domeinservices

  Betalingen                          Stripe Billing of geschikte
                                      provider na Belgische validatie

  E-mail                              Transactionele e-mailprovider

  Tests                               Pest/PHPUnit, browser tests

  Deployment                          Docker Compose op Europese VPS

  CI                                  GitHub Actions
  -----------------------------------------------------------------------

Versies worden bij projectinitialisatie vastgelegd op actuele stabiele,
ondersteunde releases. Gebruik geen prereleaseversies in productie.

### 2.2 Waarom een modulaire monoliet

Start niet met microservices. Eén Laravel-applicatie met duidelijke
domeingrenzen verlaagt operationele complexiteit.

Domeinen: - Identity - Organizations - Properties - Access - Assets -
Documents - Maintenance - WorkOrders - Billing - Marketplace -
Notifications - Administration

Communicatie tussen domeinen verloopt via expliciete services/events,
niet via willekeurige cross-module databasebewerkingen.

------------------------------------------------------------------------

## 3. Systeemcontext

``` mermaid
flowchart TB
    H[Home gebruikers]
    P[Pro gebruikers]
    A[Platform Admin]
    WEB[HomeFlow Web / PWA]
    APP[Laravel applicatie]
    DB[(PostgreSQL)]
    REDIS[(Redis)]
    FILES[(Private Object Storage)]
    PAY[Betalingsprovider]
    MAIL[Transactionele e-mail]
    MON[Monitoring]

    H --> WEB
    P --> WEB
    A --> WEB
    WEB --> APP
    APP --> DB
    APP --> REDIS
    APP --> FILES
    APP --> PAY
    APP --> MAIL
    APP --> MON
```

## 4. Deploymentarchitectuur

### 4.1 MVP-productie

-   Europese VPS.
-   Docker Compose.
-   Reverse proxy (Caddy of Nginx).
-   Laravel webcontainer.
-   Queue workercontainer.
-   Schedulerproces.
-   PostgreSQL.
-   Redis.
-   Private object storage buiten de webroot.
-   Externe transactionele e-mail.
-   Externe back-upbestemming.
-   Monitoring.

PostgreSQL en Redis mogen bij de eerste kleine installatie op dezelfde
VPS draaien, maar moeten logisch en via netwerk/firewall gescheiden
blijven. Objectopslag en offsite back-ups zijn bij voorkeur extern.

### 4.2 Omgevingen

  Omgeving     Doel              Data
  ------------ ----------------- --------------------------------------
  Local        Ontwikkeling      Synthetische data
  Staging      Acceptatietests   Synthetische of geanonimiseerde data
  Production   Klanten           Echte data

Geen productiegegevens kopiëren naar local of staging zonder formele,
veilige anonimisering en geldige reden.

### 4.3 Domeinen

-   `homeflow.be` -- marketingwebsite
-   `app.homeflow.be` -- Home en Pro
-   `connect.homeflow.be` -- Connect, later
-   `admin.homeflow.be` -- platformbeheer
-   `api.homeflow.be` -- API, later of intern vanaf begin

De eerste versie kan dezelfde applicatie en deployment gebruiken met
gescheiden routegroepen en layouts.

*Stand Sprint 12:* de marketingwebsite is een aparte, statische site in `marketing/`, apart
gehost. Ze leest de plannen en stuurt demo-aanvragen via de publieke API van de app
(`/api/public/*`, CORS alleen voor die site; ADR 0018).

------------------------------------------------------------------------

## 5. Multi-tenancy en autorisatie

### 5.1 Model

HomeFlow gebruikt een gedeelde database met `organization_id` op
organisatiegebonden records. Woningdata is niet exclusief eigendom van
een organisatie.

De toegang tot een woning verloopt via expliciete relaties:

-   property ownership;
-   property membership;
-   property access grant;
-   organization membership;
-   work-order assignment.

### 5.2 Belangrijke regels

1.  Een organisatie kan alleen eigen organisatiegegevens beheren.
2.  Een organisatie kan alleen een woning bekijken als er een geldige
    toegang of werkrelatie bestaat.
3.  Een access grant bepaalt de toegestane scope.
4.  Een werkorder geeft geen algemene toegang tot de volledige woning.
5.  Een technicus ziet alleen toegewezen werkorders en noodzakelijke
    gegevens.
6.  Een document heeft eigen autorisatiecontrole.
7.  Het intrekken van toegang moet onmiddellijk effect hebben op nieuwe
    verzoeken.
8.  Supporttoegang is beperkt, tijdelijk en auditbaar.
9.  Admin-bypass is expliciet, beperkt en gelogd.

### 5.3 Autorisatiecontrole

Elke server-side read- en write-operatie controleert: - ingelogde
gebruiker; - actieve accountstatus; - organisatie-lidmaatschap; - rol en
permissie; - woningrelatie; - scope; - recordstatus.

Frontendverberging is nooit een beveiligingsmaatregel.

### 5.4 PostgreSQL Row Level Security

RLS kan als extra verdedigingslaag gebruikt worden voor geselecteerde
tabellen. De applicatie moet de databasecontext per transactie veilig
zetten en resetten om connection-pool-lekkage te voorkomen.

RLS vervangt geen Laravel Policies. Beide lagen moeten getest worden.
Als RLS niet veilig en correct kan worden toegepast in de eerste
iteratie, zijn expliciete policies en tenant-scoped repositories
verplicht, met een afzonderlijk implementatieticket voor RLS.

------------------------------------------------------------------------

## 6. Datamodel

### 6.1 Kernentiteiten

#### Identity en organizations

-   `users`
-   `user_profiles`
-   `organizations`
-   `organization_members`
-   `organization_invitations`
-   `roles`
-   `permissions`

#### Properties

-   `properties`
-   `property_addresses`
-   `property_ownerships`
-   `property_memberships`
-   `property_access_grants`
-   `property_rooms`

#### Assets

-   `asset_categories`
-   `asset_category_fields`
-   `assets`
-   ~~`asset_attribute_values`~~ → JSONB `assets.field_values` (ADR 0008)
-   `asset_organization_relations` (later, ADR 0008)
-   `asset_qr_tokens`

#### Documents

-   `documents` (Sprint 5; koppeling aan woning en installatie via expliciete FK's, ADR 0009)
-   `document_versions` (later; nu is een nieuwe versie een nieuw document)
-   ~~`document_entity_links`~~ → expliciete FK's op `documents` (ADR 0009)
-   `document_access_grants` (later; nu per document "iedereen" of "alleen eigenaars", ADR 0009)

#### Maintenance en werkorders

-   `maintenance_plans`
-   `maintenance_tasks`
-   `work_orders`
-   `work_order_assignments`
-   `work_order_logs`
-   `work_order_attachments`

#### CRM en Connect

-   `customers`
-   `customer_contacts`
-   `customer_notes`
-   `business_profiles`
-   `service_categories`
-   `service_areas`
-   `service_requests`
-   `quotes`
-   `reviews`

#### Billing en platform

-   `plans`
-   `plan_features`
-   `subscriptions`
-   `subscription_items`
-   `billing_events`
-   `payments`
-   `notifications`
-   `notification_preferences`
-   `audit_logs`
-   `activity_logs`

### 6.2 Tabellen: belangrijke velden

#### properties

-   `id` UUID primary key
-   `name`
-   `property_type`
-   `status`
-   `country_code`
-   `street`
-   `house_number`
-   `unit`
-   `postal_code`
-   `city`
-   `construction_year` nullable
-   `living_area_m2` nullable
-   `created_by`
-   `created_at`
-   `updated_at`
-   `archived_at` nullable

#### property_ownerships

-   `id`
-   `property_id`
-   `user_id`
-   `ownership_type`
-   `valid_from`
-   `valid_until` nullable
-   `is_primary`
-   `created_at`

Gebruik geen veronderstelling dat één woning altijd maar één eigenaar
heeft. De juridische betekenis van eigenaarschap moet in de UI
voorzichtig worden geformuleerd; HomeFlow registreert door gebruikers
opgegeven relaties en verifieert geen eigendomsakte.

#### property_access_grants

-   `id`
-   `property_id`
-   `grantee_user_id` nullable
-   `grantee_organization_id` nullable
-   `granted_by_user_id`
-   `scope_type`
-   `permissions` JSONB of relationele permission records
-   `starts_at`
-   `expires_at` nullable
-   `revoked_at` nullable
-   `accepted_at` nullable
-   `created_at`

Een grant moet exact één ontvangerstype hebben: gebruiker of
organisatie. Dit wordt met databaseconstraint en applicatievalidatie
afgedwongen.

#### assets

-   `id`
-   `property_id`
-   `asset_category_id`
-   `name`
-   `brand` nullable
-   `model` nullable
-   `serial_number` nullable
-   `installation_date` nullable
-   `warranty_until` nullable
-   `status`
-   `created_by`
-   timestamps
-   `archived_at` nullable

#### documents

-   `id`
-   `storage_disk`
-   `storage_key`
-   `original_filename`
-   `mime_type`
-   `file_size`
-   `checksum`
-   `uploaded_by`
-   `classification`
-   `created_at`
-   `deleted_at` nullable

Koppelingen naar entiteiten verlopen via een gecontroleerde linktabel of
expliciete foreign keys. Vermijd ongecontroleerde polymorfe relaties als
die de autorisatie onduidelijk maken.

#### work_orders

-   `id`
-   `reference`
-   `organization_id`
-   `property_id`
-   `asset_id` nullable
-   `customer_id` nullable
-   `created_by`
-   `assigned_to_user_id` nullable
-   `status`
-   `priority`
-   `title`
-   `description`
-   `scheduled_at` nullable
-   `started_at` nullable
-   `completed_at` nullable
-   timestamps

### 6.3 Databaseregels

-   UUID's als externe identifiers.
-   Foreign keys op alle relaties.
-   Indexen op foreign keys en veelgebruikte filters.
-   Unieke constraints waar nodig, bijvoorbeeld QR-tokenhash.
-   Soft deletes alleen waar het functioneel en juridisch zinvol is.
-   Tijdstempels in UTC opslaan.
-   Land en adres structureren.
-   Valuta als ISO-code opslaan.
-   Btw-bedragen niet als floating point opslaan.
-   Geldbedragen in integer minor units of exacte decimalen opslaan.
-   Limieten niet hardcoden in controllers.

### 6.4 ERD op hoofdlijnen

``` mermaid
erDiagram
    USERS ||--o{ ORGANIZATION_MEMBERS : joins
    ORGANIZATIONS ||--o{ ORGANIZATION_MEMBERS : has
    USERS ||--o{ PROPERTY_OWNERSHIPS : holds
    PROPERTIES ||--o{ PROPERTY_OWNERSHIPS : has
    PROPERTIES ||--o{ PROPERTY_ACCESS_GRANTS : shares
    ORGANIZATIONS ||--o{ PROPERTY_ACCESS_GRANTS : receives
    PROPERTIES ||--o{ ASSETS : contains
    ASSETS ||--o{ DOCUMENT_ENTITY_LINKS : links
    DOCUMENTS ||--o{ DOCUMENT_ENTITY_LINKS : attached
    ASSETS ||--o{ MAINTENANCE_PLANS : has
    MAINTENANCE_PLANS ||--o{ MAINTENANCE_TASKS : schedules
    PROPERTIES ||--o{ WORK_ORDERS : has
    ASSETS ||--o{ WORK_ORDERS : concerns
    ORGANIZATIONS ||--o{ WORK_ORDERS : handles
    USERS ||--o{ WORK_ORDER_ASSIGNMENTS : assigned
```

------------------------------------------------------------------------

## 7. Backendstructuur

Aanbevolen domeinstructuur:

``` text
app/
├── Domain/
│   ├── Identity/
│   ├── Organizations/
│   ├── Properties/
│   ├── Access/
│   ├── Assets/
│   ├── Documents/
│   ├── Maintenance/
│   ├── WorkOrders/
│   ├── Billing/
│   ├── Marketplace/
│   └── Notifications/
├── Http/
│   ├── Controllers/
│   ├── Middleware/
│   └── Requests/
├── Models/
├── Policies/
├── Jobs/
├── Events/
├── Listeners/
└── Support/
```

Gebruik Laravel-conventies waar mogelijk. Maak geen abstracte
frameworklaag zonder concrete noodzaak.

### 7.1 Backendregels

-   Form Request validation voor input.
-   Policies voor autorisatie.
-   Services/Actions voor belangrijke use cases.
-   Jobs voor e-mail, documentverwerking en herinneringen.
-   Events voor domeinwijzigingen.
-   Transactions voor samengestelde mutaties.
-   Idempotency voor webhookverwerking.
-   API Resources voor gecontroleerde output.
-   Logging zonder onnodige persoonsgegevens.

------------------------------------------------------------------------

## 8. Frontendstructuur

``` text
resources/js/
├── app.ts
├── layouts/
│   ├── HomeLayout.vue
│   ├── ProLayout.vue
│   ├── AdminLayout.vue
│   └── AuthLayout.vue
├── components/
│   ├── ui/
│   ├── forms/
│   ├── tables/
│   ├── property/
│   ├── asset/
│   └── documents/
├── pages/
│   ├── Home/
│   ├── Pro/
│   ├── Admin/
│   └── Auth/
├── composables/
├── types/
└── utils/
```

Gebruik TypeScript voor gedeelde datatypes en vermijd duplicatie van
serverregels in de frontend.

------------------------------------------------------------------------

## 9. API-ontwerp

API-prefix: `/api/v1`

Voorbeelden: - `GET /properties` - `POST /properties` -
`GET /properties/{property}` - `PATCH /properties/{property}` -
`POST /properties/{property}/access-grants` -
`DELETE /access-grants/{grant}` - `GET /properties/{property}/assets` -
`POST /properties/{property}/assets` -
`POST /assets/{asset}/documents` - `POST /assets/{asset}/qr-token` -
`POST /assets/{asset}/maintenance-plans` - `POST /work-orders` -
`PATCH /work-orders/{workOrder}/status`

Alle endpoints vereisen passende authenticatie en autorisatie. Gebruik
pagination, filtering, consistente foutstructuren en request validation.

### 9.1 API-beveiliging

-   Rate limiting.
-   Auth middleware.
-   Policy checks.
-   Request validation.
-   Geen mass assignment.
-   Geen directe binding zonder autorisatie.
-   Veilige foutmeldingen.
-   Idempotency waar mutaties via externe retries kunnen komen.

------------------------------------------------------------------------

## 10. Bestandsopslag

-   Private S3-compatibele bucket.
-   Geen bestanden in publieke webroot.
-   Willekeurige storage keys.
-   Originele bestandsnaam alleen als metadata.
-   MIME-type en bestandsgrootte valideren.
-   Malware-scanning voorzien als operationele uitbreiding.
-   Tijdelijke signed URLs na autorisatie.
-   Downloads loggen waar relevant.
-   Back-up en retentiebeleid documenteren.

*Stand Sprint 5 (ADR 0004):* in plaats van signed URLs streamt de app elk bestand na een
policy-check. Signed URLs kunnen later bij grote bestanden, met een nieuwe ADR.

------------------------------------------------------------------------

## 11. QR-beveiliging

QR-code bevat een cryptografisch willekeurige token, nooit een oplopend
database-ID.

Aanpak: 1. Genereer voldoende entropie met een cryptografisch veilige
random generator. 2. Bewaar bij voorkeur alleen een hash van de token.
3. Toon alleen expliciet publieke informatie zonder login. 4. Vereis
login en policy-check voor privégegevens. 5. Ondersteun intrekken en
vernieuwen. 6. Rate-limit scan-endpoints. 7. Vermijd persoonsgegevens in
QR-URL's.

*Stand Sprint 6 (ADR 0010):* naast de hash bewaren we een met `APP_KEY` versleutelde kopie van
de token, zodat een sticker opnieuw afgedrukt kan worden zonder hem ongeldig te maken.

------------------------------------------------------------------------

## 12. Background jobs en scheduler

Gebruik Redis queues voor: - E-mailverzending. -
Onderhoudsherinneringen. - Uitnodigingen. - Abonnementsynchronisatie. -
Bestandsverwerking. - Periodieke opruimtaken.

Scheduler: - Dagelijkse onderhoudstaakgeneratie. - Herinneringen. -
Verlopen uitnodigingen. - Abonnementsstatuscontrole als reconciliatie. -
Retentie- en verwijderingstaken volgens beleid.

Jobs moeten idempotent zijn en fouten kunnen retryen zonder dubbele
interventies, betalingen of notificaties te veroorzaken.

*Stand Sprint 7 (ADR 0011):* `maintenance:run` draait dagelijks om 07:00 (Europe/Brussels), met
`withoutOverlapping` en `onOneServer`. Een partiële unieke index voorkomt dubbele open taken en
herinneringen worden geclaimd vóór verzending. Lokaal draait de container `scheduler`
(`schedule:work`).

------------------------------------------------------------------------

## 13. Betalingen en abonnementen

De betalingsprovider is de bron voor betaalgebeurtenissen; HomeFlow
bewaart een lokale projectie van de abonnementsstatus.

-   Webhookhandtekening verifiëren.
-   Event-ID opslaan en duplicaten blokkeren.
-   Webhooks idempotent verwerken.
-   Plan- en featurelimieten in eigen database configureren.
-   Grace period instelbaar.
-   Opzegging en exportproces voorzien.
-   Geen kaartgegevens zelf opslaan.
-   Btw- en facturatievereisten met Belgische boekhouder valideren.

*Implementatie (Sprint 10, ADR 0014):*
- **Provider:** Mollie. Omdat Mollie zijn webhooks niet ondertekent, haalt HomeFlow de betaling
  altijd zelf op met de API-sleutel, in plaats van een handtekening te controleren.
- **Duplicaten:** de inbox `billing_events` blokkeert ze, met een unieke sleutel op (provider,
  betaling, status).
- **Code:** de domeinmodule `app/Domain/Billing` bevat:
  - `Entitlements`: toestand, limieten, telling en proefperiode;
  - `ProcessPayment`;
  - `ManageSubscription`;
  - `ExportOrganizationData`;
  - `PaymentGateway` (Mollie en fake).
- **Handhaving:** in `PropertyAccess`, `WorkOrderAccess`, `CustomerPolicy` en de acties die
  medewerkers, woningen of opslag toevoegen.

------------------------------------------------------------------------

## 14. Security en privacy

### 14.1 Baseline

-   HTTPS verplicht.
-   Secure, HttpOnly en SameSite cookies.
-   CSRF-bescherming.
-   XSS-output escaping.
-   SQL-injectionbescherming via ORM/query parameters.
-   Rate limits op login, QR en publieke formulieren.
-   MFA voor admin. *Stand Sprint 12: verplicht voor eigenaars en beheerders van een
    organisatie (ADR 0016).*
-   Secrets in environment/secret manager.
-   Geen secrets in Git.
-   Dependency updates en vulnerability checks.
-   Auditlog voor gevoelige acties.
-   Back-ups versleuteld opslaan.
-   Restore-tests uitvoeren.

### 14.2 GDPR-by-design

-   Dataminimalisatie.
-   Doelbinding.
-   Bewaartermijnen.
-   Export en correctie.
-   Verwijderingsworkflow.
-   Verwerkersovereenkomsten.
-   Verwerkingsregister.
-   Datalekprocedure.
-   Toegangsregistratie.
-   Heldere rolverdeling tussen HomeFlow en klanten.

Laat privacyverklaring, contracten, verwerkersovereenkomst en
bewaarbeleid juridisch nakijken vóór commerciële lancering.

### 14.3 Supporttoegang

Support krijgt standaard geen vrije toegang tot privéwoningdocumenten.
Tijdelijke supporttoegang vereist: - expliciete reden; - beperkte
duur; - minimale scope; - auditregistratie; - waar mogelijk goedkeuring
van de klant.

------------------------------------------------------------------------

## 15. Logging, monitoring en back-ups

### Logging

-   Applicatiefouten.
-   Queue failures.
-   Login- en beveiligingsevents.
-   Gevoelige toegangswijzigingen.
-   Betalingswebhooks.
-   Admin-acties.

Log geen wachtwoorden, tokens, volledige documentinhoud of onnodige
persoonsgegevens.

### Monitoring

-   Uptime.
-   HTTP-foutpercentages.
-   Queue-lengte.
-   Databasebeschikbaarheid.
-   Diskruimte.
-   CPU/RAM.
-   Back-upstatus.
-   E-mail- en webhookfouten.

### Back-ups

-   Automatische dagelijkse databaseback-up.
-   Regelmatige incrementele of frequente back-ups naargelang RPO.
-   Offsite opslag.
-   Encryptie.
-   Retentiebeleid.
-   Periodieke hersteltest.

Voor MVP wordt een voorlopig doel voorgesteld van RPO maximaal 24 uur en
RTO maximaal 8 uur. Deze doelen moeten worden bevestigd op basis van
bedrijfsrisico en hostingkeuze.

*Implementatie (Sprint 11, ADR 0015):*
- **Opstelling:** `docker-compose.prod.yml` met Caddy (HTTPS), PHP-FPM, queue, scheduler,
  PostgreSQL 17 en Redis, op een Linux-server naar keuze.
- **Documenten:** een private S3-bucket (`DOCUMENTS_STORAGE=s3`).
- **Back-ups:** `homeflow:backup` (dagelijks, age-versleuteld, aparte bucket) en
  `homeflow:backup-verify` (hersteltest op staging). RPO 24 uur en RTO 8 uur zijn bevestigd.
- **Monitoring:** `/health/details` met een token. Controleert database, cache, opslag, de
  heartbeats van de scheduler en de queue, mislukte jobs, schijfruimte en de leeftijd van de
  back-up. Een externe uptime-dienst controleert het endpoint.
- **Logs:** JSON naar stderr.
- **Configuratie:** `homeflow:release-check` controleert ze vóór een release.
- **Runbooks:** DEPLOYMENT, BACKUP_RESTORE, INCIDENT_RESPONSE, RELEASE_CHECKLIST en UAT in
  `docs/RUNBOOK/`.

------------------------------------------------------------------------

## 16. Testarchitectuur

-   Unit tests: domeinregels.
-   Feature tests: HTTP en autorisatie.
-   Integration tests: database, storage en queues.
-   Browser tests: kernflows.
-   Security tests: tenant-isolatie en documenttoegang.
-   Contract tests: betalingswebhooks.
-   Restore tests: back-ups.

Verplichte beveiligingstests: 1. Organisatie A kan organisatie B niet
lezen. 2. Bedrijf A kan geen niet-gedeelde woning openen. 3. Bedrijf A
kan geen gegevens van bedrijf B via IDOR openen. 4. Ingetrokken grant
blokkeert nieuwe verzoeken. 5. Documentdownload voert opnieuw
autorisatie uit. 6. Technicus ziet alleen toegewezen werkorders. 7.
QR-token kan niet worden geraden of hergebruikt na intrekking.

------------------------------------------------------------------------

## 17. CI/CD en releaseproces

GitHub Actions: 1. Composer install. 2. PHP lint/static checks. 3.
Frontend install/build. 4. Unit- en featuretests. 5. Security/dependency
checks. 6. Build artifact/image. 7. Deploy naar staging. 8. Smoke tests.
9. Handmatige goedkeuring productie. 10. Deploy en database migration.
11. Health check. 12. Rollbackprocedure indien nodig.

Databasewijzigingen moeten backward-compatible worden uitgevoerd waar
mogelijk. Gebruik expand-and-contract voor risicovolle
schemawijzigingen.

------------------------------------------------------------------------

## 18. Schaalbaarheid

MVP: - Eén applicatiecluster/VM. - Eén PostgreSQL-instance. - Redis. -
Externe objectopslag.

Bij groei: - App en workers afzonderlijk schalen. - Database managed of
afzonderlijk hosten. - Read replicas indien meetbaar nodig. - CDN voor
publieke statische assets. - Dedicated search indien PostgreSQL-search
onvoldoende wordt. - Queueprioriteiten. - Archivering en retentie.

Niet voortijdig optimaliseren. Meet eerst bottlenecks.

------------------------------------------------------------------------

## 19. Technische beslissingen die vóór implementatie bevestigd moeten worden

1.  Definitieve Laravel/PHP-versies.
2.  Hostingprovider en regio. *Beslist: provider-neutraal, EU (ADR 0015).*
3.  S3-opslagprovider. *Beslist: elke S3-compatibele provider (ADR 0015).*
4.  E-mailprovider. *Beslist: provider-neutraal via SMTP (ADR 0015).*
5.  Stripe-geschiktheid voor de gewenste Belgische facturatieflow. *Beslist: Mollie (ADR 0014).*
6.  RLS direct invoeren of als tweede beveiligingslaag na eerste
    policy-tests.
7.  Exacte eigendoms- en woningoverdrachtsregels.
8.  Definitieve access-grant scopes.
9.  Back-updoelen en retentie. *Beslist: dagelijks, 30 dagen, RPO 24 uur, RTO 8 uur (ADR 0015).*
10. Browser- en toestelondersteuning.

------------------------------------------------------------------------

## 20. Technische MVP-releasecriteria

-   Docker local environment reproduceerbaar.
-   Migrations en seeders werken.
-   CI-pipeline slaagt.
-   Multi-tenant tests slagen.
-   Geen kritieke/high security issues open.
-   Private documentopslag werkt.
-   Back-up en restore getest.
-   Queue en scheduler actief.
-   Webhookverwerking idempotent.
-   Logging en monitoring actief.
-   Staging smoke tests slagen.
-   Deployment- en rollbackdocumentatie beschikbaar.
