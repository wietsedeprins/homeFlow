# HomeFlow -- MVP Scope

**Versie:** 1.0 \| **Datum:** 10 december 2026

## 1. MVP-doel

Een technisch installatiebedrijf kan zelfstandig klanten en woningen
beheren, installaties registreren, documenten toevoegen, QR-codes
aanmaken, onderhoud opvolgen en interventies uitvoeren. De eigenaar kan
het gedeelde dossier veilig bekijken.

## 2. In scope

### Platform

-   Registratie/login.
-   E-mailverificatie.
-   Wachtwoordreset.
-   Organisaties.
-   Organisatieleden.
-   Basisrollen.
-   Auditlogging voor gevoelige acties.

### Woning

-   Woning aanmaken/bewerken/archiveren.
-   Basisadres en woningkenmerken.
-   Eigenaarrelatie.
-   Expliciete toegang delen en intrekken.

### Pro

-   Klantenbeheer.
-   Woningen beheren.
-   Installaties beheren.
-   Documenten uploaden.
-   QR-code aanmaken en intrekken.
-   Onderhoudsplan en taken.
-   Werkorders.
-   Technicus toewijzen.
-   E-mailnotificaties.

### Home

-   Uitnodiging aanvaarden.
-   Gedeelde woning bekijken.
-   Installaties bekijken.
-   Gedeelde documenten bekijken.
-   Onderhoud bekijken.
-   Toegang intrekken.

### Billing

-   Pro-plannen.
-   Checkout.
-   Webhooks.
-   Server-side limieten.
-   Opzegging en exportbeleid.

## 3. Buiten scope

-   Volledige Connect-marktplaats.
-   Reviews.
-   Offertevergelijking.
-   Native apps.
-   Offline synchronisatie.
-   AI/OCR.
-   Geavanceerde planning.
-   Routeoptimalisatie.
-   Voorraadbeheer.
-   Boekhouding.
-   White-label.
-   Fabrikantenintegraties.

## 4. MVP-principes

-   Eén modulaire Laravel-app.
-   Eén PostgreSQL-database.
-   Multi-tenant isolatie vanaf dag één.
-   Private object storage.
-   Responsive PWA.
-   Configureerbare categorieën en planlimieten.
-   Geen wettelijke onderhoudsclaims zonder gevalideerde bron.
-   Geen documenttoegang via publieke URL's.

## 5. MVP-acceptatie

De MVP is klaar wanneer een bedrijf de end-to-end flow kan doorlopen:

1.  Registreren.
2.  Organisatie aanmaken.
3.  Klant aanmaken.
4.  Woning toevoegen.
5.  Installatie toevoegen.
6.  Document uploaden.
7.  QR-code genereren.
8.  Onderhoud instellen.
9.  Interventie aanmaken en afronden.
10. Eigenaar uitnodigen.
11. Eigenaar bekijkt dossier.
12. Eigenaar trekt toegang in.
13. Bedrijf kan daarna geen gedeelde gegevens meer openen.

Alle stappen moeten met geautomatiseerde tests en een
staging-acceptatietest worden gevalideerd.
