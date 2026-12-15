# Formularz zgłoszeń od klientów (dodatek)

Publiczny formularz, w którym klient zgłasza usterkę (imię, telefon, e-mail, VIN, opis usterki oraz kilka pól opcjonalnych). Zgłoszenie trafia do osobnej tabeli `requests` w bazie kalendarza. Pracownik widzi je w kalendarzu i stamtąd tworzy rezerwację.

**To dodatek, który instaluje się osobno.** Ten katalog (`requests/`) nie wchodzi do paczki wydania kalendarza i nie jest kopiowany razem z aplikacją. Kalendarz działa w pełni bez niego.

## Dlaczego osobna subdomena

Aplikacja kalendarza wymaga logowania. Gdyby formularz leżał w tym samym katalogu (np. `cal.example.com/zgloszenie/`), każdy, kto skróci adres, trafiałby na stronę logowania, a atak na publiczny formularz dotykałby tej samej aplikacji, w której pracują mechanicy.

Dlatego formularz ma własną subdomenę z własnym katalogiem głównym, np. `req.example.com`:

```
kalendarz.example.com   → katalog aplikacji kalendarza (bez zmian)
req.example.com         → TYLKO zawartość katalogu requests/ z tego repozytorium
```

Na subdomenie formularza nie ma więc logowania, kalendarza ani panelu.

## Wymagania

- Kalendarz w wersji, która zawiera moduł zgłoszeń (tabele `requests`, `request_throttle`, `request_settings`; migracje wykonują się z panelu aktualizacji).
- Subdomena z własnym katalogiem głównym i certyfikatem HTTPS.
- Dostęp do bazy kalendarza z hostingu subdomeny (zwykle ten sam serwer, `localhost`).
- PHP 8.2 lub nowszy z rozszerzeniem `mysqli`.

## Instalacja

1. Utwórz subdomenę (np. `req.example.com`) z **osobnym katalogiem głównym**. Nie wskazuj katalogu kalendarza.
2. Skopiuj do niego zawartość katalogu `requests/` z tego repozytorium. **Nie kopiuj** tam żadnych plików kalendarza.
3. W bazie kalendarza utwórz **osobnego użytkownika** o minimalnych uprawnieniach (nie używaj konta kalendarza):

   ```sql
   CREATE USER 'req_form'@'localhost' IDENTIFIED BY '<silne hasło>';
   GRANT INSERT, SELECT ON `NAZWA_BAZY`.`requests`         TO 'req_form'@'localhost';
   GRANT INSERT, SELECT ON `NAZWA_BAZY`.`request_throttle` TO 'req_form'@'localhost';
   GRANT SELECT         ON `NAZWA_BAZY`.`request_settings` TO 'req_form'@'localhost';
   ```

   Użytkownik nie ma dostępu do użytkowników, haseł, dokumentów ani rezerwacji.
4. Skopiuj `config.sample.php` jako `config.php` i uzupełnij: dane bazy (użytkownik z punktu 3), tajny klucz do podpisywania tokenów formularza (długi, losowy ciąg). Formularz nie wysyła e-maili, więc nie potrzebuje SMTP.
5. Zablokuj dostęp do `config.php` z przeglądarki (w pakiecie jest `.htaccess`; na innych serwerach www ustaw to samodzielnie).
6. W kalendarzu: **Ustawienia → Zgłoszenia od klientów**, wpisz nazwę i telefon firmy (pokazywane klientowi po wysłaniu zgłoszenia) i włącz moduł. Domyślnie jest wyłączony.
7. Otwórz adres subdomeny i wyślij zgłoszenie testowe. Po wysłaniu pojawi się duże potwierdzenie z numerem zgłoszenia (ZGL00001) i przyciskiem „Drukuj”, a zgłoszenie na liście w kalendarzu.

## Zabezpieczenia

Formularz jest jedyną publiczną częścią systemu, dlatego ma: ukryte pole (honeypot), minimalny czas wypełnienia, podpisany token, limity zgłoszeń z jednego IP (zapisywany jest tylko skrót), odrzucanie linków w opisie, `noindex` oraz awaryjny wyłącznik w ustawieniach kalendarza.

## Aktualizacja

Nowa wersja dodatku to nowa zawartość tego katalogu. Podmień pliki na subdomenie, **zachowując własny `config.php`**. Zmiany w bazie dochodzą razem z aktualizacją kalendarza.

## Odinstalowanie

Wyłącz moduł w ustawieniach kalendarza, usuń subdomenę oraz użytkownika `req_form` (`DROP USER 'req_form'@'localhost';`). Tabele w bazie kalendarza mogą zostać, bo są puste i nieszkodliwe.
