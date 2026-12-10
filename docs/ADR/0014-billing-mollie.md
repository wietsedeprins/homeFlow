# ADR 0014 -- Abonnementen en betalingen met Mollie

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 10 vraagt:

- plannen en features;
- abonnementsrecords;
- een checkout bij de provider;
- een webhook-endpoint met idempotency;
- een entitlement-service;
- upgraden en opzeggen;
- een grace period.

De acceptatiecriteria:

- de webhook van de provider is leidend;
- een dubbele webhook wordt niet dubbel verwerkt;
- planlimieten worden server-side gecontroleerd;
- opzegging en exportbeleid werken.

Uit PRODUCT_SPEC 5.10:

- BILL-001: Pro-abonnementen zijn configureerbaar.
- BILL-002: limieten zijn configureerbaar en niet hardcoded.
- BILL-003: de webhooks van de provider bepalen de betaalstatus.
- BILL-006: opzegging en exportworkflow.

Home Premium (BILL-007) valt buiten deze sprint. Home blijft gratis en wordt nooit beperkt door
het abonnement van een bedrijf.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Provider:** Mollie.
2. **Plannen (startwaarden in de database, aanpasbaar zonder code):**

   | Plan    | Medewerkers | Woningen | Opslag | Prijs per maand | Prijs per jaar |
   | ------- | ----------- | -------- | ------ | --------------- | -------------- |
   | Starter | 3           | 100      | 10 GB  | € 29            | € 290          |
   | Pro     | 15          | 1000     | 100 GB | € 79            | € 790          |

   De prijzen zijn voorlopig.
3. **Proefperiode:** elke nieuwe organisatie krijgt 14 dagen, met de limieten van Starter en
   zonder kaart. Daarna wordt alles alleen-lezen tot er een abonnement is. De duur is instelbaar.
4. **Mislukte betaling en opzeggen:**
   - Na een mislukte betaling volgt een grace period van 7 dagen (instelbaar), met een melding.
     Daarna wordt alles alleen-lezen.
   - Opzeggen loopt tot het einde van de betaalde periode. Daarna wordt alles alleen-lezen.
   - Een eigenaar of beheerder kan altijd een export downloaden: een ZIP met CSV-bestanden van
     klanten, woningen, installaties en werkorders.
   - Woninggegevens blijven bij de eigenaars. Er wordt niets automatisch verwijderd.

## Beslissing

### Datamodel

Het datamodel bestaat uit `plans`, `plan_features`, `subscriptions`, `payments` en
`billing_events` (zie DATABASE.md).

- De migration zet de twee plannen en hun limieten in de database.
- Elke organisatie die al bestond, krijgt een nieuwe proefperiode, zodat niemand plots
  geblokkeerd wordt.
- Een organisatie zonder abonnementsrecord krijgt bij het eerste gebruik een proefperiode. Dat
  gebeurt race-safe, met een unieke `organization_id`.

### Toestand

`Subscription::state()` leidt de toestand af uit de status en de datums. Er is dus geen
scheduler nodig, en een vervaldatum werkt vanaf de eerstvolgende request.

| Toestand    | Wanneer                                                                       | Wijzigen |
| ----------- | ----------------------------------------------------------------------------- | -------- |
| Trial       | De proefperiode loopt.                                                        | ✅       |
| Active      | Betaald, en de periode loopt.                                                 | ✅       |
| Grace       | Een betaling mislukte, of de periode is voorbij en de verlenging is nog niet binnen (7 dagen). | ✅ |
| Cancelling  | Opgezegd, en de betaalde periode loopt nog.                                   | ✅       |
| ReadOnly    | Al de rest.                                                                   | ❌       |

### Handhaving

`Entitlements` is de enige plek die de toestand en de limieten beslist. Ze wordt gebruikt op deze
plekken:

- `PropertyAccess::canEdit` (de tak voor organisaties), `organizationCanEdit`, de
  steward-acties (eigenaar uitnodigen, archiveren, herstellen) en `canRegisterFor`;
- `WorkOrderAccess::canWork` voor technici;
- `CustomerPolicy::create`, en daarmee ook bijwerken, archiveren en herstellen;
- de limieten in `InviteMember` en `AcceptInvitation` (medewerkers), `CreateOrganizationProperty`
  en `AcceptAccessGrant` (woningen), en `UploadDocument` (opslag, alleen voor uploads door een
  bedrijf).

Bekijken, facturatie, export, leden verwijderen en de organisatiegegevens wijzigen blijven altijd
mogelijk. Een eigenaar of bewoner van een woning wordt nooit beperkt. De limieten worden geteld
binnen dezelfde transactie, met een lock op het abonnement.

### Telling

| Limiet       | Wat telt                                                                          |
| ------------ | --------------------------------------------------------------------------------- |
| Medewerkers  | Actieve leden plus open, niet-verlopen uitnodigingen.                             |
| Woningen     | Woningen die niet gearchiveerd zijn en waarop de organisatie een actieve grant heeft. Gedeelde en geregistreerde woningen tellen allebei. |
| Opslag       | De bytes van niet-gewiste documenten die de organisatie opgeladen heeft.          |

Een plan zonder rij voor een limiet heeft op dat punt geen limiet.

### Betaalstroom (Mollie)

1. **Checkout:** HomeFlow maakt een Mollie-customer en een eerste betaling (`sequenceType=first`)
   aan, met `redirectUrl` (de terugkeerpagina) en `webhookUrl` (`POST /webhooks/mollie`).
2. **Webhook en terugkeerpagina:** Mollie stuurt alleen `id=tr_…` en ondertekent niets. Daarom
   gelooft HomeFlow de inhoud van de webhook nooit. `ProcessPayment` haalt de betaling op bij de
   Mollie-API, met onze API-sleutel. De terugkeerpagina doet hetzelfde. Daardoor werkt
   aanvaarden ook lokaal, zonder publieke webhook-URL. De URL van de terugkeerpagina bewijst
   niets.
3. **Controles:** een betaling telt alleen als ze bij onze lokale betaling hoort, of bij ons
   abonnements-id voor een verlenging. Het customer-id moet ook overeenkomen.
4. **Idempotency:** `billing_events` heeft een unieke sleutel op (provider, betaling, status), in
   dezelfde transactie als de verwerking. Een herhaalde webhook of een retry na een crash
   verlengt dus nooit twee keer. Een onbekend of misvormd id krijgt 200, zodat het endpoint niet
   verraadt welke betalingen bestaan. Is Mollie onbereikbaar, dan antwoordt HomeFlow 503, zodat
   Mollie het later opnieuw probeert.
5. **Eerste betaling betaald:** HomeFlow maakt een Mollie-subscription met
   `startDate = betaaldatum + periode`. Het abonnement wordt actief.
6. **Verlenging betaald:** de periode wordt verlengd vanaf het vorige einde, en de grace vervalt.
7. **Verlenging mislukt:** het abonnement wordt `past_due`, met een grace period van 7 dagen.
   Tijdens de grace of bij alleen-lezen kan de eigenaar opnieuw afrekenen. De nieuwe betaling
   vervangt de Mollie-subscription.

### Plan wijzigen en opzeggen

- **Plan wijzigen** (BILL-004) kan alleen bij een actief abonnement.
  - De nieuwe limieten gelden meteen.
  - De nieuwe prijs geldt vanaf de volgende betaling, via een PATCH op de Mollie-subscription.
    Er wordt niet pro rata verrekend.
  - Een downgrade wordt geweigerd zolang het huidige gebruik niet in het kleinere plan past.
- **Opzeggen** annuleert de Mollie-subscription. De organisatie werkt verder tot het einde van de
  betaalde periode.

### Toegang en beveiliging

- **Rechten:** alleen een eigenaar of beheerder kan het abonnement beheren en de export
  downloaden (`billing.manage`). Andere leden krijgen 403. Een betaling van een andere
  organisatie geeft 404.
- **Driver `fake`:** de standaard in ontwikkeling en tests.
  - Een lokale testbetaalpagina vervangt Mollie. `billing:fake-renewal` simuleert verlengingen.
  - Deze driver wordt nooit geregistreerd in productie, en de container weigert hem daar.
  - `billing:sync-payment` verwerkt een echte Mollie-betaling manueel.
- **Opslag:** HomeFlow bewaart geen kaart- of bankgegevens, alleen de ids van Mollie, het bedrag
  en de status. Het auditlog bevat het plan, het bedrag en de status, en bij de export alleen
  aantallen.

## Gevolgen

- **Facturen en btw:** Mollie maakt geen facturen voor abonnementen. Facturatie en btw (Belgische
  boekhouder, ARCHITECTURE §13) zijn een **open punt vóór productie**. De bedragen zijn voorlopig,
  en er is nog niet bepaald of ze inclusief of exclusief btw zijn.
- **Plannen beheren:** plannen en limieten wijzigen gebeurt voorlopig in de database. Er is nog
  geen beheerscherm, omdat er geen platformadmin is.
- **Herinneringsmails:** er is nog geen mail vóór het einde van de proefperiode of na een
  mislukte betaling. Alleen de meldingsbalk in de app waarschuwt.
- **Terugbetalingen:** terugbetalingen en chargebacks van Mollie worden nog niet verwerkt
  (open punt).
- **Export:** documentbestanden zitten niet in de export.

## Alternatieven

- **Stripe:** niet gekozen door de product owner (Mollie). Stripe ondertekent zijn webhooks wel;
  bij Mollie vervangt het ophalen met de API-sleutel die handtekening.
- **Laravel Cashier (Mollie):** verworpen. Cashier legt een eigen schema en eigen
  Billable-conventies op, terwijl wij limieten per organisatie en een eigen idempotente inbox
  nodig hebben. De eigen client is klein en volledig getest met `Http::fake`.
- **Een scheduler die de status zet bij vervaldatums:** verworpen. De toestand afleiden uit de
  datums is eenvoudiger en heeft geen vertraging.
