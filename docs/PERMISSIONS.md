# HomeFlow -- Rollen en permissies

**Versie:** Sprint 10 · **Datum:** 10 december 2026

Dit document beschrijft wat elke rol mag. De bron van waarheid in code is
`OrganizationRole::permissions()` (rollen → `OrganizationPermission`),
`App\Domain\Access\PropertyAccess` (woningtoegang) en de policies in `app/Policies`.
Iedere controle gebeurt server-side; de frontend verbergt alleen knoppen.

## 1. Organisatierollen

| Rol        | Label (UI)    | Bedoeld voor                              |
| ---------- | ------------- | ----------------------------------------- |
| owner      | Eigenaar      | Zaakvoerder; volledige controle           |
| admin      | Beheerder     | Kantoor/administratie; beheert leden      |
| manager    | Manager       | Planning en werkorders                    |
| technician | Technicus     | Ziet en doet eigen toegewezen werk        |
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
| Klanten bekijken en zoeken⁵                  |  ✅   |  ✅   |   ✅    |     ❌     |   ✅   |
| Klant aanmaken, wijzigen, archiveren⁵        |  ✅   |  ✅   |   ✅    |     ❌     |   ❌   |
| Woning aan klant koppelen⁶                   |  ✅   |  ✅   |   ✅    |     ❌     |   ❌   |
| Woning registreren voor een klant⁷           |  ✅   |  ✅   |   ✅    |     ❌     |   ❌   |
| Alle werkorders van de organisatie zien⁸     |  ✅   |  ✅   |   ✅    |     ❌     |   ✅   |
| Werkorder aanmaken, wijzigen, toewijzen, annuleren⁸ | ✅ | ✅ |  ✅    |     ❌     |   ❌   |
| Toegewezen werkorder zien en uitvoeren⁹      |  ✅   |  ✅   |   ✅    |     ✅     |   ✅   |
| Abonnement bekijken, kiezen, wijzigen, opzeggen¹⁰ | ✅ |  ✅   |   ❌    |     ❌     |   ❌   |
| Gegevens exporteren (ZIP met CSV)¹⁰          |  ✅   |  ✅   |   ❌    |     ❌     |   ❌   |

¹ Niet voor owners of owner-uitnodigingen.
² Niet als laatste owner.
³ Alleen de contactpersoon naar wie de uitnodiging gestuurd is.
⁴ Technici krijgen nooit toegang via een grant. Ze zien alleen hun toegewezen werkorders (ADR 0012).
⁵ Alleen klanten van de huidige organisatie; die van een andere organisatie geven 404 (ADR 0007).
⁶ Alleen woningen waartoe de organisatie nu toegang heeft. Een koppeling geeft nooit toegang.
⁷ De woning krijgt geen eigenaar; de organisatie krijgt een aanvaarde grant *Bewerken* en is
  beheerder (steward) tot een eigenaar aanvaardt.
⁸ Alleen voor woningen waarop de organisatie een actieve grant heeft; aanmaken en beheren vraagt
  een grant *Bewerken*. Werkorders van een andere organisatie geven 404 (ADR 0012).
⁹ Zien: zolang de werkorder aan jou is toegewezen en de grant actief is. Uitvoeren (starten,
  notities, foto's, afronden): alleen met een grant *Bewerken* en zolang de werkorder open is.
¹⁰ Ook als het abonnement alleen-lezen is (ADR 0014). Andere rollen krijgen 403.

**Abonnement (Sprint 10, ADR 0014):** elke actie die een organisatie iets laat toevoegen of
wijzigen, vraagt bovenop de rechten hierboven een abonnement dat wijzigingen toelaat: proef,
actief, grace of opgezegd binnen de betaalde periode. In alleen-lezen kan iedereen alles nog
zien, maar niets toevoegen of wijzigen: 403, of een foutmelding bij het formulier. Facturatie,
export, leden verwijderen en de organisatiegegevens blijven mogelijk. De planlimieten
(medewerkers, woningen, opslag) gelden bij uitnodigen en aanvaarden, bij registreren en
aanvaarden van woningen, en bij opladen door het bedrijf. Eigenaars en bewoners van een woning
worden nooit door een abonnement beperkt.

Permissie-identifiers (`OrganizationPermission`): `organization.update`,
`organization.manage_members`, `properties.accept_access`, `properties.view_shared`,
`properties.edit_shared`, `properties.create`, `customers.view`, `customers.manage`,
`work_orders.view`, `work_orders.manage`, `billing.manage`.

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
| Woning archiveren / herstellen          |    ✅    |           ❌ (403)            |     alleen steward⁵    |    ❌ (404)   |
| Eerste eigenaar uitnodigen              |    ✅    |              ❌               |     alleen steward⁵    |    ❌ (404)   |
| Gearchiveerde woning bekijken           |    ✅    |              ✅               |     alleen steward⁵    |    ❌ (404)   |
| Gearchiveerde woning bewerken / delen   |    ❌    |              ❌               |           ❌           |    ❌ (404)   |
| Installaties bekijken                   |    ✅    |              ✅               |           ✅           |    ❌ (404)   |
| Installatie toevoegen, wijzigen, archiveren⁶ | ✅  |           ❌ (403)            | alleen bij *Bewerken*  |    ❌ (404)   |
| Documenten bekijken en downloaden⁷      |    ✅    |      ✅ (niet *alleen eigenaars*) | ✅ (niet *alleen eigenaars*)⁸ | ❌ (404) |
| Document opladen, wijzigen, archiveren⁹ |    ✅    |           ❌ (403)            | alleen bij *Bewerken*  |    ❌ (404)   |
| Document definitief verwijderen         |   ✅¹⁰   |           ❌ (403)            |        ❌ (403)        |    ❌ (404)   |
| QR-code zien, afdrukken, intrekken¹¹    |    ✅    |      ❌ (403, niet getoond)   | alleen bij *Bewerken*  |    ❌ (404)   |
| QR-code aanmaken of vernieuwen¹¹        |    ✅    |           ❌ (403)            | alleen bij *Bewerken*  |    ❌ (404)   |
| Onderhoud bekijken (plannen, taken)¹³   |    ✅    |              ✅               |           ✅           |    ❌ (404)   |
| Onderhoud plannen, wijzigen, stopzetten¹³ |  ✅    |           ❌ (403)            | alleen bij *Bewerken*  |    ❌ (404)   |
| Onderhoudstaak afronden of annuleren¹³  |    ✅    |           ❌ (403)            | alleen bij *Bewerken*  |    ❌ (404)   |
| Onderhoudsherinnering per mail ontvangen |   ✅    |              ❌               |           ❌           |       ❌      |
| Werkorders op de woning bekijken¹⁴      |    ✅    |              ✅               |  eigen werkorders¹⁴    |    ❌ (404)   |
| Woning op het Home-dashboard¹⁵          |    ✅    |              ✅               |           ❌           |       ❌      |
| Publieke QR-pagina (zonder aanmelden)   |    ✅    |              ✅               |           ✅           |  ✅ (minimaal)¹² |

¹ Plus de organisatierol uit §2, en alleen in de context van die organisatie.
² Je ziet alleen je eigen e-mailadres.
³ Niet als laatste eigenaar.
⁴ Alleen de eigenaar trekt de toegang van een bedrijf in.
⁵ Steward: de organisatie met een grant *Bewerken* op een woning **zonder eigenaar**, voor een
  rol met `properties.create` (owner, admin, manager). Vervalt zodra een eigenaar aanvaardt.
⁶ Niet bij een gearchiveerde woning of installatie (ADR 0008). Technici: pas via werkorders.
⁷ Ook bij een gearchiveerde woning en voor gearchiveerde documenten. Een document dat je niet
  mag zien, geeft 404 (ADR 0009).
⁸ Uitzondering: een organisatie ziet de documenten die ze zelf opgeladen heeft, ook als die
  *alleen eigenaars* zijn, zolang ze de woning mag zien.
⁹ Niet bij een gearchiveerde woning. Een gearchiveerd document moet eerst hersteld worden.
¹⁰ Alleen voor een gearchiveerd document, niet bij een gearchiveerde woning. Het bestand wordt
  gewist; de metadata en het auditlog blijven.
¹¹ Niet bij een gearchiveerde woning. Aanmaken of vernieuwen niet voor een gearchiveerde
  installatie; intrekken wel (ADR 0010).
¹² Toont alleen dat het een HomeFlow-installatie is en de categorie. Openen vraagt aanmelden en
  toegang tot de woning.
¹³ Niet bij een gearchiveerde woning. Een afgerond, geannuleerd of stopgezet onderdeel kan niet
  meer gewijzigd worden (403). Technici krijgen geen toegang tot onderhoud (ADR 0011).
¹⁴ Eigenaars en bewoners zien titel, status, datum, bedrijf, verslag en foto's, maar niet de
  interne historiek of de technicus. Eigenaars krijgen een mail bij afronding. Een organisatie
  ziet alleen haar eigen werkorders (zie §2, ⁸ en ⁹; ADR 0012).
¹⁵ De tellers op de kaart volgen dezelfde regels als de woningpagina. Een lid telt dus geen
  documenten met *alleen eigenaars* (ADR 0013).

**Uitnodigingen voor een woning (Sprint 9):** alleen de geverifieerde gebruiker met het
uitgenodigde e-mailadres ziet de uitnodiging op het dashboard. Alleen die gebruiker kan ze daar
aanvaarden of weigeren, zolang ze niet verlopen, ingetrokken of gebruikt is. Elke andere gebruiker
krijgt **404**. Een geweigerde uitnodiging werkt ook via de mail-link niet meer.

## 4. Vaste regels

- Er is altijd minstens één actieve owner (`GuardsLastOwner`, met rijvergrendeling).
- Niemand wijzigt de eigen rol of verwijdert zichzelf via ledenbeheer; daarvoor dient "verlaten".
- Een verwijderd lid verliest de toegang bij de eerstvolgende request.
- Records (leden, uitnodigingen) van een andere organisatie geven **404**, niet 403.
- Een organisatie krijgt nooit toegang tot woningen via een lidmaatschap alleen, alleen via een
  actieve grant die een eigenaar gaf en een eigenaar of beheerder van de organisatie aanvaardde.
- Een ingetrokken of verlopen grant werkt niet meer vanaf de eerstvolgende request.
- Een woning heeft een eigenaar, of (na registratie door een bedrijf) een steward-organisatie
  tot de eerste eigenaar aanvaardt. Een eigenaar vertrekt nooit als laatste eigenaar.
- Een gearchiveerde woning is alleen-lezen en onzichtbaar voor organisaties, behalve de steward.
- Records van een andere woning (eigenaars, leden, uitnodigingen, grants, installaties) geven **404**.
- Een installatie geeft nooit eigen toegang: rechten volgen altijd de woning.
- Een QR-code geeft nooit toegang: wie scant, moet zich aanmelden en de woning mogen zien.
- Een document geeft nooit eigen toegang: de woning beslist, de zichtbaarheid van het document
  kan alleen verder beperken (ADR 0009).
- Een onderhoudsplan of -taak geeft nooit eigen toegang: rechten volgen altijd de woning.
- Het Home-dashboard toont alleen woningen met eigen eigendom of een actief lidmaatschap, nooit
  woningen die alleen via een bedrijf gedeeld zijn.
- Een werkorder geeft nooit woningtoegang (CLAUDE.md, regel 10). Een technicus ziet alleen de
  werkorder, de gekoppelde installatie en de foto's en documenten van die werkorder.
- Eigenaars en beheerders van een organisatie moeten tweestapsverificatie hebben. Zonder MFA
  krijgen ze alleen de pagina om het in te stellen, en ze kunnen MFA niet uitschakelen
  (ADR 0016). Andere rollen en woningeigenaars kiezen zelf.
- Een document is pas te downloaden of te bekijken nadat de malwarescan het schoon verklaarde.
  Tot dan krijgt wie het mag zien 423, en wie het niet mag zien 404 (ADR 0017).

## 5. Nog niet geïmplementeerd

- Platformadmin-rol en admin-omgeving.
- Een installatie of document delen met een bedrijf dat de woning niet mag zien.
- Een klant koppelen aan een werkorder, een mail bij toewijzing, meerdere technici.
- Een bedrijf dat zelf de toegang tot een woning opgeeft.
