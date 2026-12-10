# HomeFlow -- Product Requirements Document (PRD)

**Versie:** 1.0\
**Datum:** 10 december 2026\
**Status:** Werkdocument -- basis voor validatie en MVP-ontwikkeling\
**Product:** HomeFlow\
**Positionering:** Alles rond je woning, op één plek.

------------------------------------------------------------------------

## 1. Samenvatting

HomeFlow is een hybride B2B2C-platform voor het beheren van woningen,
installaties, documenten, onderhoud en professionele dienstverlening.

Het platform bestaat uit één gedeelde backend en drie productervaringen:

1.  **HomeFlow Home** -- consumenten beheren woningen, installaties,
    documenten en onderhoud.
2.  **HomeFlow Pro** -- professionele bedrijven beheren klanten,
    woningen, installaties, interventies en onderhoud.
3.  **HomeFlow Connect** -- consumenten vinden dienstverleners en vragen
    diensten of offertes aan.
4.  **HomeFlow Admin** -- intern platformbeheer.

De woning is het centrale gegevensobject. Eigenaars, bewoners en
verschillende bedrijven kunnen aan dezelfde woning verbonden zijn, met
afzonderlijke toegangsrechten.

### 1.1 Bedrijfsmodel

-   Home: freemium.
-   Pro: terugkerende SaaS-abonnementen.
-   Connect: later partnervermeldingen, betalende zichtbaarheid of
    gekwalificeerde aanvragen.
-   White-label, AI en geavanceerde integraties zijn uitbreidingen na de
    MVP.

### 1.2 Eerste doelgroep

De eerste commerciële doelgroep bestaat uit technische
installatiebedrijven en renovatiebedrijven. De eerste concrete niches
zijn verwarming/warmtepompen, zonnepanelen/batterijen, ventilatie,
elektrische installaties en laadpalen.

De productarchitectuur blijft breed uitbreidbaar, maar de eerste
verkoopboodschap is gefocust: **beheer klanten, woningen, installaties
en onderhoud vanuit één platform.**

------------------------------------------------------------------------

## 2. Productdoelen en niet-doelen

### 2.1 Doelen

-   Een digitaal dossier per woning aanbieden.
-   Installaties met documenten, garanties en onderhoudshistoriek
    beheren.
-   Professionele bedrijven hun klanten en interventies laten beheren.
-   Eigenaars veilig toegang laten delen met meerdere bedrijven.
-   Consumenten een bruikbaar gratis basisproduct aanbieden.
-   Professionele abonnementen zelfstandig online verkoopbaar maken.
-   De basis leggen voor een latere marktplaats en partner-ecosysteem.

### 2.2 Niet-doelen voor de MVP

-   Volledige boekhouding of ERP.
-   Volledige planning/routeoptimalisatie.
-   Voorraadbeheer.
-   Betalingen tussen consument en vakbedrijf.
-   Algemene open marktplaats met biedingen.
-   Native iOS- en Android-apps.
-   Offline-first synchronisatie.
-   AI-documentextractie.
-   Fabrikantspecifieke IoT-integraties.
-   Officieel woningpaspoort of vervanging van de Vlaamse Woningpas.

------------------------------------------------------------------------

## 3. Gebruikers en rollen

### 3.1 Platformrollen

  -----------------------------------------------------------------------
  Rol                                 Omschrijving
  ----------------------------------- -----------------------------------
  Platform Admin                      Volledig platformbeheer

  Platform Support                    Beperkte supporttoegang, standaard
                                      geen inhoudelijke woningtoegang

  Property Owner                      Beheert een woning en verleent
                                      toegang

  Property Co-owner                   Gedeelde eigenaarsrechten

  Family Member                       Toegang volgens toegekende rechten

  Resident/Tenant                     Beperkte toegang tot gedeelde
                                      woninginformatie

  Company Owner                       Eigenaar van een professionele
                                      organisatie

  Company Admin                       Beheert bedrijfsinstellingen en
                                      medewerkers

  Company Manager                     Beheert klanten, dossiers en
                                      werkorders

  Technician                          Ziet toegewezen interventies en
                                      toegestane installaties

  Company Viewer                      Alleen-lezen toegang

  Marketplace Partner                 Beheert publieke bedrijfsvermelding
                                      en aanvragen
  -----------------------------------------------------------------------

Een gebruiker kan meerdere rollen en organisatie-lidmaatschappen hebben.
Een account is dus niet gelijk aan één rol.

### 3.2 Autorisatiemodel

Rechten worden niet uitsluitend bepaald door de globale rol. De
effectieve toegang is de combinatie van:

-   gebruiker;
-   organisatie-lidmaatschap;
-   woningrelatie;
-   expliciete woningtoegang;
-   eventueel beperkte toegang tot specifieke installaties/documenten;
-   toegewezen werkorder;
-   actie (lezen, aanmaken, wijzigen, delen, verwijderen).

**Eigenaarschap, toegang en werkrelatie zijn afzonderlijke concepten.**

Een bedrijf wordt nooit eigenaar van de woning door een installatie te
plaatsen of onderhoud uit te voeren.

------------------------------------------------------------------------

## 4. Kernbegrippen en domeinmodel

### 4.1 Property (woning)

Een woning is het centrale dossier. Ze kan meerdere eigenaars, bewoners,
ruimtes, installaties, documenten, onderhoudstaken en professionele
toegangsrelaties hebben.

### 4.2 Asset (installatie/toestel)

Een installatie is een toestel of technisch systeem dat aan een woning
gekoppeld is. Voorbeelden: verwarmingsketel, warmtepomp, zonnepanelen,
batterij, omvormer, ventilatie-unit, laadpaal of beveiligingssysteem.

### 4.3 Document

Een document is een bestand met metadata en toegangsregels. Het kan
gekoppeld zijn aan een woning, installatie, werkorder, offerte of andere
toegestane entiteit.

### 4.4 Work order (interventie)

Een werkorder beschrijft een servicevraag of uitgevoerde interventie. Ze
kan gekoppeld zijn aan een woning, installatie, klant, organisatie en
medewerker.

### 4.5 Access grant

Een expliciete toegangsverlening door een bevoegde eigenaar of
beheerder. De grant heeft een scope, rechten, geldigheidsduur en
intrekstatus.

------------------------------------------------------------------------

## 5. Functionele requirements

Prioriteiten: - **P0:** noodzakelijk voor MVP-release. - **P1:** gewenst
kort na MVP. - **P2:** latere uitbreiding.

### 5.1 Accounts en organisaties

  ID       Requirement                                              Prioriteit
  -------- -------------------------------------------------------- ------------
  ID-001   Gebruiker kan registreren, aanmelden en afmelden         P0
  ID-002   Gebruiker kan e-mailadres verifiëren                     P0
  ID-003   Gebruiker kan wachtwoord resetten                        P0
  ID-004   Gebruiker kan meerdere organisaties gebruiken            P0
  ID-005   Organisatie kan medewerkers uitnodigen                   P0
  ID-006   Organisatiebeheerder kan rollen toekennen en intrekken   P0
  ID-007   MFA voor platformbeheerders                              P0
  ID-008   MFA voor professionele accounts                          P1
  ID-009   Gebruiker kan wisselen tussen Home- en Pro-context       P1

**Stand Sprint 12:** ID-008 is gebouwd: tweestapsverificatie (TOTP met herstelcodes) is
beschikbaar voor iedereen en verplicht voor eigenaars en beheerders van een organisatie (ADR
0016). ID-007 volgt dezelfde regel zodra er platformbeheerders zijn.

### 5.2 Woningbeheer

  -----------------------------------------------------------------------
  ID                      Requirement             Prioriteit
  ----------------------- ----------------------- -----------------------
  PROP-001                Bevoegde gebruiker kan  P0
                          een woning aanmaken     

  PROP-002                Woning bevat adres,     P0
                          type, status en         
                          optionele kenmerken     

  PROP-003                Woning kan meerdere     P0
                          eigenaars/bewoners      
                          hebben                  

  PROP-004                Woning kan meerdere     P0
                          installaties bevatten   

  PROP-005                Woning kan documenten   P0
                          bevatten                

  PROP-006                Woning kan gearchiveerd P0
                          worden                  

  PROP-007                Woninggegevens kunnen   P1
                          geëxporteerd worden     

  PROP-008                Woning kan via          P1
                          gecontroleerde workflow 
                          overgedragen worden     

  PROP-009                Woning kan ruimtes      P1
                          bevatten                

  PROP-010                Woning kan              P2
                          renovatiehistoriek      
                          bevatten                
  -----------------------------------------------------------------------

### 5.3 Klantenbeheer (Pro)

  -----------------------------------------------------------------------
  ID                      Requirement             Prioriteit
  ----------------------- ----------------------- -----------------------
  CRM-001                 Bedrijf kan             P0
                          particuliere en         
                          zakelijke klanten       
                          aanmaken                

  CRM-002                 Klant kan meerdere      P1
                          contactpersonen hebben  

  CRM-003                 Klant kan aan meerdere  P0
                          woningen gekoppeld zijn 

  CRM-004                 Bedrijf kan klanten     P0
                          zoeken en filteren      

  CRM-005                 Bedrijf kan klanten via P1
                          CSV importeren          

  CRM-006                 Bedrijf kan interne     P1
                          notities registreren    

  CRM-007                 Bedrijf kan             P1
                          klantgegevens           
                          exporteren              
  -----------------------------------------------------------------------

### 5.4 Installatiebeheer

  -----------------------------------------------------------------------
  ID                      Requirement             Prioriteit
  ----------------------- ----------------------- -----------------------
  ASSET-001               Bevoegde gebruiker kan  P0
                          installatie aanmaken    

  ASSET-002               Installatie is          P0
                          gekoppeld aan één       
                          woning                  

  ASSET-003               Installatie heeft       P0
                          categorie, status en    
                          beschrijving            

  ASSET-004               Installatie ondersteunt P0
                          merk, model en          
                          serienummer             

  ASSET-005               Installatie ondersteunt P0
                          installatie- en         
                          garantiedatum           

  ASSET-006               Installatie kan         P0
                          documenten en foto's    
                          bevatten                

  ASSET-007               Installatie kan         P0
                          onderhoudsplannen       
                          bevatten                

  ASSET-008               Installatie kan         P0
                          werkorders bevatten     

  ASSET-009               Installatie kan een     P0
                          unieke QR-code krijgen  

  ASSET-010               Categorieën en          P1
                          kenmerken zijn          
                          configureerbaar         

  ASSET-011               Installatie kan         P1
                          overgedragen of         
                          gearchiveerd worden     
  -----------------------------------------------------------------------

### 5.5 Documenten

  -------------------------------------------------------------------------
  ID                      Requirement               Prioriteit
  ----------------------- ------------------------- -----------------------
  DOC-001                 Bevoegde gebruiker kan    P0
                          bestanden uploaden        

  DOC-002                 Document heeft naam,      P0
                          type, datum en uploader   

  DOC-003                 Document kan aan woning   P0
                          of installatie gekoppeld  
                          zijn                      

  DOC-004                 Documenten worden in      P0
                          private opslag bewaard    

  DOC-005                 Download vereist          P0
                          server-side autorisatie   

  DOC-006                 Document kan              P0
                          gearchiveerd/verwijderd   
                          worden volgens beleid     

  DOC-007                 Document kan gedeeld      P0
                          worden via expliciete     
                          rechten                   

  DOC-008                 Documentversies           P1

  DOC-009                 OCR/AI-extractie          P2
  -------------------------------------------------------------------------

### 5.6 Onderhoud

  -----------------------------------------------------------------------
  ID                      Requirement             Prioriteit
  ----------------------- ----------------------- -----------------------
  MAINT-001               Onderhoudsplan kan aan  P0
                          installatie gekoppeld   
                          worden                  

  MAINT-002               Plan bevat frequentie   P0
                          en volgende datum       

  MAINT-003               Systeem maakt           P0
                          onderhoudstaken aan     

  MAINT-004               Taak kan gepland,       P0
                          uitgevoerd of           
                          geannuleerd worden      

  MAINT-005               Uitvoering kan notities P0
                          en documenten bevatten  

  MAINT-006               E-mailherinneringen     P0
                          kunnen worden verstuurd 

  MAINT-007               Wettelijke              P0
                          verplichtingen worden   
                          niet zonder             
                          gevalideerde bron       
                          afgeleid                

  MAINT-008               Geavanceerde            P1
                          terugkerende schema's   
  -----------------------------------------------------------------------

### 5.7 Interventies / werkorders

  ID       Requirement                                              Prioriteit
  -------- -------------------------------------------------------- ------------
  WO-001   Bevoegde gebruiker kan werkorder aanmaken                P0
  WO-002   Werkorder kan aan woning en installatie gekoppeld zijn   P0
  WO-003   Werkorder heeft status en prioriteit                     P0
  WO-004   Werkorder kan aan medewerker toegewezen worden           P0
  WO-005   Technicus kan notities en foto's toevoegen               P0
  WO-006   Werkorder kan afgesloten worden                          P0
  WO-007   Statuswijzigingen worden gelogd                          P0
  WO-008   Klant kan aanvraag indienen                              P1
  WO-009   Geavanceerde planning en routeoptimalisatie              P2

### 5.8 QR-code

  ID       Requirement                                        Prioriteit
  -------- -------------------------------------------------- ------------
  QR-001   Elke installatie kan een unieke QR-token krijgen   P0
  QR-002   QR-token is niet afgeleid van database-ID          P0
  QR-003   QR-pagina toont standaard geen privégegevens       P0
  QR-004   Eigenaar kan token intrekken en vernieuwen         P0
  QR-005   QR-code kan als PNG/PDF geëxporteerd worden        P1
  QR-006   QR-scans kunnen privacybewust gelogd worden        P1

### 5.9 Home-portaal

  ID         Requirement                                        Prioriteit
  ---------- -------------------------------------------------- ------------
  HOME-001   Consument kan eigen woning bekijken                P0
  HOME-002   Consument kan toegestane installaties bekijken     P0
  HOME-003   Consument kan toegestane documenten bekijken       P0
  HOME-004   Consument kan onderhoud bekijken                   P0
  HOME-005   Consument kan uitnodiging van bedrijf aanvaarden   P0
  HOME-006   Consument kan toegang intrekken                    P0
  HOME-007   Consument kan meerdere gezinsleden toevoegen       P1
  HOME-008   Consument kan meerdere woningen beheren            P1

### 5.10 Abonnementen en betalingen

  ID         Requirement                                       Prioriteit
  ---------- ------------------------------------------------- ------------
  BILL-001   Pro-abonnementen zijn configureerbaar             P0
  BILL-002   Limieten zijn configureerbaar en niet hardcoded   P0
  BILL-003   Betalingsprovider-webhooks bepalen betaalstatus   P0
  BILL-004   Upgrade/downgrade wordt ondersteund               P1
  BILL-005   Mislukte betalingen krijgen grace period          P1
  BILL-006   Opzegging en exportworkflow                       P0
  BILL-007   Home Premium-abonnement                           P1

### 5.11 Connect

Connect wordt in de MVP voorbereid in het datamodel, maar niet volledig
gelanceerd.

  ID        Requirement                                            Prioriteit
  --------- ------------------------------------------------------ ------------
  CON-001   Organisatie kan later een bedrijfsprofiel publiceren   P1
  CON-002   Bedrijf kan diensten en regio's beheren                P1
  CON-003   Consument kan bedrijven zoeken                         P1
  CON-004   Consument kan serviceaanvraag indienen                 P1
  CON-005   Bedrijf kan aanvraag beantwoorden                      P2
  CON-006   Offertes vergelijken                                   P2
  CON-007   Reviews en moderatie                                   P2

------------------------------------------------------------------------

## 6. Hoofdgebruikersflows

### 6.1 Bedrijf start met HomeFlow Pro

1.  Bedrijf registreert account.
2.  E-mailadres wordt geverifieerd.
3.  Organisatie wordt aangemaakt.
4.  Bedrijfsgegevens worden ingevuld.
5.  Gebruiker kiest abonnement/proefperiode.
6.  Betalingsstatus wordt bevestigd door provider.
7.  Bedrijf maakt eerste klant aan.
8.  Bedrijf maakt woning aan of koppelt bestaande woning met
    toestemming.
9.  Bedrijf voegt installatie toe.
10. Bedrijf nodigt eigenaar uit.
11. Eigenaar aanvaardt toegang en ziet het dossier.

### 6.2 Eigenaar deelt woning met installateur

1.  Eigenaar opent woning.
2.  Kiest 'Toegang verlenen'.
3.  Selecteert bedrijf of nodigt bedrijf uit.
4.  Selecteert scope: woning, specifieke installaties of documenten.
5.  Selecteert rechten en eventuele einddatum.
6.  Bevestigt.
7.  Bedrijf ontvangt uitnodiging.
8.  Toegang wordt actief na aanvaarding.
9.  Eigenaar kan toegang intrekken.

### 6.3 Technicus voert interventie uit

1.  Technicus meldt aan.
2.  Ziet toegewezen werkorders.
3.  Opent werkorder.
4.  Bekijkt toegestane woning- en installatiegegevens.
5.  Registreert werkzaamheden en foto's.
6.  Markeert werkorder als uitgevoerd.
7.  Eigenaar ontvangt melding.
8.  Historiek wordt bijgewerkt.

### 6.4 QR-code wordt gescand

1.  QR-code bevat een willekeurige, niet-raadbare token.
2.  Publieke route valideert token.
3.  Alleen expliciet publiek toegestane informatie wordt getoond.
4.  Voor privé-informatie moet de gebruiker aanmelden en geautoriseerd
    zijn.
5.  Eigenaar of bedrijf kan token intrekken.

------------------------------------------------------------------------

## 7. Schermen en navigatie

### Home

-   Dashboard
-   Mijn woningen
-   Woningdetail
-   Installaties
-   Installatiedetail
-   Documenten
-   Onderhoud
-   Aanvragen/interventies
-   Gedeelde toegang
-   Profiel
-   Abonnement

### Pro

-   Dashboard
-   Klanten
-   Klantdetail
-   Woningen
-   Woningdetail
-   Installaties
-   Installatiedetail
-   Onderhoud
-   Planning
-   Interventies
-   Interventiedetail
-   Documenten
-   QR-codes
-   Medewerkers
-   Bedrijfsinstellingen
-   Abonnement en facturatie

### Admin

-   Dashboard
-   Gebruikers
-   Organisaties
-   Abonnementen
-   Betalingen
-   Categorieën
-   Support
-   Auditlogs
-   Systeeminstellingen

------------------------------------------------------------------------

## 8. Acceptatiecriteria voor MVP

De MVP is pas functioneel aanvaardbaar wanneer:

1.  Een gebruiker een account kan aanmaken en verifiëren.
2.  Een bedrijf een organisatie kan aanmaken.
3.  Een bedrijf medewerkers kan uitnodigen.
4.  Organisatierollen correct worden afgedwongen.
5.  Een eigenaar een woning kan aanmaken.
6.  Een woning meerdere installaties kan bevatten.
7.  Een installatie documenten kan bevatten.
8.  Een installatie een unieke QR-token kan krijgen.
9.  Een eigenaar een bedrijf expliciet toegang kan geven.
10. Een bedrijf alleen de toegestane gegevens kan bekijken.
11. Een eigenaar de toegang kan intrekken.
12. Een onderhoudsplan taken kan genereren.
13. Een werkorder kan worden aangemaakt, toegewezen en afgesloten.
14. Een consument het gedeelde dossier kan bekijken.
15. Een document nooit via een onbeveiligde publieke URL toegankelijk
    is.
16. Abonnementslimieten server-side worden gecontroleerd.
17. Opzegging en gegevens-export volgens beleid werken.
18. Kritieke autorisatie- en isolatietests slagen.

------------------------------------------------------------------------

## 9. Product-KPI's

### Activatie

Een bedrijf is geactiveerd wanneer het binnen zeven dagen: - een klant
aanmaakt; - een woning toevoegt; - een installatie toevoegt; - een
consument uitnodigt.

### Retentie en gebruik

-   Maandelijks actieve organisaties.
-   Actieve woningdossiers.
-   Installaties per organisatie.
-   Werkorders per organisatie.
-   Onderhoudstaken per maand.
-   Consumenten die uitnodiging aanvaarden.
-   Documenten per woning.
-   Churn en MRR.

### Commerciële KPI's

-   Registratie naar betalend.
-   Trial naar betalend.
-   Gemiddelde omzet per organisatie.
-   CAC.
-   Churn.
-   Supporttijd per klant.

------------------------------------------------------------------------

## 10. Open beslissingen vóór productie

De volgende punten moeten gevalideerd of expliciet beslist worden
voordat de betrokken module live gaat:

1.  Definitieve abonnementslimieten en proefperiode.
    *Voorlopig beslist (10/12/2026): Starter (3 medewerkers, 100 woningen, 10 GB) en Pro (15,
    1000, 100 GB); 14 dagen proef met Starter-limieten; 7 dagen grace; na opzeggen alleen-lezen
    met export. Alles configureerbaar in de database (ADR 0014).*
2.  Of de woning één of meerdere primaire eigenaars kan hebben.
    *Beslist voor de MVP (10/12/2026): meerdere eigenaars met gelijke rechten, altijd minstens
    één (ADR 0003).*
3.  Exacte rechtenmatrix voor bewoners en mede-eigenaars.
    *Beslist voor de MVP (10/12/2026): mede-eigenaars = eigenaars; gezinsleden, bewoners en
    huurders alleen lezen. Bedrijven krijgen Bekijken of Bewerken (docs/PERMISSIONS.md).*
4.  Bewaartermijnen en verwijderingsbeleid.
5.  Eigenaarschap en overdracht bij verkoop.
6.  Documentlimieten en ondersteunde bestandstypes.
    *Beslist voor de MVP (10/12/2026): PDF, JPG, PNG, WEBP en HEIC, maximaal 20 MB per bestand
    (configureerbaar). Per document "iedereen met toegang" of "alleen eigenaars" (ADR 0009).
    Een limiet op het totale volume per abonnement volgt met billing (Sprint 10).*
7.  E-mailprovider en betalingsprovider.
    *Betalingsprovider beslist (10/12/2026): Mollie (ADR 0014). Facturatie en btw nog te
    valideren met de boekhouder.*
8.  Juridische rolverdeling voor persoonsgegevens.
9.  Exacte scope van publieke QR-pagina.
    *Beslist voor de MVP (10/12/2026): minimaal. Alleen "HomeFlow-installatie" en de categorie;
    al de rest na aanmelden en met toegang. Export als SVG en printpagina; scans alleen als teller
    en laatste tijdstip (ADR 0010).*
10. Definitieve bedrijfs- en consumententarieven.
    *Voorlopige startprijzen: Starter € 29/maand of € 290/jaar, Pro € 79/maand of € 790/jaar
    (btw nog te bepalen).*

------------------------------------------------------------------------

## 11. MVP-releasegrens

De MVP bestaat uit Accounts, Organisaties, Rechten, Woningen, Klanten,
Installaties, Documenten, QR, Onderhoud, Werkorders, Home-portaal en
Pro-abonnementen.

Connect, AI, white-label, native apps, geavanceerde planning en
uitgebreide integraties vallen buiten de eerste release.
