# Fresh Event 0.3.5 – Elementor archiv a detail

## Proč předchozí verze nefungovala
- Elementor archiv měl `<select>` kategorií naplňovaný až JavaScriptem ze zobrazených `.fresh-event-card`; bez spuštění skriptu zůstával prázdný, bez serverového filtrování.
- Šablona detailu používala widget `woocommerce-product-stock`, který ukazuje zásoby produktu, ne počet potvrzených účastníků.
- Organizátor byl vykreslován pouze na WooCommerce hooku `woocommerce_single_product_summary`, který vlastní Elementor produktová šablona nevolala.
- Ručně vytvořený HTML registrační formulář cíloval CSS ID `.elementor-element-160566ae`, ale ve skutečnosti měl Elementor registrační button `62c24c19`, takže předání účastníků do košíku nebylo spolehlivé.
- Dynamický Elementor gallery widget mohl mít prázdný výstup, přestože produkt má hlavní fotografii.
- Starší produkt Milešovka má podle screenshotu konec 20.09.2026 před začátkem 16.12.2026. Data v DB se nemění automaticky, pouze se odmítne nově zadávaná nesprávná kombinace.

## Shortcody určené pro Elementor
| Umístění | Shortcode | Co dělá |
| --- | --- | --- |
| Archiv událostí | `[fresh_event_browser limit="100"]` | Filtr názvu, místa, organizátora, kategorií Woo product_cat a dne; kombinace instantního JS a serverového GET tlačítka Filtrovat |
| Detail události | `[fresh_event_gallery]` | Hlavní fotografie + všechny další unikátní fotografie produktové galerie |
| Detail události | `[fresh_event_capacity]` | Počet potvrzených registrací z `fresh_event_attendees`, režim veřejné/bezplatné akce, nikoli sklad |
| Detail události | `[fresh_event_facts]` | Start, volitelný konec, lokalita/mapa; neplatný konec se nezobrazí návštěvníkům |
| Detail události | `[fresh_event_organizer]` | Veřejné jméno/fotografie/URL skutečného člena Fresh Community, avatary kruhové |
| Detail události | `[fresh_event_registration]` | Nativní WooCommerce registrační formulář a existující Fresh Event pravidla košíku a ticketů |

## Základní postup nasazení
1. Instalovat ZIP 0.3.5. WordPress aktualizační kontrola používá server www.freshcrackers.cz, nikoliv soubory v GitHubu.
2. V administraci Fresh Event > Nastavení ověřit správnou nadřazenou WooCommerce kategorii **Eventy / Přehled událostí**. Filtr zobrazuje podkategorie pouze z této větve.
3. Do Elementor Product Archive importovat/aktualizovat šablonu `AR-eventy-UX-2026-v3.json` a zajistit, že ve výpisu je pouze `[fresh_event_browser limit="100"]` bez starého JS filtru.
4. Do Elementor Single Product pro eventy importovat `AR-udalost-detail-2026-v2.json` a odstranit starý WooCommerce stock widget, vlastní HTML formulář a dynamický gallery tag.
5. Obnovit CSS Elementor, vymazat LiteSpeed Cache.
6. Ověřit volby kategorie Chůze / Vícedenní výlety, zadání textu a konkrétního dne, Filtrovat, reset, výsledky bez JS, mobil/desktop.
7. Ověřit na testovací objednávce vyplnění údajů účastníka v nativním Woo formuláři, kontrolu počtu osob, vytvoření objednávky a vystavení QR ticketu.
8. Na skutečném produktu opravit chybný end-date; aktualizace záměrně nemění historické termíny.

## Důležité nuance
- Počet potvrzených registrací je stav z DB `fresh_event_attendees.status='paid'`, ne odvození ze skladových zásob. Při objednávkách čekajících na platbu se počty do potvrzení nezvyšují.
- U počtu účastníků bez limitu se vypíše počet potvrzených registrací bez maxima; u veřejné akce se vypíše „bez registrace“.
- WordPress Full Page Cache (LiteSpeed) může po registraci krátkodobě zobrazovat zastaralý souhrn, dokud není detail promazán; ověřit nastavení cache. Pro plně živé počty lze přidat AJAX v další fázi.
- Na veřejném výpisu se komunitní profil organizátora ukazuje jen tehdy, když je profil opravdu veřejný a účet je aktivním členem komunity. Soukromá fotografie se nezveřejňuje.
- Instantní JS filtr pracuje nad právě načtenými akcemi (limit max. 100). Tlačítko **Filtrovat** ale dělá skutečný serverový dotaz přes WP_Query a umí vrátit i události mimo prvních 100.
- Native WC form respects standard WooCommerce single product hooks, including `woocommerce_before_add_to_cart_button` and Fresh Event attendee validation.

## Připravené testy
- `php tests/test-event-ui-035.php`: vykreslené kategorie, HTML data filtru, počty, native Woo form.
- `php tests/test-event-ux.php`: filtr taxonomy Eventy a soukromí organizátora.
- Ostatní existující isolated tests, PHP syntax a Node JS syntax; GitHub workflow generuje ZIP 0.3.5 a SHA-256 manifest.

## Otevřená provozní rizika
- Zatím neproběhl test se skutečnou databází WooCommerce/Fresh Community ani placený checkout na živém webu.
- Oprávnění a role historických pluginů jsou jiná úloha; do DB a rolí tato verze nezasahuje.