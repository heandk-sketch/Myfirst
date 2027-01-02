# Plugin Controller

Plugin Controller tilbyder en fælles admin-menu, hvor andre plugins frivilligt kan registrere deres administrationssider og indstillinger. Eksisterende plugins ændres ikke automatisk.

## Egen admin-side

Kald API'et efter Plugin Controller er indlæst, eksempelvis fra et `plugins_loaded`-callback med en senere prioritet:

```php
add_action(
	'plugins_loaded',
	static function () {
		pc_register_admin_page(
			array(
				'slug'       => 'my-plugin-tools',
				'title'      => __( 'My Plugin', 'my-plugin' ),
				'capability' => 'manage_options',
				'callback'   => 'my_plugin_render_admin_page',
			)
		);
	},
	20
);
```

## Indstillingsside

Indstillingssider bruger WordPress Settings API. Den oprettede option gemmes som en array under `option_name`. Felttyperne `text`, `textarea`, `checkbox` og `select` valideres og escapes af controlleren:

```php
add_action(
	'plugins_loaded',
	static function () {
		pc_register_settings_page(
			array(
				'slug'        => 'my-plugin-settings',
				'title'       => __( 'My Plugin Settings', 'my-plugin' ),
				'option_name' => 'my_plugin_settings',
				'fields'      => array(
					array(
						'id'    => 'welcome_text',
						'label' => __( 'Welcome text', 'my-plugin' ),
						'type'  => 'text',
					),
					array(
						'id'      => 'layout',
						'label'   => __( 'Layout', 'my-plugin' ),
						'type'    => 'select',
						'options' => array(
							'compact' => __( 'Compact', 'my-plugin' ),
							'wide'    => __( 'Wide', 'my-plugin' ),
						),
					),
				),
			)
		);
	},
	20
);
```

API-funktionerne returnerer `true` ved registrering og `false` med en WordPress-doing-it-wrong-notice ved ugyldige eller duplikerede argumenter. Siderne ligger under **Plugin Controller** og bruger som standard `manage_options`. Den fælles topmenu er administratorbegrænset, så registrerede sider er kun tilgængelige for brugere, der også kan tilgå denne menu.

Plugin Controller er ikke en dependency, før et plugin selv kalder API'et. Tjek `function_exists( 'pc_register_admin_page' )` eller `function_exists( 'pc_register_settings_page' )`, hvis integrationen også skal fungere uden Plugin Controller aktivt.

## Fælles lokal adgang

Plugin Controller har en **Local Access**-side, hvor administratorer kan konfigurere op til fire WordPress-brugere med separate lokale adgangskoder. Adgangskoder gemmes som WordPress-hashes; vellykket login opretter en underskrevet, HTTP-only cookie, som udløber efter 14 dage.

Ved opdatering til denne sessionsbeskyttelse skal alle lokale brugere logge ind
igen. Når en lokal adgangskode ændres, ugyldiggøres alle eksisterende lokale
sessioner for brugeren. Almindeligt logout fjerner kun cookien på den aktuelle
enhed; skift adgangskoden, hvis en anden enhed er mistet eller kompromitteret.

Nye og ændrede lokale adgangskoder skal indeholde mindst 15 tegn og højst 4096 bytes og må ikke begynde eller slutte med mellemrum. Eksisterende adgangskoder virker fortsat, indtil de ændres. Efter fem mislykkede forsøg inden for 15 minutter låses den valgte lokale bruger i 15 minutter, også på tværs af IP-adresser. Et vellykket login nulstiller tælleren. Låsen gælder kun lokalt login og kan med vilje udløses af andre. Beskyttelsen kræver, at databasen understøtter MySQL/MariaDB `GET_LOCK` og `RELEASE_LOCK`; hvis låsen ikke kan opnås, afvises login.

Hver bruger kan tildeles adgang til bestemte plugins under **Plugin access**. Plugins registrerer sig med `pc_register_access_plugin( 'slug', 'Titel', 'plugin_shortcode' )` (fx fra `plugins_loaded` med prioritet 20) og tjekker adgang med `pc_local_user_can_access( 'slug' )`. Brugere har som standard ikke adgang til nogen plugins, før en administrator har valgt dem.

## Levende notater fra apps

Et plugin kan registrere en kilde med `pc_register_note_provider( $slug, $label,
$callback )`, hvor slug er pluginets adgangsnøgle. Callbacken returnerer en
liste med `id`, `title` og `content` som strenge eller `WP_Error` ved fejl.
Kalenderbegivenheder kan desuden angive `event_start` som et Unix-tidsstempel
(heltal), så tavlen kan sortere dem kronologisk.
En kilde kan også angive `background_color` som en sekscifret hex-farve, f.eks.
`#123456`. Ugyldige farver afvises som en fejl fra kilden.
ID skal være stabilt og entydigt inden for kilden. Controlleren kalder kun kilder,
som den aktuelle lokale bruger har adgang til; kilden skal selv kontrollere
eventuelle yderligere rettigheder, før den henter data.

En tavle kan kalde `pc_get_live_notes()`, som returnerer `notes` med pseudonyme
nøgler og `errors` med fejlmeddelelser. Tavlen skal selv kontrollere brugerens
adgang til tavlen og escape indholdet. Notaterne hentes ved hver visning og lagres
ikke af controlleren. Kilderne virker også, når en tavle ikke er installeret.

Abonnementer på automatiske notater gemmes pr. lokal bruger med
`pc_set_note_subscription( $key, $enabled )` og læses af kilden med
`pc_has_note_subscription( $key )`. Tavlen skal tjekke nonce og adgang, før den
gemmer. Valg med flere muligheder gemmes på samme måde med
`pc_set_note_preference( $key, $value )` og `pc_get_note_preference( $key )`.

## Fælles app-launcher

Opret én WordPress-side med shortcode `[plugin_controller_apps]`. Den lokale
bruger får vist links til de registrerede plugins, som brugeren har adgang til.
Når et link åbnes, viser Plugin Controller pluginets registrerede shortcode på
samme side. Der skal derfor ikke oprettes en ny WordPress-side for hvert plugin.
Alle valgte apps har en menuknap øverst til højre. Menupunktet **Tilbage til
dine apps** vises i browseren, men skjules i installeret standalone-visning.
**Om appen** vises i begge tilfælde og viser navn, version, udvikler og
beskrivelse for appen og Plugin Controller uden en separat WordPress-side.

### Appmenu

Et registreret plugin kan tilføje sine egne links og vælge et andet ikon og
menunavn. Menufunktionen kaldes for hver visning og skal returnere links med
`label` og `url`. Uden en registrering bruges standardikonet `☰`.

```php
pc_register_app_menu(
	'my-plugin',
	static function (): array {
		return array(
			array( 'label' => __( 'Hjælp', 'my-plugin' ), 'url' => home_url( '/hjaelp/' ) ),
		);
	},
	'☰',
	__( 'Appmenu', 'my-plugin' )
);
```

Registrér menuen efter `pc_register_access_plugin()`. Plugin Controller tilføjer
selv linket til app-launcheren. Menuen virker uden JavaScript. På en separat
side, der bruger pluginets shortcode uden launcheren, kan pluginet bruge
`pc_render_app_menu()` direkte:

```php
echo pc_render_app_menu(
	array(
		array( 'label' => __( 'Indstillinger', 'my-plugin' ), 'url' => $settings_url ),
		array( 'label' => __( 'Hjælp', 'my-plugin' ), 'url' => $help_url ),
	),
	'☰',
	__( 'Appmenu', 'my-plugin' )
);
```

Pluginet placerer menuen i sit eget layout og kan tilpasse udseendet med
CSS-klasserne `pc-app-menu__toggle` og `pc-app-menu__links`. Menuen styrer ikke
adgangen til siderne; de enkelte plugins skal fortsat håndhæve deres egen
adgangskontrol.

Et frontend-plugin registrerer sig sådan:

```php
pc_register_access_plugin(
	'my-plugin',
	__( 'My Plugin', 'my-plugin' ),
	'my_plugin_shortcode',
	array(
		'192' => MY_PLUGIN_URL . 'assets/icon-192.png',
		'512' => MY_PLUGIN_URL . 'assets/icon-512.png',
	),
	MY_PLUGIN_FILE
);
```

Shortcoden skal være registreret med `add_shortcode()`. Pluginets egen
adgangskontrol bør stadig være aktiv, så pluginet også er beskyttet, hvis det
senere indsættes direkte på en anden side.
Det valgfrie femte argument er stien til pluginets hovedfil, så oplysningerne
til **Om appen** læses fra WordPress-pluginheaderen. Uden den vises appens navn
og en besked om, at de øvrige oplysninger ikke er tilgængelige.

Ikonerne er valgfrie. Hvis de angives, bruger app-launcheren dem også som
præsentationsbilleder på hjemmesiden. De samme filer kan derfor bruges til
Android/PWA-installationen og web-launcheren.

Frontend-plugins kan bruge `pc_get_local_access_user_id()` (returnerer `0`, hvis der ikke er et gyldigt lokalt login) og `pc_render_local_access_form()` til loginformularen. Formularen håndterer selv login via nonce-beskyttede POST-forespørgsler. Den fælles app-menu viser automatisk en nonce-beskyttet **Log ud**-knap for indloggede brugere. Shortcode-beskyttede data bør kun vises, når bruger-ID'et er større end nul.

## Installerbare apps (PWA)

Plugins, der skal kunne installeres som app på en telefon, registrerer sig med `pc_register_pwa()` (fx fra `plugins_loaded` med prioritet 20):

```php
pc_register_pwa(
	array(
		'slug'        => 'min-app',
		'name'        => 'Min App',
		'short_name'  => 'App',
		'shortcode'   => 'min_app_shortcode',
		'theme_color' => '#1a7f37',
		'icon_192'    => MIN_APP_URL . 'icon-192.png',
		'icon_512'    => MIN_APP_URL . 'icon-512.png',
	)
);
```

Hver side udskriver kun ét manifest og én service worker: den for den app, hvis shortcode ligger på siden, eller den valgte app på en side med `[plugin_controller_apps]`. Med pæne permalinks får installerbare apps i launcheren hver sin adresse under `/pc-app/` og hvert sit scope. Den gamle adresse med `pc_app` og appens hidtidige manifest-id virker fortsat. Andre PWA-plugins' hooks fjernes på siden (filteret `pc_pwa_conflicting_hooks` styrer listen; GolfScore er med som standard).

Separate app-scopes kræver pæne permalinks og en webserver, der sender ukendte stier videre til WordPress. Med almindelige query-permalinks bruges de hidtidige launcheradresser; her kan Android stadig opfatte apps som allerede installeret.

Plugin Controller viser en advarsel i WordPress-admin og i den lokale loginformular, hvis hjemmesidens eller WordPress' adresse ikke bruger HTTPS, eller hvis den aktuelle forbindelse ikke registreres som sikker. Advarslen indeholder et link til HTTPS, som kræver, at serveren understøtter HTTPS. PWA-funktioner og sikre login-cookies kræver korrekt HTTPS-konfiguration.

Tidligere installerede Android-apps kan beholde deres gamle, bredere scope, indtil Chrome har opdateret dem. Hvis Julequiz tidligere er installeret med scope for hele webstedet og blokerer andre apps, kan den afinstalleres og geninstalleres fra sin nye launcheradresse efter opdateringen. Tjek først, at eventuelle data, der kun er gemt på enheden, er sikkerhedskopieret.
