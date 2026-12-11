# HomeFlow -- Database Design Notes

**Versie:** 1.0 \| **Datum:** 10 december 2026

Dit document concretiseert de kernentiteiten. Het is een
ontwerpstartpunt; migrations moeten tijdens implementatie worden
verfijnd.

## 1. Naming en datatypes

-   Tabellen in snake_case, meervoud.
-   UUID primary keys.
-   UTC timestamps.
-   Foreign keys met expliciet deletebeleid.
-   Geldbedragen in minor units of exacte decimalen.
-   JSONB alleen voor werkelijk configureerbare kenmerken/metadata, niet
    als vervanging voor relationele kerngegevens.

## 2. Kernschema

### users

-   id UUID PK
-   name
-   email unique, plus unique index op `lower(email)` *(Sprint 1)*
-   email_verified_at nullable
-   password
-   status (`active`, `suspended`; CHECK-constraint) *(Sprint 1)*
-   two_factor_secret, two_factor_recovery_codes nullable: versleuteld met de `APP_KEY`;
    two_factor_confirmed_at nullable *(Sprint 12, ADR 0016)*
-   timestamps

### organizations

-   id UUID PK
-   name
-   slug unique
-   legal_name nullable
-   vat_number nullable
-   country_code (char 2, standaard `BE`)
-   status (`active`, `archived`; CHECK-constraint)
-   created_by FK users nullable, `nullOnDelete` *(Sprint 1)*
-   timestamps

### organization_members

-   id UUID PK
-   organization_id FK
-   user_id FK
-   role
-   status
-   invited_at nullable
-   accepted_at nullable
-   removed_at nullable *(Sprint 1)*
-   unique(organization_id, user_id)

Sprint 1: `role` is een CHECK op owner/admin/manager/technician/viewer, `status` op
active/removed. FK's zijn `restrictOnDelete`. Een verwijderd lid blijft als historiek
bewaard (`status = removed`) en wordt bij een nieuwe uitnodiging gereactiveerd.

### organization_invitations *(Sprint 1)*

-   id UUID PK
-   organization_id FK (restrict)
-   email (altijd lowercase opgeslagen)
-   role (CHECK, zelfde waarden als organization_members)
-   token_hash char(64) unique -- SHA-256 van het token; het token zelf wordt nooit opgeslagen
-   invited_by_user_id FK users nullable
-   expires_at
-   accepted_at nullable, accepted_by_user_id FK users nullable
-   revoked_at nullable
-   timestamps
-   partial unique index op (organization_id, lower(email)) waar accepted_at en
    revoked_at null zijn: maximaal één open uitnodiging per adres per organisatie

### audit_logs *(Sprint 1)*

-   id UUID PK
-   event (bv. `auth.login`, `organization.member_role_changed`)
-   actor_user_id FK users nullable
-   organization_id FK nullable
-   subject_type, subject_id (UUID) nullable
-   ip_address nullable
-   metadata JSONB -- nooit wachtwoorden, tokens of onnodige persoonsgegevens
-   created_at (append-only: geen updated_at)
-   indexen op event, created_at, (organization_id, created_at) en (subject_type, subject_id)

### properties *(Sprint 2, uitgebreid in Sprint 3)*

-   id UUID PK
-   name
-   property_type (`house`, `apartment`, `other`; CHECK; standaard `house`) *(Sprint 3)*
-   construction_year smallint nullable, living_area_m2 integer nullable (CHECK > 0) *(Sprint 3)*
-   street, house_number (max 20), unit nullable (bus)
-   postal_code, city, country_code (char 2, standaard `BE`; gevalideerd voor BE/NL/LU)
-   status (`active`, `archived`; CHECK; `archived` ⇔ `archived_at` gevuld, CHECK)
-   created_by_user_id FK users nullable (`nullOnDelete`)
-   timestamps
-   archived_at nullable

Een woning heeft **geen** organization_id: toegang loopt
uitsluitend via de drie relaties hieronder (ADR 0003).

### property_ownerships *(Sprint 2)*

-   id UUID PK
-   property_id FK (restrict), user_id FK (restrict)
-   valid_from
-   valid_until nullable -- gezet bij beëindigen; de rij blijft als historiek
-   ended_by_user_id FK users nullable
-   timestamps
-   partial unique index op (property_id, user_id) waar valid_until null is

Alle eigenaars hebben gelijke rechten (productbeslissing Sprint 2), daarom geen `is_primary`
of `ownership_type`. HomeFlow registreert opgegeven relaties en verifieert geen eigendomsakte.

### property_memberships *(Sprint 2)*

-   id UUID PK
-   property_id FK (restrict), user_id FK (restrict)
-   role (`family`, `resident`, `tenant`; CHECK) -- alleen-lezen-toegang
-   status (`active`, `removed`; CHECK)
-   invited_by_user_id, removed_by_user_id FK users nullable
-   accepted_at, removed_at nullable
-   timestamps
-   unique(property_id, user_id); een verwijderd lid wordt bij een nieuwe uitnodiging
    gereactiveerd

### property_invitations *(Sprint 2)*

Uitnodigingen voor personen (mede-eigenaar of lid). Zelfde opbouw als
organization_invitations:

-   id UUID PK, property_id FK (restrict)
-   email (lowercase), role (`owner`, `family`, `resident`, `tenant`; CHECK)
-   token_hash char(64) unique -- alleen de SHA-256-hash
-   invited_by_user_id, accepted_by_user_id FK users nullable
-   expires_at, accepted_at, revoked_at
-   declined_at nullable *(Sprint 9)* -- de genodigde weigerde; CHECK: alleen samen met
    revoked_at en zonder accepted_at
-   timestamps
-   partial unique index op (property_id, lower(email)) waar open

### property_access_grants *(Sprint 2)*

-   id UUID PK
-   property_id FK (restrict)
-   grantee_organization_id FK organizations nullable (restrict) -- gezet bij aanvaarding
-   invited_email -- contactpersoon die de uitnodiging kreeg
-   token_hash char(64) unique, invitation_expires_at
-   granted_by_user_id, accepted_by_user_id, revoked_by_user_id FK users nullable
-   scope_type (`property`; CHECK) -- installaties en documenten volgen in Sprint 4/5
-   permission (`view`, `edit`; CHECK)
-   expires_at nullable -- einde van de toegang (einde van de gekozen dag, Belgische tijd)
-   accepted_at, revoked_at nullable
-   timestamps
-   CHECK: `accepted_at IS NULL OR grantee_organization_id IS NOT NULL`
-   partial unique index op (property_id, grantee_organization_id) waar revoked_at null is

Afwijking van het oorspronkelijke ontwerp: geen `grantee_user_id`. Toegang voor personen loopt
via ownerships en memberships; grants zijn alleen voor organisaties (ADR 0003). Een grant is
actief als hij aanvaard is, niet ingetrokken en `expires_at` leeg of in de toekomst ligt.

### customers *(Sprint 3)*

-   id UUID PK
-   organization_id FK organizations (`restrictOnDelete`), nooit mass assignable
-   customer_type (`private`, `business`; CHECK)
-   display_name
-   company_name, vat_number (max 20) nullable
-   email, phone (max 50) nullable
-   street, house_number, unit, postal_code, city, country_code: genormaliseerde adresvelden,
    alle nullable (volledig of leeg; gevalideerd in de Form Request)
-   status (`active`, `archived`; CHECK; `archived` ⇔ `archived_at` gevuld, CHECK)
-   created_by_user_id FK users nullable (`nullOnDelete`)
-   timestamps, archived_at nullable

Indexen: (organization_id, status, display_name) en (organization_id, lower(email)).

### customer_properties *(Sprint 3)*

-   id UUID PK
-   customer_id FK customers (`cascadeOnDelete`)
-   property_id FK properties (`restrictOnDelete`)
-   created_by_user_id FK users nullable
-   timestamps
-   unique (customer_id, property_id); index property_id

Een koppeling is administratie van de organisatie en geeft **geen** toegang (ADR 0007).

### assets *(Sprint 4, ADR 0008)*

-   id UUID PK
-   property_id FK properties (`restrictOnDelete`)
-   asset_category_id FK asset_categories (`restrictOnDelete`)
-   name, description (text) nullable
-   brand, model, serial_number (max 100) nullable
-   installation_date, warranty_until nullable (CHECK garantie ≥ installatie)
-   status (`in_use`, `out_of_service`; CHECK)
-   field_values JSONB object (CHECK `jsonb_typeof = 'object'`), sleutel = field_key
-   created_by_user_id FK users nullable, created_by_organization_id FK organizations nullable
    (historiek, geen toegang)
-   timestamps, archived_at nullable (los van status)
-   index (property_id, archived_at)

### asset_categories *(Sprint 4)*

-   id UUID PK
-   slug unique, name, description nullable, sort_order
-   is_active (gedeactiveerd als de categorie uit de config verdwijnt)
-   timestamps

Inhoud komt uit `config/asset_categories.php` via `php artisan assets:sync-categories`.

### asset_category_fields *(Sprint 4)*

-   id UUID PK
-   asset_category_id FK (`cascadeOnDelete`)
-   field_key (CHECK `^[a-z][a-z0-9_]*$`), unique per categorie
-   label, field_type (`text`, `integer`, `decimal`, `select`, `boolean`, `date`; CHECK), unit nullable
-   options JSONB nullable (keuzelijst), min_value / max_value nullable, is_required, sort_order
-   timestamps

Afwijking van het oorspronkelijke ontwerp: geen `asset_attribute_values` (EAV) maar JSONB op
`assets`, en (nog) geen `asset_organization_relations` (ADR 0008).

### documents *(Sprint 5, ADR 0004 en ADR 0009)*

-   id UUID PK
-   property_id FK properties (`restrictOnDelete`)
-   asset_id nullable; samengestelde FK (asset_id, property_id) → assets (id, property_id), zodat
    een document nooit aan een installatie van een andere woning hangt
-   title, document_type (`invoice`, `quote`, `warranty`, `certificate`, `manual`, `photo`,
    `plan`, `contract`, `other`; CHECK), document_date nullable
-   visibility (`all`, `owners`; CHECK)
-   disk, storage_key unique (`<property_id>/<willekeurige hex>`, nooit de bestandsnaam)
-   original_filename (alleen metadata), mime_type (uit de inhoud gelezen), size_bytes (CHECK > 0),
    checksum_sha256
-   uploaded_by_user_id FK users nullable, uploaded_by_organization_id FK organizations nullable
    (historiek; bepaalt ook "het bedrijf ziet zijn eigen uploads")
-   timestamps, archived_at nullable
-   purged_at, purged_by_user_id nullable: het bestand is gewist, de rij blijft voor de audit
-   index (property_id, purged_at, archived_at), index asset_id

Afwijking van het oorspronkelijke ontwerp: geen polymorfe tabel `document_entity_links` maar
expliciete foreign keys per gekoppeld object (ADR 0009).

Sprint 12 (ADR 0017): `scan_status` (`pending`, `clean`, `infected`, `failed`; CHECK, standaard
`pending`, index), `scanned_at` nullable, `scan_signature` nullable (naam van de gevonden
malware). Alleen `clean` mag gedownload of bekeken worden. Bestaande documenten starten op
`pending` tot `homeflow:documents-scan` ze heeft laten scannen.

Sprint 8: `work_order_id` nullable, samengestelde FK (work_order_id, property_id) → work_orders
(id, property_id), met index.

Sprint 7: `maintenance_task_id` nullable, samengestelde FK (maintenance_task_id, property_id) →
maintenance_tasks (id, property_id), met index.

Voor deze FK kreeg `assets` een unieke index op (id, property_id).

### maintenance_plans *(Sprint 7, ADR 0011)*

-   id UUID PK
-   property_id FK properties (`restrictOnDelete`)
-   asset_id nullable; samengestelde FK (asset_id, property_id) → assets (id, property_id)
-   title, description nullable
-   interval_value smallint nullable, interval_unit (`month`, `year`) nullable. Beide leeg =
    eenmalig. CHECK: beide leeg, of een eenheid met een waarde van 1 tot 120
-   next_due_on date nullable, is_active (default true). CHECK: een inactief plan heeft geen
    volgende datum
-   created_by_user_id, created_by_organization_id nullable (historiek)
-   timestamps, stopped_at nullable
-   unique (id, property_id) voor de FK van de taken

### maintenance_tasks *(Sprint 7, ADR 0011)*

-   id UUID PK
-   maintenance_plan_id + property_id: samengestelde FK → maintenance_plans (id, property_id)
-   due_on date
-   status (`planned`, `completed`, `cancelled`; CHECK)
-   completed_on date nullable (CHECK: gevuld als en slechts als de status `completed` is), notes
    nullable, completed_by_user_id, completed_by_organization_id nullable
-   cancelled_at, cancelled_by_user_id nullable
-   reminder_sent_at, overdue_reminder_sent_at nullable (idempotente herinneringen)
-   timestamps
-   partiële unieke index `maintenance_tasks_one_open` op maintenance_plan_id WHERE status =
    'planned': nooit twee open taken per plan
-   unique (id, property_id), index (property_id, status, due_on)

Afwijking van het oorspronkelijke ontwerp: een plan hoort bij de woning en optioneel bij een
installatie (zodat ook "dakgoten reinigen" kan), datums zijn `date` in plaats van tijdstippen, en
er is geen apart `recurrence_type`.

### work_orders *(Sprint 8, ADR 0012)*

-   id UUID PK
-   organization_id FK organizations (`restrictOnDelete`), number (CHECK > 0); unique
    (organization_id, number). Getoond als `WO-00012`
-   property_id FK properties (`restrictOnDelete`)
-   asset_id nullable; samengestelde FK (asset_id, property_id) → assets (id, property_id)
-   title, description nullable
-   status (`new`, `scheduled`, `in_progress`, `completed`, `cancelled`; CHECK), priority (`low`,
    `normal`, `high`, `urgent`; CHECK)
-   scheduled_on date nullable (CHECK: verplicht bij `scheduled`)
-   assigned_to_user_id FK users nullable (hoogstens één technicus tegelijk)
-   created_by_user_id, completed_by_user_id FK users nullable
-   started_at, completed_at (CHECK: gevuld ⇔ `completed`), cancelled_at (CHECK: gevuld ⇔
    `cancelled`), report nullable (verslag voor de eigenaar)
-   timestamps
-   unique (id, property_id) voor de FK vanuit documents; indexen (organization_id, status),
    (assigned_to_user_id, status), (property_id, status), asset_id

Afwijking van het oorspronkelijke ontwerp: geen `customer_id` (volgt later), datum zonder
tijdstip, en geen aparte tabel `work_order_assignments`: de toewijzing staat op de werkorder en
elke (her)toewijzing staat in `work_order_logs`.

### work_order_logs *(Sprint 8, ADR 0012)*

-   id UUID PK
-   work_order_id FK work_orders (`restrictOnDelete`)
-   user_id FK users nullable
-   type (`created`, `updated`, `assigned`, `unassigned`, `status`, `note`, `document`; CHECK)
-   from_status, to_status nullable, assigned_user_id FK users nullable
-   body nullable (alleen bij `note`: interne notitie), changes JSON nullable (namen van gewijzigde
    velden)
-   created_at (append-only, geen updated_at)
-   index (work_order_id, created_at)

### asset_qr_codes *(Sprint 6, ADR 0010)*

-   id UUID PK
-   asset_id + property_id: samengestelde FK naar assets (id, property_id)
-   token_hash char(64) unique (SHA-256 van de token; enige zoeksleutel)
-   token_encrypted text (de token versleuteld met APP_KEY, om opnieuw af te drukken)
-   scan_count, last_scanned_at nullable (geen IP- of toestelgegevens)
-   created_by_user_id, created_by_organization_id nullable (historiek)
-   timestamps, revoked_at, revoked_by_user_id nullable
-   partiële unique index (asset_id) WHERE revoked_at IS NULL: één actieve code per installatie

Afwijking van het oorspronkelijke ontwerp: naam `asset_qr_codes`, geen `expires_at` (nog geen
vervaldatum), een versleutelde kopie van de token naast de hash (ADR 0010).

### plans *(Sprint 10, ADR 0014)*

-   id UUID PK, key unique (`starter`, `pro`), name, description nullable
-   monthly_price_cents, yearly_price_cents nullable, currency char(3) (EUR)
-   is_active, sort_order, timestamps
-   Startwaarden via de migration; wijzigen in de database, niet in code (BILL-001/002).

### plan_features *(Sprint 10)*

-   id UUID PK, plan_id FK (cascade), key (`members`, `properties`, `storage_bytes`, uitbreidbaar)
-   limit_value bigint nullable -- null = onbeperkt; unique (plan_id, key)

### subscriptions *(Sprint 10)*

Eén per organisatie: de lokale projectie van de status bij Mollie.

-   id UUID PK, organization_id FK unique (restrict), plan_id FK (restrict)
-   status (`trialing`, `active`, `past_due`, `cancelled`; CHECK), interval (`month`, `year`)
-   trial_ends_at, current_period_ends_at, grace_ends_at, cancelled_at
-   provider, provider_customer_id, provider_subscription_id, provider_mandate_id
-   CHECKs: trialing ⇒ trial_ends_at; niet-trialing ⇒ interval en current_period_ends_at;
    past_due ⇒ grace_ends_at; cancelled ⇔ cancelled_at
-   De toegelaten toestand (proef, actief, grace, opgezegd, alleen-lezen) volgt uit de datums
    (`Subscription::state()`).

### payments *(Sprint 10)*

-   id UUID PK, organization_id, subscription_id, plan_id FK (restrict), interval
-   provider, provider_payment_id -- unique (provider, provider_payment_id)
-   sequence_type (`first`, `recurring`), amount_cents, currency
-   status (statussen van Mollie; CHECK), paid_at (CHECK: betaald ⇔ paid_at)
-   created_by_user_id nullable; geen kaart- of bankgegevens

### billing_events *(Sprint 10)*

Inbox van verwerkte providerevents: blokkeert dubbele verwerking.

-   id UUID PK, provider, resource_id, resource_status -- unique (provider, resource_id, resource_status)
-   organization_id nullable, result (`processed`, `ignored`), created_at

### backup_runs *(Sprint 11, ADR 0015)*

Logboek van back-ups en hersteltests. Monitoring leest hier de laatste geslaagde back-up.

-   id UUID PK, type (`backup`, `restore_check`; CHECK), status (`running`, `succeeded`, `failed`; CHECK)
-   file nullable (pad in de back-upbucket), size_bytes nullable, details jsonb nullable (aantallen per tabel)
-   error nullable: exceptionklasse en het begin van de melding, nooit data of sleutels
-   started_at, finished_at -- CHECK: `running` ⇔ finished_at is null
-   Index (type, status, finished_at)

### demo_requests *(Sprint 12, ADR 0018)*

Demo-aanvragen van de publieke marketingsite. Persoonsgegevens van prospecten: na
`HOMEFLOW_DEMO_REQUEST_RETENTION_DAYS` (standaard 365) verwijderd door de dagelijkse `model:prune`.

-   id UUID PK, name, email, company, phone nullable, message nullable
-   sector (`heating`, `solar`, `ventilation`, `electrical`, `charging`, `renovation`, `other`; CHECK)
-   timestamps, index created_at
-   Geen koppeling met organisaties of gebruikers.

## 3. Indexen

Voorzie indexen op: - alle foreign keys; - organization_id + status; -
property_id; - asset_id; - work order status + scheduled_at; -
maintenance due_at + status; - token_hash; - email (case-insensitive
uniqueness waar passend); - created_at voor audit-/activity queries.

## 4. Deletebeleid

-   Organisaties met financiële of auditgegevens niet hard verwijderen.
-   Woningarchivering onderscheiden van verwijdering.
-   Documentverwijdering moet retentie- en wettelijke plichten
    respecteren.
-   Ownership- en access-relaties historisch kunnen bewaren.
-   Foreign key cascades alleen gebruiken waar verlies van kindgegevens
    correct is.

## 5. Belangrijke ontwerpwaarschuwing

Een polymorfe relatie met `entity_type` en `entity_id` heeft geen gewone
database-FK naar meerdere tabellen. Gebruik dit alleen met strikte
allowlists en tests. Voor gevoelige documentkoppelingen kunnen
expliciete relationele tabellen veiliger zijn.
