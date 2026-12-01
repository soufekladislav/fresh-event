# Fresh Event 0.3.0 – komunitní akce a kalendář

Implementace podle zadání Adrenaline Race ze dne 2026-12-01.

## Základní režimy

Frontend uživateli nabízí Bezplatná nebo Placená. Bezplatná má volby Veřejná, bez přihlášení a limitu / S přihlášením účastníků (limit je nepovinný).

- Bezplatná veřejná: publikace ihned, žádná pokladna, žádné objednávky, tickety ani inventář; návštěvník přijde přímo. Dobrovolný odběr e-mailových informací o změnách události.
- Bezplatná s přihlášením: publikace ihned, stávající WooCommerce produkt za 0 Kč, registrační formulář, evidence účastníků, případně omezení kapacity.
- Placená: koncept, případně odeslání ke schválení; po schválení standardní WooCommerce registrace, platba, vstupenka, QR, provize.

Stávající produkty bez metadata _fresh_event_participation se interpretují podle ceny: 0 Kč = registrovaná bezplatná, vyšší cena = placená. Neprovádí se hromadná migrace nebo mazání starých dat.

## Publikování komunitou

Všichni přihlášení členové s povoleným členstvím ve Fresh Community mají přístup k vytvoření eventu. Soukromá viditelnost komunitní vizitky už není překážkou. Při prvním vložení se může vytvořit osobní organizátorský profil automaticky. Autor může upravovat vlastní publikované bezplatné akce; publikované placené mění administrátor. Změnu režimu účasti publikované akce neprovádí běžný člen.

## Předběžný zájem

Volba Zjišťujeme zájem u bezplatných akcí dočasně nahradí registraci formulářem Mám zájem. Ten nezaručuje rezervaci místa. Po potvrzení e-mailu se zájemce započítá. Organizátor po dosažení zadaného počtu zájemců může termín potvrdit, nebo akci zrušit. Administrátor může potvrdit i dříve. Při potvrzení události s registrací musí zájemci dokončit nulovou objednávku; samotný zájem není potvrzená účast.

Zrušení odesílá upozornění ověřeným zájemcům a přihlášeným účastníkům. Vrácení uhrazených částek je stále samostatným procesem WooCommerce. Nevytváří se automatická refundace.

## Dobrovolné e-mailové kontakty

Nová tabulka wp_fresh_event_interests (skutečný prefix dle instalace) uchovává e-mail, ID eventu, účel (event_info, interest, future_events), ověřovací hash, stav a časy. Přihlašovací odkazy mají platnost 72 hodin. Checkbox k budoucím akcím je nepovinný a nezávislý na provozním upozornění. Bez ověření e-mailu se kontakt nezapočítá. Odhlášení má podepsaný odkaz. Antispam: honeypot, nonce, limit 8 podání za hodinu/IP (hash v transientu).

Provozní upozornění se nesmí automaticky stát marketingovým kontaktem. Doplňte odpovídající informace do zásad ochrany osobních údajů webu a interního retenčního plánu.

## Opakované události

První dodaná varianta podporuje týdenní opakování do zadaného data. Generují se jednotlivé produkty WooCommerce pro následujících osm týdnů; každá instance má vlastní cenu, registrace, kapacitu, vstupenky, termín a možnost zrušení. Nové instance přibývají přes denní WP-Cron. Opakování spravuje parent event, generované výskyty lze samostatně upravovat v administraci.

Výjimky (YYYY-MM-DD oddělené čárkou) zamezí vytvoření nového výskytu. Už vytvořené termíny je nutné individuálně zrušit; jejich objednávky se nikdy nesmažou. Při změnách série se nevynucuje přepsání existujících eventů s rezervacemi. Pokud WP-Cron nefunguje, automatické prodlužování termínů se zastaví.

## Zobrazení

Shortcode [fresh_events limit="12"] a jeho alias [adrenaline_events] nadále fungují. Karty ukazují datum, místo, organizátora, režim a stav akce, cenu (nebo Zdarma) a akčně orientované tlačítko. Výpis zahrnuje nejbližší výskyty opakovaných akcí. Detail produktu ukazuje odpovídající režim účasti, případně formulář e-mailů / předběžného zájmu.

## Předprodukční testovací scénáře

1. Aktualizovat plugin na stagingu (ZIP přes existující adresář) s DB backupem; zkontrolovat fresh_event_db_version = 0.3.0 a tabulku zájemců.
2. Člen komunity bez organizátorského profilu založí veřejný běh. Event se publikuje bez čekání a nejde přidat do WooCommerce košíku ani přes přímou URL.
3. Člen založí bezplatný výlet s registrací, limit 4; dokončit 0 Kč objednávku jako host, otestovat čtvrtou/pátou registraci.
4. Bezplatná registrovaná akce bez limitu 0 nesmí vypadat jako vyprodaná.
5. Placený event skončí v konceptu / schvalování, nikoli v publikaci. Admin schválí; registrace, platba, QR, kapacita, provize a refundace fungují jako ve 0.2.1.
6. Vytvořit týdenní běh, ověřit jednotlivé termíny, bez duplicit při opakovaném spuštění synchronizace, oddělenou kapacitu a vynechání dat. Otestovat výjimku již vytvořeného termínu – nesmí automaticky zmizet.
7. Přihlásit e-mail k veřejné akci, potvrdit odkaz, ověřit samostatný souhlas k marketingu a odhlášení.
8. Vytvořit akci Zjišťujeme zájem, nasbírat e-maily; ověřené se započítají, neověřené nikoli. Po dosažení minima organizátor potvrdí. Následně dokončit skutečnou registraci, není-li akce veřejná.
9. Zrušit termín a ověřit zprávu zájemcům a přihlášeným účastníkům; nic automaticky nerefundovat.
10. Otestovat neautorizovaného hosta, soukromý komunitní profil, cizí ID eventu, CSRF, opakované odeslání e-mailu, mobilní vzhled, WooCommerce a produkční e-mailovou doručitelnost.

## Nasazení

Verze je připravena ve feature branch pro kontrolu PR, nikoli nasazená. CI ověří syntaxi PHP a JS. Integraci s instalovaným WP / Woo / Community / Affiliate, SMTP, WP-Cron a skutečné e-maily je nutné ověřit na stagingu před sloučením a produkcí.

## Známá omezení

- Opakování nyní týdně; měsíční a nepravidelná vícedenní série nejsou dodané.
- Předběžní zájemci nejsou automaticky převedeni na registrace ani nemají rezervovanou kapacitu.
- Auto-zrušení při nedostatku zájemců není zapnuté: o konání rozhoduje organizátor.
- Nástroj nevytváří nové produkty e-shopu s doporučenou výbavou ani nepřidává konkrétní partnerské termíny bez jejich ověření.
