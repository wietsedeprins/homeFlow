# Incidentrespons

**Versie:** Sprint 11 · **Datum:** 10 december 2026

## 1. Rollen

Voor de MVP is de eigenaar van HomeFlow tegelijk incidentverantwoordelijke en
privacyverantwoordelijke. Noteer hier een tweede contactpersoon zodra er een is. Houd een lijst
bij met contactgegevens van de hostingprovider, de bucketproviders, de mailprovider en Mollie,
**buiten** HomeFlow, bijvoorbeeld in de wachtwoordmanager.

## 2. Alarm van de monitoring

| Alarm | Eerste controle | Typische oplossing |
| ----- | --------------- | ------------------ |
| `/health` niet bereikbaar | `docker compose -f docker-compose.prod.yml ps` en `logs --tail=100 web app` | Container herstarten: `docker compose -f docker-compose.prod.yml up -d`. Server niet bereikbaar? Console van de provider |
| `database` fail | `logs pgsql`; `df -h` | Schijf vol: oude images opruimen met `docker image prune` |
| `scheduler` of `queue` fail | `logs --tail=100 scheduler queue` | `docker compose -f docker-compose.prod.yml restart scheduler queue` |
| `queue` warn (mislukte jobs) | `docker compose -f docker-compose.prod.yml exec app php artisan queue:failed` | Oorzaak oplossen (vaak SMTP), daarna `queue:retry all` |
| `disk` fail | `df -h`; `docker system df` | `docker image prune -a` (houdt draaiende images), logs worden automatisch geroteerd |
| `backup` fail | `select * from backup_runs order by started_at desc limit 3;` (BACKUP_RESTORE.md §2) | Bucket- of sleutelprobleem oplossen, `php artisan homeflow:backup` met de hand. Langer dan 48 uur geen back-up: escaleren |
| `documents_storage` fail | `logs app`; statuspagina van de provider | Sleutels of endpoint nakijken. Uploads en downloads werken niet tot het opgelost is |
| E-mails komen niet aan | `queue:failed`; dashboard van de mailprovider (bounces, blokkades) | SPF/DKIM/DMARC nakijken (DEPLOYMENT.md stap 3) |
| Betalingen worden niet verwerkt | Mollie-dashboard: webhookfouten; `logs app \| grep -i billing` | Een webhook die Mollie niet kon afleveren, wordt opnieuw geprobeerd. Met de hand: `billing:sync-payment tr_…` |

## 3. Beveiligingsincident

Voorbeelden: een gelekte sleutel of wachtwoord, ongewone toegang, data van een klant bij een
andere klant, een gestolen laptop met toegang.

1. **Indammen (meteen):**
   - Draai de gelekte sleutels om: Mollie, buckets, SMTP, `HOMEFLOW_HEALTH_TOKEN`, de
     database- en Redis-wachtwoorden. Pas `.env` aan en voer `up -d` uit.
   - Een gelekte `APP_KEY`: maak een nieuwe aan. Iedereen wordt afgemeld en versleutelde sessies
     worden ongeldig. Het enige databaseveld dat met de `APP_KEY` versleuteld is, is het
     MFA-geheim met de herstelcodes (ADR 0016). Zet daarom na het wisselen MFA voor iedereen
     terug (zie "MFA resetten" hieronder, voor alle gebruikers); iedereen stelt MFA dan opnieuw
     in bij de volgende aanmelding.
   - Een verdacht account: zet `users.status` op `suspended`. `EnsureUserIsActive` meldt de
     gebruiker bij de volgende request af.
   - Gelekte SSH-toegang: verwijder de sleutel uit `~/.ssh/authorized_keys` en overweeg een
     nieuwe server (BACKUP_RESTORE.md §4).
   - **MFA resetten** voor één gebruiker die zijn telefoon en herstelcodes kwijt is. Verifieer
     eerst de identiteit buiten de app (bijvoorbeeld terugbellen op een bekend nummer, nooit
     alleen op basis van een mail):

     ```bash
     docker compose -f docker-compose.prod.yml exec app php artisan tinker --execute "App\Models\User::where('email', 'persoon@bedrijf.be')->firstOrFail()->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();"
     ```

     Is die persoon eigenaar of beheerder, dan moet hij MFA meteen opnieuw instellen. Noteer
     de reset (wie, wanneer, hoe geverifieerd) in het incidentlog.
2. **Bewaren:** kopieer de logs vóór ze roteren:

   ```bash
   docker compose -f docker-compose.prod.yml logs --no-color --since 72h > incident-$(date +%F).log
   ```

   Bewaar ook de relevante auditlogrijen (`audit_logs`, op tijd en actor).
3. **Onderzoeken:** wat, wanneer, welke organisaties, woningen en personen? Het auditlog toont wie
   wat opende of downloadde.
4. **Melden (GDPR art. 33/34):** gaat het om persoonsgegevens met risico voor de betrokkenen?
   Meld het dan binnen **72 uur** bij de Gegevensbeschermingsautoriteit, en bij een hoog risico
   ook aan de betrokkenen. Voor klanten (bedrijven) zonder onnodige vertraging, zoals in de
   verwerkersovereenkomst afgesproken. Twijfel? Documenteer de afweging.
5. **Herstellen:** los de oorzaak op en voeg een test toe die het probleem aantoont (CLAUDE.md:
   negatieve securitytests). Rol uit via staging.

## 4. Storing bij een externe dienst

- **Mollie:** de app blijft werken. Lopende abonnementen zitten in de grace period of zijn
  actief. Na herstel verwerkt Mollie de webhooks opnieuw.
- **Mailprovider:** mails blijven in de queue en worden opnieuw geprobeerd (`--tries=3`). Daarna
  staan ze bij `queue:failed`: na herstel `queue:retry all`.
- **Documentbucket:** uploads en downloads falen met een foutmelding. De rest werkt.

## 5. Na elk incident

Schrijf een kort verslag: tijdlijn, impact (wie, hoeveel, hoe lang), oorzaak, oplossing en
maatregelen. Bewaar het buiten de server. Pas de runbooks aan als een stap ontbrak of niet klopte.
