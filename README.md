# embryo/bank

Knihovna pro komunikaci s bankou: stahování pohybů, oficiální výpisy a příkazy k platbě. Zatím jen Fio banka.

Navíc `QrPayment`: řetězec pro „QR Platbu“ podle standardu ČBA (SPD 1.0), např. na fakturu. Jen pole, která čtou všechny české banky; text velkými písmeny bez diakritiky, aby QR kód zůstal malý.

- Čisté PHP 8.3 bez frameworku a bez cizích balíčků (jen rozšíření `curl`, `dom`, `libxml`, `mbstring`).
- O databázi, uživatelích ani fakturách nic neví. To je věc aplikace, která ji používá.
- Vznikla v informačním systému Pilot, od 2026-11-28 se vyvíjí jen tady. Používají ji Pilot a BILLY.

## Použití v aplikaci

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/embryo-cz/embryo-bank" }],
"require": { "embryo/bank": "^1.0" }
```

Nová verze: změna a testy tady → tag (`v1.1.0` nová funkce, `v1.0.1` oprava, `v2.0.0` nekompatibilní změna) → v aplikaci `composer update embryo/bank`. Každá aplikace si sama určí, kdy novou verzi převezme.


## Pohyby

`FioClient::transactions(DateRange)` vrátí pohyby za období. Pohyb (`Transaction`) je unikátní podle `$id` (ID pohybu Fio), podle něj se deduplikuje. `Transaction::$columns` obsahuje všechny sloupce tak, jak je poslala banka, pod jejich názvy („ID pohybu“, „Objem“, „Typ“…), i ty, které knihovna nemapuje. Hodí se jako surový záznam.

Fio dovolí jeden dotaz za 30 s na token (`Throttle`). Data starší 90 dní vydá jen po odemčení historie v bankovnictví (`HistoryLocked`, odemčení platí 10 minut).

## Příkazy k platbě

`FioClient::submitPayments()` pošle příkazy jako jednu dávku ve Fio XML. Nic se nezaplatí, dokud dávku někdo nepotvrdí v bankovnictví.

- `DomesticPayment` je platba na český účet. Texty smí mít diakritiku. Prioritní platbu Fio zpoplatňuje. Okamžitou tuzemskou platbu API nezná: o rychlosti platby s dnešním datem rozhoduje banka.
- `SepaPayment` je Europlatba v eurech na IBAN. Texty jsou bez diakritiky a zpráva se rozdělí na tři řádky po 35 znacích. Okamžitá platba jde přes SEPA Instant (TIPS).
- Příkaz se zkontroluje celý už při vytvoření: částka, symboly, znaky, které Fio přijme, a délky. `FioText::clean()` z libovolného textu udělá takový, který Fio přijme.
- Výsledek `ImportResult` obsahuje stav, číslo dávky a hlášky k příkazům pod klíči volajícího.
- `PaymentRejected`: banka dávku odmítla celou.
- `PaymentOutcomeUnknown`: dávka do banky možná došla. **Nikdy ji samo neopakuj**, hrozí dvojí platba. Nejdřív je potřeba ověřit stav v bankovnictví.
- Sestavené XML testy ověřují proti schématům Fio (`tests/Fixtures/Fio/importIB.xsd`, `fio_xml_type.xsd`, `responseImport.xsd`).

## Testy

`composer install && vendor/bin/phpunit`
