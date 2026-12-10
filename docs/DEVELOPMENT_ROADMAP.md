# HomeFlow -- Development Roadmap

**Versie:** 1.0 \| **Datum:** 10 december 2026

## Doel

Een gefaseerde ontwikkeling van een commercieel bruikbare MVP door één
product owner/ontwikkelaar met Claude Code, bij een beschikbare inzet
van ongeveer 10--20 uur per week.

De planning van 4--6 maanden is een richttermijn en geen garantie.

## Fase 0 -- Validatie en productontwerp (week 1--2)

-   10--15 gesprekken met technische installatie- en renovatiebedrijven.
-   Minstens 3 concrete pilotintenties nastreven.
-   Prototype van woning-, installatie- en interventieflows.
-   Prijsbereidheid toetsen.
-   MVP-scope bevriezen.

**Go/no-go:** minstens 2 bedrijven willen een betaalde pilot overwegen.

## Fase 1 -- Technische basis (week 3--4)

-   Repository en lokale Docker-omgeving.
-   Laravel/Vue/Inertia.
-   PostgreSQL/Redis.
-   CI. 
-   Auth-basis.
-   Logging en tests.

## Fase 2 -- Identity, organizations en access (week 5--7)

-   Accounts.
-   Organisaties.
-   Medewerkers.
-   Rollen.
-   Woningtoegang.
-   Auditlog.
-   Tenant-isolatietests.

## Fase 3 -- Woning en installaties (week 8--10)

-   Klanten.
-   Woningen.
-   Installatiecategorieën.
-   Installaties.
-   Basisdocumenten.

## Fase 4 -- QR, onderhoud en interventies (week 11--14)

-   Private documenten.
-   QR-token.
-   Onderhoudsplannen en taken.
-   E-mailherinneringen.
-   Werkorders en technici.

## Fase 5 -- Home-portaal en billing (week 15--17)

-   Consumentenportaal.
-   Uitnodigingen.
-   Gedeelde toegang.
-   Abonnementen.
-   Webhooks.
-   Entitlements.

## Fase 6 -- Hardening en pilot (week 18--20)

-   Security review.
-   Restoretest.
-   UAT.
-   3--5 pilotbedrijven.
-   Feedback en fixes.
-   Eerste betalende release.

## Fase 7 -- Groei (na MVP)

Na aantoonbaar gebruik en betalingsbereidheid: - White-label. -
Geavanceerde rapporten. - AI-documentextractie. - CSV-import. -
Connect-bedrijfspagina's. - Aanvragen en offertes. - Integraties. -
Franstalige interface. - Native apps alleen als PWA aantoonbaar
tekortschiet.

## Beslismomenten

  -----------------------------------------------------------------------
  Moment                              Beslissing
  ----------------------------------- -----------------------------------
  Einde week 2                        Doorgaan met MVP of
                                      doelgroep/pijnpunt aanpassen

  Einde sprint 2                      Multi-tenant model valideren

  Einde sprint 6                      Document- en QR-beveiliging
                                      valideren

  Voor pilot                          Privacy, contracten, back-up en
                                      security afronden

  Na 30 dagen pilot                   Retentie, gebruik en
                                      betalingsbereidheid evalueren

  Na 10 betalende klanten             Volgende modules prioriteren op
                                      basis van gebruik
  -----------------------------------------------------------------------

## Commerciële streefdoelen

-   3--5 pilotbedrijven rond MVP.
-   10--20 betalende bedrijven als eerste commerciële mijlpaal.
-   Daarna groei sturen op MRR, retentie, activatie en supportbelasting.

Dit zijn streefdoelen en geen voorspellingen.
