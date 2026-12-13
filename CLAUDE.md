# Kalendarz mechanika (mechanic-calendar-lite)

Aplikacja PHP 8.2 + MariaDB, uruchamiana w Dockerze (kontenery `moto_app`, `db_moto`). Interfejs po polsku.

## Sprawdzanie zmian (PHP nie ma w powłoce na hoście)

- Składnia PHP: `MSYS_NO_PATHCONV=1 docker exec -w /var/www/html moto_app php -l <plik>` (ścieżka względem katalogu aplikacji).
- Składnia JS: `node --check <plik>`.
- Prawdziwy błąd, gdy aplikacja pokazuje tylko ogólny komunikat („Nie udało się zapisać…”, „Błąd połączenia”): `docker logs moto_app`, a dla endpointów JSON wywołać je przez `curl` i przeczytać odpowiedź.
- Test na bazie rób w transakcji z `ROLLBACK` albo posprzątaj po sobie. Nie zostawiaj testowych rezerwacji ani dokumentów w danych użytkownika.
- Przy każdym `bind_param` policz: liczba znaków typów = liczba zmiennych = liczba `?`. To już raz zepsuło zapis.

## Nowa migracja bazy (migrations/NNNN_nazwa.php)

Za każdym razem robić WSZYSTKO z listy, w jednym commicie:
1. Plik migracji `migrations/NNNN_nazwa.php`, idempotentny (`mig_add_column`, `mig_column_exists`), zmiany tylko addytywne.
2. Ta sama zmiana w `install/structure.sql` (definicja tabeli dla świeżych instalacji).
3. Id migracji dopisane do `INSERT IGNORE INTO schema_migrations` na końcu `install/structure.sql`. Bez tego skrypt wydania przerywa budowanie, a świeża instalacja pokazuje migrację jako zaległą.
4. Sprawdzić schemat na pustej, tymczasowej bazie (wgrać `structure.sql`, zweryfikować kolumny, usunąć bazę).

## Nowy plik w katalogu głównym aplikacji

Skrypt wydania (`tools/build-release.php`) odmawia budowania, jeśli w katalogu głównym jest nieznany plik. Nowy plik trzeba dopisać w tym skrypcie do `$rootFiles` (trafia do paczki) albo `$skipRoot` (pomijany). Plik, który ma działać u klienta (np. strona publiczna `privacy.php`), idzie do `$rootFiles`. Nowe katalogi aplikacji: `$dirs`.

Uwaga: `tools/` jest w `.gitignore` (klucze podpisu licencji), więc tej zmiany nie commitujemy, ale trzeba ją zrobić i powiedzieć o tym użytkownikowi.

## Wydanie (release)

- Wersja jest w pliku `VERSION`, musi być zacommitowana przed `docker exec moto_app php /var/www/html/tools/build-release.php X.Y.Z`.
- Budowania wydania nie uruchamiaj sam: wymaga prywatnego klucza podpisu użytkownika.
- Przy nowych funkcjach sprawdź `requirements.json`, jeśli wymagają nowego rozszerzenia PHP.

## Uprawnienia i bezpieczeństwo

- Każda strona i endpoint modułu dokumentów zaczyna się od `documents/_bootstrap.php` (dostęp: administrator albo pracownik z `users.docs_access`). Operacje tylko dla administratora (blokowanie dokumentu, ustawienia) dodatkowo wołają `require_admin()`. Ukrycie przycisku nie jest zabezpieczeniem, kontrola jest po stronie serwera.
- Każdy POST: `require_post()` i `csrf_field()` w formularzu (albo `csrf_token` w żądaniu `fetch`).
- Zapytania SQL tylko preparowane. Wyjście HTML przez `htmlspecialchars` (`$h` / `esc()`).
- Zmiany stanu (status, decyzja, dostęp, wysyłka e-mail, rezerwacja) zapisuj do audytu: `audit_log($conn, $userName, 'proces', 'wartość')`.
- Strony publiczne (bez logowania) NIE mogą ładować `session_config.php` ani `db_connect.php` (wymuszają logowanie). Wzór: `privacy.php`.

## Układ i styl (pułapki)

- W `newstyle.css` każdy `form` ma `display:flex; flex-direction:column`, a `label` ma margines. Własne formularze „w jednej linii” wymagają jawnego `flex-direction: row` (i `flex: 1 1 Npx` działa wtedy jako szerokość, a nie wysokość). To psuło układ już trzy razy.
- Globalny `select { min-width: 200px }`: w tabelach i ciasnych miejscach dodaj `min-width: 0`.
- Widok mobilny (`mobile.css`): nowe ekrany muszą działać na telefonie.

## Reguły modułu dokumentów (wycena / wykonane prace)

- Obliczenia kwot są w DWÓCH miejscach i muszą dawać identyczny wynik co do grosza: `sys-backend/documents_lib.php` (PHP, źródło prawdy) i `documents/documents.js` (podgląd na ekranie). Zmieniając wzór, zmień oba i sprawdź na tych samych danych.
- Wydruk i e-mail korzystają z jednej funkcji `doc_render_html()` (`sys-backend/documents_render.php`) i szablonu `documents/templates/print.html`. Nowy znacznik `{{x}}` dopisz w szablonie, w tablicy `$vals` oraz w komentarzu na górze szablonu.
- Rezerwacje w kalendarzu zapisuje wyłącznie `reservation_create()` (`sys-backend/reservations_lib.php`), wspólna dla kalendarza i wyceny. Nie dubluj tej logiki.
- Dokument w statusie `final` jest zablokowany dla wszystkich (edycja, usunięcie, decyzja, rezerwacja). Odblokować może tylko administrator.
- `calendar_slots.odometer` to liczba całkowita, a w dokumentach przebieg jest tekstem: przy przenoszeniu zostaw same cyfry.

## Porządek w pracy

- Katalog `ideas/` jest w `.gitignore` (notatki projektowe, m.in. `ideas/formularze.html`). Zmiany tam nie trafiają do commitów.
- Commity po polsku lub angielsku, krótkie; dołącz linię `Co-Authored-By`, jeśli system tak każe.
