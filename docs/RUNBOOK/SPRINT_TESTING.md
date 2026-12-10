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
