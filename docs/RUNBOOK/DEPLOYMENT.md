# Deployment -- staging en productie

**Versie:** Sprint 11 · **Datum:** 10 december 2026 · **Achtergrond:** ADR 0015

Dit runbook zet HomeFlow op een eigen Linux-server met Docker, bij een provider naar keuze in de
EU. Staging en productie gebruiken **dezelfde stappen**, elk op een eigen server, met eigen
buckets, sleutels en domein. Staging gebruikt alleen synthetische data.

> Voer elke productiestap bewust en zelf uit. Claude Code voert geen productieacties uit.

## 0. Wat je nodig hebt

| Onderdeel | Voorbeeld | Opmerking |
| --------- | --------- | --------- |
| VPS in de EU | 2 vCPU, **8 GB RAM** (ClamAV gebruikt 2-3 GB), 40 GB SSD, Ubuntu 24.04 LTS | Back-ups en snapshots van de provider aanzetten is een extra vangnet |
| Domein | `app.jouwdomein.be` (productie), `staging.jouwdomein.be` | DNS A/AAAA naar de server |
| Bucket voor documenten | S3-compatibel, privé, versioning aan | Sleutel met lees- en schrijfrecht op alleen die bucket |
| Bucket voor back-ups | Liefst bij een **andere** provider of in een andere regio | Sleutel met schrijfrecht; bij voorkeur zonder verwijderrecht, met een lifecycle-regel van 30 dagen |
| SMTP-provider | Een transactionele provider | SPF, DKIM en DMARC (stap 3) |
| Uptime-dienst | Een dienst die elke minuut een URL controleert, met een eigen header | Alarm via e-mail of sms |
| Mollie | `test_`-sleutel (staging), `live_`-sleutel (productie) | Webhook-URL: `https://<domein>/webhooks/mollie` |
| Statische host voor de marketingsite | Een tweede kleine VPS met Docker, of een statische host (Netlify, Cloudflare Pages, ...) | Apart van de app (ADR 0018), stap 10 |

## 1. Server voorbereiden (eenmalig)

Meld aan met SSH (sleutel, geen wachtwoord) en installeer de updates:

```bash
sudo apt update && sudo apt upgrade -y
```

Installeer Docker volgens de officiële documentatie van Docker voor Ubuntu (Docker Engine en de
Compose-plugin). Controleer daarna:

```bash
docker compose version
```

Laat in de firewall alleen SSH, 80 en 443 door:

```bash
sudo ufw allow OpenSSH && sudo ufw allow 80/tcp && sudo ufw allow 443/tcp && sudo ufw allow 443/udp && sudo ufw enable
```

Automatische beveiligingsupdates:

```bash
sudo apt install -y unattended-upgrades
```

Haal de code op in een vaste map:

```bash
sudo mkdir -p /opt/homeflow && sudo chown "$USER" /opt/homeflow
```

```bash
git clone https://github.com/wietsedeprins/homeFlow.git /opt/homeflow
```

## 2. Back-upsleutel maken (eenmalig, NIET op de server)

Doe dit op je eigen computer. Installeer `age` (macOS: `brew install age`) en maak een
sleutelpaar:

```bash
age-keygen -o homeflow-backup.key
```

- De regel `# public key: age1…` is de **publieke** sleutel. Die gaat in `.env` op de server
  (`BACKUP_AGE_RECIPIENT`).
- Het bestand `homeflow-backup.key` is de **privésleutel**. Bewaar die in je wachtwoordmanager en
  op een tweede veilige plek, bijvoorbeeld afgedrukt in een kluis. Zonder deze sleutel is geen
  enkele back-up te herstellen. Zet hem **nooit** op de server of in Git.

## 3. DNS en e-mail

1. Maak een A-record (en eventueel AAAA) voor het domein naar het IP-adres van de server.
2. Stel bij je mailprovider het afzenderdomein in (bijvoorbeeld `jouwdomein.be`) en voeg de
   DNS-records toe die de provider geeft:
   - **SPF:** een TXT-record op het domein, bv. `v=spf1 include:<provider> ~all`. Er mag maar één
     SPF-record zijn: voeg de provider toe aan een bestaand record.
   - **DKIM:** het TXT- of CNAME-record met de publieke DKIM-sleutel van de provider.
   - **DMARC:** een TXT-record op `_dmarc.jouwdomein.be`. Begin met
     `v=DMARC1; p=none; rua=mailto:dmarc@jouwdomein.be`. Zet het na enkele weken zonder problemen
     op `p=quarantine`.
   - Gebruik een **eigen** afzenderadres op dat domein (`MAIL_FROM_ADDRESS`), nooit een adres van
     een gratis mailbox.
3. Controleer de records met de controletool van je mailprovider vóór de eerste release.

## 4. Configuratie op de server

```bash
cd /opt/homeflow
```

```bash
cp .env.production.example .env && chmod 600 .env
```

Vul in `.env` elke regel met `CHANGE` in. Gebruik voor wachtwoorden en tokens lange, willekeurige
waarden:

```bash
openssl rand -hex 32
```

Voor staging: zet `APP_ENV=staging`, het staging-domein, aparte buckets en een Mollie
`test_`-sleutel.

Genereer de `APP_KEY` en zet die in `.env`:

```bash
docker compose -f docker-compose.prod.yml run --rm --no-deps --entrypoint php app artisan key:generate --show
```

> De `APP_KEY` versleutelt sessies, cookies en de MFA-geheimen (ADR 0016). Bewaar hem ook in je
> wachtwoordmanager: zonder dezelfde sleutel worden bij een herstel alle gebruikers afgemeld en
> moet iedereen MFA opnieuw instellen (INCIDENT_RESPONSE.md, "MFA resetten").

Vul ook in:
- `HOMEFLOW_MALWARE_DRIVER=clamav` (de `clamav`-service staat in de compose-file);
- `MARKETING_ORIGINS` (het adres van de marketingsite), `HOMEFLOW_SALES_EMAIL` en, zodra
  beslist, `HOMEFLOW_PRICE_NOTE` (bijvoorbeeld "Prijzen exclusief btw.").

## 5. Eerste installatie

Kies de versie: een git-tag, bijvoorbeeld `v1.0.0`.

```bash
git fetch --tags && git checkout v1.0.0
```

Bouw de images. De eerste keer duurt dat enkele minuten:

```bash
HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml build
```

Start de database, Redis en ClamAV, en voer de migrations uit. ClamAV laadt bij de eerste start
enkele minuten zijn virusdefinities:

```bash
HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml up -d pgsql redis clamav
```

```bash
HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
```

Controleer de configuratie. Alles moet ✅ zijn:

```bash
HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml run --rm app php artisan homeflow:release-check
```

Start alles:

```bash
HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml up -d
```

Caddy vraagt zelf het HTTPS-certificaat aan. Na een minuut:

```bash
curl -fsS https://app.jouwdomein.be/health
```

✅ `{"status":"ok",...}`

Maak meteen een eerste back-up en controleer de details:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan homeflow:backup
```

```bash
curl -fsS -H "Authorization: Bearer <HOMEFLOW_HEALTH_TOKEN>" https://app.jouwdomein.be/health/details
```

✅ Elke controle staat op `ok`. Scheduler en queue worden ok binnen 5 minuten na de start;
`malware_scanner` zodra ClamAV klaar is (`docker compose -f docker-compose.prod.yml ps clamav`
toont dan `healthy`).

Registreer daarna het eerste bedrijfsaccount. Als eigenaar moet je meteen tweestapsverificatie
instellen (ADR 0016). Bewaar de herstelcodes in je wachtwoordmanager.

## 6. Monitoring instellen

Maak bij de uptime-dienst twee controles:

1. `https://<domein>/health`, elke minuut. Verwacht 200.
2. `https://<domein>/health/details`, elke 5 minuten, met de header
   `Authorization: Bearer <HOMEFLOW_HEALTH_TOKEN>`. Verwacht 200; 503 betekent alarm.

Volg daarnaast:
- het certificaat: Caddy vernieuwt het zelf, maar de meeste uptime-diensten waarschuwen ook bij
  een bijna verlopen certificaat;
- de foutmeldingen in de logs, wekelijks:
  ```bash
  docker compose -f docker-compose.prod.yml logs --since 168h app queue | grep -i '"level_name":"ERROR"'
  ```

Wat te doen bij een alarm: INCIDENT_RESPONSE.md.

## 7. Een nieuwe versie uitrollen

Volg eerst `RELEASE_CHECKLIST.md`. Rol uit naar **staging**, test daar, en rol daarna dezelfde
tag uit naar productie.

```bash
cd /opt/homeflow && git fetch --tags && git checkout v1.1.0
```

```bash
HOMEFLOW_RELEASE=v1.1.0 docker compose -f docker-compose.prod.yml build
```

Een back-up vlak vóór de migrations:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan homeflow:backup
```

Zet de app in onderhoudsmodus, migreer en start de nieuwe containers:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan down --retry=60
```

```bash
HOMEFLOW_RELEASE=v1.1.0 docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
```

```bash
HOMEFLOW_RELEASE=v1.1.0 docker compose -f docker-compose.prod.yml up -d
```

```bash
docker compose -f docker-compose.prod.yml exec app php artisan up
```

Controleer `/health`, `/health/details` en meld aan als testgebruiker.

> **Eerste uitrol met de malwarescan (Sprint 12):** bestaande documenten staan na de migration
> op `pending` en zijn geblokkeerd tot ze gescand zijn. Zet ze in de queue zodra ClamAV
> `healthy` is:
>
> ```bash
> docker compose -f docker-compose.prod.yml exec app php artisan homeflow:documents-scan
> ```

> **Onderhoudsmodus:** de status zit in `storage/framework/down` op het gedeelde volume, dus ook
> de nieuwe containers starten in onderhoudsmodus tot `artisan up`.

## 8. Terugdraaien (rollback)

**Zonder migrations in de nieuwe versie:** start de vorige tag opnieuw:

```bash
git checkout v1.0.0
```

```bash
HOMEFLOW_RELEASE=v1.0.0 docker compose -f docker-compose.prod.yml up -d
```

Het oude image staat nog lokaal. Is dat niet zo, bouw het dan eerst opnieuw (stap 5).

**Met migrations:** migrations zijn waar mogelijk backward-compatible (expand-and-contract,
ARCHITECTURE §17). Dan volstaat de vorige tag. Is een migration niet compatibel, zet dan de
back-up van vlak vóór de release terug, volgens BACKUP_RESTORE.md §4. Dat kost de wijzigingen
sinds die back-up: beslis dit bewust en meld het aan de gebruikers.

## 9. Onderhoud

| Wanneer | Wat |
| ------- | --- |
| Wekelijks | Logs nakijken op fouten (stap 6); `docker system df` voor schijfruimte |
| Maandelijks | Hersteltest (BACKUP_RESTORE.md §3); `sudo apt upgrade`; images opnieuw bouwen voor beveiligingsupdates van PHP, Caddy en PostgreSQL |
| Per kwartaal | Toegang nakijken: wie heeft SSH, bucketsleutels, Mollie en DNS? Sleutels van vertrokken mensen intrekken |
| Jaarlijks | Restore op een nieuwe server oefenen (BACKUP_RESTORE.md §4), en de RPO/RTO opnieuw bekijken |

Images vernieuwen zonder nieuwe versie (beveiligingsupdates van de basisimages):

```bash
HOMEFLOW_RELEASE=v1.1.0 docker compose -f docker-compose.prod.yml build --pull --no-cache
```

```bash
HOMEFLOW_RELEASE=v1.1.0 docker compose -f docker-compose.prod.yml up -d
```

## 10. Marketingsite (apart gehost, ADR 0018)

De site in `marketing/` is statisch. Kies één van twee manieren.

**A. Statische host** (Netlify, Cloudflare Pages, ...): bouwcommando `npm run build` in de map
`marketing`, publicatiemap `marketing/dist`, en de omgevingsvariabelen:
- `VITE_APP_URL=https://app.jouwdomein.be`;
- `VITE_PRIVACY_URL=https://...` (de privacyverklaring).

De security headers staan in het gegenereerde `dist/_headers`.

**B. Eigen Docker-host met Caddy** (bijvoorbeeld een kleine tweede VPS):

```bash
docker build --build-arg VITE_APP_URL=https://app.jouwdomein.be --build-arg VITE_PRIVACY_URL=https://jouwdomein.be/privacy -t homeflow-marketing marketing
```

```bash
docker run -d --name homeflow-marketing --restart unless-stopped -p 80:80 -p 443:443 -e SITE_DOMAIN="jouwdomein.be, www.jouwdomein.be" -e APP_ORIGIN=https://app.jouwdomein.be -e ACME_EMAIL=ops@jouwdomein.be -v marketing_caddy:/data homeflow-marketing
```

Zet in **beide** gevallen het adres van de site in `MARKETING_ORIGINS` in de `.env` van de app,
zonder slash op het einde, bijvoorbeeld `https://jouwdomein.be,https://www.jouwdomein.be`.
Daarna:

```bash
docker compose -f docker-compose.prod.yml up -d
```

✅ Op de site staan de prijzen, en een demo-aanvraag komt binnen op `HOMEFLOW_SALES_EMAIL`.

