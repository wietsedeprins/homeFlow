# ADR 0010 -- QR-codes op installaties

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 6 vraagt QR-codes voor installaties: tokens maken, hashes bewaren, de code tonen, een
veilige publieke landingspagina, intrekken en vernieuwen, en rate limiting. Acceptatiecriteria:

- de token is niet voorspelbaar;
- de QR-pagina lekt geen privégegevens;
- een ingetrokken token werkt niet meer.

Uit `PRODUCT_SPEC.md` §5.8 en `ARCHITECTURE.md` §11:

- de token is nooit een database-ID;
- bij voorkeur wordt alleen een hash bewaard;
- zonder login wordt alleen expliciet publieke informatie getoond;
- er staan geen persoonsgegevens in de URL.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Publieke pagina is minimaal.** Zonder aanmelden tonen we alleen dat het een
   HomeFlow-installatie is, de categorie (bv. *Warmtepomp*) en een knop *Aanmelden en openen*.
   Wie aangemeld is en toegang heeft, gaat naar de installatie.
2. **Beheer:** wie de woning mag bewerken (eigenaars, organisaties met *Bewerken*), maakt de
   code aan, vernieuwt, drukt af en trekt in. Bewoners en kijkers zien de code niet.
3. **Export:** SVG-download en een printpagina met etiket. "Bewaar als PDF" in de browser geeft een
   PDF. Geen extra PHP-extensies of PDF-bibliotheek.
4. **Scanlog:** alleen een teller en het tijdstip van de laatste scan per code. Geen IP-adres en
   geen toestelgegevens.

## Technische beslissingen

### Token

- 32 bytes uit `random_bytes` (256 bits), base64url, 43 tekens.
- Niet afgeleid van een id. Route `/q/{token}` met een strikte regex.

### Opslag: hash om te zoeken, versleutelde kopie om opnieuw af te drukken

- `token_hash` = SHA-256 van de token, uniek. Een scan zoekt alleen op de hash.
- `token_encrypted` = de token, versleuteld met `APP_KEY` (Laravel `encrypted` cast).
  - **Waarom:** een sticker moet opnieuw afgedrukt kunnen worden zonder de oude ongeldig te maken.
    Met alleen een hash kan dat niet.
  - **Risico:** wie de database én `APP_KEY` heeft, kan de tokens lezen. Een token geeft alleen de
    categorie prijs, nooit privégegevens. Bij een vermoed lek: alle codes vernieuwen.
- Beide velden zijn `hidden` en staan nooit in het auditlog.

### Eén actieve code per installatie

- Een partiële unieke index op `asset_id WHERE revoked_at IS NULL`.
- Vernieuwen trekt de oude code in en maakt een nieuwe aan, in één transactie met een
  rijvergrendeling op de installatie.
- Ingetrokken codes blijven bewaard voor de historiek.

### Publieke pagina

- Ongeldig, ingetrokken, of de installatie of woning is gearchiveerd: dezelfde pagina "QR-code niet
  geldig" met status 404. Je kan dus niet afleiden of een token ooit bestond.
- Headers:
  - `Referrer-Policy: no-referrer`, zodat de token niet naar een andere site lekt;
  - `X-Robots-Tag: noindex, nofollow`;
  - `Cache-Control: no-store`.
- Rate limit: 30 requests per minuut per IP op `/q/*`.
- `/q/{token}/open` vraagt aanmelden. Laravel onthoudt de URL en stuurt na het aanmelden terug.
  Daarna volgt de normale `AssetPolicy`-check:
  - met toegang: doorsturen naar de installatie;
  - zonder toegang: "geen toegang" (403), zonder gegevens.
- De teller telt alleen scans van geldige codes, atomair (`scan_count + 1`).

### Rendering

- `bacon/bacon-qr-code` (al aanwezig via Fortify, nu een directe afhankelijkheid) met de SVG-backend.
- De code bevat de volledige URL op basis van `APP_URL`. Een code die lokaal gemaakt is, werkt dus
  alleen lokaal.

## Gevolgen

- **Nieuwe tabel:** `asset_qr_codes` (in plaats van het voorlopige `asset_qr_tokens`).
- **Nieuwe auditevents:** `qr_code.created` (met `renewed`) en `qr_code.revoked` (met reden
  `renewed` of `revoked`).
- **Open punten:**
  - echte PNG- of PDF-export (vraagt Imagick of een PDF-bibliotheek);
  - meer publieke informatie per code (bv. merk en model) als de eigenaar dat kiest;
  - een vervaldatum per code;
  - QR-codes voor een woning in plaats van een installatie.
