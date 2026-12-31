<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Ogólne',
    'open_all' => 'Rozwiń wszystko',
    'close_all' => 'Zwiń wszystko',
    'types' => [
        'page' => 'strona',
        'widget' => 'widżet',
    ],
    'filters' => [
        'type' => 'Typ',
        'package' => 'Pakiet',
        'app' => 'Aplikacja',
        'types' => [
            'resource' => 'Zasób',
            'page' => 'Strona',
            'widget' => 'Widżet',
            'custom' => 'Własne uprawnienie',
        ],
    ],
    'disabled' => [
        'character' => 'Nie można zaznaczyć: klucz zawiera „:detail”, co spatie odczytuje jako separator lub symbol wieloznaczny.',
        'length' => 'Nie można zaznaczyć: klucz jest dłuższy, niż pozwala kolumna (limit znaków: :detail).',
        'empty' => 'Nie można zaznaczyć: dla tego uprawnienia nie zbudowano klucza.',
        'digits' => 'Nie można zaznaczyć: klucz „:detail” składa się wyłącznie z cyfr.',
        'case' => 'Nie można zaznaczyć: klucz różni się od „:detail” tylko wielkością liter.',
    ],
    'count' => 'Zaznaczono :selected z :total',
    'count_held' => 'Przypisano :selected z :total',
    'marks' => [
        'none' => [
            'label' => 'Brak policy',
            'text' => 'Model nie ma policy, więc te pola na razie o niczym nie decydują.',
        ],
        'none-strict' => [
            'label' => 'Brak policy',
            'text' => 'Model nie ma policy, więc te pola na razie o niczym nie decydują. Ten panel używa ścisłej autoryzacji, więc zasób odpowiada błędem, dopóki model nie będzie miał policy.',
        ],
        'custom' => [
            'label' => 'Własna policy',
            'text' => 'Policy ma własne reguły, więc samo zaznaczenie może nie przesądzać o wyniku.',
        ],
        'unenforced' => [
            'label' => 'Nie jest egzekwowane',
            'text' => 'Nic nie sprawdza tego uprawnienia, więc to pole na razie o niczym nie decyduje.',
        ],
        'detail' => [
            'missing-method' => 'Brak metody policy dla: :abilities',
            'key-not-named' => 'Metoda policy nie sprawdza tego uprawnienia: :abilities',
            'before' => 'Policy ma metodę before(), która może odpowiedzieć jako pierwsza.',
        ],
    ],
    'access' => [
        'label' => 'Dostęp do panelu',
        'closed' => 'Ta rola nie może otworzyć tego panelu.',
    ],
    'shared' => [
        'label' => 'Współdzielone',
        'all' => 'Współdzielone: :panels',
        'some' => '{1} Współdzielone: :panels (:abilities)|[2,*] Współdzielone: :panels (:abilities)',
        'same' => 'To samo uprawnienie co :names',
        'same_some' => 'To samo uprawnienie co :names: :abilities',
    ],
    'unlisted' => 'Ta rola ma też :count uprawnienie, którego tu nie wymieniono|Ta rola ma też :count uprawnienia, których tu nie wymieniono|Ta rola ma też :count uprawnień, których tu nie wymieniono',
    'collisions' => [
        'heading' => ':count uprawnienie jest deklarowane więcej niż raz|:count uprawnienia są deklarowane więcej niż raz|:count uprawnień jest deklarowanych więcej niż raz',
        'same_key' => '{2} :names to jedno uprawnienie, :key. Zaznaczenie jednego pola zaznacza też drugie.|[3,*] :names to jedno uprawnienie, :key. Zaznaczenie jednego pola zaznacza też pozostałe.',
        'same_key_custom' => '{2} :names to jedno uprawnienie, :key. Rola, która je ma, ma tym samym oba.|[3,*] :names to jedno uprawnienie, :key. Rola, która je ma, ma tym samym wszystkie.',
        'case_only' => ':keys różnią się tylko wielkością liter. Baza danych, która porównuje nazwy bez rozróżniania wielkości liter, przechowuje je jako jedno uprawnienie, więc ich pól nie można zaznaczyć.',
        'ability_name' => '{0} Kto ma :key, przechodzi każde sprawdzenie :ability, niezależnie od tego, co mówi policy.|{1} Kto ma :key, przechodzi sprawdzenie :ability dla modelu :models, niezależnie od tego, co mówi jego policy.|[2,*] Kto ma :key, przechodzi sprawdzenie :ability dla modeli :models, niezależnie od tego, co mówią ich policy.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (strona)',
            'widget' => ':label (widżet)',
            'plugin' => 'własne uprawnienie wtyczki :plugin',
            'config' => 'własne uprawnienie w konfiguracji',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' i ',
        ],
        'fix' => [
            'heading' => 'Jak naprawić uprawnienie deklarowane więcej niż raz',
            'same_key' => ':key: przypisz jednemu z nich własny klucz za pomocą key: lub keys: w jego atrybucie albo w overrides w konfiguracji.',
            'case_only' => ':keys: ustaw jedną pisownię dla obu albo inny klucz dla jednego z nich.',
            'ability_name' => ':key: nadaj uprawnieniu klucz, który nie jest nazwą żadnej zdolności, aby nie przechodziło żadnego sprawdzenia policy.',
        ],
    ],
    'findings' => [
        'none' => 'Brak błędów w deklaracjach uprawnień (widoczne, bo włączony jest tryb debugowania)',
        'heading' => ':count błąd w deklaracjach uprawnień (widoczne, bo włączony jest tryb debugowania)|:count błędy w deklaracjach uprawnień (widoczne, bo włączony jest tryb debugowania)|:count błędów w deklaracjach uprawnień (widoczne, bo włączony jest tryb debugowania)',
    ],
    'validation' => [
        'list' => 'Uprawnienia nie zostały wysłane jako lista.',
        'not_offered' => 'Uprawnienia zawierają klucz, który nie był oferowany tej roli: :keys.|Uprawnienia zawierają klucze, które nie były oferowane tej roli: :keys.|Uprawnienia zawierają klucze, które nie były oferowane tej roli: :keys.',
        'not_offered_more' => 'Uprawnienia zawierają klucze, które nie były oferowane tej roli: :keys i jeszcze :count.',
        'other_spelling' => 'Baza danych przechowuje zaznaczone uprawnienie w innej pisowni i porównuje nazwy bez rozróżniania wielkości liter, więc nie można go nadać jako zaznaczonego: :names.|Baza danych przechowuje zaznaczone uprawnienia w innej pisowni i porównuje nazwy bez rozróżniania wielkości liter, więc nie można ich nadać jako zaznaczonych: :names.|Baza danych przechowuje zaznaczone uprawnienia w innej pisowni i porównuje nazwy bez rozróżniania wielkości liter, więc nie można ich nadać jako zaznaczonych: :names.',
        'no_guard' => 'Ta rola nie ma guarda, więc nie można jej tu nadać żadnego uprawnienia. Najpierw nadaj roli guard.',
    ],
];
