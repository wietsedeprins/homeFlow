# HomeFlow -- marketingwebsite

De publieke website (bijvoorbeeld `homeflow.be`), apart gehost van de app (ADR 0018).

- Statische HTML met twee Vue-onderdelen: de prijzen en het demoformulier.
- De prijzen komen uit de app: `GET /api/public/plans`, dezelfde plannen waarmee de app
  factureert. Ze staan nooit hard in deze site.
- Een demo-aanvraag gaat naar `POST /api/public/demo-requests`, wordt in de app bewaard en naar
  `HOMEFLOW_SALES_EMAIL` gemaild.

## Lokaal

De app moet draaien (`make up` in de hoofdmap) en de origin van deze site toelaten. Zet in de
`.env` van de app:

```
MARKETING_ORIGINS=http://localhost:5174,http://localhost:4173
```

Dan, in deze map:

```bash
cp .env.example .env
```

```bash
npm install
```

```bash
npm run dev -- --port 5174
```

Open <http://localhost:5174>.

## Bouwen en hosten

```bash
VITE_APP_URL=https://app.jouwdomein.be npm run build
```

`dist/` kan op elke statische host. De security headers staan in `dist/_headers` (Netlify,
Cloudflare Pages) en in de `Caddyfile` (Docker-image). Alle stappen staan in
`docs/RUNBOOK/DEPLOYMENT.md` §10.

## Tekst aanpassen

De tekst staat in `index.html`. Beschrijf alleen wat de app echt kan, zonder verzonnen cijfers of
getuigenissen. Prijzen en limieten wijzig je in de app (plannen), niet hier.
