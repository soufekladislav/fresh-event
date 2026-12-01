=== Fresh Event ===
Contributors: freshonline
Tags: woocommerce, events, tickets, registrations, start list
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 0.3.5
License: GPLv2 or later

Fresh Event rozšiřuje WooCommerce o frontendové vkládání eventů, registrace účastníků,
startovní listiny, provize organizátorů a unikátní QR vstupenky.

== Instalace ==

1. Ve WordPressu otevřete Pluginy > Instalace pluginů > Nahrát plugin.
2. Nahrajte ZIP Fresh Event a plugin aktivujte.
3. WooCommerce musí být aktivní.
4. Ve Fresh Event > Nastavení vyberte kořenovou produktovou kategorii pro eventy.
   Bez nastavení se plugin pokusí použít kategorii se slugem eventy.
5. Pokud se nové položky v klientské zóně nezobrazí, otevřete Nastavení > Trvalé odkazy
   a jednou klikněte na Uložit změny.

== Základní použití ==

Organizátor:

* Registrovaný uživatel může vložit první event na stránce se shortcode
  [fresh_event_submit]. Při vytvoření profilu získá roli Organizátor.
* Organizátor následně spravuje vlastní eventy v Můj účet > Moje eventy.
* V Moje eventy nejprve vytvoří jeden nebo více profilů organizátorů s názvem,
  krátkým popisem a logem. Profil se následně přiřazuje ke konkrétnímu eventu.
* Nový i upravený event se uloží jako WooCommerce produkt ve stavu Čeká na schválení.
* Krátký popis eventu se ukládá do WooCommerce Short description a propozice do
  hlavního Description.
* Frontendový formulář nabízí pouze nastavenou kategorii Eventy a její podkategorie.
* Organizátor může nahrát hlavní obrázek a více obrázků do galerie produktu.
* Organizátor vidí kapacitu, finance, účastníky a může stáhnout CSV startovní listinu.

Administrátor:

* Event otevře jako běžný WooCommerce produkt.
* V boxu Fresh Event zkontroluje termín, místo, kapacitu, organizátora a nastaví
  dohodnutou provizi platformy (procentní nebo pevnou za registraci).
* Zveřejněním produktu event schválí.
* Účastníci jsou dostupní také v WooCommerce > Účastníci eventů.

Zákazník:

* U produktu vybere počet míst a vyplní údaje každého účastníka.
* Event a běžné zboží mohou být v jedné standardní WooCommerce objednávce.
* Po zaplacení zůstává standardní WooCommerce e-mail beze změny a Fresh Event odešle
  druhý e-mail pouze s eventovými vstupenkami.
* Vstupenky jsou dostupné také v Můj účet > Moje vstupenky.
* Ticket obsahuje unikátní kód, QR ověření, stav a podklad nahraný organizátorem.
  Pomocí tlačítka Tisk / uložit jako PDF jej lze uložit do PDF z prohlížeče.

== E-maily ==

Texty, předměty, nadpisy, příjemce a aktivaci Fresh Event e-mailů lze upravit v:

WooCommerce > Nastavení > E-maily

Plugin přidává:

* Fresh Event – vstupenky
* Fresh Event – event ke schválení
* Fresh Event – stav eventu

== Startovní listina ==

Interní startovní listina je dostupná organizátorovi a administrátorovi. Veřejný seznam
lze povolit ve formuláři eventu a vložit na libovolnou stránku:

[fresh_event_start_list event_id="123"]

Veřejně se zobrazí pouze jméno účastníka a tým/klub.

Seznam budoucích eventů lze vložit shortcode:

[fresh_events limit="12"]

Kvůli kompatibilitě se starším pluginem fungují také [adrenaline_events]
a [adrenaline_my_tickets].

== Provize a Fresh Affiliate ==

Provize platformy je neveřejná a nastavuje ji pouze administrátor podle dohody
s organizátorem. Ukládá se její snímek do každé položky objednávky, aby pozdější změna
dohody nezměnila již vytvořené vyúčtování.

Výchozí základ affiliate provize u eventové položky je vždy pouze dohodnutá provize
platformy, nikoli celé startovné. Plugin podporuje integrační filtry:

* fresh_affiliate_commission_base_amount
* fresh_affiliate_order_item_commission_base
* fresh_affiliate_commission_base

Ve Fresh Affiliate je možné základ získat také přímo:

Fresh_Event_Commissions::get_affiliate_base_for_item( $order_item )

Výpočet používá cenu položky po slevách bez daně. Pevná provize se násobí
počtem registrací. Provize je vždy omezena maximálně cenou eventové položky.

== Přechod ze staršího Adrenaline Events ==

Při první aktivaci nebo aktualizaci plugin převede staré produktové údaje _aev_ do
nového formátu Fresh Event. Přenáší termíny, uzávěrku registrace, místo, mapu,
kapacitu, text tlačítka, prefix ticketu, obtížnost, délku a převýšení. Pokud starý
plugin již vystavil tickety, převedou se také do nové evidence a získají bezpečný
přístupový odkaz. Starý plugin Adrenaline Events má být před aktivací Fresh Event
deaktivovaný.

== Technické poznámky k verzi 0.1.1 ==

* Kompatibilita s WooCommerce HPOS je deklarovaná.
* Verze 0.1.1 používá klasický produktový formulář a klasický checkout. Checkout Blocks
  zatím nejsou označeny jako podporované.
* Jeden produkt představuje jeden typ registrace. Více tras, vln a cenových variant bude
  doplněno v další verzi.
* Plná refundace nebo zrušení objednávky zneplatní všechny její tickety. Částečná
  refundace jednotlivých účastníků zatím vyžaduje ruční kontrolu.
* Ticket je responzivní webová vstupenka s tiskovým výstupem do PDF; server negeneruje
  PDF přílohu, takže e-maily zůstávají malé a spolehlivé.

== Changelog ==

= 0.1.1 =
* Samostatné profily organizátorů v Moje eventy.
* Přiřazení profilu organizátora ke každému eventu.
* Krátký popis a propozice propojené s WooCommerce Short description/Description.
* Omezení frontendových kategorií na nastavenou větev Eventy.
* Hlavní obrázek a vícenásobná galerie produktu.
* Odkaz na mapu, veřejný grid eventů a kompatibilní staré shortcody.
* Migrace metadat ze staršího pluginu Adrenaline Events.

= 0.1.0 =
* První testovací verze.
* Frontendové vkládání a schvalování eventů.
* Role Organizátor a sekce Moje eventy.
* Registrace více samostatných účastníků v jedné objednávce.
* Startovní listiny a CSV export.
* Provize platformy a affiliate základ pouze z provize platformy.
* QR tickety, klientská zóna, odbavení a samostatný upravitelný e-mail.

== 0.2.0 ==
* Affiliate provize z eventu používá pouze provizi platformy jako základ.
* Nová tabulka a workflow vyúčtování organizátorů.
* Organizátor vidí dostupnou částku a může požádat o výplatu.
* Administrátor může žádost schválit, označit jako vyplacenou nebo zamítnout.
* Čekající a schválené žádosti rezervují částku proti dvojímu vyúčtování.


= 0.2.1 – integrační testovací vydání =
Koncepty, administrace eventů, oprava košíku a aktualizační klient.
Instalace: aktualizace stávajícího pluginu, beze změny názvu adresáře. Nejdříve ověřit na stagingu.


= 0.3.0 =
* Komunitní bezplatné veřejné akce a bezplatné registrace, placené schvalované akce.
* Týdenní opakování, dobrovolné ověřené kontakty, zájemci a potvrzování akce.
* Přehlednější výpis akcí a vkládání z komunity.


= 0.3.1 =
* Vlastní administrační přehled událostí mimo katalog 3 500 produktů.
* Filtrování termínů, kategorií, stavů, registrací; přímé akce pro organizátory.
* Sdružení eventů označených Fresh Event i produktů v kořenové kategorii Eventy.
* Přímá tvorba nových eventů v administraci (předvybrané zařazení jako event).


= 0.3.2 =
* Staré WooCommerce produkty v kategorii Eventy se zobrazují v samostatné administraci i bez data akce.
* Rozlišení nadcházejících, proběhlých, archivních bez termínu a rozpracovaných událostí; výchozí přehled zobrazuje vše.
* Filtr Neaktuální (proběhlé + archiv) a Archiv bez termínu.
* Alternativní historické slugs produktové kategorie Eventy při chybějícím explicitním nastavení.
* Bez mazání či automatických úprav původních produktů a jejich termínů.


= 0.3.3 =
* Oprava stylů shortcodu `[fresh_events]` v archivech WooCommerce produktových kategorií a Elementor šablonách.
* Kompaktní řádkové karty na desktopu, přehledné mobilní karty s fotografií a výrazným tlačítkem.
* Oddělené načítání CSS od skriptu formulářů, bez změny registračních dat.


= 0.3.4 =
* Karty: datum s dnem v týdnu na fotografii, označení vícedenní události, lokalita, kategorie, cena, detail.
* Organizátor: veřejná fotografie a odkaz na profil člena Fresh Community, bez zveřejnění neveřejných údajů.
* Kategorie generované ze skutečných podkategorií Eventy (WooCommerce), bez katalogových kategorií e-shopu.
* Filtr názvu/kategorie/data zajišťuje aktualizovaná šablona Elementor (dodávána samostatně).


= 0.3.5 =
* Funkční přehled `[fresh_event_browser]`: kategorie z WooCommerce, název/místo/organizátor, datum, tlačítko Filtrovat a průběžné lokální filtrování.
* Detail `[fresh_event_capacity]`: počet potvrzených účastníků podle záznamů, ne WooCommerce sklad.
* Detail `[fresh_event_facts]`, `[fresh_event_organizer]`, `[fresh_event_gallery]` a `[fresh_event_registration]` pro Elementor produktovou šablonu.
* Nativní registrační formulář WooCommerce namísto vlastního Elementor HTML POST skriptu.
* Ověření pořadí začátku a konce v adminu i frontend formuláři.
