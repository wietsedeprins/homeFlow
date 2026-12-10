# HomeFlow -- Rollen en permissies

**Versie:** Sprint 1 · **Datum:** 10 december 2026

Dit document beschrijft wat elke organisatierol mag. De bron van waarheid in code is
`App\Domain\Organizations\Enums\OrganizationRole` plus de policies in `app/Policies`.
Iedere controle gebeurt server-side; de frontend verbergt alleen knoppen.

## 1. Organisatierollen

| Rol        | Label (UI)    | Bedoeld voor                              |
| ---------- | ------------- | ----------------------------------------- |
| owner      | Eigenaar      | Zaakvoerder; volledige controle           |
| admin      | Beheerder     | Kantoor/administratie; beheert leden      |
| manager    | Manager       | Planning en werkorders (vanaf Sprint 8)   |
| technician | Technicus     | Ziet eigen toegewezen werk (Sprint 8)     |
| viewer     | Alleen-lezen  | Raadplegen                                |

## 2. Matrix (Sprint 1)

| Actie                                        | owner | admin | manager | technician | viewer |
| -------------------------------------------- | :---: | :---: | :-----: | :--------: | :----: |
| Organisatie bekijken, ledenlijst zien        |  ✅   |  ✅   |   ✅    |     ✅     |   ✅   |
| E-mailadressen van collega's zien            |  ✅   |  ✅   |   ❌    |     ❌     |   ❌   |
| Organisatiegegevens wijzigen                 |  ✅   |  ✅   |   ❌    |     ❌     |   ❌   |
| Medewerker uitnodigen (niet als owner)       |  ✅   |  ✅   |   ❌    |     ❌     |   ❌   |
| Uitnodigen als owner / owner-rol toekennen   |  ✅   |  ❌   |   ❌    |     ❌     |   ❌   |
| Open uitnodigingen zien en intrekken         |  ✅   |  ✅¹  |   ❌    |     ❌     |   ❌   |
| Rol van een lid wijzigen                     |  ✅   |  ✅¹  |   ❌    |     ❌     |   ❌   |
| Lid verwijderen                              |  ✅   |  ✅¹  |   ❌    |     ❌     |   ❌   |
| Organisatie verlaten                         |  ✅²  |  ✅   |   ✅    |     ✅     |   ✅   |

¹ Niet voor owners of owner-uitnodigingen.
² Niet als laatste owner.

## 3. Vaste regels

- Er is altijd minstens één actieve owner (`GuardsLastOwner`, met rijvergrendeling).
- Niemand wijzigt de eigen rol of verwijdert zichzelf via ledenbeheer; daarvoor dient "verlaten".
- Een verwijderd lid verliest de toegang bij de eerstvolgende request.
- Records (leden, uitnodigingen) van een andere organisatie geven **404**, niet 403.
- Een organisatie krijgt nooit toegang tot woningen via een lidmaatschap alleen
  (woningtoegang volgt in Sprint 2 via access grants).

## 4. Nog niet geïmplementeerd

- Platformadmin-rol en admin-omgeving.
- Fijnmazige permissies per rol (Sprint 2).
- Woningrollen (eigenaar, medebewoner, ...) en access grants (Sprint 2).
