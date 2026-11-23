# Julekalender Quiz

Et eksempel på en daglig julequiz, der bruger **Plugin Controller** til sin
administrationsside.

## Brug

1. Aktivér `Plugin Controller` og `Julekalender Quiz`.
2. Gå til **Plugin Controller → Local Access**, opret en lokal bruger, og giv
   brugeren adgang til **Julekalender Quiz**.
3. Indsæt `[julekalender_quiz]` på en side. Brugeren skal logge ind via den
   fælles Local Access-formular, før quizzen vises.
4. Gå til **Plugin Controller → Julekalender Quiz** og vælg eventuelt
   **Eksempel 1**, så eksemplet kan vises uden for december.
5. Når du tester igen, kan du klikke på **Nulstil testsvar**. Kun
   eksempelbesvarelser og testpoint nulstilles. **Nulstil alle svar** sletter
   både testsvar og rigtige svar og point.

Ved første deltagelse skal brugeren acceptere at indgå i stillingen. Efter et
svar vises stillingen på quizsiden, hvor deltagere kan se hinandens samlede
point og antal besvarede spørgsmål. Når dagens spørgsmål allerede er besvaret,
kan brugeren også åbne stillingen via linket **Se stillingen** under spørgsmålet.
Snefnugget øverst i quizzen åbner en menu med links til introduktionen,
stillingen og oplysninger om quizzen og Plugin Controller, også før dagens
låge åbnes.
Der oprettes ikke længere en særskilt WordPress-side til stillingen. Den
tidligere registrerede stillingsside flyttes til papirkurven, og den gamle
shortcode `[julequiz_stilling]` understøttes ikke længere. Hvis siden ikke kan
flyttes automatisk, vises en fejl til administratoren.

Samtykket gemmes pr. lokal bruger. Nulstilling af svar ændrer ikke samtykket,
så samme tester kan svare igen med det samme.

## Android-app

Julekalender Quiz registreres som en PWA via Plugin Controller. På en Android-telefon
åbnes den publicerede quizside med `[julekalender_quiz]`, eller quizzen vælges
på siden med `[plugin_controller_apps]`. Vælg derefter **Installer app** eller
**Føj til startskærm** i Chrome. Den installerede app åbner quizzen direkte.
Stillingen vises på quizsiden, så navigationen bliver i appen.

Webstedet skal kunne nås fra telefonen og bruge HTTPS for at kunne installeres;
en lokal adresse som `plugin-test.local` på udviklingscomputeren er normalt ikke
tilgængelig eller sikker på telefonen. Appen kræver internetforbindelse. Lokalt
login og adgang til Julekalender Quiz fungerer på samme måde som i browseren.

Plugin Controller kan også være den fælles startside. Opret én WordPress-side
med `[plugin_controller_apps]`. Herfra kan brugeren åbne Julekalender Quiz og
andre plugins, som brugeren har fået adgang til, uden en separat WordPress-side
for hvert plugin. Linket **Gå til dagens spørgsmål** på stillingssiden virker
både med en selvstændig quizside og med den fælles app-startside.

Quizzen indeholder 24 spørgsmål om geografi og juletraditioner, ét til hver dag
fra den 1. til den 24. december. Spørgsmål og svar vises ikke på
administrationssiden. Ved overgangen til den nye spørgsmålsserie slettes de
gamle svar og point én gang; samtykke og øvrige indstillinger bevares.
De tre eksempelspørgsmål er forskellige fra de 24 dagsspørgsmål. Eksempelsvar
og testpoint gemmes separat og vises i en særskilt teststilling. Et valgt
eksempel vises for alle deltagere, så vælg **Brug dagens dato** efter testen.
Svar afgivet i eksempeltilstand før denne adskillelse blev indført, blev gemt
som almindelige svar og kan ikke automatisk skelnes fra rigtige besvarelser.
Brug om nødvendigt **Nulstil alle svar**, før den rigtige quiz begynder.

Hver lokal bruger kan kun svare én gang på hvert dagsnummer. Svarene gemmes
separat pr. lokal bruger.

Intro-teksten i indstillingerne vises på en velkomstside før quizzen.
Hver lokal bruger kan vælge ikke at få vist introduktionen automatisk igen;
valget følger brugeren på tværs af enheder. Menupunktet **Vis introduktion** åbner
den igen, hvor brugeren også kan slå automatisk visning til.
Hvis intro-teksten er tom, vises hverken introduktionssiden eller linket.
Nye quizindstillinger får en dansk standardintro. Eksisterende tekster bevares;
administratoren kan vælge **Gendan standardintro** på quizindstillingssiden for
at erstatte den nuværende tekst med standardteksten. Teksten kan derefter
redigeres eller tømmes.
