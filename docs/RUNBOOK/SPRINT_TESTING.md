# HomeFlow -- Handmatig testen per sprint (Docker, macOS)

Na elke sprint komt hier een sectie bij met stapsgewijze instructies om het
opgeleverde werk lokaal in Docker te testen. Elke sectie bevat:

1. **Voorbereiden** -- de juiste code ophalen en de omgeving bijwerken.
2. **Automatische controles** -- dezelfde controles als CI.
3. **Handmatige tests** -- wat je in de browser of terminal doet en wat je moet zien.
4. **Negatieve tests** -- wat *niet* mag lukken (toegang, validatie).
5. **Opruimen** -- terug naar een schone toestand.

Eenmalige installatie van Docker en het project: [LOCAL_SETUP.md](LOCAL_SETUP.md).

------------------------------------------------------------------------

## Sprint 0 -- Repository en ontwikkelomgeving

**Doel:** controleren dat een nieuwe ontwikkelaar de omgeving kan starten, dat de
migrations draaien, de frontend bouwt en de basistests slagen.

### 1. Voorbereiden

Heb je Docker nog niet: volg eerst stap 1 van [LOCAL_SETUP.md](LOCAL_SETUP.md).

Eerste keer:

```bash
git clone https://github.com/wietsedeprins/homeFlow.git
```

```bash
cd homeFlow
```

Had je de repository al:

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

Installeren en starten:

```bash
make setup
```

✅ Verwacht: de laatste regel is `HomeFlow draait op http://localhost:8000`.

### 2. Containers controleren

```bash
make ps
```

✅ Verwacht: `app`, `queue`, `pgsql` en `redis` hebben status *running*; `pgsql` en
`redis` tonen daarbij *(healthy)*.

### 3. Automatische controles

```bash
make check
```

✅ Verwacht, in volgorde:

- Pint: `"result":"passed"`
- Larastan: `[OK] No errors`
- Pest: `Tests: 9 passed`
- `vue-tsc`, ESLint: geen uitvoer of fouten
- Prettier: `All matched files use Prettier code style!`
- Vite: `✓ built in ...`

### 4. Handmatige tests in de browser

| # | Actie | Verwacht resultaat |
|---|-------|--------------------|
| 1 | Open <http://localhost:8000> | Pagina met "Alles rond je woning, op één plek." Tabblad-titel: *Welkom - HomeFlow*. |
| 2 | Open <http://localhost:8000/health> | `{"status":"ok","checks":{"database":"ok","cache":"ok"}}` |
| 3 | Open <http://localhost:8000/up> | Laravel-pagina "Application up". |
| 4 | Maak het venster smal (of open de pagina op je gsm-formaat via *Weergave → Ontwikkelaar*) | Tekst blijft leesbaar, geen horizontale scrollbalk. |

### 5. Negatieve tests

**Health endpoint meldt een storing zonder details te lekken.** Stop Redis:

```bash
docker compose stop redis
```

Open <http://localhost:8000/health>.

✅ Verwacht: `{"status":"fail","checks":{"database":"ok","cache":"fail"}}`, zonder
foutmelding, hostnaam of wachtwoord in de tekst. In de terminal:

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/health
```

✅ Verwacht: `503`.

Start Redis opnieuw en controleer dat alles herstelt:

```bash
docker compose start redis
```

✅ Verwacht: <http://localhost:8000/health> toont weer `"status":"ok"`.

**Private bestanden zijn niet via een URL bereikbaar.**

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/storage/test.txt
```

✅ Verwacht: `404`.

**Health endpoint zet geen cookies.**

```bash
curl -s -I http://localhost:8000/health | grep -i set-cookie
```

✅ Verwacht: geen uitvoer.

### 6. Hot reload (optioneel)

```bash
make dev
```

Open `resources/js/pages/Welcome.vue` en wijzig de titeltekst. Sla op.

✅ Verwacht: de pagina op <http://localhost:8000> toont de wijziging zonder herladen.
Draai de wijziging daarna terug:

```bash
git checkout resources/js/pages/Welcome.vue
```

### 7. Data blijft bewaard na herstart

```bash
make restart
```

```bash
docker compose exec app php artisan migrate:status
```

✅ Verwacht: de drie migrations staan op *Ran*.

### 8. Opruimen

Stoppen, data bewaren:

```bash
make down
```

Of alles verwijderen, inclusief de lokale database:

```bash
make destroy
```

------------------------------------------------------------------------

## Sprint 1 -- Identity en organisaties

**Doel:** registreren, e-mail bevestigen, aanmelden, wachtwoord resetten, een organisatie
aanmaken, medewerkers uitnodigen en rollen beheren, en controleren dat niemand gegevens
van een andere organisatie ziet.

Alle mail komt in **Mailpit** terecht: <http://localhost:8025>. Er wordt niets echt verstuurd.

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

Je bestaande `.env` stuurt mail nog naar de log. Zet hem naar Mailpit (macOS-`sed`):

```bash
sed -i '' -e 's/^MAIL_MAILER=.*/MAIL_MAILER=smtp/' -e 's/^MAIL_HOST=.*/MAIL_HOST=mailpit/' -e 's/^MAIL_PORT=.*/MAIL_PORT=1025/' .env
```

```bash
grep -E '^MAIL_(MAILER|HOST|PORT)=' .env
```

✅ Verwacht: `MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025`.
(Ontbreken de regels helemaal, kopieer ze dan uit `.env.example`.)

Dependencies, migrations en de nieuwe Mailpit-container installeren:

```bash
make setup
```

Demodata laden (dit **leegt de lokale database**):

```bash
make demo
```

✅ Verwacht: `Database seeding completed successfully`. Demogebruikers, allemaal met
wachtwoord `password`:

| E-mail                    | Rol                                          |
| ------------------------- | -------------------------------------------- |
| `eigenaar@homeflow.test`  | Eigenaar van *Demo Installaties*             |
| `technicus@homeflow.test` | Technicus bij *Demo Installaties*            |
| `ander@homeflow.test`     | Eigenaar van *Ander Installatiebedrijf*      |
| `home@homeflow.test`      | Geen organisatie (consument)                 |

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `71 passed`.

### 3. Handmatige tests in de browser

Gebruik voor elke "andere gebruiker" een **privévenster** (⇧⌘N in Chrome, ⇧⌘P in Safari),
zodat twee mensen tegelijk aangemeld kunnen zijn.

**A. Registreren en e-mail bevestigen**

1. Open <http://localhost:8000> → **Account aanmaken**.
2. Vul een naam, `nieuw@homeflow.test` en een wachtwoord van minstens 12 tekens in.
   ✅ Je komt op "Bevestig je e-mailadres".
3. Open Mailpit (<http://localhost:8025>) → mail "E-mailadres bevestigen" → klik op de knop.
   ✅ Je komt op het dashboard: "Je bent nog geen lid van een organisatie".
4. Klik **Organisatie aanmaken**, naam `Mijn Testbedrijf`, btw `be 0123.456.789`.
   ✅ Dashboard toont *Mijn Testbedrijf*, rol *Eigenaar*. Onder **Organisatie** staat het
   btw-nummer als `BE0123456789`.

**B. Medewerker uitnodigen en uitnodiging aanvaarden**

1. Meld je aan als `eigenaar@homeflow.test` → **Medewerkers**.
2. Nodig `collega@homeflow.test` uit als **Technicus**.
   ✅ Groene melding "Uitnodiging verstuurd"; onder *Openstaande uitnodigingen* staat het adres
   met "geldig tot" (72 uur later).
3. Mailpit: mail "Uitnodiging voor Demo Installaties op HomeFlow". Kopieer de link.
4. Open de link in een **privévenster**.
   ✅ Je ziet de organisatie, de rol en een gemaskeerd adres (`c******@homeflow.test`).
5. **Account aanmaken** met `collega@homeflow.test`, bevestig het adres via Mailpit.
   ✅ Na bevestigen kom je terug op de uitnodiging → **Uitnodiging aanvaarden**.
   ✅ Dashboard: "Welkom bij Demo Installaties!", rol *Technicus*.
6. Terug als eigenaar: ververs **Medewerkers**.
   ✅ De collega staat bij de leden; de uitnodiging is uit de lijst verdwenen.

**C. Rollen wijzigen en lid verwijderen**

1. Als eigenaar: zet de rol van *Tom Technicus* op **Manager** → **Wijzigen**.
   ✅ Melding "De rol van Tom Technicus is gewijzigd naar Manager."
2. Verwijder de collega uit B → bevestig.
   ✅ Melding "… is verwijderd uit de organisatie."

**D. Wisselen van organisatie**

1. Als eigenaar: Dashboard → **Nog een organisatie aanmaken** → `Tweede Bedrijf`.
2. ✅ Bovenaan verschijnt een keuzelijst met beide organisaties. Kies *Demo Installaties*:
   de ledenlijst toont weer Olivia en Tom.

**E. Wachtwoord vergeten**

1. Meld af → **Aanmelden** → **Wachtwoord vergeten?** → `technicus@homeflow.test`.
   ✅ Melding "Als er een account met dit e-mailadres bestaat, hebben we een link gestuurd…".
2. Mailpit: open de resetmail → kies een nieuw wachtwoord.
   ✅ Je kunt aanmelden met het nieuwe wachtwoord, niet meer met `password`.

**F. Profiel en wachtwoord wijzigen**

1. Aangemeld → klik op je naam → wijzig je naam → **Opslaan**. ✅ "Opgeslagen."
2. Wijzig je wachtwoord met het juiste huidige wachtwoord. ✅ "Je wachtwoord is gewijzigd."

**G. Audit log bekijken**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, created_at from audit_logs order by created_at desc limit 15;"
```

✅ Verwacht: regels zoals `auth.login`, `auth.registered`, `auth.email_verified`,
`organization.created`, `organization.invitation_created`, `organization.invitation_accepted`,
`organization.member_role_changed`, `organization.member_removed`, `auth.password_reset`.

### 4. Negatieve tests

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Meld aan als `technicus@homeflow.test` (wachtwoord uit E of `password`) → **Medewerkers** | Geen uitnodigingsformulier, geen e-mailadressen van collega's, geen knoppen om rollen te wijzigen |
| 2 | Als technicus → **Organisatie** | Velden zijn uitgeschakeld: "Alleen een eigenaar of beheerder kan deze gegevens wijzigen." |
| 3 | Meld aan als `ander@homeflow.test` → **Medewerkers** en de keuzelijst | Alleen *Ander Installatiebedrijf* en zijn eigen lid; niets van *Demo Installaties* |
| 4 | Meld aan als `home@homeflow.test` en open <http://localhost:8000/organization/members> | Doorgestuurd naar "Organisatie aanmaken" met de melding dat je geen lid bent |
| 5 | Open de uitnodigingslink uit B opnieuw (al aanvaard) | "Deze uitnodiging is ongeldig, verlopen, ingetrokken of al gebruikt." |
| 6 | Open <http://localhost:8000/invitations/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa> | Zelfde melding; er wordt geen organisatie getoond |
| 7 | Nodig als eigenaar `x@homeflow.test` uit, open de link terwijl je aangemeld bent als `ander@homeflow.test` | "Je bent aangemeld met een ander e-mailadres…"; aanvaarden is niet mogelijk |
| 8 | Nodig `y@homeflow.test` uit en klik bij de uitnodiging op **Intrekken**; open daarna de link | Uitnodiging ongeldig |
| 9 | Verlopen uitnodiging: nodig `z@homeflow.test` uit, voer het commando hieronder uit en open de link | Uitnodiging ongeldig |
| 10 | Wachtwoord vergeten met `bestaat-niet@homeflow.test` | Zelfde melding als bij een bekend adres; **geen** mail in Mailpit |
| 11 | Meld 6 keer na elkaar aan met een fout wachtwoord | Vanaf de 6e poging: "Te veel aanmeldpogingen. Probeer opnieuw over … seconden." |
| 12 | Als eigenaar (enige owner) → **Organisatie** → **Organisatie verlaten** | Foutmelding: een organisatie heeft altijd minstens één eigenaar nodig |
| 13 | Tom in een privévenster op **Medewerkers**; eigenaar verwijdert Tom; Tom ververst | Tom wordt meteen doorgestuurd naar "Organisatie aanmaken" |
| 14 | Registreer met een wachtwoord van 8 tekens | "Wachtwoord moet minstens 12 tekens bevatten." |
| 15 | Ga als niet-aangemelde gebruiker naar <http://localhost:8000/dashboard> | Doorgestuurd naar de aanmeldpagina |

Commando voor test 9 (laat alle open uitnodigingen meteen verlopen):

```bash
docker compose exec app php artisan tinker --execute="App\Models\OrganizationInvitation::query()->whereNull('accepted_at')->update(['expires_at' => now()->subMinute()]);"
```

### 5. Opruimen

Demodata opnieuw laden (lokale data weg):

```bash
make demo
```

Stoppen, data bewaren:

```bash
make down
```

------------------------------------------------------------------------

## Sprint 2 -- Rollen, policies en woningtoegang

**Doel:** controleren dat eigenaarschap en toegang gescheiden zijn, dat een bedrijf alleen
woningen ziet die expliciet met hem gedeeld zijn, en dat ingetrokken toegang meteen stopt.

Alle mail komt in **Mailpit**: <http://localhost:8025>.

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

```bash
make setup
```

Demodata laden (dit **leegt de lokale database**):

```bash
make demo
```

Demogebruikers, allemaal met wachtwoord `password`:

| E-mail                    | Wie                                                                  |
| ------------------------- | -------------------------------------------------------------------- |
| `home@homeflow.test`      | Henk, eigenaar van *Ons huis* en *Vakantiewoning*                    |
| `familie@homeflow.test`   | Fien, gezinslid van *Ons huis* (alleen lezen)                        |
| `eigenaar@homeflow.test`  | Olivia, eigenaar van *Demo Installaties*; *Ons huis* is met dat bedrijf gedeeld (Bewerken) |
| `technicus@homeflow.test` | Tom, technicus bij *Demo Installaties*                               |
| `ander@homeflow.test`     | Eigenaar van *Ander Installatiebedrijf*; niets gedeeld               |

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `107 passed`.

### 3. Handmatige tests in de browser

Gebruik een **privévenster** voor elke tweede gebruiker.

**A. Eigenaar ziet zijn woningen**

1. Meld aan als `home@homeflow.test` → **Woningen**.
   ✅ *Ons huis* en *Vakantiewoning*, beide "Eigenaar".
2. Open *Ons huis*. **Kopieer de URL** (je hebt die nodig bij de negatieve tests).
   ✅ Gegevensformulier, *Eigenaars en bewoners* met Henk en Fien (Gezinslid · alleen lezen),
   *Gedeeld met bedrijven* met *Demo Installaties · Bewerken · Actief*.

**B. Bedrijf ziet alleen wat gedeeld is**

1. Privévenster: meld aan als `eigenaar@homeflow.test` → **Woningen**.
   ✅ Onder *Gedeeld met Demo Installaties* staat alleen *Ons huis* (Bewerken), **niet**
   *Vakantiewoning*.
2. Open *Ons huis*.
   ✅ Blauwe balk "Gedeeld met Demo Installaties · Bewerken". Je kunt de gegevens wijzigen, maar
   je ziet **geen** eigenaars, bewoners of e-mailadressen, en geen knoppen om te delen.
3. Wijzig de naam in `Ons huis (test)` → **Opslaan**. ✅ "De woning is bijgewerkt."

**C. Woning delen met een ander bedrijf**

1. Als Henk → *Vakantiewoning* → *Gedeeld met bedrijven*: e-mailadres `ander@homeflow.test`,
   rechten **Bekijken**, einddatum over een week → **Uitnodiging versturen**.
   ✅ De uitnodiging staat in de lijst met status "Wacht op aanvaarding".
2. Mailpit: mail "Henk Home deelt een woningdossier met je bedrijf op HomeFlow". Kopieer de link.
3. Privévenster: meld aan als `ander@homeflow.test` en open de link.
   ✅ Je ziet de woningnaam, "Bekijken" en de einddatum, **niet** het adres.
   Kies *Ander Installatiebedrijf* → **Toegang aanvaarden**.
   ✅ Je komt op de woning, alleen-lezen, met de balk "Gedeeld met Ander Installatiebedrijf".
4. Als Henk: ververs *Vakantiewoning*. ✅ Status *Actief*.

**D. Mede-eigenaar of bewoner uitnodigen**

1. Als Henk → *Ons huis* → nodig `huurder@homeflow.test` uit als **Huurder**.
2. Mailpit: mail "Uitnodiging voor de woning Ons huis op HomeFlow".
3. Privévenster: open de link → **Account aanmaken** met `huurder@homeflow.test` → bevestig via
   Mailpit → **Uitnodiging aanvaarden**.
   ✅ Je ziet *Ons huis* alleen-lezen. Onder **Woningen** staat *Ons huis* met "Huurder".
4. Herhaal met `mede@homeflow.test` als **Eigenaar**.
   ✅ Die persoon ziet alle beheersecties, net als Henk.

**E. Toegang intrekken werkt meteen**

1. Olivia (`eigenaar@`) staat op *Ons huis*.
2. Henk → *Ons huis* → *Demo Installaties* → **Intrekken** → bevestig.
3. Olivia ververst de pagina.
   ✅ **404**. Onder **Woningen** is *Ons huis* verdwenen bij *Gedeeld met Demo Installaties*.

**F. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, created_at from audit_logs order by created_at desc limit 15;"
```

✅ Regels zoals `access_grant.created`, `access_grant.accepted`, `access_grant.revoked`,
`property.updated`, `property.invitation_created`, `property.invitation_accepted`.

### 4. Negatieve tests

Gebruik de URL van *Ons huis* uit stap A.2 (eindigt op een lange code).

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Meld aan als `technicus@homeflow.test` en open de URL van *Ons huis* (vóór stap E) | 404: een technicus krijgt geen toegang via een gedeelde woning |
| 2 | Meld aan als `ander@homeflow.test` en open de URL van *Ons huis* | 404 |
| 3 | Meld aan als `familie@homeflow.test` en open *Ons huis* | Gegevens als tekst, geen formulier, geen secties om uit te nodigen of te delen |
| 4 | Als Henk op *Vakantiewoning* (enige eigenaar): **Toegang opgeven** | Foutmelding: een woning heeft altijd minstens één eigenaar nodig |
| 5 | Open de deel-link uit C.2 opnieuw (al aanvaard) | "Deze uitnodiging is ongeldig, verlopen, ingetrokken of al gebruikt." |
| 6 | Deel *Vakantiewoning* met `x@homeflow.test`; open die link terwijl je als `ander@homeflow.test` aangemeld bent | "Je bent aangemeld met een ander e-mailadres…" |
| 7 | Deel *Vakantiewoning* met `technicus@homeflow.test`; meld aan als Tom en open de link | "Alleen een eigenaar of beheerder van een organisatie … kan dit aanvaarden" |
| 8 | Open <http://localhost:8000/properties/00000000-0000-0000-0000-000000000000> | 404 |
| 9 | Einddatum voorbij: voer het commando hieronder uit en laat `ander@` *Vakantiewoning* verversen | 404 |
| 10 | Meld af en open de URL van *Ons huis* | Doorgestuurd naar de aanmeldpagina |

Commando voor test 9 (zet de einddatum van alle grants in het verleden):

```bash
docker compose exec app php artisan tinker --execute="App\Models\PropertyAccessGrant::query()->whereNotNull('accepted_at')->update(['expires_at' => now()->subMinute()]);"
```

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 3 -- Klanten en woningen

**Doel:** controleren dat een bedrijf klanten en woningen kan registreren, dat de eigenaar de
woning beheert zodra die aanvaardt, dat archiveren werkt en dat organisatiegrenzen gerespecteerd
worden. De aannames achter deze sprint staan in `docs/ADR/0007-customers-and-property-management.md`.

Alle mail komt in **Mailpit**: <http://localhost:8025>.

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

```bash
make setup
```

`make setup` voert ook de drie nieuwe migrations uit. Demodata laden (dit **leegt de lokale
database**):

```bash
make demo
```

Nieuw in de demodata (naast de gebruikers uit Sprint 2, wachtwoord `password`):

| Wat | Details |
| --- | ------- |
| Klanten van *Demo Installaties* | *Henk Home* (gekoppeld aan *Ons huis*), *Bea Beheer* (bedrijf *Testkantoren BV*), *Nina Nieuwbouw* |
| Woning zonder eigenaar | *Nieuwbouw kavel 7*, geregistreerd door *Demo Installaties* voor Nina |
| Klant van *Ander Installatiebedrijf* | *Klant van Ander Installatiebedrijf* (mag nergens anders zichtbaar zijn) |

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `166 passed`.

### 3. Handmatige tests in de browser

Gebruik een **privévenster** voor elke tweede gebruiker.

**A. Klanten beheren**

1. Meld aan als `eigenaar@homeflow.test` (Olivia). ✅ In het menu staat **Klanten**.
2. **Klanten** → ✅ drie klanten: Bea Beheer, Henk Home, Nina Nieuwbouw. Niet de klant van het
   andere bedrijf.
3. Zoek `testgem`, daarna `bea`. ✅ De lijst filtert. Klik **Bedrijf**. ✅ Alleen Bea Beheer.
4. **Klant toevoegen** → soort *Bedrijf*, naam `Karel Klant`, bedrijfsnaam `Karel BV`, straat
   `Teststraat`, nummer `3`, postcode `12`, gemeente `Testgem` → **Klant toevoegen**.
   ✅ Fout "Geen geldige postcode voor België (bijvoorbeeld 9000)".
5. Zet postcode `9000` → **Klant toevoegen**. ✅ Klantpagina "De klant is aangemaakt."
6. Kies bij *Woning koppelen* de woning *Ons huis* → **Koppelen**.
   ✅ *Ons huis* staat onder *Woningen*; de selectie bevat ze niet meer.
7. **Bewerken** → wijzig het telefoonnummer → **Opslaan**. ✅ "De klant is bijgewerkt."
8. **Klant archiveren** → bevestig. ✅ Grijze balk "Deze klant is gearchiveerd", geen
   bewerkknoppen. In de lijst staat Karel alleen nog onder het filter **Gearchiveerd**.
9. **Herstellen**. ✅ Karel is weer actief en *Ons huis* is nog gekoppeld.

**B. Bedrijf registreert een woning voor een klant**

1. Als Olivia → **Klanten** → *Nina Nieuwbouw* → ✅ *Nieuwbouw kavel 7* staat onder *Woningen*.
2. Klik **Nieuwe woning registreren**. ✅ "Voor een klant van Demo Installaties" is gekozen en
   Nina staat als klant.
3. Naam `Rijwoning test`, type *Huis*, land *Nederland*, straat `Demoweg`, nummer `9`, postcode
   `1234ab`, gemeente `Testgem`, bouwjaar `2025`, oppervlakte `120` → **Woning toevoegen**.
   ✅ "De woning is geregistreerd…", een gele balk "nog geen eigenaar", "Klant: Nina Nieuwbouw",
   adres met postcode `1234 AB`, de sectie **Eigenaar uitnodigen** en **Archiveren**.
4. Nodig `nina@example.test` uit als eigenaar. ✅ De uitnodiging staat in de lijst. In Mailpit
   staat "Uitnodiging voor de woning Rijwoning test op HomeFlow".
5. Privévenster: open de link → **Account aanmaken** met `nina@example.test` → bevestig via
   Mailpit → **Uitnodiging aanvaarden**.
   ✅ Nina is eigenaar en ziet onder *Gedeeld met bedrijven* "Demo Installaties · Bewerken · Actief".
6. Als Olivia: ververs *Rijwoning test*.
   ✅ Geen gele balk meer, geen *Eigenaar uitnodigen* en geen *Archiveren*. Gegevens wijzigen kan
   nog wel (grant Bewerken).
7. Als Nina: trek de toegang van *Demo Installaties* in. Als Olivia: ververs. ✅ **404**.

**C. Archiveren door de eigenaar**

1. Meld aan als `home@homeflow.test` (Henk) → *Vakantiewoning* → **Woning archiveren** → bevestig.
   ✅ Grijze balk "Deze woning is gearchiveerd", gegevens als tekst, geen uitnodig- of deelformulier.
   Onder **Woningen** staat *Vakantiewoning* bij *Archief*.
2. Archiveer ook *Ons huis*. Olivia ververst *Ons huis*. ✅ **404**. Op de klantpagina van
   *Henk Home* staat *Ons huis* niet meer.
3. Henk → *Ons huis* → **Herstellen**. Olivia ververst. ✅ Ze ziet *Ons huis* opnieuw.
4. Herstel ook *Vakantiewoning*.

**D. Woningoverzicht**

1. Als Olivia → **Woningen** → zoek `kavel`. ✅ Alleen *Nieuwbouw kavel 7* (label "Nog geen eigenaar").
2. Op een smartphone of bij 375 px breed: ✅ geen horizontale scroll op Woningen, Klanten en de
   detailpagina's.

**E. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, created_at from audit_logs order by created_at desc limit 20;"
```

✅ Regels zoals `customer.created`, `customer.updated`, `customer.archived`, `customer.restored`,
`customer.property_linked`, `property.created`, `property.archived`, `property.restored`.

### 4. Negatieve tests

Kopieer eerst de URL van de klantpagina van *Henk Home* en die van *Nieuwbouw kavel 7* (als Olivia).

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Meld aan als `technicus@homeflow.test` | Geen **Klanten** in het menu; <http://localhost:8000/customers> geeft 403 |
| 2 | Als `technicus@` de URL van de klant *Henk Home* openen | 403, geen klantgegevens |
| 3 | Als `ander@homeflow.test` de URL van de klant *Henk Home* openen | 404 |
| 4 | Als `ander@` de URL van *Nieuwbouw kavel 7* openen | 404 |
| 5 | Als `home@` (Henk, geen organisatie) <http://localhost:8000/customers> openen | Doorgestuurd naar "Organisatie aanmaken" |
| 6 | Als `technicus@` → **Woning toevoegen** | Geen keuze "voor een klant"; de woning wordt enkel voor jezelf aangemaakt |
| 7 | Woning toevoegen met land *Nederland* en postcode `1234` | "Geen geldige postcode voor Nederland (bijvoorbeeld 1234 AB)" |
| 8 | Woning toevoegen met huisnummer `bis` | "Het huisnummer begint met een cijfer…" |
| 9 | Als Olivia een gearchiveerde klant openen en de URL `…/edit` intypen | 403 |
| 10 | Als Henk een gearchiveerde woning wijzigen (stap C.1, formulier ontbreekt; via `curl` of devtools een PUT sturen) | 403 |
| 11 | Als Olivia op de klantpagina bij *Woning koppelen* zoeken naar *Vakantiewoning* | Staat er niet in: niet gedeeld met Demo Installaties |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 4 -- Installaties

**Doel:** controleren dat een woning meerdere installaties kan hebben met categoriespecifieke
velden, dat alleen bevoegde gebruikers ze wijzigen en dat categorieën uitbreidbaar zijn zonder
schemawijziging (ADR 0008).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

```bash
make setup
```

`make setup` voert de nieuwe migrations uit; de laatste laadt de 11 installatiecategorieën.
Demodata laden (dit **leegt de lokale database**):

```bash
make demo
```

Nieuw in de demodata:

| Woning | Installaties |
| ------ | ------------ |
| *Ons huis* | *Warmtepomp* (toegevoegd door Demo Installaties, garantie geldig), *Zonnepanelen* (garantie verlopen), *Oude gasketel (vervangen)* (gearchiveerd) |
| *Nieuwbouw kavel 7* | *Laadpaal oprit* |

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `195 passed`.

Categorieën controleren:

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select c.name, count(f.id) as velden, c.is_active from asset_categories c left join asset_category_fields f on f.asset_category_id = c.id group by c.id order by c.sort_order;"
```

✅ 11 categorieën, van *Verwarmingsketel* tot *Andere installatie*, allemaal actief.

### 3. Handmatige tests in de browser

**A. Installaties bekijken**

1. Meld aan als `home@homeflow.test` (Henk) en open *Ons huis*.
   ✅ Sectie **Installaties** met drie installaties:
   - *Warmtepomp* met "garantie tot …";
   - *Zonnepanelen* met "garantie verlopen …";
   - *Oude gasketel* in het grijs met "Gearchiveerd".
2. Open *Warmtepomp*.
   ✅ Je ziet:
   - status *In gebruik*, merk en model, serienummer en de garantie met "geldig";
   - de technische gegevens Type *Lucht-water*, Vermogen *8 kW* en Koudemiddel *R32*.

**B. Installatie toevoegen met categoriespecifieke velden**

1. Als Henk op *Ons huis*: klik **Installatie toevoegen**. Kies categorie *Laadpaal*.
   ✅ Onder *Technische gegevens* verschijnen *Laadvermogen (kW)*, *Aantal laadpunten (optioneel)*
   en *Slim laden*.
2. Wissel naar *Thuisbatterij*. ✅ Nu alleen *Capaciteit (kWh)*.
3. Terug naar *Laadpaal*. Naam `Laadpaal garage`, laadvermogen `7.4`, vink *Slim laden* aan,
   installatiedatum vandaag → **Installatie toevoegen**.
   ✅ Detailpagina "De installatie is toegevoegd." met *Laadvermogen 7,4 kW* en *Slim laden Ja*.
4. Klik **Bewerken** en zet een garantiedatum vóór de installatiedatum (typ ze in) → **Opslaan**.
   ✅ De browser weigert de datum al. De server weigert ze ook ("De garantie kan niet eindigen vóór
   de installatiedatum."); dat is getest in `tests/Feature/Assets/AssetTest.php`.
5. Zet de status op *Buiten gebruik* → **Opslaan**. ✅ Gele status *Buiten gebruik*.

**C. Archiveren en herstellen**

1. Op *Laadpaal garage*: **Installatie archiveren** → bevestig.
   ✅ Grijze balk, geen **Bewerken**. Op de woning staat ze onderaan als *Gearchiveerd*.
2. **Herstellen**. ✅ De status is nog steeds *Buiten gebruik*.

**D. Bedrijf met grant *Bewerken***

1. Privévenster: meld aan als `eigenaar@homeflow.test` (Olivia). Open *Ons huis*.
   ✅ Je ziet de installaties en de knop **Installatie toevoegen**.
2. Voeg een *Verwarmingsketel* toe met brandstof *Aardgas* en vermogen `24`. ✅ Dat lukt.

**E. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, created_at from audit_logs where event like 'asset.%' order by created_at desc limit 10;"
```

✅ Je ziet `asset.created`, `asset.updated`, `asset.archived` en `asset.restored`. Serienummers
of omschrijvingen staan niet in de metadata:

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event = 'asset.updated' limit 3;"
```

**F. Categorie toevoegen zonder schemawijziging (optioneel)**

1. Voeg in `config/asset_categories.php` onderaan (vóór `'other'`) toe:
   `'rainwater_tank' => ['name' => 'Regenwaterput', 'fields' => ['volume_l' => ['label' => 'Inhoud', 'type' => 'integer', 'unit' => 'liter']]],`
2. Synchroniseer:

   ```bash
   docker compose exec app php artisan assets:sync-categories
   ```

   ✅ "12 categorieën en 23 velden gesynchroniseerd." In het formulier staat *Regenwaterput*.
3. Maak de wijziging ongedaan:

   ```bash
   git checkout config/asset_categories.php
   ```

   ```bash
   docker compose exec app php artisan assets:sync-categories
   ```

   ✅ *Regenwaterput* is niet meer kiesbaar. Bestaande installaties van die categorie houden ze.

### 4. Negatieve tests

Kopieer eerst als Henk de URL van de installatie *Warmtepomp*. Ze eindigt op `/assets/<code>`.

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Meld aan als `familie@homeflow.test` (Fien) en open *Ons huis* → *Warmtepomp* | Alleen lezen: geen **Installatie toevoegen**, geen **Bewerken**, geen **Archiveren** |
| 2 | Als Fien de URL + `/edit` openen | 403 |
| 3 | Als `technicus@homeflow.test` de URL van *Warmtepomp* openen | 404 |
| 4 | Als `ander@homeflow.test` de URL openen | 404 |
| 5 | Vervang in de URL het id van *Ons huis* door dat van *Vakantiewoning* (als Henk) | 404: de installatie hoort niet bij die woning |
| 6 | Henk archiveert *Ons huis*; open daarna *Warmtepomp* | Leesbaar, maar geen **Bewerken** en geen **Installatie toevoegen**. Herstel *Ons huis* daarna |
| 7 | Henk trekt de grant van *Demo Installaties* in; Olivia ververst *Warmtepomp* | 404 |
| 8 | Installatie toevoegen met een installatiedatum in de toekomst (typ ze in) | De browser weigert de datum; de server weigert ze ook ("De installatiedatum kan niet in de toekomst liggen.", automatisch getest) |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 5 -- Documenten

**Doel:** controleren dat documenten privé bewaard worden, dat elke download langs een
autorisatiecheck aan de serverkant gaat, dat type en grootte op de inhoud gecontroleerd worden en
dat "alleen eigenaars" overal werkt (ADR 0004 en ADR 0009).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

`make setup` bouwt het image opnieuw: de PHP-uploadlimiet in Docker gaat naar 32 MB. Daarna
draait de nieuwe migration.

```bash
make setup
```

Demodata laden. Dit **leegt de lokale database** en de lokale documentenmap:

```bash
make demo
```

Nieuw in de demodata, allemaal op *Ons huis*, met fictieve inhoud:

| Document | Zichtbaar voor | Bijzonder |
| -------- | -------------- | --------- |
| *Factuur installatie warmtepomp* | iedereen | bij installatie *Warmtepomp*, opgeladen door Demo Installaties |
| *Handleiding warmtepomp* | iedereen | bij installatie *Warmtepomp* |
| *Foto meterkast* | iedereen | PNG met voorbeeld |
| *Aankoopakte (fictief)* | alleen eigenaars | opgeladen door Henk |
| *Offerte onderhoudscontract* | alleen eigenaars | opgeladen door Demo Installaties |
| *Oude offerte gasketel* | iedereen | gearchiveerd |

Maak op je Mac twee testbestanden. Het eerste is een webpagina die zich als PDF voordoet:

```bash
printf '<html><body><script>alert(1)</script></body></html>' > ~/Desktop/nep.pdf
```

Het tweede is een bestand van 25 MB:

```bash
mkfile 25m ~/Desktop/groot.pdf
```

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `235 passed`.

De bestanden staan buiten de publieke map, onder een willekeurige naam:

```bash
ls -R storage/app/private/documents | head
```

✅ Eén map met het id van *Ons huis* en 6 bestanden met namen van 64 tekens, geen `.pdf`.

```bash
ls public/storage 2>/dev/null || echo "geen publieke opslag"
```

✅ `geen publieke opslag`.

### 3. Handmatige tests in de browser

**A. Documenten bekijken als eigenaar**

1. Meld aan als `home@homeflow.test` (Henk) en open *Ons huis*.
   ✅ Sectie **Documenten** met zes documenten:
   - *Aankoopakte (fictief)* en *Offerte onderhoudscontract* hebben het label *Alleen eigenaars*;
   - *Oude offerte gasketel* staat onderaan, in het grijs, met *Gearchiveerd*.
2. Klik **Downloaden** bij *Factuur installatie warmtepomp*.
   ✅ Je browser downloadt `factuur-warmtepomp.pdf`.
3. Open *Foto meterkast*. ✅ Je ziet een groen voorbeeld en de knop **Downloaden**.
4. Open *Installaties* → *Warmtepomp*.
   ✅ Onderaan staan de factuur en de handleiding.

**B. Document opladen**

1. Klik op *Ons huis* op **Document opladen**. Kies een PDF of een foto van je Mac. Laat de
   titel leeg, kies soort *Attest of keuringsverslag* en kies *Alleen eigenaars*. Klik
   **Opladen**.
   ✅ Detailpagina "Het document is opgeladen.":
   - de titel is de bestandsnaam zonder extensie;
   - *Zichtbaar voor* toont *Alleen eigenaars*.
2. Klik **Openen in nieuw tabblad** (PDF) of bekijk het voorbeeld (foto).
   ✅ Het bestand opent in de browser.
3. Klik **Bewerken**. Kies bij *Over installatie* de *Warmtepomp* en klik **Opslaan**.
   ✅ Het document staat nu ook op de pagina van de *Warmtepomp*.
4. Laad een HEIC-foto van je iPhone op (optioneel).
   ✅ Dat lukt. Je ziet "Voor dit bestandstype is geen voorbeeld beschikbaar", maar
   **Downloaden** werkt.

**C. Archiveren en definitief verwijderen**

1. Open je nieuwe document → **Document archiveren** → bevestig.
   ✅ Grijze balk, geen **Bewerken**, wel **Herstellen** en **Downloaden**. Onderaan verschijnt
   **Definitief verwijderen**.
2. Klik **Definitief verwijderen** → bevestig.
   ✅ Je komt terug op *Ons huis* met "Het document is definitief verwijderd." Het document
   staat niet meer in de lijst.
3. Controleer de database. De rij blijft, het bestand is weg:

   ```bash
   docker compose exec pgsql psql -U homeflow -d homeflow -c "select title, purged_at is not null as verwijderd from documents order by created_at desc limit 3;"
   ```

   ✅ Je document staat erbij met `verwijderd = t`.

**D. Bewoner**

1. Privévenster: meld aan als `familie@homeflow.test` (Fien) en open *Ons huis*.
   ✅ Vier documenten, zonder *Aankoopakte* en zonder *Offerte onderhoudscontract*. Er is geen
   knop **Document opladen**.
2. Download *Handleiding warmtepomp*. ✅ Dat lukt.

**E. Bedrijf met grant *Bewerken***

1. Privévenster: meld aan als `eigenaar@homeflow.test` (Olivia, Demo Installaties). Open *Ons huis*.
   ✅ Vijf documenten:
   - wel *Offerte onderhoudscontract* (eigen upload van Demo Installaties);
   - niet *Aankoopakte (fictief)*.
2. Laad een document op. ✅ Dat lukt. Op de detailpagina staat "door Demo Installaties".
3. Archiveer het. ✅ Dat lukt, maar er is geen **Definitief verwijderen**.

**F. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event like 'document.%' order by created_at desc limit 10;"
```

✅ Je ziet:
- `document.uploaded`, `document.updated`, `document.downloaded`, `document.archived` en
  `document.purged`;
- in de metadata MIME-type, grootte en zichtbaarheid, maar geen titels of bestandsnamen.

### 4. Negatieve tests

Kopieer eerst als Henk de URL van *Aankoopakte (fictief)*. Ze eindigt op `/documents/<code>`.

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Als Henk `~/Desktop/nep.pdf` opladen | "De inhoud van het bestand past niet bij de extensie .pdf." Er wordt niets bewaard |
| 2 | Als Henk `~/Desktop/groot.pdf` opladen | Al bij het kiezen een waarschuwing; na **Opladen**: "Het bestand is te groot (maximaal 20 MB)." |
| 3 | Als Henk een `.docx`, `.zip` of `.svg` opladen | "Alleen PDF, JPG, JPEG, PNG, WEBP, HEIC, HEIF zijn toegestaan." |
| 4 | Als Fien de URL van *Aankoopakte* openen | 404 |
| 5 | Als Fien de URL + `/download` openen | 404 |
| 6 | Als Olivia de URL + `/download` openen | 404 |
| 7 | Als `technicus@homeflow.test` de URL + `/download` openen | 404 |
| 8 | Als `ander@homeflow.test` de URL + `/download` openen | 404 |
| 9 | Afgemeld de URL + `/download` openen | Doorgestuurd naar aanmelden |
| 10 | Als Fien op een gedeeld document de URL + `/edit` openen | 403 |
| 11 | Vervang in de URL het id van *Ons huis* door dat van *Vakantiewoning* (als Henk) | 404: het document hoort niet bij die woning |
| 12 | Henk archiveert *Ons huis*; open daarna een document | Downloaden lukt, maar er is geen **Document opladen**, **Bewerken** of **Archiveren**. Herstel *Ons huis* daarna |
| 13 | Henk trekt de grant van *Demo Installaties* in; Olivia ververst *Offerte onderhoudscontract* | 404, ook voor de eigen upload |

### 5. Opruimen

```bash
rm ~/Desktop/nep.pdf ~/Desktop/groot.pdf
```

```bash
make demo
```

```bash
make down
```

## Sprint 6 -- QR-codes

**Doel:** controleren dat een QR-code een onvoorspelbare token bevat, dat de publieke pagina geen
privégegevens toont en dat een ingetrokken of vernieuwde code meteen niet meer werkt (ADR 0010).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

`make setup` installeert de afhankelijkheden en voert de nieuwe migration uit:

```bash
make setup
```

Demodata laden. Dit **leegt de lokale database**:

```bash
make demo
```

Nieuw in de demodata: de installatie *Warmtepomp* op *Ons huis* heeft een QR-code, aangemaakt
door Demo Installaties.

Let op: de QR-code bevat de URL uit `APP_URL` (`http://localhost:8000`). Je gsm kan die niet
openen. Scan dus niet met je telefoon, maar gebruik de link **Scanpagina bekijken** op de
installatiepagina.

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `263 passed`.

De token staat niet leesbaar in de database:

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select left(token_hash, 12) as hash, left(token_encrypted, 20) as versleuteld, scan_count, revoked_at from asset_qr_codes;"
```

✅ Je ziet een hash en een versleutelde waarde (begint met `eyJ`), nooit de token van 43 tekens
uit de link.

### 3. Handmatige tests in de browser

**A. QR-code bekijken en afdrukken**

1. Meld aan als `home@homeflow.test` (Henk) en open *Ons huis* → *Warmtepomp*.
   ✅ Sectie **QR-code**:
   - een QR-afbeelding;
   - "Aangemaakt op …" en "0 scans";
   - de knoppen **Afdrukken**, **Download SVG**, **Vernieuwen** en **Intrekken**, en de link
     **Scanpagina bekijken**.
2. Klik **Afdrukken**.
   ✅ Een etiket met de QR-code en *Warmtepomp*, zonder adres. Klik **Afdrukken** en kies
   "Bewaar als PDF". ✅ Je krijgt een PDF met het etiket.
3. Ga terug en klik **Download SVG**. ✅ Je downloadt `qr-warmtepomp.svg`; open het in Safari.
4. Optioneel: scan de QR-code op je scherm met de camera van je Mac (Fotolader of een QR-app).
   ✅ De link eindigt op `/q/` plus 43 willekeurige tekens. Er staat geen nummer of id in.

**B. Publieke pagina**

1. Klik met de rechtermuisknop op **Scanpagina bekijken** → *Kopieer link*. Open een
   privévenster (niet aangemeld) en plak de link.
   ✅ Je ziet *Warmtepomp*, "Een installatie geregistreerd in HomeFlow." en de knop **Aanmelden en
   openen**. Je ziet geen adres, geen merk of serienummer, geen namen en geen documenten.
2. Klik **Aanmelden en openen** en meld aan als `familie@homeflow.test` (Fien).
   ✅ Je komt meteen op de installatiepagina *Warmtepomp*. Er is geen sectie **QR-code**: Fien
   mag die niet beheren.
3. Ververs als Henk de installatiepagina. ✅ Het aantal scans is gestegen en "laatst op …"
   verschijnt.

**C. Vernieuwen en intrekken**

1. Bewaar de link uit B.1. Klik als Henk **Vernieuwen** → bevestig.
   ✅ "Er is een nieuwe QR-code gemaakt. De oude werkt niet meer." De QR-afbeelding is anders.
2. Open de oude link in het privévenster. ✅ "QR-code niet geldig".
3. Klik **Intrekken** → bevestig. ✅ "De QR-code is ingetrokken en werkt niet meer." Je ziet nu
   de knop **QR-code aanmaken**.
4. Open de nieuwe link (van stap 1). ✅ "QR-code niet geldig".
5. Klik **QR-code aanmaken**. ✅ Een nieuwe QR-code met 0 scans.

**D. Bedrijf met grant *Bewerken***

1. Meld aan als `eigenaar@homeflow.test` (Olivia) en open *Ons huis* → *Warmtepomp*.
   ✅ Olivia ziet de sectie **QR-code** en kan afdrukken, vernieuwen en intrekken.

**E. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event like 'qr_code.%' order by created_at desc limit 6;"
```

✅ Je ziet:
- `qr_code.created` met `renewed`;
- `qr_code.revoked` met reden `renewed` of `revoked`;
- nergens een token.

### 4. Negatieve tests

Bewaar eerst de link van de actieve QR-code (**Scanpagina bekijken**) en de URL van de
installatiepagina *Warmtepomp*.

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Verander in de QR-link één teken van de token | "QR-code niet geldig" |
| 2 | Open `http://localhost:8000/q/1` | 404 |
| 3 | Als `ander@homeflow.test` de QR-link openen en **Installatie openen** klikken | "Je bent aangemeld, maar je hebt geen toegang tot deze woning.", zonder gegevens |
| 4 | Als `technicus@homeflow.test` de QR-link openen en **Installatie openen** klikken | Dezelfde melding: geen toegang |
| 5 | Als Fien de URL van *Warmtepomp* + `/qr-code/print` openen | 403 |
| 6 | Als `ander@homeflow.test` de URL van *Warmtepomp* + `/qr-code/print` openen | 404 |
| 7 | Henk archiveert *Warmtepomp*; open de QR-link | "QR-code niet geldig". Herstel *Warmtepomp* daarna: de code werkt weer |
| 8 | Henk trekt de grant van *Demo Installaties* in; Olivia ververst *Warmtepomp* | 404 |
| 9 | Ververs de publieke QR-link 31 keer snel na elkaar | De 31e keer: "Too Many Requests" (429). Na een minuut werkt het weer |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 7 -- Onderhoud

**Doel:** controleren dat een onderhoudsplan correct een taak aanmaakt, dat de volgende datum
klopt, dat een herhaalde schedulerrun geen dubbele taken of mails geeft, en dat er geen
wettelijke claims in de app staan (ADR 0011).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

`make setup` voert de nieuwe migration uit en start de nieuwe container `scheduler`:

```bash
make setup
```

Demodata laden. Dit **leegt de lokale database**:

```bash
make demo
```

Nieuw in de demodata, op *Ons huis*:
- *Jaarlijks nazicht warmtepomp*, elk jaar, gepland binnen 10 dagen, met één afgeronde beurt van
  vorig jaar;
- *Dakgoten reinigen*, elke 6 maanden, 9 dagen te laat.

Controleer dat de scheduler draait:

```bash
docker compose ps scheduler
```

✅ Status `running`.

```bash
docker compose exec app php artisan schedule:list
```

✅ Je ziet `maintenance:run`. De lijst toont UTC: `0 6 * * *` in de winter (`0 5 * * *` in de
zomer), dus 07:00 Brusselse tijd.

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `301 passed`.

### 3. Handmatige tests in de browser

**A. Herinneringen (Mailpit)**

1. Start de run met de hand. Je hoeft niet tot 07:00 te wachten:

   ```bash
   docker compose exec app php artisan maintenance:run
   ```

   ✅ "0 taken aangemaakt, 1 herinneringen en 1 opvolgingen verstuurd."
2. Open Mailpit op <http://localhost:8025>.
   ✅ Henk krijgt twee mails:
   - "Onderhoud gepland: Jaarlijks nazicht warmtepomp";
   - "Onderhoud te laat: Dakgoten reinigen".

   ✅ De mails bevatten de naam van de woning en een knop naar de taak, maar geen adres en geen
   tekst over wettelijke verplichtingen.
3. Start de run nog eens. ✅ "0 taken aangemaakt, 0 herinneringen en 0 opvolgingen verstuurd."
   Mailpit krijgt geen nieuwe mails.

**B. Onderhoud plannen**

1. Meld aan als `home@homeflow.test` (Henk) en open *Ons huis*.
   ✅ Sectie **Onderhoud**:
   - *Dakgoten reinigen* met het rode label "Te laat";
   - *Jaarlijks nazicht warmtepomp* met "Gepland op …".
2. Klik **Onderhoud plannen**.
   ✅ Het formulier zegt dat HomeFlow geen wettelijke frequenties invult.
3. Vul in:
   - titel *Schoorsteen vegen*;
   - herhaling *Jaar*, aantal *1*;
   - een datum over een maand.

   Klik **Onderhoud plannen**.
   ✅ "Het onderhoudsplan is aangemaakt." en onder **Taken** staat één geplande taak.
4. Open *Ons huis* → *Warmtepomp*.
   ✅ De installatiepagina toont het onderhoud van de warmtepomp, met de knop **Onderhoud plannen**.

**C. Afronden en volgende datum**

1. Open de taak *Schoorsteen vegen*. Vul bij **Als uitgevoerd markeren** de datum van vandaag in
   en een notitie. Klik **Uitgevoerd**.
   ✅ "Het onderhoud is als uitgevoerd gemarkeerd."
2. Open het plan.
   ✅ Onder **Taken** staan de uitgevoerde taak en een nieuwe geplande taak, **één jaar na
   vandaag**. De nieuwe datum telt dus vanaf de uitvoering, niet vanaf de oude datum.
3. Open de nieuwe taak en klik **Document toevoegen**. Laad een PDF op.
   ✅ Het document verschijnt bij de taak, en op de documentpagina staat "Onderhoud".
4. Open de taak *Dakgoten reinigen* en klik **Annuleren** → bevestig.
   ✅ "De taak is geannuleerd." De volgende taak ligt 6 maanden na de **geplande** datum.
5. Maak een eenmalig plan (herhaling *Eenmalig*) en rond de taak af.
   ✅ Het plan is afgelopen: er is geen nieuwe taak en **Bewerken** verschijnt niet meer.
6. Open *Schoorsteen vegen* en klik **Plan stopzetten** → bevestig.
   ✅ "Het onderhoudsplan is stopgezet. De historiek blijft bewaard." De geplande taak is
   geannuleerd.

**D. Bedrijf met grant *Bewerken***

1. Meld aan als `eigenaar@homeflow.test` (Olivia) en open *Ons huis*.
   ✅ Olivia ziet **Onderhoud plannen** en kan een taak afronden.

**E. Bewoner op gsm**

1. Open in Safari de ontwikkelaarsmodus (of verklein het venster tot gsm-breedte). Meld aan als
   `familie@homeflow.test` (Fien) en open *Ons huis* → *Jaarlijks nazicht warmtepomp*.
   ✅ Fien ziet de taak, maar er is geen formulier om af te ronden en geen knop
   **Onderhoud plannen**. Je kan niet horizontaal scrollen.

**F. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event like 'maintenance_%' order by created_at desc limit 8;"
```

✅ Je ziet events voor aanmaken, afronden, annuleren en stopzetten. Er staan nergens titels of
notities in.

### 4. Negatieve tests

Bewaar eerst de URL van een geplande taak (bv. *Jaarlijks nazicht warmtepomp*).

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Plan met aantal *0* of *121* | Foutmelding bij het aantal |
| 2 | Plan met herhaling *Maanden* zonder aantal | Foutmelding bij het aantal |
| 3 | Een taak afronden met een datum in de toekomst | Foutmelding bij de datum |
| 4 | Twee tabbladen met dezelfde taak: rond in beide af | Het tweede geeft 403. Er is maar één nieuwe taak |
| 5 | Als `ander@homeflow.test` de taak-URL openen | 404 |
| 6 | Als `technicus@homeflow.test` de taak-URL openen | 404 |
| 7 | Als Fien de taak-URL + `/complete` posten (bv. met de browserconsole) | 403 |
| 8 | Henk trekt de grant van *Demo Installaties* in; Olivia ververst de taak | 404 |
| 9 | Henk archiveert *Ons huis* | Onderhoud is alleen nog te bekijken; plannen en afronden geven 403. `maintenance:run` stuurt geen mails meer voor deze woning |
| 10 | Vervang in de taak-URL de woning-id door die van een andere woning van Henk | 404 |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 8 -- Werkorders

**Doel:** controleren dat een manager een werkorder maakt en toewijst, dat een technicus alleen
het toegewezen werk ziet en uitvoert, dat afronden gelogd wordt en dat de eigenaar een mail krijgt
(ADR 0012).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

`make setup` voert de nieuwe migration uit:

```bash
make setup
```

Demodata laden. Dit **leegt de lokale database**:

```bash
make demo
```

Nieuw in de demodata, van Demo Installaties op *Ons huis*:
- *WO-00001 Storing warmtepomp*: prioriteit hoog, binnen 2 dagen gepland, toegewezen aan Tom
  Technicus;
- *WO-00002 Dakgoot herstellen*: vorige maand uitgevoerd, met een verslag.

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `329 passed`.

### 3. Handmatige tests in de browser

Gebruik twee browsers, of een gewoon venster en een privévenster, zodat je twee gebruikers naast
elkaar kan aanmelden.

**A. Manager maakt en wijst toe**

1. Meld aan als `eigenaar@homeflow.test` (Olivia, eigenaar van Demo Installaties). Klik
   **Werkorders** in het menu.
   ✅ Je ziet *WO-00001 Storing warmtepomp* met "Hoog" en "Gepland". Met de filter **Afgesloten**
   zie je *WO-00002*.
2. Open *Ons huis*. ✅ Sectie **Werkorders** met de knop **Werkorder aanmaken**.
3. Klik **Werkorder aanmaken** en vul in:
   - titel *Lekkende kraan badkamer*;
   - prioriteit *Dringend*;
   - toewijzen aan *Tom Technicus*.

   Klik **Werkorder aanmaken**.
   ✅ "Werkorder WO-00003 is aangemaakt." De pagina toont status *Nieuw*, het adres en Tom als
   technicus.
4. Klik **Bewerken**, kies een datum en sla op. ✅ De status wordt *Gepland*. Onder **Historiek en
   notities** staat "Gewijzigd: datum, status".

**B. Technicus voert uit (op gsm)**

1. Meld in het tweede venster aan als `technicus@homeflow.test` (Tom). Maak het venster smal, of
   gebruik de responsieve modus van Safari.
   ✅ In het menu staat **Mijn werk**, met *WO-00001* en *WO-00003*.
2. Open *WO-00003*.
   ✅ Je ziet het adres, maar *Ons huis* is geen link. Er zijn geen knoppen **Bewerken**,
   **Annuleren** of **Toewijzen**.
3. Klik **Start werk**. ✅ De status wordt *Bezig*.
4. Kies bij **Foto's en documenten** een foto van je Mac en klik **Toevoegen**.
   ✅ "Het bestand is toegevoegd." De foto staat in de lijst. Met **Downloaden** open je ze.
5. Schrijf een notitie, bv. *Stopkraan zit achter het luik*. Klik **Notitie toevoegen**.
   ✅ De notitie staat bovenaan in de historiek.
6. Vul bij **Afronden** een verslag in, bv. *Dichting vervangen.*, en klik **Als uitgevoerd
   markeren**.
   ✅ "De werkorder is als uitgevoerd gemarkeerd. De eigenaars krijgen een bericht." Je kan
   niets meer wijzigen.
7. Ververs als Olivia de werkorder.
   ✅ De historiek toont, met de naam en het tijdstip:
   - aangemaakt;
   - toegewezen;
   - gestart;
   - foto;
   - notitie;
   - uitgevoerd.

**C. Eigenaar**

1. Open Mailpit op <http://localhost:8025>.
   ✅ Henk kreeg de mail "Werkorder uitgevoerd: Lekkende kraan badkamer", met Demo Installaties
   en een knop **Werkorder bekijken**. Er staat geen adres in en geen notitie.
2. Meld aan als `home@homeflow.test` (Henk) en open *Ons huis*.
   ✅ Sectie **Werkorders** met de drie werkorders van Demo Installaties, zonder knop **Werkorder
   aanmaken**.
3. Open *WO-00003*.
   ✅ Je ziet het verslag en de foto, maar geen **Historiek en notities** en niet wie de technicus
   is.
4. Meld aan als `familie@homeflow.test` (Fien). ✅ Fien ziet dezelfde werkorders, alleen lezen.

**D. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event like 'work_order.%' order by created_at desc limit 8;"
```

✅ Je ziet:
- `work_order.created`, `work_order.assigned`, `work_order.updated` en
  `work_order.status_changed`;
- alleen ids, statussen en veldnamen;
- nergens een titel, notitie of verslag.

### 4. Negatieve tests

Bewaar eerst de URL van *WO-00001*, en de URL van *Ons huis* en de installatie *Warmtepomp*.

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Als Tom de URL van *Ons huis* of van *Warmtepomp* openen | 404 |
| 2 | Olivia wijst *WO-00001* toe aan "Nog niemand"; Tom ververst de werkorder | 404, en *WO-00001* verdwijnt uit **Mijn werk** |
| 3 | Als `ander@homeflow.test` de URL van *WO-00001* openen | 404 |
| 4 | Als `ander@homeflow.test` **Werkorders** openen | Een lege lijst |
| 5 | Als Fien `/properties/<id van Ons huis>/work-orders/create` openen | 403 |
| 6 | Twee tabbladen met dezelfde werkorder als Tom: rond in beide af | Het tweede geeft 403. De eigenaar krijgt één mail |
| 7 | Werkorder maken zonder titel, of met een datum in 2040 | Foutmelding bij het veld |
| 8 | Als Tom een tekstbestand hernoemen naar `foto.jpg` en opladen | Foutmelding bij het bestand |
| 9 | Henk trekt de grant van *Demo Installaties* in; Olivia en Tom verversen *WO-00001* | 404 voor allebei. Henk ziet de werkorder nog |
| 10 | Henk archiveert *Ons huis*; Tom opent zijn werkorders | De werkorders van *Ons huis* zijn weg (404) |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 9 -- Home-portaal

**Doel:** controleren dat een consument het dossier bekijkt zonder Pro-interface, dat alleen
gedeelde gegevens zichtbaar zijn, dat uitnodigingen op het dashboard werken en dat de
belangrijkste flows op een gsm werken (ADR 0013).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

`make setup` voert de nieuwe migration uit (`declined_at` op uitnodigingen):

```bash
make setup
```

Demodata laden. Dit **leegt de lokale database**:

```bash
make demo
```

Nieuw in de demodata:
- de gebruiker `nieuwbouw@homeflow.test` (Nina, wachtwoord `password`), zonder woning;
- een open uitnodiging voor Nina als eigenaar van *Nieuwbouw kavel 7*, verstuurd door Olivia van
  Demo Installaties.

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `342 passed`.

### 3. Handmatige tests in de browser

Maak het venster smal, of gebruik in Safari **Ontwikkel → Ga naar responsieve ontwerpmodus**
(iPhone). Test daarna ook kort op volle breedte.

**A. Home-dashboard van een consument**

1. Meld aan als `home@homeflow.test` (Henk).
   ✅ In het menu staan alleen **Overzicht** en **Mijn woningen**. Je ziet geen Klanten,
   Werkorders, Medewerkers of Organisatie.
2. ✅ Het overzicht toont een kaart voor *Ons huis* en een voor *Vakantiewoning*. Op de kaart van
   *Ons huis* staan:
   - "Te laat: Dakgoten reinigen" in het rood;
   - 2 installaties, 5 documenten en 1 open werkorder.

   Er is niets dat horizontaal scrollt, behalve de tabbalk verderop.
3. ✅ Onderaan staat alleen een kleine link "Maak een bedrijfsaccount aan", geen grote oproep om
   een organisatie te maken.

**B. Tabbladen op de woningpagina**

1. Tik op de kaart *Ons huis*.
   ✅ Je ziet de tabbladen Overzicht, Installaties, Documenten, Onderhoud, Werkorders en Toegang.
   Op een gsm schuif je de tabbalk opzij.
2. ✅ **Overzicht** toont de tellers, het volgende onderhoud en de gegevens van de woning.
3. Tik op **Documenten**.
   ✅ De URL eindigt op `?tab=documents`. Ververs de pagina: je blijft op **Documenten**.
4. Open bij **Installaties** de *Warmtepomp*. Klik bovenaan op *Ons huis*.
   ✅ Je komt terug op het tabblad **Installaties**.
5. Open **Toegang**.
   ✅ Je ziet:
   - Eigenaars en bewoners;
   - Gedeeld met bedrijven;
   - Archiveren;
   - Toegang opgeven.

   Nodig iemand uit. ✅ Na versturen blijf je op **Toegang**.

**C. Alleen gedeelde gegevens (bewoner)**

1. Meld aan als `familie@homeflow.test` (Fien).
   ✅ Een kaart *Ons huis* met "Gezinslid" en 3 documenten, niet 5.
2. Open *Ons huis*.
   ✅ Er is geen formulier om de gegevens te wijzigen, en geen knop **Document opladen**. In
   **Documenten** staan geen documenten met "Alleen eigenaars". In **Toegang** zie je alleen
   **Toegang opgeven**.

**D. Uitnodiging op het dashboard**

1. Meld aan als `nieuwbouw@homeflow.test` (Nina).
   ✅ Bovenaan staat **Uitnodigingen** met de tekst "Olivia Eigenaar nodigt je uit als eigenaar",
   de vervaldatum en de knoppen **Aanvaarden** en **Weigeren**. Daaronder staat "Je hebt nog geen
   woning" met de knop **Woning toevoegen**.
2. Klik **Aanvaarden**.
   ✅ Je komt op *Nieuwbouw kavel 7* met "Je hebt nu toegang tot Nieuwbouw kavel 7.". Op het
   overzicht staat nu een kaart met "Eigenaar", en de uitnodiging is weg.
3. Weigeren testen:
   1. Meld aan als Henk. Nodig op *Vakantiewoning* bij **Toegang** het adres
      `nieuwbouw@homeflow.test` uit als bewoner.
   2. Meld aan als Nina en klik **Weigeren**. Bevestig.

   ✅ "Je hebt de uitnodiging geweigerd." De uitnodiging is weg.
4. Open in Mailpit (<http://localhost:8025>) de link uit de uitnodigingsmail.
   ✅ De pagina meldt dat de uitnodiging ongeldig of verlopen is.

**E. Medewerker van een bedrijf**

1. Meld aan als `eigenaar@homeflow.test` (Olivia).
   ✅ In het menu staan Overzicht, Woningen, Klanten, Werkorders, Medewerkers en Organisatie.
   Op het overzicht staat:
   - "Je hebt geen eigen woning in HomeFlow" met de link **Woning toevoegen**;
   - daaronder het blok *Demo Installaties*.

**F. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event like 'property.invitation_%' order by created_at desc limit 5;"
```

✅ Je ziet `property.invitation_accepted` en `property.invitation_declined`, met alleen het id van
de woning en de rol, zonder e-mailadres.

### 4. Negatieve tests

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Henk nodigt `familie@homeflow.test` uit op *Vakantiewoning*. Meld aan als `ander@homeflow.test` | Op het overzicht van `ander@` staat geen uitnodiging. Een POST met andermans id geeft 404; dit is gedekt door `tests/Feature/Home/HomePortalTest.php` |
| 2 | Fien ziet de uitnodiging van test 1 op haar overzicht. Henk trekt ze in bij **Toegang**. Fien ververst en klikt daarna nog op **Aanvaarden** in een oud tabblad | De uitnodiging is weg na verversen. Het oude tabblad geeft 404 |
| 3 | Als `technicus@homeflow.test` (Tom) het overzicht openen | Geen woningkaarten, alleen het bedrijfsblok; *Ons huis* openen geeft 404 |
| 4 | Henk verwijdert Fien bij **Toegang**; Fien ververst het overzicht | De kaart *Ons huis* is weg, de URL geeft 404 |
| 5 | Als Fien `/properties/<id van Ons huis>?tab=access` openen | Alleen **Toegang opgeven**, geen uitnodigingen of grants |
| 6 | `?tab=onzin` in de URL zetten | Het tabblad **Overzicht** opent |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 10 -- Billing

**Doel:** controleren dat plannen, proefperiode, checkout, webhook-verwerking, plan wijzigen,
opzeggen, grace period, alleen-lezen en export werken, en dat limieten server-side gelden
(ADR 0014). Lokaal draait alles met de **fake-driver**: een testbetaalpagina binnen HomeFlow, dus
zonder Mollie-account en zonder echt geld.

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

Neem de nieuwe variabelen over uit `.env.example`:
- `HOMEFLOW_BILLING_DRIVER=fake`;
- `HOMEFLOW_BILLING_TRIAL_DAYS=14`;
- `HOMEFLOW_BILLING_GRACE_DAYS=7`;
- `MOLLIE_KEY=` (leeg laten).

Zonder deze regels gelden dezelfde standaardwaarden.

`make setup` voert de nieuwe migration uit (plannen, abonnementen, betalingen):

```bash
make setup
```

Demodata laden. Dit **leegt de lokale database**:

```bash
make demo
```

In de demodata:
- *Demo Installaties* (Olivia) heeft een actief Starter-abonnement per maand;
- *Ander Installatiebedrijf* (`ander@homeflow.test`) zit in de proefperiode.

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `368 passed`.

### 3. Handmatige tests in de browser

**A. Abonnementspagina**

1. Meld aan als `eigenaar@homeflow.test` (Olivia) en open **Abonnement** in het menu.
   ✅ Je ziet:
   - *Starter*, met de status **Actief**, maandelijks;
   - de datum van de volgende betaling;
   - het gebruik: medewerkers 2/3 en woningen 2/100, plus de opslag;
   - de kaart *Pro* met de knop **Overschakelen naar Pro**;
   - één betaalde betaling in de lijst.
2. Maak het venster smal (gsm).
   ✅ De pagina scrollt niet horizontaal.

**B. Proef → betalen (fake checkout)**

1. Meld aan als `ander@homeflow.test`.
   ✅ Er staat geen banner zolang de proef nog meer dan 7 dagen loopt. **Abonnement** toont
   *Proefperiode* met de einddatum.
2. Kies het jaarlijkse interval en klik op **Kies Pro**.
   ✅ Je komt op de testbetaalpagina "Testbetaling van € 790,00".
3. Klik **Mislukt**.
   ✅ Terug op de abonnementspagina: "De betaling is niet gelukt. Je kan het opnieuw proberen." Het
   abonnement is nog steeds *Proefperiode*.
4. Herhaal stap 2 en klik **Betalen**.
   ✅ Je ziet "Bedankt! Je abonnement is actief." en *Pro*, jaarlijks, **Actief**. De limieten zijn nu 15,
   1000 en 100 GB.

**C. Mislukte verlenging → grace → herstel**

```bash
docker compose exec app php artisan billing:fake-renewal ander-installatiebedrijf --failed
```

1. Ververs de pagina.
   ✅ Er staat een oranje banner: "De betaling van je abonnement is mislukt… alleen-lezen op
   <datum over 7 dagen>". Werken gaat nog gewoon.
2. Klik bij *Pro* op **Kies Pro** (onder de kop **Opnieuw betalen**) en daarna op de testpagina
   **Betalen**.
   ✅ De banner is weg en het abonnement is weer **Actief**.

Een geslaagde verlenging kun je zo testen:

```bash
docker compose exec app php artisan billing:fake-renewal ander-installatiebedrijf
```

✅ De volgende betaaldatum schuift één periode op, en er staat een nieuwe betaling in de lijst.

**D. Plan wijzigen en opzeggen**

1. Klik als Olivia op **Overschakelen naar Pro** en bevestig.
   ✅ "Je abonnement is gewijzigd. De nieuwe prijs geldt vanaf de volgende betaling." De nieuwe
   limieten gelden meteen.
2. Probeer terug te gaan naar *Starter*.
   ✅ Dat lukt, want het gebruik past nog in Starter.
3. Klik **Abonnement opzeggen** en bevestig.
   ✅ Je ziet:
   - de status **Opgezegd**;
   - de tekst "Opgezegd. Je kan verder werken tot <datum>…";
   - werken gaat nog gewoon.

**E. Alleen-lezen (proef verlopen)**

Zet de proef van Ander in het verleden:

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "update subscriptions set status='trialing', interval=null, current_period_ends_at=null, grace_ends_at=null, cancelled_at=null, provider_subscription_id=null, trial_ends_at=now() - interval '1 day' where organization_id=(select id from organizations where slug='ander-installatiebedrijf');"
```

Meld daarna aan als `ander@homeflow.test`.

✅ Verwacht:
- een rode banner: "alleen-lezen";
- je kunt alles nog bekijken;
- **Klant toevoegen**, **Woning registreren** en **Medewerker uitnodigen** geven de melding over
  het abonnement of een 403;
- **Abonnement** en **Export downloaden** werken nog.

**F. Export**

1. Klik als Olivia op **Abonnement → Export downloaden**.
   ✅ Je downloadt `homeflow-export-demo-installaties-<datum>.zip`, met daarin `klanten.csv`,
   `woningen.csv`, `installaties.csv` en `werkorders.csv`. Ze openen correct in Numbers of
   Excel: puntkomma als scheidingsteken, accenten in orde.

**G. Audit log**

```bash
docker compose exec pgsql psql -U homeflow -d homeflow -c "select event, metadata from audit_logs where event like 'billing.%' order by created_at desc limit 10;"
```

✅ Je ziet de checkout, de activatie, de mislukte betaling, de planwijziging, de opzegging en de
export. Er staan alleen plannen, bedragen en aantallen in, geen namen of e-mailadressen.

**H. (Optioneel) Mollie-testmodus**

Hiervoor heb je een Mollie-account nodig, met een **test**-sleutel `test_…`. Gebruik nooit een
`live_`-sleutel lokaal.

1. Zet in `.env`:
   ```
   HOMEFLOW_BILLING_DRIVER=mollie
   MOLLIE_KEY=test_...
   ```
2. Herstart met `make down` en `make up`.

Een checkout opent nu de testpagina van Mollie. Kies daar *Paid*. De terugkeerpagina activeert het
abonnement ook zonder publieke webhook-URL.

Een verlenging handmatig verwerken:

```bash
docker compose exec app php artisan billing:sync-payment tr_xxx
```

Zet de driver daarna terug op `fake`.

### 4. Negatieve tests

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Als `technicus@homeflow.test` (Tom) `/organization/billing` openen | Geen menu-item; de URL geeft 403 |
| 2 | Tom opent `/organization/billing/export` | 403 |
| 3 | `curl -X POST localhost:8000/webhooks/mollie -d id=tr_onbestaand` | 200, er verandert niets |
| 4 | Dezelfde webhook twee keer sturen (gedekt door `BillingTest`) | De periode wordt één keer verlengd |
| 5 | Als Ander de terugkeer-URL van een betaling van Demo Installaties openen | 404 |
| 6 | Als Olivia `members` van Starter op 2 zetten (`update plan_features ...`) en een medewerker uitnodigen | "Je abonnement laat geen extra medewerkers toe…" |
| 7 | Als Henk (`home@`) iets wijzigen op *Ons huis* terwijl Demo Installaties alleen-lezen is | Lukt: een eigenaar wordt nooit beperkt |
| 8 | Downgrade naar Starter met meer dan 3 medewerkers | Geweigerd, met de uitleg welke limiet overschreden is |

### 5. Opruimen

```bash
make demo
```

```bash
make down
```

## Sprint 11 -- Hardening en release

**Doel:** controleren dat de securityverbeteringen werken (CSP, headers, isolatie), dat de
productie-opstelling start, dat een back-up versleuteld wordt gemaakt en hersteld kan worden, en
dat de monitoring de juiste status geeft (ADR 0015).

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

`make setup` voert de nieuwe migration uit (`backup_runs`) en installeert het nieuwe
Composer-pakket (S3):

```bash
make setup
```

```bash
make demo
```

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `1 skipped, 394 passed`. In het lokale Docker-image wordt één test
overgeslagen: de end-to-end-hersteltest, omdat pg_dump daar versie 15 is en de server 17. Die
test draait in de productie-opstelling hieronder (deel E).

### 3. Handmatige tests in de browser (ontwikkelomgeving)

**A. Security headers**

1. Open <http://localhost:8000/login>, en daarna de ontwikkelaarstools (Safari: Ontwikkel → Toon
   webinspecteur) → **Netwerk** → het document `login` → **Headers**.
   ✅ Je ziet:
   - `Content-Security-Policy` met `script-src 'self' 'nonce-…'`, zonder `unsafe-inline`;
   - `Permissions-Policy`, `X-Frame-Options: DENY` en `Cross-Origin-Opener-Policy`.
   - Geen `Strict-Transport-Security`: lokaal is er geen HTTPS.
2. Meld aan als `eigenaar@homeflow.test` en klik door Woningen, Klanten, Werkorders en
   Abonnement.
   ✅ De **Console** toont geen meldingen "Refused to …" (CSP). De groene voortgangsbalk bovenaan
   verschijnt bij het navigeren.
3. Open `http://localhost:8000/properties/00000000-0000-7000-8000-000000000000`.
   ✅ Een opgemaakte 404-pagina, geen kale tekst.

**B. Snellere dashboards**

Meld aan als `home@homeflow.test`.
✅ Het dashboard toont dezelfde kaarten als vroeger, met dezelfde tellers: *Ons huis* met 2
installaties, 5 documenten, 1 open werkorder en "Te laat: Dakgoten reinigen".

**C. Health details**

Zet in `.env` de regel `HOMEFLOW_HEALTH_TOKEN=lokaal-token-0123456789abcdef0123456789` en herstart:

```bash
make restart
```

```bash
curl -s http://localhost:8000/health/details
```

✅ `404`, zonder token.

```bash
curl -s -H "Authorization: Bearer lokaal-token-0123456789abcdef0123456789" http://localhost:8000/health/details
```

✅ JSON met `database`, `cache`, `documents_storage`, `scheduler`, `queue`, `disk` en `backup`.
- `scheduler` en `queue` zijn `ok` binnen 5 minuten nadat `make up` draait.
- `backup` is `warn` met de reden `disabled`: lokaal staan back-ups uit.

**D. Release-check**

```bash
docker compose exec app php artisan homeflow:release-check
```

✅ Een tabel met ❌ bij onder meer APP_DEBUG, HTTPS, documentopslag en back-ups, en de melding
"niet releasen": lokaal is geen productieconfiguratie. Er staat geen enkel wachtwoord of sleutel
in de uitvoer.

**E. De productie-opstelling lokaal proberen (optioneel, ±15 minuten)**

Zo test je het productie-image, Caddy met HTTPS, de back-up en de hersteltest op je Mac. Gebruik
een **aparte map**, zodat de `.env` van je ontwikkelomgeving niet verandert. De poorten 80 en
443 moeten vrij zijn.

1. Maak een aparte kopie van de code:

   ```bash
   git clone "$(pwd)" ~/homeflow-prodtest
   ```

   ```bash
   cd ~/homeflow-prodtest
   ```

2. Maak een back-upsleutel voor deze test:

   ```bash
   brew install age
   ```

   ```bash
   age-keygen -o ~/homeflow-test-backup.key
   ```

3. Maak de configuratie:

   ```bash
   cp .env.production.example .env
   ```

   Pas daarna in `.env` aan:
   - `APP_ENV=staging`;
   - `APP_URL=https://localhost` en `APP_DOMAIN=localhost`;
   - `DB_PASSWORD` en `REDIS_PASSWORD`: een willekeurige waarde;
   - `DOCUMENTS_STORAGE=local` en `BACKUP_STORAGE=local`;
   - `BACKUP_AGE_RECIPIENT`: de regel `age1…` uit `~/homeflow-test-backup.key`;
   - `HOMEFLOW_HEALTH_TOKEN=test-0123456789abcdef0123456789abcdef`;
   - `MAIL_MAILER=log`;
   - `MOLLIE_KEY=test_dummy`.

4. Genereer de app-sleutel en zet hem als `APP_KEY` in `.env`:

   ```bash
   docker compose -f docker-compose.prod.yml run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```

5. Bouw en start:

   ```bash
   docker compose -f docker-compose.prod.yml build
   ```

   ```bash
   docker compose -f docker-compose.prod.yml up -d pgsql redis
   ```

   ```bash
   docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
   ```

   ```bash
   docker compose -f docker-compose.prod.yml up -d
   ```

6. Open <https://localhost>. Caddy gebruikt lokaal een eigen certificaat: aanvaard de
   waarschuwing.
   ✅ De welkomstpagina. De headers bevatten nu ook `Strict-Transport-Security`. Registreer een
   testaccount: de verificatiemail staat in de logs (`docker compose -f docker-compose.prod.yml
   logs queue`).

7. Back-up:

   ```bash
   docker compose -f docker-compose.prod.yml exec app php artisan homeflow:backup
   ```

   ✅ "Back-up gemaakt: database/homeflow-staging-….dump.age".

   ```bash
   docker compose -f docker-compose.prod.yml exec app sh -c 'head -c 21 storage/app/private/backups/database/*.age; echo'
   ```

   ✅ `age-encryption.org/v1`: het bestand is versleuteld.

8. Hersteltest:

   ```bash
   docker compose -f docker-compose.prod.yml run --rm -v ~/homeflow-test-backup.key:/run/secrets/backup.key:ro app php artisan homeflow:backup-verify --identity=/run/secrets/backup.key
   ```

   ✅ "Hersteltest geslaagd", met een tabel waarin de aantallen van de back-up en van nu gelijk
   zijn.

9. Health:

   ```bash
   curl -sk -H "Authorization: Bearer test-0123456789abcdef0123456789abcdef" https://localhost/health/details
   ```

   ✅ Na ±5 minuten is alles `ok`, ook `backup`.

### 4. Negatieve tests

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | `curl -s -o /dev/null -w "%{http_code}" -H "Authorization: Bearer fout" http://localhost:8000/health/details` | `404` |
| 2 | Als `ander@homeflow.test` een woning-URL van Demo Installaties openen en het formulier "Bijwerken" sturen (gedekt door `RouteIsolationTest`) | `404`, geen validatiefouten |
| 3 | `homeflow:backup` zonder `BACKUP_AGE_RECIPIENT` (ontwikkelomgeving) | Fout "BACKUP_AGE_RECIPIENT is not set": er wordt nooit een onversleutelde back-up gemaakt |
| 4 | In de productie-opstelling (E) met `APP_ENV=production`: `php artisan homeflow:backup-verify --identity=/x` | "Voer de hersteltest uit op staging of lokaal, niet in productie." |
| 5 | In E: `curl -sk -o /dev/null -w "%{http_code}" https://localhost/.env` | `404` |
| 6 | In E: `docker compose -f docker-compose.prod.yml ps`: welke poorten zijn open? | Alleen `web` (80/443); geen 5432, 6379 of 9000 |
| 7 | In E: scheduler stoppen (`docker compose -f docker-compose.prod.yml stop scheduler`), 4 minuten wachten, health details opvragen | HTTP 503, `scheduler: fail` |

### 5. Opruimen

Productie-opstelling (E), inclusief de volumes:

```bash
cd ~/homeflow-prodtest && docker compose -f docker-compose.prod.yml down -v
```

```bash
rm -rf ~/homeflow-prodtest ~/homeflow-test-backup.key
```

Ontwikkelomgeving: verwijder `HOMEFLOW_HEALTH_TOKEN` uit `.env` als je wil, en dan:

```bash
cd homeFlow && make demo
```

```bash
make down
```

---

## Sprint 12 -- MFA, malwarescan, marketingsite en pentest

**Doel:** controleren dat MFA (TOTP) werkt en verplicht is voor eigenaars en beheerders (ADR 0016),
dat geüploade documenten pas na een malwarescan te downloaden zijn (ADR 0017), dat de aparte
marketingsite prijzen toont en demo-aanvragen ontvangt (ADR 0018), en dat de pentest-fixes werken
(`docs/PENTEST_REPORT.md`).

> **Let op voor eerdere sprinttests:** `eigenaar@homeflow.test` en `ander@homeflow.test` moeten nu
> bij het inloggen een MFA-code geven. De seeder geeft hen een vaste, **openbare testsleutel**
> (alleen voor deze verzonnen lokale accounts, net zoals het wachtwoord `password`):
>
> - sleutel: `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP`
> - herstelcodes: `testcode-0001` en `testcode-0002` (elk één keer bruikbaar, tot de volgende `make demo`)

### 1. Voorbereiden

```bash
cd homeFlow
```

```bash
git checkout main
```

```bash
git pull
```

Voeg de nieuwe instellingen toe aan je bestaande `.env` (in `.env.example` staan ze al):

```bash
printf '\nHOMEFLOW_MALWARE_DRIVER=fake\nCLAMAV_HOST=clamav\nCLAMAV_PORT=3310\nMARKETING_ORIGINS=http://localhost:5174,http://localhost:4173\nHOMEFLOW_SALES_EMAIL=sales@homeflow.test\n' >> .env
```

```bash
grep -E "MALWARE|CLAMAV|MARKETING|SALES" .env
```

✅ Verwacht: vijf regels, elk één keer. (Staan er dubbele, verwijder dan de oudste.)

`make setup` voert de drie nieuwe migrations uit (MFA-kolommen, scanstatus, demo-aanvragen):

```bash
make setup
```

```bash
make demo
```

Zet een authenticator-app klaar (bv. Google Authenticator, Microsoft Authenticator, 1Password of
de ingebouwde codes in macOS-wachtwoorden). Voeg een account **handmatig** toe met de sleutel
`JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP` (type: op tijd gebaseerd), naam "HomeFlow demo".

### 2. Automatische controles

```bash
make check
```

✅ Verwacht: alles groen, Pest meldt `1 skipped, 448 passed` (de overgeslagen test is dezelfde
hersteltest als in Sprint 11).

### 3. Handmatige tests in de browser

**A. MFA bij inloggen**

1. Open <http://localhost:8000/login> en log in als `eigenaar@homeflow.test` / `password`.
   ✅ Je komt op de pagina **"Tweestapsverificatie"** en wordt om een code gevraagd.
2. Typ de zescijferige code uit je authenticator-app.
   ✅ Je komt op het dashboard.
3. Log uit en weer in. Kies **"Een herstelcode gebruiken"** en typ `testcode-0001`.
   ✅ Je bent ingelogd. Dezelfde herstelcode werkt daarna niet meer.
4. Ga naar **Beveiliging** (bovenaan). Je moet eerst je wachtwoord bevestigen.
   ✅ Je ziet "Tweestapsverificatie staat aan." en er is **geen** knop **"Uitschakelen"**: voor
   eigenaars en beheerders is MFA verplicht. Klik **"Nieuwe herstelcodes maken"**.
   ✅ Er verschijnen 8 nieuwe codes (alleen deze ene keer zichtbaar).

**B. MFA verplicht instellen (nieuwe beheerder)**

1. Log uit. Registreer een nieuw account op <http://localhost:8000/register> (verzonnen naam,
   e-mail bv. `nieuw@homeflow.test`). Bevestig het e-mailadres via de mail in Mailpit
   (<http://localhost:8025>).
2. Maak een organisatie aan.
   ✅ Je wordt meteen doorgestuurd naar **Beveiliging** (na het bevestigen van je wachtwoord) met de
   melding "Als eigenaar of beheerder van een organisatie moet je eerst tweestapsverificatie
   instellen." Klik je op **Woningen** of **Klanten**, dan kom je weer hier terecht.
3. Klik **"Tweestapsverificatie instellen"**, scan de QR-code met je authenticator-app, typ de
   code en klik **"Bevestigen en inschakelen"**.
   ✅ Je ziet de herstelcodes. Daarna werkt de rest van de app weer.
4. Log in als `technicus@homeflow.test` / `password`.
   ✅ Geen code gevraagd en geen verplichting: MFA is voor technici optioneel. Op **Beveiliging**
   kan een technicus MFA aan- en weer uitzetten.

**C. Malwarescan**

1. Log in als eigenaar, open een woning → **Documenten** → upload een gewone PDF.
   ✅ Na het uploaden staat er even **"Wordt gecontroleerd"**; na het herladen (de queue scant in
   een paar seconden) **geen** badge meer en werkt **Downloaden**.
2. Maak een onschadelijk EICAR-testbestand (de standaard antivirustest, geen echt virus):

   ```bash
   docker compose exec app php -r 'file_put_contents("storage/app/eicar.pdf", "%PDF-1.4\n".base64_decode("WDVPIVAlQEFQWzRcUFpYNTQoUF4pN0NDKTd9JEVJQ0FSLVNUQU5EQVJELUFOVElWSVJVUy1URVNULUZJTEUhJEgrSCo=")."\n%%EOF\n");'
   ```

   Het bestand staat nu in `homeFlow/storage/app/eicar.pdf`. Upload het als document.
   ✅ Na het herladen: badge **"Geblokkeerd: bevat malware"**, geen downloadknop. De detailpagina zegt dat het
   bestand is tegengehouden.
3. Kopieer op die detailpagina de documentlink en voeg `/download` toe in de adresbalk.
   ✅ HTTP 423 ("Locked"): ook een direct verzoek wordt server-side geweigerd.
4. ✅ In `storage/logs/laravel.log` staat een waarschuwing "Malware detected in an uploaded document", en in de
   database een auditregel:

   ```bash
   docker compose exec app php artisan tinker --execute="echo App\Models\AuditLog::where('event','document.malware_detected')->count();"
   ```

   ✅ Verwacht: `1`.

**D. Echte ClamAV (optioneel, ±1 GB download en 2–3 GB RAM)**

1. Start ClamAV; de eerste keer downloadt het de virusdefinities (enkele minuten):

   ```bash
   docker compose --profile clamav up -d clamav
   ```

   ```bash
   docker compose logs -f clamav
   ```

   Wacht tot je "socket found, clamd started" ziet en stop het volgen met Ctrl+C.
2. Zet in `.env` `HOMEFLOW_MALWARE_DRIVER=clamav` en herstart de queue:

   ```bash
   make restart
   ```

3. Herhaal C.1 en C.2.
   ✅ Hetzelfde resultaat, nu met echte virusdefinities (signatuur `Eicar-Test-Signature`).
4. Stop ClamAV (`docker compose stop clamav`) en upload nog een PDF.
   ✅ Het document blijft **"Wordt gecontroleerd"** en na de laatste poging **"Controle mislukt"**:
   bij een storing wordt nooit iets doorgelaten (fail-closed).
5. Zet daarna `HOMEFLOW_MALWARE_DRIVER=fake` terug en voer `make restart` uit.

**E. Marketingsite**

1. Start de site in een tweede terminalvenster (laat het open):

   ```bash
   make marketing
   ```

2. Open <http://localhost:5174>.
   ✅ Een Nederlandstalige pagina met uitleg over HomeFlow Home en Pro. Bij **Prijzen** staan
   Starter en Pro met de prijzen uit de app (dezelfde als in Sprint 10) en "14 dagen gratis proberen".
   Er staan geen verzonnen klantenaantallen of getuigenissen.
3. Klik bovenaan **"Gratis proberen"**.
   ✅ Je komt op <http://localhost:8000/register>.
4. Vul het demoformulier in met verzonnen gegevens en verstuur het.
   ✅ "Bedankt, we hebben je aanvraag ontvangen." In Mailpit staat een mail "Nieuwe demo-aanvraag: …"
   aan `sales@homeflow.test`.
5. Herlaad de pagina en verstuur het formulier opnieuw, tot je het 6 keer hebt gedaan.
   ✅ De zesde keer verschijnt een melding dat je het later opnieuw moet proberen (max. 5 per uur
   per IP-adres). Het rate limit vervalt na een uur, of meteen met `docker compose exec app php artisan cache:clear`.
6. Maak het venster smal (of gebruik de responsieve weergave in Safari).
   ✅ Alles past zonder horizontaal scrollen.
7. Stop de site met Ctrl+C in het tweede terminalvenster.

**F. Pentest-regressies**

1. Mollie-webhook zonder CSRF-token (PT-01; antwoordde vroeger `419`):

   ```bash
   curl -s -o /dev/null -w "%{http_code}\n" -X POST -d id=tr_onbekend http://localhost:8000/webhooks/mollie
   ```

   ✅ Verwacht: `200` (onbekende betalingen worden genegeerd, niet geweigerd).
2. Lees `docs/PENTEST_REPORT.md`.
   ✅ Geen open bevindingen met ernst Kritiek of Hoog.

### 4. Negatieve tests

| # | Test | ✅ Verwacht |
| - | ---- | ---------- |
| 1 | Inloggen als eigenaar en een verkeerde code `000000` geven | "De code voor tweestapsverificatie is ongeldig."; na 5 pogingen binnen een minuut een wachtmelding |
| 2 | Een eigenaar zet MFA uit via een rechtstreeks `DELETE /user/two-factor-authentication`-verzoek (gedekt door `TwoFactorAuthenticationTest`) | Geweigerd: MFA blijft aan |
| 3 | Nieuwe beheerder zonder MFA (B.2) opent <http://localhost:8000/properties> | Doorgestuurd naar **Beveiliging** |
| 4 | Een `.html`- of `.svg`-bestand uploaden als document | Validatiefout: bestandstype niet toegestaan |
| 5 | `curl -s -o /dev/null -w "%{http_code}\n" -X POST -H "Accept: application/json" -H "Content-Type: application/json" -d '{"name":"X"}' http://localhost:8000/api/public/demo-requests` | `422` |
| 6 | Hetzelfde met een ingevuld verborgen veld `"website":"spam"` en verder geldige velden | `202`, maar er komt **geen** mail in Mailpit en geen record (honeypot) |
| 7 | `curl -s -I -H "Origin: https://evil.example" http://localhost:8000/api/public/plans \| grep -i access-control-allow-origin` | Geen `https://evil.example` |

### 5. Opruimen

```bash
rm -f storage/app/eicar.pdf
```

Heb je ClamAV gestart (D):

```bash
docker compose --profile clamav down
```

Reset de demodata (zet ook de herstelcodes van de demo-eigenaars terug):

```bash
make demo
```

```bash
make down
```

Verwijder het account "HomeFlow demo" en dat van het nieuwe testaccount uit je authenticator-app
als je ze niet meer nodig hebt.
