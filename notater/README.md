# Notater

Notater er en fælles opslagstavle til lokale brugere i Plugin Controller.
Alle, der har adgang til Notater, kan se og oprette de samme tekstsedler.

## Kom i gang

1. Aktivér Plugin Controller og Notater.
2. Giv de ønskede brugere adgang til **Notater** under Plugin Controller → Local Access.
3. Åbn Notater fra app-launcheren på siden med `[plugin_controller_apps]`.
   Tavlen kan også indsættes direkte på en side med `[notater_board]`.
   I menuen øverst findes **Sådan bruger du tavlen** med en kort forklaring.
4. Vælg **Skriv et notat**, udfyld en overskrift og eventuelt indhold, og sæt det på tavlen.
5. Tryk på en seddel med indhold for at åbne den. Den kan lukkes med luk-knappen eller Escape.
6. Træk en seddel til en anden placering på tavlen. Placeringen gemmes fælles;
   andre ser ændringen, når de genindlæser tavlen. Med tastatur vælges
   **Flyt på tavlen**, og sedlen flyttes med piletasterne. Enter gemmer
   placeringen, og Escape annullerer. Hvis sedlen dækker mere end 10 % af
   den bagerste seddel, flyttes de sedler, der ligger i vejen, nedad.
   Den flyttede seddel ligger øverst, også efter genindlæsning.
   Placeringen tilpasses skærmens bredde, så overlap også begrænses på mobil.
7. Træk hvor som helst på sedlen til skraldespanden for at slette den uden bekræftelse.
   Sedlen krølles sammen og bevæger sig ind i skraldespanden, når sletningen
   er gennemført. Med tastatur bruges Tab til at vælge **Flyt til skraldespanden**
   på sedlen og derefter skraldespanden; Escape annullerer.
8. Tryk på skraldespanden for at se og gendanne slettede notater. De kan
   gendannes i 14 dage fra sletningen og fjernes derefter permanent.

Formularen åbnes i en popup, som bevæger sig ned på tavlen, når notatet er gemt.
Uden JavaScript vises formularen på siden, og sedlen vises efter genindlæsning.
Kun overskriften vises på tavlen; sedlens størrelse tilpasser sig overskriften.
Indholdet vises, når sedlen åbnes. En seddel uden indhold kan ikke åbnes.
Magneten løftes først væk, og derefter vokser og vender sedlen sig, så
indholdet på bagsiden vises. Når notatet lukkes, vendes sedlen tilbage, og
magneten sættes på igen. Hvis enheden er indstillet til reduceret
bevægelse, åbnes og lukkes den uden animation. Uden JavaScript kan notaterne
åbnes med **Vis indhold** direkte på tavlen.

Alle med adgang til tavlen kan som udgangspunkt slette notater, også tidligere
oprettede notater. Ved oprettelse kan man vælge **Lås**, så kun opretteren kan
slette eller gendanne notatet. Alle med adgang kan læse og flytte det.
Flytning, sletning og gendannelse kræver JavaScript. Udløbne notater ryddes op
automatisk via WordPress' planlagte opgaver og ved åbning af skraldespanden;
planlagte opgaver kræver aktivitet på webstedet eller en ekstern cronopsætning.
For at gemme flere flyttede sedler samlet kræver flytning en InnoDB- eller
XtraDB-tabel. Hvis en anden bruger ændrer tavlen samtidig, skal siden genindlæses.

Overskriften kan indeholde op til 120 tegn og indholdet op til 1000 tegn.
Tidligere notater får overskriften **Ældre notat**; deres tekst er bevaret i
indholdet. Sedlerne gemmes i WordPress-databasen
og bevares, når pluginet deaktiveres. Notater kan endnu ikke redigeres.

## Automatiske kalendernotater

Med Plugin Controller 1.0.9 og One Calendar aktive vises én automatisk seddel
pr. kalenderbegivenhed i de næste syv kalenderdage inklusive i dag. Afsluttede
begivenheder forsvinder; gentagne begivenheder vises enkeltvis. Sedlerne
hentes på ny, når tavlen åbnes, og viser startdatoen forrest i overskriften
(fx `27/1 - Aftale`). Sedlen viser også start, slut og eventuelt sted.
De vises kun for brugere med adgang til både Notater og den valgte kalenderkonto.
Hvis kalenderen ikke kan hentes, vises en fejl i stedet for et tomt overblik.

Under **Vejrindstillinger** i menuen kan hver bruger vælge dagsvejr fra DMI for
Bagsværd, Marielyst på Falster eller begge steder. Ingen vejrnotater vises som
standard. Vejret vises som en automatisk seddel med stednavnet i overskriften,
fx **Bagsværd – dagens vejr**, og vejrdata på forsiden og
temperatur, skydække, nedbør, vindstød, sted og kilde på bagsiden. Vejrdata
cachet i 30 minutter og er finkornet pr. bruger.

Kalendersedlerne kan flyttes på samme måde som andre sedler, og placeringen er
fælles. De kan ikke slettes fra tavlen; de følger kalenderen automatisk. Kun
pseudonyme identifikatorer og placeringer gemmes i Notaters database, ikke
kalenderindholdet. Placeringerne bevares også efter begivenhedens afslutning.
Flytning kræver, at begge Notaters databasetabeller understøtter InnoDB eller
XtraDB, og at kalenderen kan hentes, så ændringer fra andre brugere opdages.
Som for kalenderen skal sidecache, CDN og proxy omgå tavlens side, launcheren
og appruterne; ryd tidligere cachede kopier.
