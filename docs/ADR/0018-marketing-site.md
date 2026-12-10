# ADR 0018 -- Aparte marketingwebsite en publieke API

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

ARCHITECTURE §4.3 voorziet `homeflow.be` als marketingwebsite naast `app.homeflow.be`. Er was
alleen een eenvoudige welkomstpagina in de app. Om nieuwe klanten aan te trekken is een
commerciële pagina nodig met functies, prijzen en een manier om een demo aan te vragen.

## Productbeslissing (bevestigd op 10/12/2026)

Een commerciële pagina met home, functies (Pro en Home), prijzen uit de echte plannen (Starter en
Pro, 14 dagen proef) en een contactformulier voor een demo-aanvraag; de knop gaat naar
registratie. **Apart gehost** van de app. Geen verzonnen klantcijfers of getuigenissen.

## Beslissing

- **`marketing/`**: een eigen Vite-project (Vue 3 + TypeScript + Tailwind, dezelfde stack).
  - `npm run build` maakt statische bestanden in `dist/`. Die kunnen op elke statische host, of
    in de meegeleverde Caddy-container (`marketing/Dockerfile`).
  - De pagina zelf is **statische HTML** (leesbaar voor zoekmachines en zonder JavaScript). Alleen
    de prijzen en het formulier zijn Vue-"eilanden".
  - `VITE_APP_URL` wijst naar de app (links, API). `VITE_PRIVACY_URL` toont een link naar de
    privacyverklaring zodra die bestaat.
  - Headers: een strikte CSP (`script-src 'self'`, geen inline code, `connect-src` alleen de app),
    `frame-ancestors 'none'`, nosniff, HSTS. De headers staan in de Caddyfile en in een
    gegenereerd `_headers`-bestand voor Netlify of Cloudflare Pages.
- **Publieke API in de app** (`routes/api.php`, groep `api`: geen sessie, geen cookies):
  - `GET /api/public/plans`:
    - geeft de actieve plannen terug uit dezelfde records waarmee de app factureert, dus de
      prijzen worden nooit in de site herhaald;
    - samen met de proefperiode en `HOMEFLOW_PRICE_NOTE`;
    - 5 minuten cachebaar, 60 verzoeken per minuut per IP.
  - `POST /api/public/demo-requests`:
    - validatie: geen stuurtekens in velden van één regel, en de activiteit uit een vaste lijst;
    - honeypotveld `website`: een bot krijgt hetzelfde antwoord, maar er wordt niets bewaard;
    - rate limit: 5 per uur per IP en 200 per dag in totaal;
    - de aanvraag komt in `demo_requests` en wordt via de queue (versleuteld) gemaild naar
      `HOMEFLOW_SALES_EMAIL`;
    - invoer staat letterlijk in de mail, zonder Markdown of links;
    - de log bevat alleen het id en de activiteit.
  - **CORS** alleen op `api/public/*`, alleen voor `MARKETING_ORIGINS`, alleen GET/POST, zonder
    credentials. De rest van de app blijft same-origin.
- **Bewaartermijn:** demo-aanvragen worden na `HOMEFLOW_DEMO_REQUEST_RETENTION_DAYS` (standaard
  365) verwijderd door de dagelijkse `model:prune`.
- **CI:** een job `marketing` controleert types, bouwt de site, controleert de CSP in `_headers`,
  bouwt het image en valideert de Caddyfile.

## Gevolgen

- De site toont pas prijzen als de app bereikbaar is. Anders verschijnt er een verwijzing naar
  registratie.
- **Open beslissingen** (niet verzonnen):
  - of de prijzen inclusief of exclusief btw zijn (`HOMEFLOW_PRICE_NOTE`);
  - de privacyverklaring (`VITE_PRIVACY_URL`);
  - de bewaartermijn van demo-aanvragen (365 dagen is een voorlopige standaard);
  - analytics of cookies: er zijn er nu geen, dus geen cookiebanner nodig.
- Er is nog geen beheerscherm voor demo-aanvragen. Ze komen per mail binnen en staan in de
  database.
- De tekst op de site beschrijft alleen wat de app vandaag kan. Bij nieuwe functies of plannen
  moet `marketing/index.html` mee.
