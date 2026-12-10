# HomeFlow -- Security and Privacy Baseline

**Versie:** 1.0 \| **Datum:** 10 december 2026

## 1. Principes

-   Privacy by design en by default.
-   Least privilege.
-   Server-side autorisatie.
-   Multi-tenant isolatie.
-   Private opslag voor documenten.
-   Transparante toegangsdelen.
-   Auditbaarheid van gevoelige acties.
-   Veilige export, overdracht en verwijdering.

## 2. Identiteit en sessies

-   E-mailverificatie.
-   Veilige wachtwoordhashing via frameworkstandaarden.
-   Password reset met kortlevende, eenmalige tokens.
-   Rate limiting op login en reset.
-   Secure, HttpOnly, SameSite cookies.
-   Sessies intrekken bij wachtwoordwijziging of accountcompromis.
-   MFA verplicht voor platformadmins; aanbevolen voor Pro.

**Stand Sprint 1:** e-mailverificatie verplicht voor de app; wachtwoorden min. 12 tekens
(bcrypt); reset-tokens via Laravel (60 min, eenmalig); rate limiting op login (5/min per
e-mail+IP), alle auth-routes (30/min per IP), uitnodigen (30/u per gebruiker) en
uitnodigingslinks (20/min per IP); andere sessies afgemeld na wachtwoordwijziging;
geschorste accounts worden bij de volgende request afgemeld; forgot-password geeft
hetzelfde antwoord voor bekende en onbekende adressen.

**Stand Sprint 12 (ADR 0016):** MFA met TOTP en herstelcodes voor iedereen; **verplicht** voor
eigenaars en beheerders van een organisatie. Zonder MFA blijft voor hen alles dicht
(`RequireTwoFactor`, bij elke request), en uitschakelen wordt server-side geweigerd. De tweede
loginstap is beperkt tot 5 pogingen per minuut per login en 20 per IP; codes werken geen
tweede keer. Geheimen staan versleuteld; elke MFA-wijziging en elke mislukte code staat in het
auditlog. Links in e-mails volgen op staging en productie altijd `APP_URL` (PT-02).

## 3. Autorisatie

Iedere read/write controleert: - gebruiker actief; -
organisatie-lidmaatschap; - rol/permissie; - property
ownership/membership/access grant; - scope; - recordstatus; - toegewezen
werkorder waar van toepassing.

Nooit vertrouwen op frontend-guards.

## 4. Multi-tenant isolatie

-   Tenant-scoped queries.
-   Policies op alle resources.
-   Negatieve tests voor cross-tenant toegang.
-   Geen identifiers als autorisatiebewijs.
-   Optionele PostgreSQL RLS als extra laag.
-   Admin-bypass expliciet en auditbaar.

**Stand Sprint 2:** woningtoegang via `PropertyAccess` + `PropertyPolicy` (ADR 0003).
Geen toegang → 404; wel zien maar niet mogen → 403. Grants worden bij elke request opnieuw
gecontroleerd, dus intrekken of verlopen werkt meteen. Een organisatie ziet alleen woningen met
een actieve grant, alleen in de eigen organisatiecontext, en nooit de namen of e-mailadressen
van eigenaars en bewoners. Technici krijgen geen toegang via grants. Kindrecords (eigenaars,
leden, uitnodigingen, grants) gebruiken scoped route bindings. Mails met tokens worden
versleuteld op de queue gezet en noemen het adres van de woning niet.

**Stand Sprint 8 (ADR 0012):** een werkorder geeft nooit woningtoegang. Alleen een organisatie
met een actieve grant *Bewerken* maakt werkorders aan. De toegewezen technicus ziet enkel die
werkorder, met het adres, de gekoppelde installatie en de foto's van de werkorder; de woning- en
installatiepagina's blijven 404. Opnieuw toewijzen, uit de organisatie vertrekken, de grant
intrekken of de woning archiveren werkt bij de eerstvolgende request. Andere bedrijven op
dezelfde woning zien elkaars werkorders niet. Eigenaars en bewoners zien geen interne notities en
niet wie de technicus is. Het auditlog bevat geen titels, notities of verslagen.

**Stand Sprint 10 (ADR 0014):** de betaalstatus komt alleen van Mollie.
- Webhooks en de terugkeerpagina sturen alleen een betalings-id. De betaling wordt altijd met onze
  API-sleutel bij Mollie opgehaald. Een vervalste webhook of terugkeer-URL verandert dus niets.
- Een betaling telt alleen als het customer-id en het lokale abonnement overeenkomen.
- Verwerking is idempotent: een unieke sleutel op (provider, betaling, status) in dezelfde
  transactie. Onbekende ids krijgen 200, en bij een storing van Mollie volgt een retry (503).
- Het webhook-endpoint heeft geen sessie- of CSRF-controle, wel een rate limit.
- HomeFlow bewaart geen kaart- of bankgegevens. `MOLLIE_KEY` staat alleen in `.env`.
- De fake-driver bestaat niet in productie.
- Limieten en alleen-lezen worden bij elke request server-side gecontroleerd.
- De export is alleen voor eigenaars en beheerders, bevat alleen gegevens die de organisatie nu
  mag zien, beschermt CSV-cellen tegen formules en wordt gelogd met aantallen, zonder inhoud.

**Stand Sprint 9 (ADR 0013):** het Home-dashboard toont alleen woningen met eigen eigendom of
een actief lidmaatschap. De tellers gebruiken dezelfde toegangsregels als de woningpagina. Wie zijn
toegang verliest, ziet de woning niet meer vanaf de eerstvolgende request. Uitnodigingen in de app
worden alleen gevonden voor het geverifieerde e-mailadres van de gebruiker. Elke andere id geeft
404. Aanvaarden en weigeren vergrendelen de rij. Het dashboard toont van een uitnodiging alleen
de naam van de woning, de rol en wie uitnodigde, geen adres. De tabbladen verbergen niets wat de
server stuurt: wat een gebruiker niet mag zien, zit niet in de props.

**Stand Sprint 3 (ADR 0007):**

- Klanten zijn tenantdata.
  - Elke query filtert op de organisatie uit de context.
  - `CustomerPolicy` geeft 404 voor klanten van een andere organisatie.
  - `organization_id` wordt nooit uit de input gelezen.
  - De Form Request autoriseert vóór de validatie, zodat er geen 422-lek is.
- Klant-woningkoppelingen:
  - kunnen alleen naar woningen die de organisatie nu ziet, met dezelfde foutmelding voor een
    onbekende en een niet-toegankelijke woning;
  - geven geen toegang;
  - worden alleen getoond zolang de toegang bestaat.
- Gearchiveerde woningen zijn alleen-lezen en onzichtbaar voor organisaties, behalve voor de
  steward van een woning zonder eigenaar.
- Een door een bedrijf geregistreerde woning heeft geen eigenaar. Het bedrijf mag alleen de
  eerste eigenaar uitnodigen en archiveren, en verliest die extra rechten zodra een eigenaar
  aanvaardt.
- Zoektermen worden als literal behandeld (LIKE-wildcards ge-escaped) en via bindings
  doorgegeven.

**Stand Sprint 4 (ADR 0008):**

- Installaties hebben geen eigen toegangsregels. `AssetPolicy` vraagt alles aan `PropertyAccess`,
  dus intrekken of archiveren van de woning werkt meteen ook voor de installaties.
- Een installatie via een andere woning opvragen geeft 404 (scoped bindings).
- `property_id`, `created_by_organization_id` en de categoriewaarden zijn niet mass assignable.
- De categoriewaarden worden server-side gevalideerd en getypeerd; onbekende sleutels vallen weg.
- De Form Request autoriseert vóór de validatie.
- Het auditlog bevat geen serienummers of omschrijvingen, alleen veldnamen.

## 5. Documentbeveiliging

-   Private bucket.
-   Geen publieke object-ACL.
-   Willekeurige storage keys.
-   Uploadlimieten en MIME-validatie.
-   Signed download URL alleen na autorisatie.
-   URL's kort geldig.
-   Geen gevoelige bestandsnamen in publieke routes.
-   Malware-scanning als uitbreiding vóór grotere schaal.

**Stand Sprint 5 (ADR 0004 en ADR 0009):**

- Bestanden staan op de private disk `documents`:
  - `serve: false`, dus er is geen bestandsroute;
  - productie: een private bucket.
- Er zijn geen signed URLs: elke download en elk voorbeeld wordt door de app gestreamd na
  `DocumentPolicy`, bij elke request. Ingetrokken toegang werkt dus meteen.
- Storage keys zijn willekeurig (`random_bytes(32)`). De bestandsnaam staat alleen in de
  database; bij download wordt hij opgeschoond (geen pad, geen stuurtekens of aanhalingstekens).
- Upload:
  - extensie op een allowlist;
  - het MIME-type wordt uit de inhoud gelezen (finfo) en moet bij de extensie passen. Een
    programma of webpagina met de extensie `.pdf` wordt geweigerd;
  - de maximale grootte komt uit de config.
- Antwoorden:
  - `nosniff` en `Cache-Control: private, no-store`;
  - download als `attachment`;
  - een voorbeeld alleen voor PDF en gangbare afbeeldingen, afbeeldingen met CSP `sandbox`.
- Zichtbaarheid *alleen eigenaars* geldt overal: lijsten, detail, download, voorbeeld en acties
  geven 404.
- Rate limits: opladen 100 per uur, downloaden 120 per minuut, per gebruiker.
- Het auditlog bevat geen titels of bestandsnamen. Downloads worden gelogd.
- Open: bewaartermijnen.

**Stand Sprint 12 (ADR 0017):** elke upload wordt door ClamAV gescand (asynchroon, in de queue).
Tot het resultaat "schoon" is, geven download en voorbeeld **423** voor wie het document mag zien
(anderen krijgen nog altijd 404). Besmette bestanden worden meteen uit de opslag verwijderd en
gelogd. Als de scanner na alle pogingen niet antwoordt, blijft het document geblokkeerd
(fail-closed). `/health/details` bewaakt de scanner.

## 6. QR-beveiliging

-   Cryptografisch willekeurige tokens.
-   Tokenhash opslaan.
-   Geen oplopende IDs.
-   Publieke pagina toont minimale informatie.
-   Login voor privégegevens.
-   Intrekken en vernieuwen.
-   Rate limiting.
-   Geen persoonsgegevens in QR-queryparameters.

**Stand Sprint 6 (ADR 0010):**

- De token is 256 bits uit `random_bytes`, base64url, en nooit een id.
- De database bewaart een SHA-256-hash om te zoeken en een met `APP_KEY` versleutelde kopie om
  opnieuw af te drukken. Geen van beide staat in API-output of logs.
- De publieke pagina `/q/{token}` toont alleen de categorie: geen naam, adres, serienummer of
  documenten.
- Ongeldig, ingetrokken of gearchiveerd: dezelfde 404-pagina.
- Headers: `no-referrer`, `noindex` en `no-store`. Rate limit: 30 per minuut per IP.
- Intrekken en vernieuwen werken bij de eerstvolgende scan. Er is één actieve code per
  installatie, afgedwongen door de database.
- Scans: alleen een teller en het laatste tijdstip, geen IP-adres.
- Openen vraagt aanmelden en de gewone `AssetPolicy`. Zonder toegang krijg je 403 zonder
  gegevens.

**Onderhoud (Sprint 7, ADR 0011):** plannen en taken volgen de rechten van de woning (404 zonder
toegang, 403 voor wie alleen mag kijken). Herinneringen gaan alleen naar actieve eigenaars, zonder
adres en zonder wettelijke claim. HomeFlow vult geen wettelijke frequenties in. Herinneringen
worden geclaimd vóór verzending, zodat een herhaalde run geen dubbele mail stuurt. Notities en
titels staan niet in het auditlog.

## 7. Logging en audit

Audit events voor: - Login/security events. - Grant aangemaakt,
aanvaard, gewijzigd of ingetrokken. - Document gedeeld of gedownload
waar relevant. - Eigenaarschap gewijzigd. - Woning overgedragen. -
Admin-acties. - Abonnementswijzigingen.

Geen wachtwoorden, sessietokens, volledige documentinhoud of onnodige
persoonsgegevens loggen.

**Stand Sprint 1:** tabel `audit_logs` (append-only) met login, mislukte login, lockout,
logout, registratie, e-mailverificatie, password reset/wijziging, e-mailwijziging,
organisatie aangemaakt/gewijzigd, uitnodiging aangemaakt/ingetrokken/aanvaard, rolwijziging,
lid verwijderd en lid vertrokken. Bij een mislukte login wordt alleen het (genormaliseerde)
e-mailadres gelogd, nooit het wachtwoord. Bewaartermijn: nog te bepalen (open punt).

**Sprint 2 en 3:** woning-, grant-, klant- en archiefevents. Bij wijzigingen worden alleen de
namen van de gewijzigde velden gelogd, nooit adressen of klantgegevens.

## 8. GDPR-werkstromen

Voor lancering moeten beschikbaar zijn: - Privacyverklaring. -
Verwerkersovereenkomst waar nodig. - Verwerkingsregister. - Bewaar- en
verwijderbeleid. - Data-export. - Correctieverzoeken. -
Verwijderingsverzoeken. - Datalekprocedure. - Procedure voor rechten van
betrokkenen. - Contractuele rolverdeling tussen platform en zakelijke
klant.

De juridische rol van HomeFlow verschilt per verwerkingsdoel en moet
worden gevalideerd met een Belgische privacyjurist of DPO.

## 9. Back-ups en incidenten

-   Dagelijkse databaseback-up als MVP-baseline.
-   Offsite en versleuteld.
-   Object storage-retentie/versioning waar mogelijk.
-   Restoretests.
-   Incidentrunbook.
-   Toegang tot secrets beperken.
-   Gecompromitteerde credentials onmiddellijk intrekken.

Richtwaarden: RPO 24 uur, RTO 8 uur (bevestigd op 10/12/2026, ADR 0015).

**Stand Sprint 11 (ADR 0015):**
- **Back-up:** elke nacht `pg_dump`, meteen versleuteld met age voor een publieke sleutel. De
  privésleutel staat niet op de server, dus een inbreker kan de back-ups niet lezen.
  Bestemming: een aparte bucket.
- **Hersteltest:** alleen op staging of lokaal, en geregistreerd in `backup_runs`.
- **Documenten:** een private bucket met versioning.
- **Runbooks:** `docs/RUNBOOK/BACKUP_RESTORE.md`, `INCIDENT_RESPONSE.md` (met de meldplicht van
  72 uur) en `DEPLOYMENT.md`.

## 10. Release blockers

Geen productie-release bij: - Kritieke/high autorisatielekken. -
Onbeveiligde documenttoegang. - Onvoorspelbare QR-tokens. - Ontbrekende
back-up/restore. - Onveilige secrets. - Niet-idempotente
betaalwebhooks. - Ontbrekende privacy- en contractuele basis.

Het afvinken gebeurt per release in `docs/RUNBOOK/RELEASE_CHECKLIST.md`.

## 11. Security review Sprint 11 (10 december 2026)

Gericht nagekeken (CLAUDE.md, prompt C):
- cross-tenant toegang en IDOR;
- woningtoegang en documentdownloads;
- QR-tokens;
- mass assignment, inputvalidatie, CSRF en XSS;
- webhooks;
- logging van persoonsgegevens;
- headers en infrastructuur.

| # | Ernst | Bevinding | Herstel |
| - | ----- | --------- | ------- |
| 1 | Hoog (productie) | Achter een reverse proxy zou Laravel elk verzoek aan het IP-adres van de proxy toeschrijven. Alle rate limits (login, uitnodigingen, QR, webhook) worden dan gedeeld door alle gebruikers: één aanvaller blokkeert de login voor iedereen. HTTPS werd ook niet herkend (`secure`-cookies, HSTS) | `config/trustedproxy.php` met `TRUSTED_PROXIES`; test in `SecurityHeadersTest`; gecontroleerd door `homeflow:release-check` |
| 2 | Middel | Geen Content-Security-Policy: een eventuele XSS kon vrij scripts laden | CSP met een nonce per request, zonder `unsafe-inline` of `unsafe-eval`, `frame-ancestors 'none'`, `object-src 'none'`. De voortgangsbalk van Inertia en de foutpagina's krijgen de nonce. Documentpreviews houden hun eigen, strengere sandbox-policy |
| 3 | Middel | Geen HSTS en geen Permissions-Policy | HSTS (1 jaar) zodra over HTTPS; Permissions-Policy zonder camera, micro, locatie of betaling; Cross-Origin-Opener-Policy |
| 4 | Middel | De verificatie- en resetmails werden synchroon verstuurd. Het verschil in responstijd tussen bekende en onbekende adressen kon verraden wie een account heeft, en een trage mailprovider liet de registratie mislukken | Via de queue (`QueuedVerifyEmail`, `QueuedResetPassword`) |
| 5 | Laag | Bij woning bijwerken, iemand uitnodigen, toegang verlenen en een rol wijzigen werd de invoer gevalideerd vóór de autorisatie. Een buitenstaander kreeg zo validatiefouten (302) in plaats van 404, wat bevestigde dat het id bestaat. Er lekten geen gegevens en ids zijn UUIDv7 | `authorize()` in de Form Requests; gedekt door de route-sweep |
| 6 | Info | Caddy-access-logs zouden URL's met uitnodigings-, reset- en QR-tokens bewaren | Geen access log in Caddy; de app logt geen URL's met tokens |

**Geen bevinding:**
- Alle `whereRaw`/`orderByRaw` gebruiken bindings of vaste tekst. Er is geen `v-html` en geen
  `{!! !!}`.
- Modellen gebruiken `$guarded = ['*']`.
- De webhook leest de betaling opnieuw bij Mollie en is idempotent (Sprint 10).
- Uploads worden gecontroleerd op inhoud (MIME) en grootte (Sprint 5).

**Nieuwe tests:**
- `tests/Feature/Security/RouteIsolationTest.php`: **elke** route met een resource-id (meer dan
  60) wordt door een buitenstaand bedrijf en een buitenstaande woningeigenaar aangeroepen, met
  echte ids van de demodata. Verwacht: altijd 403 of 404, en geen enkele wijziging in de
  database (fingerprint van elke tabel). Een nieuwe route met een onbekende parameter laat de
  test falen tot ze is toegevoegd.
- `tests/Feature/Performance/QueryCountTest.php`: het aantal query's per pagina groeit niet mee
  met de data. Dat vond en loste een N+1 op in het Home-dashboard (61 → 9 query's bij 7 woningen)
  en in de woninglijst van een eigenaar.

**Restrisico's en open punten** *(bijgewerkt in Sprint 12, zie §12)*:
- ~~Geen MFA (ADR 0006).~~ Gebouwd in Sprint 12 (ADR 0016).
- ~~Geen malwarescan van uploads.~~ Gebouwd in Sprint 12 (ADR 0017).
- Bewaartermijnen van het auditlog en de logs zijn nog niet vastgelegd.
- Privacyverklaring, voorwaarden en verwerkersovereenkomst moeten er zijn vóór de eerste
  betalende klant.
- Er is nog geen externe penetratietest; aan te raden vóór een bredere lancering.

## 12. Penetratietest Sprint 12 (10 december 2026)

Een white-box-penetratietest tegen de lokale omgeving. Het volledige rapport, met scope, methode,
elke test en het resultaat, staat in [PENTEST_REPORT.md](PENTEST_REPORT.md).

| # | Ernst | Bevinding | Status |
| - | ----- | --------- | ------ |
| PT-01 | Hoog | De Mollie-webhook werd in werkelijkheid door de CSRF-controle geweigerd (419). Tests zagen het niet, omdat CSRF daar uit staat | Opgelost; `WebhookCsrfTest` controleert de echte middleware |
| PT-02 | Laag | Links in e-mails konden de Host-header van het verzoek volgen (reset poisoning) | Opgelost: basis-URL vast op `APP_URL` in staging en productie |
| PT-03 | Laag | Eén rate limit voor alle aanmeldpagina's per IP: collega's achter één IP kunnen elkaar blokkeren | Aanbeveling, opvolgen in de pilot |
| PT-04 | Laag | Opmaak en links van anonieme bezoekers verschenen in de demo-mail aan sales | Opgelost: invoer wordt letterlijk getoond |
| PT-05 | Info | Validatiemeldingen met Engelse veldnamen | Open (geen security) |
| PT-06 | Info | ClamAV niet end-to-end getest in de testomgeving | Test met de echte daemon in SPRINT_TESTING en op staging |

Nieuwe publieke oppervlakte in Sprint 12: `/api/public/plans` en `/api/public/demo-requests`
(ADR 0018). Ze zijn stateless, zetten geen cookies en staan CORS alleen toe voor
`MARKETING_ORIGINS`. Ze hebben een rate limit, een honeypot en strikte validatie.

**Restrisico's:**
- Een externe pentest op staging blijft aanbevolen.
- Een supportflow voor MFA-reset ontbreekt (noodprocedure in INCIDENT_RESPONSE.md).
- De bewaartermijnen van het auditlog en de logs liggen nog niet vast.
- De privacyverklaring is nodig vóór de marketingsite live gaat: het demoformulier verzamelt
  persoonsgegevens.

