# Back-up en herstel

**Versie:** Sprint 11 · **Datum:** 10 december 2026 · **Achtergrond:** ADR 0015

## 1. Doelen en wat er beschermd wordt

| | Doel (bevestigd 10/12/2026) |
| --- | --- |
| **RPO**: maximaal dataverlies | 24 uur |
| **RTO**: maximale hersteltijd | 8 uur |
| Retentie databaseback-ups | 30 dagen |

| Gegevens | Bescherming |
| -------- | ----------- |
| Database (alle tabellen, ook auditlog en abonnementen) | Elke nacht om 02:17 (Brussel): `homeflow:backup`, versleuteld met age, in een aparte offsite bucket |
| Documenten (bestanden) | Een private S3-bucket met **versioning**. Zet bij de provider ook replicatie naar een tweede regio aan, als die dat aanbiedt. Een verwijderd of overschreven bestand is te herstellen via een vorige versie |
| `.env` en de age-privésleutel | In de wachtwoordmanager van de eigenaar. Nooit in Git of in een back-up op de server |
| Redis | Geen back-up nodig: sessies, cache en wachtrij. Na verlies meldt iedereen opnieuw aan, en de scheduler maakt geplande jobs opnieuw |
| Caddy-certificaten | Geen back-up nodig: worden opnieuw aangevraagd |

## 2. Controleren dat back-ups lopen

- `/health/details` → `checks.backup.status` is `ok` als de laatste geslaagde back-up jonger is
  dan 26 uur. De uptime-dienst slaat alarm bij 503.
- Lijst van de laatste runs:

```bash
docker compose -f docker-compose.prod.yml exec pgsql psql -U homeflow -d homeflow -c "select type, status, file, size_bytes, started_at, error from backup_runs order by started_at desc limit 10;"
```

Een back-up met de hand maken, bijvoorbeeld vóór een release:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan homeflow:backup
```

## 3. Hersteltest (maandelijks, en vóór elke release)

De hersteltest zet een back-up terug in een **tijdelijke** database, vergelijkt de tabellen en
verwijdert die database weer. De live database wordt niet aangeraakt. Hij draait op **staging**
(of lokaal), omdat daar de privésleutel even mag staan. Nooit op productie.

1. Geef de staging-server tijdelijk **leesrecht** op de productieback-upbucket. Zet in de `.env`
   van staging de `BACKUP_S3_*`-waarden van een sleutel die alleen kan lezen.
2. Kopieer de privésleutel tijdelijk naar staging:

   ```bash
   scp homeflow-backup.key staging:/tmp/homeflow-backup.key
   ```

3. Voer de test uit:

   ```bash
   docker compose -f docker-compose.prod.yml run --rm -v /tmp/homeflow-backup.key:/run/secrets/backup.key:ro app php artisan homeflow:backup-verify --identity=/run/secrets/backup.key
   ```

   ✅ "Hersteltest geslaagd" en een tabel met per tabel het aantal rijen in de back-up. De kolom
   "Nu" is de staging-database en mag afwijken. Controleer dat de aantallen in de back-up
   realistisch zijn: het aantal gebruikers, woningen en documenten van productie.

4. Verwijder de sleutel meteen weer:

   ```bash
   ssh staging 'shred -u /tmp/homeflow-backup.key'
   ```

5. Zet de `BACKUP_S3_*`-waarden van staging terug.
6. Noteer de datum, de back-up en het resultaat in het releaselog (RELEASE_CHECKLIST.md).

Een specifieke back-up testen: `--file=database/homeflow-production-20261210T011700Z.dump.age`.

## 4. Volledig herstel (rampscenario)

Bijvoorbeeld bij een verloren of gecompromitteerde server, of een migration die niet terug kan.
Doel: binnen 8 uur weer online.

1. **Beslis en meld.** Wie beslist: de eigenaar. Zet de status bij de uptime-dienst of op de
   website op "onderhoud". Bij een vermoeden van een inbraak: eerst INCIDENT_RESPONSE.md §3, en
   bouw een **nieuwe** server met **nieuwe** wachtwoorden en sleutels.
2. **Server:** volg DEPLOYMENT.md stap 1 en 4 op de nieuwe of bestaande server, met dezelfde tag
   als laatst draaide (stap 5: bouwen). Start nog **niets** behalve `pgsql` en `redis`:

   ```bash
   HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml up -d pgsql redis
   ```

3. **Back-up ophalen.** Download op je eigen computer de gewenste back-up uit de back-upbucket,
   met de webconsole of het commandoregelprogramma van de provider. Ontsleutel hem daar:

   ```bash
   age --decrypt --identity homeflow-backup.key --output homeflow.dump homeflow-production-20261210T011700Z.dump.age
   ```

   Kopieer `homeflow.dump` naar de server:

   ```bash
   scp homeflow.dump server:/tmp/homeflow.dump
   ```

4. **Terugzetten.** Dit wist de huidige inhoud van de database. Controleer dat je op de juiste
   server zit.

   ```bash
   docker compose -f docker-compose.prod.yml cp /tmp/homeflow.dump pgsql:/tmp/homeflow.dump
   ```

   ```bash
   docker compose -f docker-compose.prod.yml exec pgsql pg_restore --clean --if-exists --no-owner --no-privileges --exit-on-error -U homeflow -d homeflow /tmp/homeflow.dump
   ```

5. **Migrations** (als de code nieuwer is dan de back-up):

   ```bash
   HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
   ```

6. **Documenten:** dezelfde bucket blijft werken. Bij een andere bucket: kopieer de objecten met
   de tools van de provider en pas `DOCUMENTS_S3_*` aan.
7. **Starten en controleren:**

   ```bash
   HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml up -d
   ```

   ✅ `/health/details` is ok. Een testaanmelding lukt. Open een document en controleer de
   laatste werkorder of het laatste document van vóór de back-up.
8. **Opruimen:** verwijder `homeflow.dump` overal met `shred -u`. Maak meteen een nieuwe back-up.
9. **Nazorg:**
   - Wijzigingen tussen de back-up en het incident zijn verloren: meld dit aan de gebruikers.
   - Betalingen sinds de back-up: haal ze opnieuw op bij Mollie, per betaling met
     `php artisan billing:sync-payment tr_…` (het Mollie-dashboard toont welke).
   - Schrijf een incidentverslag (INCIDENT_RESPONSE.md §5).

## 5. Eén document terugzetten

Een document is verwijderd ("definitief verwijderen") of beschadigd. Zet in de console van de
provider de vorige versie van het object terug. De sleutel staat in
`documents.storage_key`. Een definitief verwijderd document heeft in de database `purged_at`:
herstel ook die rij alleen na overleg, en met de juiste eigenaar.
