# Rangering Quiz

En WordPress-quiz, hvor deltageren får ét dynamisk spørgsmål ad gangen og rangerer fire lande, dyr eller opfindelser efter et faktum. Der er ingen timer eller tidsbegrænsning.

Grunddata til lande, dyr og opfindelser ligger i PHP-filerne `hemmeligheder/lande.php`, `hemmeligheder/dyr.php` og `hemmeligheder/opfindelser.php`. Ved aktivering eller ændring af `DB_VERSION` oprettes tabellerne om nødvendigt, og manglende lande, dyr, opfindelser og BNP-værdier indlæses fra filerne. Eksisterende værdier overskrives ikke. Ved ændringer i grunddata skal `DB_VERSION` i quizklassen øges for at indlæse nye rækker; ændrede eksisterende værdier opdateres ikke automatisk. Datafilerne afviser direkte adgang, når serveren er korrekt konfigureret til at køre PHP. Lokale ændringer i pluginfiler kan overskrives ved en pluginopdatering. En eventuel ældre tabel `wp_rq_quiz_items` bruges ikke længere, men slettes ikke.

## Krav

- WordPress 6.0+
- PHP 8.0+
- Plugin Controller aktiv

## Brug

Aktivér **Rangering Quiz**, giv relevante lokale brugere adgang via Plugin Controller, og indsæt denne shortcode på en side:

```text
[rangering_quiz]
```

Deltageren kan trække mulighederne med musen, trække i håndtaget på en telefon eller bruge op/ned-knapperne og selv vælge, hvornår svaret skal tjekkes. På telefonen kan siden stadig scrolles uden for håndtaget. Den valgfrie introduktion kan ændres fra Rangering Quiz-siden under Plugin Controller.

Med Plugin Controller 1.0.5 eller nyere og pæne permalinks kan Rangering Quiz installeres separat fra quizsiden eller den valgte app i `[plugin_controller_apps]`. Tidligere installerede apps med scope for hele webstedet kan kræve en opdatering eller geninstallation, før Android tilbyder installationen.

Quizzen starter med en rangering i en tilfældigt valgt kategori. Med **Opret en ny rangering** kan deltageren vælge mellem landareal, befolkningstal, befolkningstæthed og samlet BNP for lande, voksenvægt, tophastighed og levetid for dyr samt årstal for opfindelser, eller vælge **Tilfældig kategori** for et nyt spørgsmål i en tilfældig kategori. Fire tilfældige muligheder vælges for hvert spørgsmål. Spørgsmålene kan gennemses med navigationen, men gemmes ikke efter genindlæsning af siden.

75 lande og deres 2023-tal gemmes i `wp_rq_countries` (med webstedets eget tabelpræfiks). Data er hentet fra Verdensbankens indikatorer [landareal](https://data.worldbank.org/indicator/AG.LND.TOTL.K2), [befolkningstal](https://data.worldbank.org/indicator/SP.POP.TOTL) og [samlet BNP i løbende amerikanske dollar](https://data.worldbank.org/indicator/NY.GDP.MKTP.CD); de opdateres ikke automatisk. Landarealer er afrundet til nærmeste km² og udelader indre vandområder. Befolkningstæthed beregnes som befolkningstallet divideret med det gemte landareal. BNP gemmes afrundet til nærmeste million USD og vises i milliarder USD. Tæthed og BNP vises med to decimaler, og lande med samme afrundede værdi vælges ikke til samme spørgsmål.

Facit og de tilhørende fakta sendes ikke til quizsiden før deltageren vælger **Tjek rækkefølgen**. Svaret kontrolleres på serveren.

Dyrenes data gemmes i `wp_rq_animals` (med webstedets eget tabelpræfiks). Data for 75 dyr er tilpasset fra [WildlifeDB species dataset v1.0](https://www.wildlifedb.com/dataset), WildlifeDB, licenseret under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Artsnavne er oversat til dansk, og et udvalg af dataene er gengivet. Dyrene vises med ikoner for dyregrupper; de kan forstørres ved at trykke på dem, og deres udseende afhænger af enheden. Vægten er den øvre ende af den angivne voksenvægt; levetiden er den øvre ende af den angivne levetid i naturen. Hastighederne er omtrentlige, kan være målt eller anslået med forskellige metoder og omfatter løb, svømning og flugt, herunder styrtdyk. Tallene er derfor ikke præcise eller nødvendigvis direkte sammenlignelige; nogle arter har stor variation mellem individer. Dyr med samme viste værdi vælges ikke til samme spørgsmål.

25 opfindelser og deres årstal gemmes i `wp_rq_inventions`. Årstallene er hentet fra [PBS American Experience: Technology Timeline](https://www.pbs.org/wgbh/americanexperience/features/telephone-technology-timeline/) og angiver konkrete milepæle, f.eks. et patent, en demonstration eller en introduktion, ikke nødvendigvis den første idé til opfindelsen. Opfindelser med samme årstal vælges ikke til samme spørgsmål.
