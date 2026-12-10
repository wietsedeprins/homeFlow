# ADR 0015 -- Productie-omgeving, back-ups en monitoring

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 11 (Hardening en release) vraagt een security review, tenant-isolatietests, een
performancecontrole, back-up en herstel, monitoring, betrouwbare e-mail, een staging-UAT en een
deployment-runbook. ARCHITECTURE §4 schrijft Docker Compose voor op een Europese VPS met Caddy of
Nginx, private objectopslag, een offsite back-up en monitoring. §19 liet de hosting-, opslag-,
e-mail- en back-upkeuzes nog open.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Hosting:** provider-neutraal. Elke Linux-VPS met Docker in de EU volstaat.
2. **Opslag:**
   - documenten in een private S3-compatibele bucket;
   - elke nacht een versleutelde databaseback-up naar een aparte offsite bucket, 30 dagen
     bewaard;
   - RPO 24 uur en RTO 8 uur zijn bevestigd.
3. **E-mail:** provider-neutraal via SMTP. SPF, DKIM en DMARC staan beschreven in DEPLOYMENT.md.
4. **Monitoring:** een beveiligd health-endpoint, gecontroleerd door een externe uptime-dienst
   naar keuze. Geen extra SDK.

## Beslissing

### Opstelling (`docker-compose.prod.yml`, `docker/production/`)

| Service     | Image                                | Rol                                            |
| ----------- | ------------------------------------ | ---------------------------------------------- |
| `web`       | Caddy 2 + `public/`                  | HTTPS (Let's Encrypt), statische bestanden, PHP via FastCGI |
| `app`       | PHP 8.4-FPM (Debian trixie)          | de applicatie                                  |
| `queue`     | hetzelfde image                      | `queue:work`                                   |
| `scheduler` | hetzelfde image                      | `schedule:work` (onderhoud, heartbeats, back-up) |
| `pgsql`     | PostgreSQL 17                        | database, enkel binnen het Docker-netwerk      |
| `redis`     | Redis 7, met wachtwoord en AOF       | sessies, cache, queue                          |

- **Image:** het image bevat alleen productiepakketten en gebouwde assets. Het bevat geen `.env`,
  tests of `node_modules`, en draait als `www-data`.
- **Entrypoint:** bij het starten cachet de container de configuratie. Migrations draaien **niet**
  automatisch: dat is een aparte stap ná een back-up.
- **Netwerk:** alleen Caddy publiceert poorten (80/443). `TRUSTED_PROXIES=*` is veilig omdat de
  app alleen via Caddy bereikbaar is.
- **Debian trixie:** gekozen omdat de PostgreSQL-client 17 er standaard in zit. Die is nodig om
  van de server te kunnen dumpen.
- **Logs:** de app logt als JSON naar stderr (`docker compose logs`). Caddy schrijft geen access
  log, omdat URL's tokens kunnen bevatten.
- **Bouwen:** het image wordt op de server gebouwd vanuit een git-tag. De CI bouwt het bij elke
  pull request ter controle. Een registry is (nog) niet nodig.

### Documenten

`DOCUMENTS_STORAGE=s3` zet de disk `documents` op een private bucket bij een S3-compatibele
provider. Downloads blijven via de controller lopen (ADR 0004). De bucket heeft versioning en
staat nooit publiek.

### Back-ups (`homeflow:backup`, dagelijks om 02:17)

- **Versleuteling:** `pg_dump --format=custom | age --recipient <publieke sleutel>`. De
  onversleutelde dump komt nooit op schijf. De **privésleutel staat niet op de server**: alleen
  offline, bij de eigenaar.
- **Bestemming:** een aparte bucket, liefst bij een andere provider of in een andere regio. Bij
  voorkeur hebben de sleutels geen recht om te verwijderen; dan regelt een lifecycle-regel de
  retentie. Anders verwijdert de app back-ups ouder dan 30 dagen.
- **Registratie:** elke run komt in `backup_runs`, met bestandsnaam, grootte en status (geen
  data). Monitoring faalt als de laatste geslaagde back-up ouder is dan 26 uur.
- **Hersteltest (`homeflow:backup-verify`):** ontsleutelt de back-up, zet hem terug in een
  tijdelijke database en vergelijkt de tabellen en migrations. Daarna wordt die database
  verwijderd. De test draait op staging of lokaal, nooit in productie, zodat de privésleutel
  niet op de productieserver komt. Minstens maandelijks, en vóór elke release.
- **Documenten:** die zitten niet in de databaseback-up. Bescherming komt van bucket-versioning
  en eventueel replicatie bij de provider (BACKUP_RESTORE.md).

### Monitoring

- **`/health`** (publiek): database en cache, alleen ok of fail.
- **`/health/details`:** vraagt `Authorization: Bearer HOMEFLOW_HEALTH_TOKEN`. Zonder token
  bestaat het endpoint niet (404).
  - Controles: database, cache, documentopslag, de heartbeat van de scheduler (elke minuut), de
    heartbeat van de queue (een job elke 5 minuten), mislukte jobs, vrije schijfruimte en de
    leeftijd van de back-up.
  - Als een controle faalt, antwoordt het endpoint 503, zodat de uptime-dienst alarm slaat.
  - Het antwoord bevat geen hostnamen, versies of foutteksten.
- **`homeflow:release-check`:** controleert de configuratie vóór een release, bijvoorbeeld:
  - debug staat uit, de URL is https en cookies zijn secure;
  - documenten staan in S3 en back-ups zijn actief;
  - SMTP is ingesteld en de Mollie-sleutel past bij de omgeving.

  Het commando toont nooit waarden.

### Hardening uit de security review

- Content-Security-Policy met nonce, zonder `unsafe-inline` of `unsafe-eval`. Verder HSTS (alleen
  over HTTPS), Permissions-Policy en Cross-Origin-Opener-Policy.
- Trusted proxies zijn configureerbaar. Zonder die instelling zou elke bezoeker het IP-adres van
  Caddy delen: één rate limit voor iedereen.
- De verificatie- en resetmails gaan via de queue. Dat voorkomt timingverschillen tussen bekende
  en onbekende adressen, en een registratie faalt niet meer als de mailprovider traag is.
- Form Requests controleren de toegang vóór de validatie, zodat een buitenstaander 404 krijgt in
  plaats van validatiefouten.

## Gevolgen

- **Eigen werk:** de eigenaar kiest en betaalt zelf de VPS, twee buckets, een SMTP-provider en een
  uptime-dienst, en bewaart de age-privésleutel veilig (bijvoorbeeld in een wachtwoordmanager en
  op papier).
- **Eén server:** dat is een single point of failure. RTO 8 uur is haalbaar met het runbook
  (nieuwe VPS, restore). Hoge beschikbaarheid valt buiten de MVP.
- **Basic auth op staging:** niet ingebouwd. Staging gebruikt alleen synthetische data, en de
  demo-seeder weigert staging (bekende wachtwoorden).

## Alternatieven

- **Managed platform** (Forge, Laravel Cloud of een PaaS): verworpen voor de MVP. Het is
  provider-gebonden en duurder; Docker Compose volgt ARCHITECTURE §4.
- **Sentry voor foutmeldingen:** niet gekozen (beslissing 4), omdat het een extra verwerker van
  persoonsgegevens is. Kan later.
- **Back-up via een aparte container met rclone:** verworpen. Een Laravel-commando kan de
  resultaten registreren in `backup_runs` en is testbaar.
- **Versleuteling met gpg of eigen code:** verworpen. age is eenvoudig en bewezen, en met een
  publieke sleutel kan de server zijn eigen back-ups niet lezen.
