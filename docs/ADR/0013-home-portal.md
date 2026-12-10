# ADR 0013 -- Home-portaal voor consumenten

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 9 vraagt een Home-portaal met:

- een woningdashboard;
- installaties, documenten en onderhoud;
- uitnodigingen aanvaarden;
- toegang intrekken;
- een responsive mobiele ervaring.

De acceptatiecriteria:

- een consument kan het dossier bekijken zonder Pro-interface;
- alleen gedeelde gegevens zijn zichtbaar;
- de belangrijkste mobiele flows werken.

Tot Sprint 8 was het dashboard gericht op organisaties. Een consument zonder bedrijf kreeg de
oproep "Organisatie aanmaken". De woningpagina was één lange pagina met alle onderdelen onder
elkaar.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Home-dashboard:** één kaart per woning die de gebruiker bezit of waar die lid van is. Elke
   kaart toont:
   - het eerstvolgende onderhoud, of wat te laat is;
   - de open werkorders;
   - het aantal installaties en documenten.

   Bovenaan staan de openstaande uitnodigingen. Zonder woning toont het dashboard de knop
   **Woning toevoegen**. Wie ook voor een bedrijf werkt, ziet daaronder een blok met dat bedrijf.
2. **Menu past zich aan:** er is geen aparte modus. Wie geen bedrijf heeft, ziet alleen
   **Overzicht** en **Mijn woningen**, zonder Pro-knoppen of Pro-teksten. Wie wel een bedrijf
   heeft, ziet de Pro-onderdelen ernaast.
3. **Tabbladen op de woningpagina:** Overzicht, Installaties, Documenten, Onderhoud, Werkorders en
   Toegang.
   - Op een gsm scrollt de tabbalk horizontaal.
   - Het gekozen tabblad staat in de URL (`?tab=`), zodat verversen, terugkeren en gedeelde links
     hetzelfde tabblad openen.
   - Een tabblad verschijnt alleen als de gebruiker er iets mag zien. Werkorders verschijnt alleen
     als er werkorders zijn of de gebruiker er een mag maken. Toegang verschijnt alleen als er
     iets te beheren of op te geven valt.
4. **Uitnodigingen op het dashboard:** het dashboard toont de open uitnodigingen voor het
   geverifieerde e-mailadres van de gebruiker. Dat zijn uitnodigingen als mede-eigenaar of
   bewoner, en als eigenaar van een woning die een bedrijf registreerde. De gebruiker aanvaardt
   of weigert ze daar. Daarvoor gelden dezelfde controles als voor de mail-link: het juiste
   e-mailadres, niet verlopen en niet ingetrokken.

## Beslissing

- `HomeOverview` (`app/Domain/Home`) levert de kaarten en de uitnodigingen. Elke teller gebruikt
  dezelfde regels als de woningpagina:
  - `DocumentAccess::visible` voor documenten, zonder gearchiveerde documenten;
  - `WorkOrderAccess::onProperty` voor werkorders;
  - niet-gearchiveerde installaties;
  - geplande onderhoudstaken.

  Een kaart toont dus nooit meer dan de pagina. Woningen die alleen via een bedrijf gedeeld zijn,
  staan niet op het Home-dashboard. Ze blijven onder **Woningen** in de Pro-lijst.
- Uitnodigingen in de app worden geadresseerd op id, via `POST /my-invitations/{id}/accept` en
  `POST /my-invitations/{id}/decline`.
  - De controller zoekt de uitnodiging alleen binnen `PropertyInvitation::pendingFor($user)`: open,
    niet verlopen, en voor het geverifieerde e-mailadres (hoofdletterongevoelig). Elke andere id
    geeft **404**, zodat niemand kan nagaan of een uitnodiging bestaat.
  - Aanvaarden hergebruikt `AcceptPropertyInvitation`, met dezelfde vergrendeling en dezelfde
    controles als via de token-link.
- Weigeren is nieuw (`DeclinePropertyInvitation`). Het zet `declined_at` en sluit de uitnodiging
  via `revoked_at`. Daardoor:
  - werkt de mail-link niet meer;
  - kan de eigenaar opnieuw uitnodigen, omdat de unieke index op open uitnodigingen vrijkomt;
  - blijven alle bestaande controles op "open" ongewijzigd.

  Een CHECK dwingt af dat `declined_at` alleen samen met `revoked_at` en zonder `accepted_at`
  bestaat. Het auditevent `property.invitation_declined` bevat het id van de woning en de rol,
  geen e-mailadres.
- De tabbladen zijn puur presentatie: de server levert dezelfde props als voorheen, en elk
  tabblad toont alleen wat de server stuurt. Na een actie keert `back()` terug naar het tabblad,
  omdat de URL met `history.replaceState` bijgewerkt wordt. Detailpagina's linken terug met het
  juiste `?tab=`.

## Gevolgen

- Een consument ziet het dossier zonder Pro-woorden. Een medewerker ziet Home en Pro naast elkaar.
- De eigenaar ziet een geweigerde uitnodiging niet meer bij de open uitnodigingen. Dat de
  uitnodiging geweigerd werd, staat alleen in het auditlog. Een melding aan de eigenaar is een
  open punt.
- Het dashboard toont maximaal 50 woningen. Met meer woningen is de woningenlijst nodig.
- Een organisatie krijgt via het dashboard niets extra: zonder eigen eigendom of lidmaatschap is
  de lijst leeg (CLAUDE.md, regel 10).

## Alternatieven

- **Aparte Home- en Pro-modus met schakelaar:** verworpen. Het maakt de interface dubbel, en de
  autorisatie blijft toch per request.
- **Uitnodigingen alleen via de mail:** verworpen. Wie de mail kwijt is, kan nu toch aanvaarden.
- **Een nieuwe status-kolom voor uitnodigingen:** verworpen. Dat raakt alle bestaande queries en
  de unieke index. `declined_at` naast `revoked_at` is backward compatible.
