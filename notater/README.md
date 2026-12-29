# Notater

Notater er en fælles køleskabstavle til lokale brugere i Plugin Controller.
Alle, der har adgang til Notater, kan se og oprette de samme tekstsedler.

## Kom i gang

1. Aktivér Plugin Controller og Notater.
2. Giv de ønskede brugere adgang til **Notater** under Plugin Controller → Local Access.
3. Åbn Notater fra app-launcheren på siden med `[plugin_controller_apps]`.
   Tavlen kan også indsættes direkte på en side med `[notater_board]`.
4. Vælg **Skriv et notat**, udfyld en overskrift og eventuelt indhold, og sæt det på tavlen.
5. Tryk på en seddel med indhold for at åbne den. Den kan lukkes med luk-knappen eller Escape.

Formularen åbnes i en popup, som bevæger sig ned på tavlen, når notatet er gemt.
Uden JavaScript vises formularen på siden, og sedlen vises efter genindlæsning.
Kun overskriften vises på tavlen; sedlens størrelse tilpasser sig overskriften.
Indholdet vises, når sedlen åbnes. En seddel uden indhold kan ikke åbnes.
Magneten løftes først væk, og derefter vokser og vender sedlen sig, så
indholdet på bagsiden vises. Når notatet lukkes, vendes sedlen tilbage, og
magneten sættes på igen. Hvis enheden er indstillet til reduceret
bevægelse, åbnes og lukkes den uden animation. Uden JavaScript kan notaterne
åbnes med **Vis indhold** direkte på tavlen.

Overskriften kan indeholde op til 120 tegn og indholdet op til 1000 tegn.
Tidligere notater får overskriften **Ældre notat**; deres tekst er bevaret i
indholdet. Sedlerne gemmes i WordPress-databasen
og bevares, når pluginet deaktiveres. I denne første version kan notater ikke
redigeres eller slettes fra tavlen. Der hentes ikke data fra andre plugins eller
eksterne tjenester.
