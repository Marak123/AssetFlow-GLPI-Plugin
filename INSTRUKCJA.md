# Instrukcja obsługi — wtyczka „AssetFlow" dla GLPI 11

> Wersja wtyczki: **1.9.0**
> AssetFlow to **kreator formularzy akcji na sprzęcie**. Budujesz własne formularze (np. „Wydanie", „Zwrot", „Wydanie działowe", „Uszkodzenie"), a operator jednym kliknięciem: wybiera sprzęt, wypełnia kilka pól i formularz **automatycznie zmienia dane sprzętu** (status, użytkownik, lokalizacja, dział, …) **oraz — opcjonalnie — generuje protokół PDF** (przez wtyczkę Protokoły). Każde wykonanie jest zapisywane w historii.

---

## Spis treści
1. [Najważniejsze pojęcia](#1-najważniejsze-pojęcia)
2. [Menu i nawigacja](#2-menu-i-nawigacja)
3. [Uprawnienia (profile)](#3-uprawnienia-profile)
4. [Budowa formularza — kreator](#4-budowa-formularza--kreator)
5. [Nagłówek formularza](#5-nagłówek-formularza)
6. [Pola wyboru (sprzęt, użytkownik, grupa…)](#6-pola-wyboru)
7. [Akcje (co zmienić w sprzęcie)](#7-akcje)
8. [Zmienne — wartość z pola w akcji](#8-zmienne)
9. [Warunki (jeżeli…)](#9-warunki)
10. [Pola tylko na protokół](#10-pola-tylko-na-protokół)
11. [Generowanie protokołu](#11-generowanie-protokołu)
12. [Uruchamianie formularza (operator)](#12-uruchamianie-formularza)
13. [Ekran wyniku](#13-ekran-wyniku)
14. [Historia (audyt)](#14-historia)
15. [Przykłady krok po kroku](#15-przykłady-krok-po-kroku)
16. [Najczęstsze problemy (FAQ)](#16-najczęstsze-problemy-faq)

---

## 1. Najważniejsze pojęcia

| Pojęcie | Co to jest |
|---|---|
| **Formularz** | Gotowy „proces", np. *Wydanie* czy *Zwrot*. Zawiera pola wyboru, akcje i (opcjonalnie) protokół. |
| **Pole wyboru** | To, co operator wybiera przy wykonaniu — sprzęt, użytkownik, grupa, lokalizacja… (jedno pole może łączyć kilka typów). |
| **Akcja** | Co formularz **zapisze w sprzęcie** (np. Status = *Wydany*, przypisz użytkownika, dział, lokalizację). |
| **Zmienna** | Wartość wybrana w polu, którą można **wstawić do akcji** (np. wybierasz dział raz, a trafia do „Grupa" i „Grupa odpowiedzialna"). |
| **Warunek** | Reguła „jeżeli zmienna jest pusta/wypełniona" — wtedy akcja się wykona (lub nie). |
| **Pole tylko na protokół** | Dane wpisywane przez operatora, które trafiają **wyłącznie na dokument**, a nie do sprzętu. |
| **Protokół** | Dokument PDF generowany automatycznie po wykonaniu (przez wtyczkę Protokoły). |

**Zasada działania:** Formularz (pola + akcje) → operator wybiera sprzęt i wypełnia → AssetFlow zapisuje zmiany w sprzęcie → (opcjonalnie) generuje protokół → pokazuje podsumowanie.

---

## 2. Menu i nawigacja

Wtyczka znajduje się w **Narzędzia → AssetFlow**. Strona startowa to **lista aktywnych formularzy** (ikona + nazwa + znacznik „protokół"). Klik = uruchomienie formularza.

W prawym górnym rogu (dla osób z uprawnieniem do zarządzania):
- **Zarządzaj formularzami** — lista wszystkich formularzy (też nieaktywnych).
- **Nowy** — utwórz formularz.

Każdy formularz ma też (w widoku zarządzania) zakładki: **dane**, **pola** i **Historia uruchomień**.

---

## 3. Uprawnienia (profile)

**Administracja → Profile → (profil) → zakładka „AssetFlow".**

| Uprawnienie | Zakres |
|---|---|
| **Formularze (zarządzanie)** | Odczyt / Tworzenie / Aktualizacja / Usuwanie / Czyszczenie — budowanie i edycja formularzy. |
| **Uruchamianie formularzy** | Odczyt / Wykonywanie — kto może *używać* formularzy na sprzęcie. |

> Operator, który ma tylko „Wykonywanie", widzi listę formularzy i może je uruchamiać, ale nie zmienia ich budowy. Zmiana sprzętu i tak wymaga prawa do edycji danego sprzętu w GLPI.

---

## 4. Budowa formularza — kreator

**Zarządzaj formularzami → Nowy** (lub otwórz istniejący → **Otwórz kreator**).

Kreator to jeden ekran, podzielony na sekcje (jak edytor reguł w GLPI):
1. **Nagłówek** — nazwa, ikona, protokół… (pkt 5).
2. **Pola wyboru** — co operator wybiera (pkt 6).
3. **Akcje** — co zmienić w sprzęcie (pkt 7).
4. **Pola tylko na protokół** — dane wyłącznie na dokument (pkt 10).

Na dole: **Zapisz formularz**, **Uruchom**, **Lista formularzy**.

> Przyciskiem **⋯** przy wierszu rozwijasz opcje zaawansowane (etykieta, wymagane, podpowiedź, zmienna, token protokołu, warunek). 🗑 usuwa wiersz.

---

## 5. Nagłówek formularza

| Pole | Opis |
|---|---|
| **Nazwa** | Widoczna na liście i w nagłówku (np. „Wydanie", „Zwrot działowy"). |
| **Aktywny** | Czy formularz pojawia się na liście do uruchomienia. |
| **Ikona** | Wybór z listy (Wydanie / Zwrot / Uszkodzenie / Dostawa / …). |
| **Kolor** | Akcent ikony na liście. |
| **Opis** | Krótka podpowiedź pod nazwą. |
| **Generuj protokół** | Czy po wykonaniu tworzyć dokument PDF (pkt 11). |
| **Szablon protokołu** | Który szablon Protokołów użyć. |
| **Osobny na każdy sprzęt** | `Tak` = jeden protokół na każdą sztukę; `Nie` = jeden protokół na całość. |

---

## 6. Pola wyboru

Sekcja **„Pola wyboru (sprzęt, użytkownik, grupa…)"**. Tu definiujesz, co operator wybiera przy wykonaniu.

| Kolumna | Opis |
|---|---|
| **Typy (Ctrl = kilka)** | Lista typów. **Przytrzymaj Ctrl**, aby zaznaczyć kilka — np. *Komputer + Monitor + Telefon*. Obok sprzętu dostępne są też **Użytkownik, Grupa, Lokalizacja, Producent, Dostawca, Status, Budżet, Umowa, Encja** oraz **typy niestandardowe (custom assets)**. |
| **Ilość** | `wiele` (operator może wybrać kilka) lub `jeden`. |
| **Etykieta** | Nazwa pola widoczna przy wykonaniu. |
| **Wymag.** | Czy pole jest obowiązkowe. |

**Jedno pole = kilka zakładek (wyszukiwarka).** Jeśli pole ma **2+ typy**, przy wykonaniu pojawia się **jedna wyszukiwarka**, która przeszukuje wszystkie te typy naraz (po nazwie i numerze seryjnym/inwentarzowym). Koniec z osobnym polem dla każdego rodzaju sprzętu.

**Opcje zaawansowane pola (⋯):**
- **Zmienna** — nazwa (np. `dzial`, `user`), pod którą wybrana wartość będzie dostępna w akcjach (pkt 8).
- **wybrany użytkownik = odbiorca protokołu** — jeśli pole to *Użytkownik*, ta osoba staje się „Przejmującym" na protokole.
- **token protokołu** — wartość pola trafia na dokument jako `{{cf.<token>}}`.
- **podpowiedź** — tekst pod polem przy wykonaniu.

> **Ważne rozróżnienie:** *pole wyboru* tylko **zbiera** wartość. Żeby coś **zapisać w sprzęcie** (status, użytkownik, dział…), użyj **AKCJI** (pkt 7).

---

## 7. Akcje

Sekcja **„Co zrobić po wysłaniu (akcje)"**. Tu ustawiasz, co formularz **zapisze w sprzęcie**.

| Kolumna | Opis |
|---|---|
| **Pole / atrybut** | Co zmienić: **Status, Użytkownik, Lokalizacja, Numer seryjny/inwentarzowy, Komentarz** i każda inna kolumna sprzętu, a także **Grupa (dział)** i **Grupa odpowiedzialna** (GLPI 11 trzyma grupy poza kolumną — AssetFlow obsługuje to za Ciebie). Lista dopasowuje się do wybranych typów sprzętu. |
| **Tryb** | • **operator wybiera** — operator wskazuje wartość przy wykonaniu • **wartość stała** — zawsze ta sama (np. Status = *Wydany*) • **z pola (zmienna)** — bierze wartość z pola wyboru (pkt 8). |
| **Wartość** | Zależnie od trybu: kontrolka wyboru (stała) lub wskazanie zmiennej. Dla „operator wybiera" — puste. |
| **Etykieta** | Nazwa kontrolki przy wykonaniu (dla trybu „operator wybiera"). |

**Opcje zaawansowane akcji (⋯):** *wymagane*, *zasila odbiorcę protokołu* (dla akcji „Użytkownik"), *token protokołu*, *podpowiedź*, oraz **warunek** (pkt 9).

> Akcja „Komentarz" **dopisuje** tekst do istniejącego komentarza (nie nadpisuje).

---

## 8. Zmienne

Zmienne pozwalają **wybrać wartość raz i użyć jej w wielu akcjach**.

1. W **polu wyboru** (⋯) nadaj **zmienną**, np. `dzial`.
2. W **akcji** ustaw tryb **„z pola (zmienna)"** i wskaż `dzial`.

**Przykład — wydanie działowe:** jedno pole *Grupa* → zmienna `dzial`. Dwie akcje:
- `Grupa (dział)` → tryb *z pola* → `dzial`
- `Grupa odpowiedzialna` → tryb *z pola* → `dzial`

Operator wybiera dział **raz**, a trafia on w oba pola sprzętu. Działa tak samo dla użytkownika, lokalizacji itd.

---

## 9. Warunki

Każda akcja (w opcjach ⋯) może mieć **warunek**: *jeśli zmienna [nazwa] jest [wypełniona / pusta]* — wtedy akcja się wykona.

**Przykład:** pole *Użytkownik* (zmienna `user`) i pole *Grupa* (zmienna `dzial`):
- akcja „przypisz użytkownika" → warunek: jeśli `dzial` **jest pusta**,
- akcja „przypisz dział" → warunek: jeśli `dzial` **jest wypełniona**.

Dzięki temu jeden formularz obsłuży wydanie *osobie* albo *działowi* — zależnie od tego, co operator wybierze.

---

## 10. Pola tylko na protokół

Sekcja **„Pola tylko na protokół (nie zapisują się w sprzęcie)"**. Służy do danych, które mają trafić **wyłącznie na dokument** — np. opis uszkodzenia, telefon kontaktowy — bez zapisywania ich w sprzęcie.

| Kolumna | Opis |
|---|---|
| **Token / pole protokołu** | Pole z **podpowiedziami** — czyta wybrany szablon i pokazuje listę dostępnych tokenów: gotowe (`damage_description`, `contact_phone`, `event_date`, `operator`, `activity`…) **oraz** własne `{{cf.xxx}}` użyte w szablonie. Możesz też wpisać własną nazwę. |
| **Tryb** | *operator wpisuje* (przy wykonaniu) lub *wartość stała*. |
| **Wartość stała** | Treść używana w trybie „stała". |
| **Etykieta**, **wymagane**, **podpowiedź** | Jak w innych sekcjach (⋯). |

Przy wykonaniu pojawia się krok **„Dane do protokołu"** — operator wpisuje te wartości (pole opisowe → duże pole tekstowe, data → kalendarz).

> Token to nazwa pola na szablonie: jeśli na druku jest `{{contact.phone}}`, ustaw token `contact_phone`; dla własnego `{{cf.numer_umowy}}` — token `numer_umowy`.

---

## 11. Generowanie protokołu

Gdy w nagłówku zaznaczysz **„Generuj protokół"** i wskażesz **szablon**, po wykonaniu formularza AssetFlow **automatycznie tworzy dokument** (przez wtyczkę Protokoły), już po zastosowaniu zmian — więc protokół odzwierciedla **nowy** stan sprzętu.

Co AssetFlow ustala automatycznie:
- **Przejmujący / odbiorca** (`{{user.*}}`) — z pola *Użytkownik* oznaczonego „odbiorca", z akcji ustawiającej użytkownika, albo z użytkownika przypisanego do sprzętu.
- **Dział/grupa** (`{{group.name}}`) — z grupy przypisanej do sprzętu przez formularz.
- **Nr poprzedniego protokołu** (`{{previous_protocol}}`) — na zwrotach auto-wyszukiwany z protokołu wydania.
- **Pola tylko na protokół** — trafiają w odpowiednie tokeny (pkt 10).

> Wymagany jest **aktywny szablon** odpowiedniego typu w Protokołach (wydanie/zwrot/uszkodzenie). Szczegóły tokenów — instrukcja Protokołów.

---

## 12. Uruchamianie formularza

**Narzędzia → AssetFlow → (klik w formularz).** Ekran wykonania ma kroki:

1. **Sprzęt** — wybierasz sprzęt (jedną wyszukiwarką, jeśli pole łączy kilka typów; albo osobnymi polami). Wymagane pola są oznaczone `*`.
2. **Dane** — wypełniasz wartości akcji „operator wybiera" (np. wskazujesz dział, lokalizację). Akcje stałe pokazane są jako „Akcje automatyczne".
3. **Dane do protokołu** — (jeśli są pola tylko na protokół) wpisujesz opis, telefon itp.
4. **Protokół** — (jeśli włączony) checkbox „Wygeneruj protokół" + data dokumentu.

Klik **Wykonaj**.

> Wszystkie listy użytkowników pokazują **wszystkich** użytkowników, także z domeny/AD (o ile są zaimportowani do GLPI).

---

## 13. Ekran wyniku

Po wykonaniu **nie przechodzisz na stronę sprzętu** — pojawia się **podsumowanie**:
- co dokładnie zmieniono (per sprzęt: pole → nowa wartość),
- **podgląd wygenerowanego protokołu** (PDF) z przyciskami *Otwórz dokument* / *PDF*,
- przyciski **Wypełnij ponownie** (ten sam formularz od nowa) i **Inny formularz**.

> Nie odświeżaj tej strony klawiszem F5 (przeglądarka spyta o ponowne wysłanie) — użyj przycisków.

---

## 14. Historia

AssetFlow zapisuje **kto, kiedy i co** zrobił:

- **Historia uruchomień** — zakładka na formularzu (Zarządzaj formularzami → otwórz formularz). Lista: data, wykonawca, sprzęt, zmienione wartości, link do protokołu.
- **Historia sprzętu** — w natywnej zakładce „Historia" każdego sprzętu dochodzi wpis **„Zmiana wykonana przez formularz AssetFlow: <nazwa>"** obok standardowych zmian pól. Widać, że ruch był z formularza.
- Zmiany **konfiguracji** formularza są logowane standardowo (zakładka „Historia" obiektu).

> Całość ładnie podejrzysz też wtyczką **Chronos** (Narzędzia → Chronos) — oś czasu zdarzeń dowolnego sprzętu/użytkownika.

---

## 15. Przykłady krok po kroku

### A) Wydanie sprzętu użytkownikowi (+ protokół)
1. **Nowy** → Nazwa „Wydanie", ikona *Wydanie*, **Generuj protokół = Tak**, szablon wydania → zapisz → **Otwórz kreator**.
2. **Pola wyboru:** dodaj pole *Komputer + Monitor + Telefon* (Ctrl), ilość = wiele, wymagane. Dodaj pole *Użytkownik* (⋯ → „użytkownik = odbiorca protokołu").
3. **Akcje:** `Status` = *wartość stała* → *Wydany*; `Użytkownik` = *z pola (zmienna)* `user` (nadaj zmienną `user` polu Użytkownik); `Lokalizacja` = *operator wybiera*.
4. Zapisz → Uruchom: wyszukaj sprzęt, wskaż użytkownika i lokalizację, **Wykonaj** → status/użytkownik/lokalizacja ustawione, protokół gotowy.

### B) Wydanie działowe
1. Pole *Grupa* (⋯ → zmienna `dzial`).
2. Akcje: `Grupa (dział)` = *z pola* `dzial`; `Grupa odpowiedzialna` = *z pola* `dzial`; `Status` = stała *Wydany*.
3. Protokół: token `{{group.name}}` na szablonie wypełni się działem automatycznie.

### C) Zwrot
1. Pole *Użytkownik* (zwracający) + pole sprzętu. Akcje: `Status` = *Dostępny*, `Użytkownik` = (wyczyść — operator wybiera puste) lub akcja zdejmująca.
2. Szablon typu **Zwrot** → `{{previous_protocol}}` podstawi numer wydania automatycznie.

### D) Uszkodzenie (dane tylko na protokół)
1. Akcje: `Status` = stała *Uszkodzony*.
2. **Pola tylko na protokół:** token `damage_description` (operator wpisuje) + `contact_phone` (operator wpisuje).
3. Operator wpisze opis i telefon → trafią na protokół, **nie** w pola sprzętu.

---

## 16. Najczęstsze problemy (FAQ)

| Problem | Rozwiązanie |
|---|---|
| Po aktualizacji „Żądany element nie został znaleziony" / wtyczka nieaktywna | Podbicie wersji dezaktywuje wtyczkę. **Ustawienia → Wtyczki → AssetFlow → Aktualizuj**, potem Ctrl+F5. |
| Dział nie wypełnia się na protokole | Sprawdź, czy formularz **przypisuje dział akcją** „Grupa (dział)". Token na szablonie to `{{group.name}}`. |
| „Przejmujący" pusty na protokole | Dodaj pole *Użytkownik* z opcją „odbiorca protokołu" **albo** akcję ustawiającą użytkownika sprzętu. |
| Brak użytkownika z AD na liście | Użytkownik musi istnieć w GLPI (pojawia się po pierwszym logowaniu lub imporcie LDAP). |
| Pole łączące typy pokazuje osobne kontrolki | To stare pole jednotypowe — w kreatorze zaznacz kilka typów (Ctrl), wtedy jest jedna wyszukiwarka. |
| Chcę tylko protokół, bez zmian w sprzęcie | Nie dodawaj akcji; użyj „Pól tylko na protokół" + Generuj protokół. |
| Numer poprzedniego protokołu pusty na zwrocie | Sprzęt musi mieć wcześniejszy **protokół wydania** (nie anulowany). |

---

*Dokument opisuje wtyczkę „AssetFlow" w wersji 1.9.0. AssetFlow współpracuje z wtyczkami **Protokoły** (dokumenty) i **Chronos** (historia).*
