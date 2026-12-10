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
