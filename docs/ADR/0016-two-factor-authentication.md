# ADR 0016 -- Tweestapsverificatie (MFA)

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

PRD ID-007 (MFA voor platformbeheerders, P0) en ID-008 (MFA voor professionele accounts, P1)
stonden open; ADR 0006 stelde MFA uit. SECURITY.md §2 vraagt MFA, verplicht voor admins en
aanbevolen voor Pro. Fortify (ADR 0006) heeft TOTP met herstelcodes al aan boord.

## Productbeslissing (bevestigd op 10/12/2026)

TOTP (authenticator-app) met eenmalige herstelcodes. Voor iedereen beschikbaar. **Verplicht voor
eigenaars en beheerders van een actieve organisatie**: zij beheren medewerkers, toegang en
facturatie van het hele bedrijf. Passkeys vallen buiten deze stap.

## Opties

1. Fortify-TOTP aanzetten (gekozen): beproefd, versleutelde opslag, rate limiting en
   replay-bescherming zitten erin.
2. Eigen TOTP-implementatie: meer code om te onderhouden, geen voordeel.
3. TOTP + passkeys: meer testoppervlak; kan later als extra methode.

## Beslissing

- `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`:
  - MFA telt pas na een geldige code (`two_factor_confirmed_at`);
  - instellen, bevestigen, uitschakelen, QR-code, sleutel en herstelcodes vragen een recente
    wachtwoordbevestiging (3 uur, `auth.password_timeout`).
- Geheim en herstelcodes staan **versleuteld** met de `APP_KEY` in `users` (migration
  `2026_12_10_220000`), nooit in logs of gedeelde Inertia-props.
- **Afdwingen** (`RequireTwoFactor`, in de web-groep, bij elke request):
  - geldt voor een geverifieerde gebruiker met een actief lidmaatschap als `owner` of `admin`
    (`OrganizationRole::requiringTwoFactor()`) in een actieve organisatie, zonder bevestigde MFA;
  - alle pagina's en acties sturen naar `/settings/security`; JSON-verzoeken krijgen 403;
  - alleen de routes om MFA in te stellen, het wachtwoord te bevestigen, de e-mail te verifiëren
    en af te melden blijven open;
  - een promotie tot beheerder geldt vanaf de volgende request; zelf een organisatie aanmaken
    ook.
- **Uitschakelen:** eigenaars en beheerders kunnen MFA niet uitschakelen. De Fortify-actie is
  vervangen door `App\Domain\Identity\Actions\DisableTwoFactorAuthentication`, zodat de regel voor
  elke route geldt, niet alleen in de UI.
- **Login:** na het wachtwoord volgt `/two-factor-challenge`. Zonder geldige code is er geen
  sessie. Rate limit: 5 pogingen per minuut per lopende login en 20 per minuut per IP. Een
  gebruikte code werkt geen tweede keer (Fortify-cache). Een herstelcode werkt één keer.
- **Herstelcodes** zijn alleen zichtbaar meteen na het aanmaken of na het bevestigen van MFA,
  niet bij een gewoon bezoek.
- **Audit:** ingeschakeld, bevestigd, uitgeschakeld, nieuwe herstelcodes, herstelcode gebruikt en
  mislukte code (`auth.two_factor_*`). Geen codes of geheimen in het log.

## Gevolgen

- Iemand die een organisatie aanmaakt, moet meteen MFA instellen. De demo-eigenaar
  (`eigenaar@homeflow.test`) krijgt die stap bij de eerste aanmelding: dat is bewust een
  handmatige test (SPRINT_TESTING, Sprint 12).
- Telefoon kwijt en geen herstelcodes? Er is nog geen supportflow of platformbeheer om MFA te
  resetten. Tot die er is, doet een beheerder met databasetoegang dat volgens
  `docs/RUNBOOK/INCIDENT_RESPONSE.md` (identiteit eerst buiten de app verifiëren).
- `APP_KEY` wisselen maakt bestaande MFA-geheimen onleesbaar; zie DEPLOYMENT.md.
- Een "remember me"-cookie slaat de tweede stap over op dat toestel (standaard Fortify); bij
  verlies van het toestel: wachtwoord wijzigen, wat de andere sessies afmeldt.
