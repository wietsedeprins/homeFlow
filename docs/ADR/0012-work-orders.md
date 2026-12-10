# ADR 0012 -- Werkorders en technici

**Status:** Aanvaard · **Datum:** 10 december 2026

## Context

Sprint 8 vraagt werkorders, statussen, toewijzing aan een technicus, werkorderlogs, foto's en
documenten, en een weergave voor technici. Acceptatiecriteria:

- een manager kan een werkorder maken en toewijzen;
- een technicus ziet alleen toegewezen werk;
- afronden werkt en wordt gelogd.

Uit `CLAUDE.md`, regel 10: een organisatie krijgt geen algemene woningtoegang door enkel een
werkorder. ADR 0003 zegt dat technici geen toegang krijgen via een grant, alleen via toegewezen
werkorders.

## Productbeslissingen (bevestigd op 10/12/2026)

1. **Aanmaken:** alleen een organisatie met een actieve grant *Bewerken* op de woning, en dan
   alleen owner, admin of manager. Een eigenaar die zelf ook lid van dat bedrijf is, maakt de
   werkorder dus altijd in naam van het bedrijf, met diens grant.
2. **Technicus:** ziet de werkorders die aan hem of haar zijn toegewezen. Daarbij horen het adres
   en de naam van de woning, de gekoppelde installatie, en de foto's en documenten van die
   werkorder. Geen andere installaties, geen andere documenten, geen eigenaars of bewoners. De
   woning- en installatiepagina's blijven voor de technicus 404.
3. **Woningkant:** eigenaars en bewoners zien de werkorders op hun woning: titel, status, datum,
   bedrijf, verslag en de foto's en documenten. Geen interne historiek of notities, en niet wie de
   technicus is. Eigenaars krijgen een mail zodra een werkorder uitgevoerd is.
4. **Statussen:** nieuw, gepland (met datum), bezig, uitgevoerd, geannuleerd. Prioriteit: laag,
   normaal, hoog, dringend. Hoogstens één technicus tegelijk. Opnieuw toewijzen kan, en de
   historiek blijft bewaard.

## Technische beslissingen

### Model

- `work_orders` hoort bij één organisatie en één woning, optioneel bij een installatie van die
  woning (samengestelde FK). Een volgnummer per organisatie (`WO-00012`) wordt onder een
  rijvergrendeling op de organisatie toegekend. De uniekheid van (organisatie, nummer) dwingt de
  database af.
- De toegewezen gebruiker staat op de werkorder zelf (`assigned_to_user_id`). Elke toewijzing en
  elke intrekking staat in `work_order_logs`. Een aparte tabel `work_order_assignments` is daarom
  niet nodig zolang er één technicus per werkorder is.
- `work_order_logs` is append-only: aanmaken, wijzigen (alleen veldnamen), toewijzen, status,
  interne notitie en "foto of document toegevoegd". Dat is de historiek van WO-007.
- Foto's en documenten zijn gewone documenten (ADR 0009) met `documents.work_order_id`
  (samengestelde FK). Ze krijgen dezelfde inhoudscontrole en limieten. Afbeeldingen worden als
  type *foto* bewaard.
- CHECK-constraints bewaken status, prioriteit, "uitgevoerd ⇔ completed_at", "geannuleerd ⇔
  cancelled_at" en "gepland ⇒ datum".

### Toegang (`WorkOrderAccess`)

- **Bedrijfskijker:** lid van de organisatie van de werkorder, in die organisatiecontext, met de
  permissie `work_orders.view` (owner, admin, manager, viewer), en de organisatie ziet de woning
  nog (actieve grant).
- **Beheer** (`work_orders.manage`: owner, admin, manager): wijzigen, toewijzen, annuleren. Daarvoor
  is een grant *Bewerken* nodig.
- **Toegewezen lid:** ziet de werkorder zolang die aan hem of haar toegewezen is, de persoon actief
  lid is en de organisatie een actieve grant heeft. Werken (starten, notities, foto's, afronden)
  kan alleen met een grant *Bewerken* en zolang de werkorder open is.
- **Woningkant:** eigenaars en bewoners lezen.
- Alles wordt bij elke request opnieuw gecontroleerd. Intrekken van de grant, opnieuw toewijzen,
  uit de organisatie vertrekken of de woning archiveren werkt meteen.
- Andere bedrijven met een grant op dezelfde woning zien elkaars werkorders niet.
- Een technicus downloadt een foto van de werkorder via de gewone documentroute. `DocumentAccess`
  laat dat alleen toe voor documenten van een werkorder waarvan hij of zij de toegewezene is.

### Statusovergangen

- Elke overgang vergrendelt de rij en schrijft een log en een audit event. Een dubbele klik doet
  niets (403 op de tweede request).
- Bij afronden krijgen de actieve eigenaars een mail (queue, `afterCommit`). De mail noemt het
  bedrijf, de werkorder en de woning, maar niet het adres, de technicus of de notities.

### Privacy en audit

- Audit events: `work_order.created`, `work_order.updated`, `work_order.assigned` en
  `work_order.status_changed`. Ze bevatten alleen ids, statussen, prioriteit en veldnamen, geen
  titels, omschrijvingen, notities of verslagen.
- Een notitie is intern. Het verslag bij afronden is voor de eigenaar bedoeld.

## Gevolgen

- De MVP-flow 6.3 (technicus registreert werk, eigenaar krijgt melding) werkt.
- Niet in deze sprint:
  - een klant (`customer_id`) aan een werkorder koppelen;
  - een koppeling met een onderhoudstaak;
  - een mail naar de technicus bij toewijzing;
  - meerdere technici per werkorder;
  - aanvragen door de klant (WO-008, P1);
  - planning en routes (WO-009, P2).
- Een technicus ziet een afgesloten werkorder nog zolang hij of zij toegewezen blijft (alleen
  lezen).
