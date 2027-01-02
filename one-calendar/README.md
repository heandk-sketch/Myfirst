# One Calendar

One Calendar viser én fælles one.com-kalender for de lokale Plugin Controller-brugere,
der har fået adgang til Kalender. Den viser begivenheder for en valgt måned som en
daglig liste med ugedage, tomme datoer, gentagne begivenheder og heldagsbegivenheder.
Brugere med udtrykkelig tilladelse til at oprette begivenheder kan oprette begivenheder
og redigere eller slette ikke-gentagne begivenheder, der ikke er afsluttet. Kalenderen
åbnes på den aktuelle måned i WordPress-webstedets tidszone. Brug månedsvælgeren,
knappen til forrige måned over kalenderen eller knappen til næste måned under
kalenderen for at skifte måned. Hvis der er mere end 50 begivenheder i måneden, vises
de første 50 samt en besked. Den valgte måned indlæses automatisk, når JavaScript er
tilgængeligt.

Datoer viser dagstallet før ugedagen, og weekender er diskret fremhævet.
Begivenheder på én dag vises i to kolonner, også når der kun er én begivenhed.
På smalle skærme får begivenhedens titel sin egen række, så den er lettere at læse.
Flere begivenheder på samme dag vises ved siden af hinanden og fortsætter på flere
rækker efter behov. Med JavaScript vises hver begivenhed, der strækker sig over flere
dage, som ét kort hen over datoerne. Kortets titel og knapper forbliver synlige, mens
du ruller gennem det. Overlappende begivenheder placeres i separate spor. Hvis de
ikke kan være på skærmen, kan du stryge sidelæns eller bruge rullebjælken på en dato
med mindst tre begivenheder; datoerne flyttes sammen, så begivenheder, der strækker
sig over flere dage, forbliver justeret.
På datoer uden begivenheder, der strækker sig over flere dage, bruger layoutet med
to kolonner den synlige kalenderbredde i stedet for at blive udvidet af ekstra spor
på andre datoer. Uden JavaScript vises begivenheder, der strækker sig over flere
dage, særskilt på hver dato. Dagen i dag fremhæves og markeres. Hvis den viste måned
indeholder dags dato, ruller kalenderen automatisk hen til den, når JavaScript er
tilgængeligt; tidligere datoer forbliver ovenover. Links tilbage fra en begivenhed
holder den valgte begivenhed synlig.

## Test

Kør `composer test` i pluginmappen. Testkommandoen kræver Node.js 18 eller nyere samt
PHP-afhængighederne og kontrollerer både kalenderens visning og rulning til dags dato.

## Notater på tavlen

Brugere, der abonnerer på ferienedtælling under **Abonnementer** i Notater, får
et notat med antal dage til næste begivenhed med **ferie** i titlen (højst et år
frem). Kræver Plugin Controller 1.1.0.

Med Plugin Controller 1.0.9 og Notater aktive vises kommende kalenderbegivenheder
automatisk som individuelle sedler for brugere med adgang til begge apps og den
valgte kalenderkonto. Tavlen viser de næste syv kalenderdage inklusive i dag.
Sedlerne følger kalenderen, kan flyttes fælles og forsvinder, når begivenheden
er afsluttet. Hvert kalendernotat indeholder også en oversigt over alle viste
kalendernotaters overskrifter. Se Notaters vejledning for detaljer om
placeringer og caching.

## Installér på Android

Åbn Kalender fra Plugin Controllers appstarter i Chrome på HTTPS-webstedet. Åbn
derefter Chromes menu, og vælg **Installér app** eller **Føj til startskærm**.
Pæne permalinks gør det muligt for Plugin Controller at give Kalender sin egen
appadresse og sit eget område. Den installerede app bruger samme login og tilladelser
som webstedet. Appen kræver internetadgang; kalendersider gemmes ikke til brug offline.

## Opsætning

1. Aktivér Plugin Controller 1.0.7 eller nyere samt One Calendar. Hvis du omdøber
   Controller Calendar, skal One Calendar aktiveres igen på WordPress-siden for
   plugins. Kalenderadgangen og shortcoden forbliver uændrede.
2. Brug HTTPS til WordPress. PHP 8.2, sodium, DOM, XML og Composer-afhængighederne
   er påkrævet. Hvis du installerer fra Git, skal du køre `composer install --no-dev`
   i pluginmappen.
3. Behold den eksisterende `CM_MAIL_KEY` i `wp-config.php`. Hvis den ikke er
   konfigureret, skal du generere en unik nøgle på 32 byte med
   `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"` og føje den til
   `wp-config.php`, før WordPress indlæses:

   ```php
   define( 'CM_MAIL_KEY', 'INDSÆT_DEN_GENEREREDE_NØGLE_HER' );
   ```

   Del eller commit aldrig nøglen. Gem en sikkerhedskopi adskilt fra databasen.
   Hvis nøglen går tabt, skal kalenderens adgangskode indtastes igen.
4. Log ind på one.com Webmail. Åbn Kalender, vælg tandhjulet ud for den ønskede
   kalender, og vælg derefter **Vis CalDAV-adresse**. Kopiér den viste adresse
   nøjagtigt.
5. Gå i WordPress til **Plugin Controller > Kalenderkonto**. Indtast e-mailadressen
   til one.com, den kopierede CalDAV-adresse og adgangskoden, og gem.
   Hvis e-mailadressen og kalenderadressen er uændrede, bevares den gemte adgangskode,
   når feltet står tomt. Adgangskoden vises ikke igen; sletteknappen fjerner den.
6. Gå til **Plugin Controller > Lokal adgang**, markér **Kalender**, og vælg
   udtrykkeligt den konfigurerede kalenderkonto for hver bruger, der må se den.
   Hvis en bruger også skal kunne oprette, redigere og slette relevante begivenheder,
   skal du markere **Tillad oprettelse, redigering og sletning af kalenderbegivenheder**
   for brugeren. Eksisterende brugere har som standard kun læseadgang.
   Begge brugere kan vælge samme konto. Kalenderadgang skal også vælges igen for
   eksisterende Kalender-brugere. Åbn kalenderen via `[plugin_controller_apps]`, eller
   placér `[controller_calendar]` på en side.
7. Gå til **Plugin Controller > Kalenderkonto**, vælg farver for begivenhedsejerne
   blandt dine lokale brugere og **Alle**, og gem.

Brugere med tilladelse til at oprette begivenheder kan trykke på tallet med et
plustegn på en dato for at åbne **Tilføj begivenhed** i et vindue med datoen valgt.
Luk vinduet for at vende tilbage til kalenderen; der er ikke en separat knap til at
tilføje begivenheder over kalenderen. Uden JavaScript åbnes formularen inde i den
valgte dag. Nye begivenheder er som standard heldagsbegivenheder uden viste
tidsfelter. Fjern markeringen af **Hele dagen** for at angive tidspunkter.
Indtast en titel, eventuelt et sted og en ejer, og vælg **Opret begivenhed**.
Datoer og tidspunkter bruger WordPress-webstedets tidszone. Nye begivenheder skal
slutte i fremtiden, men må gerne være begyndt. For heldagsbegivenheder medregnes
slutdatoen, og tidsfelterne ignoreres. Begivenhedstider vises i 24-timersformat.
Tidsfelter kan følge enhedens regionale indstillinger. Indstil webstedets tidszone
under **Indstillinger > Generelt** til en by som København, så skift mellem sommer-
og vintertid håndteres automatisk. Tidspunkter, der ikke findes eller forekommer to
gange ved skift til eller fra sommertid, afvises; vælg i stedet et entydigt tidspunkt.
Gentagne begivenheder kan ikke oprettes.

Begivenheder oprettes på one.com, mens den valgte ejer kun gemmes i WordPress.
Hvis oprettelsen ikke kan bekræftes, skal du kontrollere kalenderen, før du prøver
igen: one.com kan have accepteret begivenheden, selvom svaret gik tabt. Hvis
begivenheden blev oprettet, men ejeren ikke kunne gemmes, skal du redigere den
eksisterende begivenhed for at tildele ejeren i stedet for at oprette den igen.

Tryk på en begivenhed for at se titel, datoer, tidspunkter, sted og ejer i et vindue.
Uden JavaScript eller understøttelse af dialogvinduer foldes detaljerne ud inde i
begivenhedsfeltet. Brugere med tilladelse til at oprette begivenheder kan redigere
ejeren og de øvrige felter eller slette ikke-gentagne begivenheder, indtil de slutter.
Åbn **Rediger begivenhed**, og vælg **Gem ændringer** for at gemme eller **Annuller**
for at kassere ændringerne. Med JavaScript bliver begivenhedens detaljer til
redigerbare felter på stedet. Uden JavaScript foldes redigeringsformularen ud under
detaljerne. Brugere uden tilladelsen ser deaktiverede knapper til redigering og
sletning og kan ikke ændre ejeren.
Sletning kræver bekræftelse. Genindlæs kalenderen, hvis begivenheden er blevet ændret
et andet sted; betingede forespørgsler forhindrer, at sådanne ændringer overskrives.
Gentagne begivenheder og ressourcer uden en brugbar version kan ikke redigeres eller
slettes, og deres ejere kan heller ikke ændres. Ejeren kan være en lokal bruger,
**Alle** eller **Ingen ejer**; den valgte farve vises på begivenheden. Begivenheder
uden ejer vises med lyseblå farve. Ejerfarven bruges også som baggrund på
kalenderens automatiske Notater-sedler, herunder ferienedtællingen.
En tidligere tildelt ejer af en gentagen
begivenhed gælder for hele serien. Ejere og farver gemmes kun i WordPress; de ændrer
ikke begivenhederne på one.com og vises ikke i andre kalenderprogrammer.
Hvis kalenderen udskiftes, ophører de gamle ejertildelinger med at gælde for den nye
kalender, men de gamle tildelinger forbliver i WordPress-databasen.
Hvis en tildelt bruger fjernes fra Lokal adgang, vises det, at ejeren ikke længere er
tilgængelig, indtil en ny ejer vælges.
Uden JavaScript skal du bruge knappen **Vis måned** til at skifte måned.

Hvis kalenderen udskiftes eller slettes og oprettes igen, skal den vælges for hver
bruger på ny. Hvis du ændrer brugeren i et felt, hvor en kalender allerede er valgt,
skal du først gemme feltet uden Kalender-adgang. Vælg derefter kalenderen for den nye
bruger, og gem igen. En ændring af adgangskoden for samme konto påvirker ikke de
eksisterende valg.

Adgangskoden krypteres i WordPress-databasen med en nøgle, der gemmes separat i
`wp-config.php`. Adgangskoden kan også give adgang til ejerens e-mail. Alle med
Kalender-adgang kan se den fælles kalender; kun brugere med udtrykkelig tilladelse
kan oprette, redigere eller slette begivenheder og ændre deres ejere. En kompromitteret
server eller administrator kan få adgang til adgangskoden. En dedikeret konto
begrænser risikoen for, at uvedkommende får adgang til anden e-mail.
Forbindelser bruger HTTPS til `caldav.one.com`, kontrollerer certifikater og følger
ikke omdirigeringer. Kalenderadressen valideres mod denne vært.

Konfigurér sidecaches, CDN'er og proxyer til at omgå appstarteren, den selvstændige
shortcode-side og ruter under `/pc-app/`, også for forespørgsler uden logincookies.
Ryd tidligere cachede kopier efter konfigurationen. Pluginnet anmoder om private
svar, der ikke må gemmes, og deaktiverer kompatible WordPress-sidecaches for disse
sider. Det kan dog ikke forhindre en upstream-cache i at ignorere headers eller
returnere et svar, før WordPress kører. Pluginnet gemmer ikke begivenhedsindhold,
men kan ikke styre logning, browserudvidelser eller andre plugins.
Store svar afvises i stedet for at blive vist ufuldstændigt.

Gamle loginoplysninger til one.com Mail slettes fra den aktive sides indstillinger,
næste gang en administrator åbner WordPress-administrationen, mens dette plugin er
aktivt. De kan stadig findes i sikkerhedskopier af databasen. Hvis en Microsoft-konto
tidligere har været tilsluttet, skal du afbryde eller tilbagekalde appens tilladelser
via Microsoft; gamle Microsoft-tokens i databasen bruges ikke længere af dette
plugin. Den gamle indbakke er ikke længere tilgængelig.
