<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Opšte',
    'open_all' => 'Proširi sve',
    'close_all' => 'Skupi sve',
    'types' => [
        'page' => 'stranica',
        'widget' => 'vidžet',
    ],
    'filters' => [
        'type' => 'Tip',
        'package' => 'Paket',
        'app' => 'Aplikacija',
        'types' => [
            'resource' => 'Resurs',
            'page' => 'Stranica',
            'widget' => 'Vidžet',
            'custom' => 'Prilagođena dozvola',
        ],
    ],
    'disabled' => [
        'character' => 'Nije moguće označiti: ključ sadrži „:detail“, što spatie čita kao razdvajač ili džoker znak.',
        'length' => 'Nije moguće označiti: ključ je duži nego što kolona prima (najviše znakova: :detail).',
        'empty' => 'Nije moguće označiti: za ovu dozvolu nije sastavljen nijedan ključ.',
        'digits' => 'Nije moguće označiti: ključ „:detail“ sastoji se samo od cifara.',
        'case' => 'Nije moguće označiti: ključ se od „:detail“ razlikuje samo po velikim i malim slovima.',
    ],
    'count' => ':selected od :total označeno',
    'count_held' => ':selected od :total dodeljeno',
    'marks' => [
        'none' => [
            'label' => 'Bez policy klase',
            'text' => 'Model nema policy klasu, pa ova polja zasad ništa ne odlučuju.',
        ],
        'none-strict' => [
            'label' => 'Bez policy klase',
            'text' => 'Model nema policy klasu, pa ova polja zasad ništa ne odlučuju. Ovaj panel koristi strogu autorizaciju, pa resurs vraća grešku dok model ne dobije policy klasu.',
        ],
        'custom' => [
            'label' => 'Prilagođena policy klasa',
            'text' => 'Policy klasa ima sopstvena pravila, pa označeno polje možda nije ceo odgovor.',
        ],
        'unenforced' => [
            'label' => 'Ne primenjuje se',
            'text' => 'Ništa ne proverava ovu dozvolu, pa ovo polje zasad ništa ne odlučuje.',
        ],
        'detail' => [
            'missing-method' => 'Nema metode policy klase za: :abilities',
            'key-not-named' => 'Metoda policy klase ne proverava ovu dozvolu: :abilities',
            'before' => 'Policy klasa ima metodu before(), koja može da odgovori prva.',
        ],
    ],
    'access' => [
        'label' => 'Pristup panelu',
        'closed' => 'Ova uloga ne može da otvori ovaj panel.',
    ],
    'shared' => [
        'label' => 'Deljeno',
        'all' => 'Deljeno: :panels',
        'some' => '{1} Deljeno: :panels (:abilities)|[2,*] Deljeno: :panels (:abilities)',
        'same' => 'Ista dozvola kao :names',
        'same_some' => 'Ista dozvola kao :names: :abilities',
    ],
    'unlisted' => 'Ova uloga ima još dozvola koje ovde nisu navedene: :count',
    'collisions' => [
        'heading' => 'Dozvole prijavljene više puta: :count',
        'same_key' => '{2} :names su jedna dozvola, :key. Ako označiš jedno polje, označeno je i drugo.|[3,*] :names su jedna dozvola, :key. Ako označiš jedno polje, označena su i ostala.',
        'same_key_custom' => '{2} :names su jedna dozvola, :key. Uloga koja je ima, ima i jedno i drugo.|[3,*] :names su jedna dozvola, :key. Uloga koja je ima, ima sve njih.',
        'case_only' => ':keys se razlikuju samo po velikim i malim slovima. Baza podataka koja poredi nazive bez obzira na veličinu slova čuva ih kao jednu dozvolu, pa se njihova polja ne mogu označiti.',
        'ability_name' => '{0} Ko ima :key, prolazi svaku proveru :ability, šta god kaže policy klasa.|{1} Ko ima :key, prolazi proveru :ability za :models, šta god kaže njegova policy klasa.|[2,*] Ko ima :key, prolazi proveru :ability za :models, šta god kažu njihove policy klase.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (stranica)',
            'widget' => ':label (vidžet)',
            'plugin' => 'prilagođena dozvola dodatka :plugin',
            'config' => 'prilagođena dozvola u konfiguraciji',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' i ',
        ],
        'fix' => [
            'heading' => 'Kako ispraviti dozvolu koja je prijavljena više puta',
            'same_key' => ':key: jednom od njih zadaj sopstveni ključ, pomoću key: ili keys: u njegovom atributu ili pod overrides u konfiguraciji.',
            'case_only' => ':keys: zadaj isti zapis za sve ili drugi ključ jednom od njih.',
            'ability_name' => ':key: zadaj dozvoli ključ koji nije naziv neke radnje, tako da ne odgovara ni na jednu proveru policy klase.',
        ],
    ],
    'findings' => [
        'none' => 'Nema grešaka u deklaracijama dozvola (prikazano jer je uključen debug režim)',
        'heading' => 'Greške u deklaracijama dozvola: :count (prikazano jer je uključen debug režim)',
    ],
    'validation' => [
        'list' => 'Dozvole nisu poslate kao lista.',
        'not_offered' => 'Među dozvolama ima ključeva koji ovoj ulozi nisu ponuđeni: :keys.',
        'not_offered_more' => 'Među dozvolama ima ključeva koji ovoj ulozi nisu ponuđeni: :keys i još :count.',
        'other_spelling' => 'Baza podataka čuva pod drugim zapisom ono što je označeno i poredi nazive bez obzira na veličinu slova, pa se to ne može dodeliti kao označeno: :names.',
        'no_guard' => 'Ova uloga nema guard, pa joj se ovde ne može dodeliti nijedna dozvola. Prvo joj zadaj guard.',
    ],
];
