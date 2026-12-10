# HomeFlow -- Rollen en permissies

**Versie:** Sprint 2 · **Datum:** 10 december 2026

Dit document beschrijft wat elke rol mag. De bron van waarheid in code is
`OrganizationRole::permissions()` (rollen → `OrganizationPermission`),
`App\Domain\Access\PropertyAccess` (woningtoegang) en de policies in `app/Policies`.
Iedere controle gebeurt server-side; de frontend verbergt alleen knoppen.

## 1. Organisatierollen

| Rol        | Label (UI)    | Bedoeld voor                              |
| ---------- | ------------- | ----------------------------------------- |
| owner      | Eigenaar      | Zaakvoerder; volledige controle           |
| admin      | Beheerder     | Kantoor/administratie; beheert leden      |
| manager    | Manager       | Planning en werkorders (vanaf Sprint 8)   |
| technician | Technicus     | Ziet eigen toegewezen werk (Sprint 8)     |
| viewer     | Alleen-lezen  | Raadplegen                                |

## 2. Organisatiematrix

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
| Gedeelde woning aanvaarden voor organisatie³ |  ✅   |  ✅   |   ❌    |     ❌     |   ❌   |
| Gedeelde woningen bekijken                   |  ✅   |  ✅   |   ✅    |     ❌⁴    |   ✅   |
| Gedeelde woning bewerken (bij grant Bewerken)|  ✅   |  ✅   |   ✅    |     ❌⁴    |   ❌   |

¹ Niet voor owners of owner-uitnodigingen.
² Niet als laatste owner.
³ Alleen de contactpersoon naar wie de uitnodiging gestuurd is.
⁴ Technici krijgen toegang alleen via toegewezen werkorders (Sprint 8), nooit via een grant.

Permissie-identifiers (`OrganizationPermission`): `organization.update`,
`organization.manage_members`, `properties.accept_access`, `properties.view_shared`,
`properties.edit_shared`.

## 3. Woningmatrix

| Actie                                   | Eigenaar | Gezinslid / bewoner / huurder | Organisatie met grant¹ | Iemand anders |
| --------------------------------------- | :------: | :---------------------------: | :--------------------: | :-----------: |
| Woning bekijken                         |    ✅    |              ✅               |           ✅           |    ❌ (404)   |
| Woning bewerken                         |    ✅    |           ❌ (403)            | alleen bij *Bewerken*  |    ❌ (404)   |
| Eigenaars en bewoners zien              |    ✅    |      ✅ (geen e-mail)²        |           ❌           |       ❌      |
| Mede-eigenaar of bewoner uitnodigen     |    ✅    |              ❌               |           ❌           |       ❌      |
| Eigenaar of bewoner verwijderen         |    ✅    |              ❌               |           ❌           |       ❌      |
| Woning delen met bedrijf / intrekken    |    ✅    |              ❌               |           ❌           |       ❌      |
| Eigen toegang opgeven                   |   ✅³    |              ✅               |           ❌⁴          |       --      |

¹ Plus de organisatierol uit §2, en alleen in de context van die organisatie.
² Je ziet alleen je eigen e-mailadres.
³ Niet als laatste eigenaar.
⁴ Alleen de eigenaar trekt de toegang van een bedrijf in.

## 4. Vaste regels

- Er is altijd minstens één actieve owner (`GuardsLastOwner`, met rijvergrendeling).
- Niemand wijzigt de eigen rol of verwijdert zichzelf via ledenbeheer; daarvoor dient "verlaten".
- Een verwijderd lid verliest de toegang bij de eerstvolgende request.
- Records (leden, uitnodigingen) van een andere organisatie geven **404**, niet 403.
- Een organisatie krijgt nooit toegang tot woningen via een lidmaatschap alleen, alleen via een
  actieve grant die een eigenaar gaf en een eigenaar of beheerder van de organisatie aanvaardde.
- Een ingetrokken of verlopen grant werkt niet meer vanaf de eerstvolgende request.
- Een woning heeft altijd minstens één eigenaar.
- Records van een andere woning (eigenaars, leden, uitnodigingen, grants) geven **404**.

## 5. Nog niet geïmplementeerd

- Platformadmin-rol en admin-omgeving.
- Delen per installatie of document (Sprint 4 en 5).
- Werkordertoegang voor technici (Sprint 8).
- Een bedrijf dat zelf de toegang tot een woning opgeeft.
