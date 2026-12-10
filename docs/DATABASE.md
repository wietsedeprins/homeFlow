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

### properties

-   id UUID PK
-   name
-   property_type
-   status
-   street, house_number, unit
-   postal_code, city, country_code
-   construction_year nullable
-   living_area_m2 nullable
-   created_by FK users
-   timestamps
-   archived_at nullable

### property_ownerships

-   id UUID PK
-   property_id FK
-   user_id FK
-   ownership_type
-   valid_from
-   valid_until nullable
-   is_primary boolean
-   timestamps

### property_access_grants

-   id UUID PK
-   property_id FK
-   grantee_user_id nullable FK
-   grantee_organization_id nullable FK
-   granted_by_user_id FK
-   scope_type
-   permissions JSONB or normalized child table
-   starts_at
-   expires_at nullable
-   accepted_at nullable
-   revoked_at nullable
-   timestamps

Constraint: exactly one of grantee_user_id and grantee_organization_id
must be set.

### customers

-   id UUID PK
-   organization_id FK
-   customer_type
-   display_name
-   email nullable
-   phone nullable
-   billing_address JSONB or normalized address table
-   status
-   timestamps

### assets

-   id UUID PK
-   property_id FK
-   asset_category_id FK
-   name
-   brand nullable
-   model nullable
-   serial_number nullable
-   installation_date nullable
-   warranty_until nullable
-   status
-   created_by FK
-   timestamps
-   archived_at nullable

### asset_categories

-   id UUID PK
-   name
-   slug unique
-   description nullable
-   is_active

### asset_category_fields

-   id UUID PK
-   asset_category_id FK
-   field_key
-   label
-   field_type
-   is_required
-   validation_rules JSONB nullable
-   sort_order

### documents

-   id UUID PK
-   storage_disk
-   storage_key unique
-   original_filename
-   mime_type
-   file_size
-   checksum
-   uploaded_by FK users
-   classification
-   timestamps
-   deleted_at nullable

### document_entity_links

-   id UUID PK
-   document_id FK
-   entity_type
-   entity_id UUID
-   created_at

Use a controlled allowlist for entity types and ensure every download
resolves the parent entity and authorizes it. Consider explicit link
tables if polymorphic authorization becomes difficult.

### maintenance_plans

-   id UUID PK
-   asset_id FK
-   title
-   description nullable
-   recurrence_type
-   interval_value nullable
-   interval_unit nullable
-   next_due_at
-   is_active
-   created_by
-   timestamps

### maintenance_tasks

-   id UUID PK
-   maintenance_plan_id FK
-   asset_id FK
-   due_at
-   status
-   completed_at nullable
-   completed_by nullable
-   notes nullable
-   timestamps

### work_orders

-   id UUID PK
-   reference
-   organization_id FK
-   property_id FK
-   asset_id nullable FK
-   customer_id nullable FK
-   created_by FK
-   status
-   priority
-   title
-   description
-   scheduled_at nullable
-   completed_at nullable
-   timestamps

### work_order_assignments

-   id UUID PK
-   work_order_id FK
-   user_id FK
-   assigned_by FK
-   assigned_at
-   unassigned_at nullable

### work_order_logs

-   id UUID PK
-   work_order_id FK
-   actor_user_id FK
-   event_type
-   description
-   metadata JSONB nullable
-   created_at

### asset_qr_tokens

-   id UUID PK
-   asset_id FK
-   token_hash unique
-   created_by FK
-   expires_at nullable
-   revoked_at nullable
-   last_scanned_at nullable
-   created_at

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
