<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Općenito',
    'open_all' => 'Proširi sve',
    'close_all' => 'Sažmi sve',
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
        'character' => 'Nije moguće označiti: ključ sadrži „:detail“, što spatie čita kao razdjelnik ili zamjenski znak.',
        'length' => 'Nije moguće označiti: ključ je duži nego što kolona dopušta (najviše znakova: :detail).',
        'empty' => 'Nije moguće označiti: za ovu dozvolu nije sastavljen nijedan ključ.',
        'digits' => 'Nije moguće označiti: ključ „:detail“ sastoji se samo od cifara.',
        'case' => 'Nije moguće označiti: ključ se od „:detail“ razlikuje samo po velikim i malim slovima.',
    ],
    'count' => ':selected od :total označeno',
    'count_held' => ':selected od :total dodijeljeno',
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
            'text' => 'Policy klasa ima vlastita pravila, pa kvačica možda nije cijeli odgovor.',
        ],
        'unenforced' => [
            'label' => 'Ne primjenjuje se',
            'text' => 'Ništa ne provjerava ovu dozvolu, pa ovo polje zasad ništa ne odlučuje.',
        ],
        'detail' => [
            'missing-method' => 'Nema metode policy klase za: :abilities',
            'key-not-named' => 'Metoda policy klase ne provjerava ovu dozvolu: :abilities',
            'before' => 'Policy klasa ima metodu before(), koja može odgovoriti prva.',
        ],
    ],
    'access' => [
        'label' => 'Pristup panelu',
        'closed' => 'Ova uloga ne može otvoriti ovaj panel.',
    ],
    'shared' => [
        'label' => 'Dijeljeno',
        'all' => 'Dijeljeno: :panels',
        'some' => '{1} Dijeljeno: :panels (:abilities)|[2,*] Dijeljeno: :panels (:abilities)',
        'same' => 'Ista dozvola kao :names',
        'same_some' => 'Ista dozvola kao :names: :abilities',
    ],
    'unlisted' => 'Ova uloga ima još :count dozvolu koja ovdje nije navedena|Ova uloga ima još :count dozvole koje ovdje nisu navedene|Ova uloga ima još :count dozvola koje ovdje nisu navedene',
    'collisions' => [
        'heading' => ':count dozvola prijavljena je više puta|:count dozvole prijavljene su više puta|:count dozvola prijavljeno je više puta',
        'same_key' => '{2} :names su jedna dozvola, :key. Ako označite jedno polje, označeno je i drugo.|[3,*] :names su jedna dozvola, :key. Ako označite jedno polje, označena su i ostala.',
        'same_key_custom' => '{2} :names su jedna dozvola, :key. Uloga koja je ima, ima i jedno i drugo.|[3,*] :names su jedna dozvola, :key. Uloga koja je ima, ima sve njih.',
        'case_only' => ':keys se razlikuju samo po velikim i malim slovima. Baza podataka koja upoređuje nazive bez obzira na veličinu slova čuva ih kao jednu dozvolu, pa se njihova polja ne mogu označiti.',
        'ability_name' => '{0} Ko ima :key, prolazi svaku provjeru :ability, šta god kaže policy klasa.|{1} Ko ima :key, prolazi provjeru :ability za :models, šta god kaže njegova policy klasa.|[2,*] Ko ima :key, prolazi provjeru :ability za :models, šta god kažu njihove policy klase.',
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
            'same_key' => ':key: jednom od njih zadajte vlastiti ključ, pomoću key: ili keys: u njegovom atributu ili pod overrides u konfiguraciji.',
            'case_only' => ':keys: zadajte isti zapis za oba ili drugi ključ jednom od njih.',
            'ability_name' => ':key: zadajte dozvoli ključ koji nije naziv neke radnje, tako da ne odgovara ni na jednu provjeru policy klase.',
        ],
    ],
    'findings' => [
        'none' => 'Nema grešaka u deklaracijama dozvola (prikazano jer je uključen debug režim)',
        'heading' => ':count greška u deklaracijama dozvola (prikazano jer je uključen debug režim)|:count greške u deklaracijama dozvola (prikazano jer je uključen debug režim)|:count grešaka u deklaracijama dozvola (prikazano jer je uključen debug režim)',
    ],
    'validation' => [
        'list' => 'Dozvole nisu poslane kao lista.',
        'not_offered' => 'Dozvole sadrže ključ koji ovoj ulozi nije ponuđen: :keys.|Dozvole sadrže ključeve koji ovoj ulozi nisu ponuđeni: :keys.|Dozvole sadrže ključeve koji ovoj ulozi nisu ponuđeni: :keys.',
        'not_offered_more' => 'Dozvole sadrže ključeve koji ovoj ulozi nisu ponuđeni: :keys i još :count.',
        'other_spelling' => 'Baza podataka čuva označenu dozvolu pod drugim zapisom i upoređuje nazive bez obzira na veličinu slova, pa se ona ne može dodijeliti kao označena: :names.|Baza podataka čuva označene dozvole pod drugim zapisom i upoređuje nazive bez obzira na veličinu slova, pa se one ne mogu dodijeliti kao označene: :names.|Baza podataka čuva označene dozvole pod drugim zapisom i upoređuje nazive bez obzira na veličinu slova, pa se one ne mogu dodijeliti kao označene: :names.',
        'no_guard' => 'Ova uloga nema guard, pa joj se ovdje ne može dodijeliti nijedna dozvola. Prvo joj zadajte guard.',
    ],
];
