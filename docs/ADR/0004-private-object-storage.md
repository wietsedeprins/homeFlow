# ADR 0004 -- Private opslag van bestanden

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

HomeFlow bewaart facturen, attesten, plannen en foto's van woningen. Die bevatten
persoonsgegevens. CLAUDE.md, regel 4: geen publieke URL's voor privébestanden.
`docs/ARCHITECTURE.md` §10 vraagt een private S3-compatibele bucket, willekeurige storage keys,
de originele bestandsnaam alleen als metadata, MIME- en groottevalidatie en downloads na
autorisatie.

## Opties

1. **Publieke disk (`storage/app/public`) met moeilijk te raden namen.** Eenvoudig, maar wie de
   URL heeft, heeft het bestand, ook na het intrekken van toegang. Afgewezen.
2. **Private bucket met tijdelijke signed URLs.** De app autoriseert en geeft een URL die enkele
   minuten geldig is. Snel voor grote bestanden, maar een gelekte URL werkt tot hij verloopt.
3. **Private opslag, de app streamt elk bestand na een policy-check.** Elke download is een
   gewone request met sessie, autorisatie en auditlog. Kost wat meer serverwerk.

## Beslissing

- **Optie 3 voor de MVP.** Elke download en elk voorbeeld loopt via `DocumentController`, die
  `DocumentPolicy` controleert bij **elke** request. Ingetrokken toegang werkt dus meteen
  (CLAUDE.md, regel 11).
- **Disk `documents`** (`config/filesystems.php`):
  - lokaal: `storage/app/private/documents`, `visibility: private`, `serve: false`, dus Laravel
    registreert er geen bestandsroute voor;
  - productie: een private S3-compatibele bucket zonder publieke ACL. Die disk wordt toegevoegd
    met de deploymentsetup (Sprint 11); `league/flysystem-aws-s3-v3` is nog niet geïnstalleerd.
    De keuze loopt via `DOCUMENTS_DISK`, de code verandert niet.
- **Storage key:** `<property_id>/<64 hex tekens uit random_bytes(32)>`. Niet afgeleid van de
  bestandsnaam, de titel of een document-id. De originele naam staat alleen in de database.
- **Validatie bij upload:**
  - extensie op een allowlist (`config/homeflow.php` → `documents.types`);
  - het MIME-type wordt uit de **inhoud** gelezen (finfo) en moet bij de extensie passen;
  - maximale grootte uit `HOMEFLOW_DOCUMENT_MAX_KB` (standaard 20 MB);
  - PHP laat in Docker iets meer toe (32 MB), zodat te grote bestanden een duidelijke melding van
    HomeFlow krijgen in plaats van een algemene fout.
- **Antwoordheaders:** het opgeslagen (gecontroleerde) MIME-type, `X-Content-Type-Options:
  nosniff`, `Cache-Control: private, no-store`. Download als `attachment`. Een voorbeeld
  (`inline`) alleen voor PDF, JPG, PNG en WEBP; afbeeldingen krijgen daarbij een
  `Content-Security-Policy` met `sandbox`.

## Gevolgen

- Grote downloads belasten de app-server. Bij groei kan optie 2 erbij komen: een signed URL van
  hooguit enkele minuten, alleen na dezelfde policy-check. Dat vraagt een nieuwe ADR.
- De opslag moet mee in de back-up en de restoretest (Sprint 11).
- **Open:**
  - malwarescan van uploads vóór grotere schaal (SECURITY.md §5); *gebouwd in Sprint 12, ADR 0017*;
  - opruimen van bestanden die na een mislukte verwijdering achterblijven;
  - bewaartermijnen (PRODUCT_SPEC §10, punt 4).
