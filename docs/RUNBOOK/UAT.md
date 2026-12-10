# User acceptance test (staging)

**Versie:** Sprint 11 · **Datum:** 10 december 2026

UAT gebeurt op **staging**, met **synthetische** gegevens: verzonnen namen, voorbeeldadressen en
testdocumenten. Gebruik nooit echte klantgegevens (CLAUDE.md, securityregel 8). De demo-seeder
draait bewust niet op staging, omdat die gekende wachtwoorden bevat. Testers maken zelf accounts
aan met een eigen e-mailadres. Betalingen gebruiken een Mollie-`test_`-sleutel: er wordt geen geld
afgeschreven.

Test op een gsm én op een laptop. Noteer per scenario: ✅, ⚠️ (werkt, met opmerking) of ❌ (fout).
Een ❌ op een kernflow blokkeert de release.

## Testers en rollen

| Rol | Account | Doel |
| --- | ------- | ---- |
| Eigenaar bedrijf | `uat-bedrijf@…` | Organisatie, medewerkers, klanten, woningen, abonnement |
| Technicus | `uat-technicus@…` | Toegewezen werkorders uitvoeren |
| Woningeigenaar | `uat-eigenaar@…` | Home-portaal, delen met het bedrijf |
| Gezinslid | `uat-gezin@…` | Bewoner met beperkte rechten |
| Buitenstaander | `uat-ander@…` | Een tweede bedrijf: mag niets van het eerste zien |

## Scenario's

| # | Scenario | Verwacht |
| - | -------- | -------- |
| 1 | Registreren, e-mail bevestigen, wachtwoord vergeten en resetten | Mails komen binnen 2 minuten aan, niet in spam; de links werken één keer |
| 2 | Woningeigenaar maakt een woning, voegt een installatie en een document (pdf en foto) toe | Zichtbaar op het dashboard; de preview werkt op de gsm |
| 3 | Eigenaar nodigt het gezinslid uit; die aanvaardt op het dashboard | Het gezinslid ziet geen documenten "Alleen eigenaars" |
| 4 | Bedrijf maakt een organisatie (proef van 14 dagen) en nodigt een technicus uit | De technicus heeft geen Abonnement in het menu |
| 5 | Eigenaar deelt de woning met het bedrijf (*Bewerken*); het bedrijf aanvaardt | Het bedrijf ziet de woning; de buitenstaander niet (404) |
| 6 | Bedrijf maakt een werkorder en wijst die toe; de technicus start, voegt een foto toe en rondt af | De eigenaar krijgt een afrondingsmail; de technicus ziet alleen deze werkorder |
| 7 | Onderhoudsplan met een herinnering, taak afronden | De taak verschijnt in Onderhoud; afronden registreert de uitvoering en de volgende taak volgt het plan |
| 8 | QR-code op een installatie printen en scannen met de gsm-camera | De publieke pagina toont geen privégegevens; na intrekken werkt de code niet meer |
| 9 | Bedrijf kiest Starter maandelijks, betaalt via de Mollie-testpagina | Abonnement actief via de echte webhook |
| 10 | In Mollie (test) een mislukte verlenging simuleren, of `billing:sync-payment` | Banner met de grace period |
| 11 | Abonnement opzeggen; export downloaden | Werkt verder tot het einde van de periode; de ZIP opent in Excel |
| 12 | Eigenaar trekt het delen in; het bedrijf ververst | De woning is weg; een openstaande werkorder is niet meer te openen |
| 13 | Buitenstaander probeert URL's van het eerste bedrijf (kopieer ze uit een andere browser) | Altijd 404 of 403, nooit gegevens |
| 14 | Toegankelijkheid op de gsm: alle formulieren invullen met het schermtoetsenbord | Niets valt buiten beeld, knoppen zijn groot genoeg |

## Verslag

Noteer per scenario het resultaat, het toestel en de browser, en bij ⚠️ of ❌ een korte
beschrijving met een screenshot zonder persoonsgegevens. Fouten worden issues in GitHub. Vink
daarna RELEASE_CHECKLIST.md B af.
