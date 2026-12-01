# Fresh Event 0.3.1 – nová správa událostí

## Problém
Původní správa se míchala do WooCommerce Produkty (cca 3 500 položek). Založení události z frontendu bylo odkazováno na účetní endpoint, který může být na konkrétním webu nefunkční.

## Oprava
- Nová horní položka ve WordPress administraci: Fresh Event.
- Přehled událostí: název, skutečný termín, místo, organizátor, režim účasti, stav, cena a akce (upravit/zobrazit/účastníci).
- Zdrojem je stávající produktový katalog: `_fresh_event_enabled = yes` plus produkty spadající do nastavené nadřazené kategorie Eventy včetně podkategorií; nevznikají duplicity ani nový typ příspěvku.
- Filtr termínu budoucí/minulé/všechny, kategorii, režim účasti, stav, vyhledávání a směr řazení. Stránkování po 30 řádcích.
- V záložkách Fresh Event jsou Účastníci a Nastavení. Odkazy do WooCommerce na starých místech se nezobrazují dvakrát.
- Tlačítko Nová událost otevře editor nového WooCommerce produktu s předvybranou volbou Tento produkt je event; katalog Woo zůstává jediným zdrojem.

## Frontend
Plugin již má shortcody:
- `[fresh_event_submit]` – vložení nové akce do stránky.
- `[fresh_events limit="100"]` – veřejný chronologický seznam.

Na stránce https://adrenalinerace.eu/pridat-udalost/ je nutné v Elementoru odstranit staré skriptové přesměrování na /muj-ucet/moje-eventy/?event_action=new a vložit widget Shortcode s `[fresh_event_submit]`. Umožňuje zadání na stránce přímo; zobrazení přihlášení řeší shortcode. Toto je změna obsahu webu, není součástí tohoto ZIPu.

## Nutné kontroly
1. Před nasazením záloha databáze; ověřit PHP syntax GitHub Actions.
2. Fresh Event > Přehled událostí: zobrazit produkty z podkategorií Eventy i eventy vytvořené frontendem.
3. Filtry budoucí/minulé, koncepty, čekající, stav zrušeno; počet stránek, prázdný výsledek, odkazy Upravit/Zobrazit/Účastníci.
4. Nová událost: označení eventu předvybrané, vytvoření WooCommerce produktu, napojení na event metadata.
5. Ověřit původní eventy, jejich WooCommerce objednávky, tickety, ceny a kalendář.
6. Elementor /pridat-udalost/: odstranit přesměrování, vložit `[fresh_event_submit]`, přihlásit se jako člen komunity, vložit bezplatnou akci.

## Nesouvisející problémy
- V administraci Stránky chybí „Koš“ – není prokázána příčina v Fresh Event nebo Fresh Core. Může být nastavení práv uživatele či jiného pluginu.
- Sloupec Název v administraci Příspěvky je úzký – není prokázána příčina ve Fresh Core, který přidává styly pouze do vlastních administračních obrazovek. Prověřit zejména množství a šířku SEO sloupců a jiná rozšíření WP Admin.