# ADR 0006 -- Identiteit, organisaties en organisatiecontext

**Status:** Aanvaard · **Datum:** 10 december 2026 (Sprint 1)

## Context

Sprint 1 vraagt registratie, login, e-mailverificatie, password reset, organisaties,
lidmaatschappen, uitnodigingen, basisrollen en het kiezen van een organisatiecontext.
Eén gebruiker kan lid zijn van meerdere organisaties (PRODUCT_SPEC, CLAUDE.md).

Productbeslissingen van de product owner (10 december 2026):

- **Account eerst:** registratie maakt alleen een persoonlijk account. Een organisatie
  aanmaken is een aparte, optionele stap na e-mailverificatie (consumenten hebben er geen nodig).
- **Uitnodigingen zijn 72 uur geldig**, configureerbaar via `HOMEFLOW_INVITATION_EXPIRE_HOURS`.
- **Owner en admin** beheren leden en rollen. Alleen een owner kent de owner-rol toe of
  wijzigt een owner. Er blijft altijd minstens één owner.
- **Minimale audit log nu** (`audit_logs`), uit te breiden in latere sprints.

## Opties

1. Laravel Fortify (headless auth-backend) met eigen Inertia/Vue-pagina's.
2. Laravel Breeze/starter kit: genereert routes, controllers en pagina's in de app.
3. Volledig zelf bouwen.

Voor de organisatiecontext:

a. Organisatie in de URL (`/orgs/{organization}/...`).
b. Gekozen organisatie in de sessie, lidmaatschap bij elke request opnieuw gecontroleerd.

## Beslissing

- **Fortify (optie 1).** Beproefde implementatie van login, rate limiting, verificatie en
  reset, zonder gegenereerde code die we moeten onderhouden. Alleen de features
  registration, resetPasswords, emailVerification, updateProfileInformation en
  updatePasswords staan aan. 2FA en passkeys staan uit; de door `fortify:install`
  gegenereerde migrations daarvoor zijn verwijderd.
- **Organisatiecontext in de sessie (optie b).** `OrganizationContext` bewaart enkel het
  gekozen organisatie-ID in de sessie en zoekt het actieve lidmaatschap bij **elke request**
  opnieuw op (cache alleen binnen dezelfde request). Een vervalst of verouderd ID valt terug
  op de eerste eigen organisatie. Wie geen lidmaatschap heeft, krijgt geen organisatiegegevens
  en wordt naar "organisatie aanmaken" gestuurd. Records van andere organisaties geven **404**
  (geen bestaanslek).
- **Rollen** zijn een vaste enum per lidmaatschap: owner, admin, manager, technician, viewer
  (zie `docs/PERMISSIONS.md`). Fijnmazige permissies volgen in Sprint 2.
- **Uitnodigingstokens:** 64 willekeurige tekens, alleen de SHA-256-hash staat in de database.
  Het plain token zit enkel in de e-mail; de mail-job op de queue is versleuteld
  (`ShouldBeEncrypted`). Een nieuwe uitnodiging voor hetzelfde adres trekt de vorige in.
  Aanvaarden vereist een geverifieerd account met **hetzelfde e-mailadres**.
- **Wachtwoordbeleid:** minimaal 12, maximaal 255 tekens. Na een wachtwoordwijziging worden
  andere sessies afgemeld (`AuthenticateSession`).
- **MFA** (ID-007) is uitgesteld: er is nog geen platformadmin. Fortify ondersteunt TOTP;
  inschakelen vraagt een migration en UI. *Bijgewerkt in Sprint 12: zie ADR 0016.*

## Gevolgen

- Fortify trekt `laravel/passkeys`, `pragmarx/google2fa` en `bacon/bacon-qr-code` mee als
  (ongebruikte) dependencies.
- Een gebruiker werkt in één organisatie per browsersessie. Twee tabbladen in verschillende
  organisaties delen dezelfde context; wisselen geldt voor beide.
- Rollen zijn hard gekoppeld aan code. Configureerbare rollen of permissies per organisatie
  vragen een nieuwe ADR.
- Registratie meldt dat een e-mailadres al in gebruik is (enumeratie mogelijk, beperkt door
  rate limiting). Forgot-password geeft voor bekende en onbekende adressen hetzelfde antwoord.
