<?php

return [
    'panel' => ':panel panelis',
    'general' => 'Vispārīgi',
    'open_all' => 'Izplest visus',
    'close_all' => 'Sakļaut visus',
    'types' => [
        'page' => 'lapa',
        'widget' => 'logrīks',
    ],
    'filters' => [
        'type' => 'Tips',
        'package' => 'Pakotne',
        'app' => 'Lietotne',
        'types' => [
            'resource' => 'Resurss',
            'page' => 'Lapa',
            'widget' => 'Logrīks',
            'custom' => 'Pielāgota atļauja',
        ],
    ],
    'disabled' => [
        'character' => 'Nevar atzīmēt: atslēgā ir „:detail”, ko spatie lasa kā atdalītāju vai aizstājējzīmi.',
        'length' => 'Nevar atzīmēt: atslēga ir garāka, nekā atļauj kolonna (lielākais rakstzīmju skaits: :detail).',
        'empty' => 'Nevar atzīmēt: šai atļaujai netika izveidota neviena atslēga.',
        'digits' => 'Nevar atzīmēt: atslēga „:detail” sastāv tikai no cipariem.',
        'case' => 'Nevar atzīmēt: atslēga no „:detail” atšķiras tikai ar lielajiem un mazajiem burtiem.',
    ],
    'count' => 'Atlasītas: :selected no :total',
    'count_held' => 'Piešķirtas: :selected no :total',
    'marks' => [
        'none' => [
            'label' => 'Nav politikas',
            'text' => 'Modelim nav politikas, tāpēc šīs rūtiņas pagaidām neko neizšķir.',
        ],
        'none-strict' => [
            'label' => 'Nav politikas',
            'text' => 'Modelim nav politikas, tāpēc šīs rūtiņas pagaidām neko neizšķir. Šis panelis izmanto stingru autorizāciju, tāpēc resurss atbild ar kļūdu, līdz modelim būs politika.',
        ],
        'custom' => [
            'label' => 'Pielāgota politika',
            'text' => 'Politikai ir savi noteikumi, tāpēc atzīme var nebūt visa atbilde.',
        ],
        'unenforced' => [
            'label' => 'Netiek piemērota',
            'text' => 'Šo atļauju nekas nepārbauda, tāpēc šī rūtiņa pagaidām neko neizšķir.',
        ],
        'detail' => [
            'missing-method' => 'Politikai nav metodes šīm darbībām: :abilities',
            'key-not-named' => 'Politikas metode nepārbauda šo atļauju: :abilities',
            'before' => 'Politikai ir before() metode, kas var atbildēt pirmā.',
        ],
    ],
    'access' => [
        'label' => 'Piekļuve panelim',
        'closed' => 'Šī loma nevar atvērt šo paneli.',
    ],
    'shared' => [
        'label' => 'Kopīgots',
        'all' => 'Kopīgots: :panels',
        'some' => '{1} Kopīgots: :panels (:abilities)|[2,*] Kopīgots: :panels (:abilities)',
        'same' => 'Tā pati atļauja, kas :names',
        'same_some' => 'Tā pati atļauja, kas :names: :abilities',
    ],
    'unlisted' => 'Šai lomai ir vēl :count atļaujas, kas šeit nav uzskaitītas|Šai lomai ir vēl :count atļauja, kas šeit nav uzskaitīta|Šai lomai ir vēl :count atļaujas, kas šeit nav uzskaitītas',
    'collisions' => [
        'heading' => ':count atļaujas ir norādītas vairāk nekā vienu reizi|:count atļauja ir norādīta vairāk nekā vienu reizi|:count atļaujas ir norādītas vairāk nekā vienu reizi',
        'same_key' => '{2} :names ir viena atļauja, :key. Atzīmējot vienu rūtiņu, tiek atzīmēta arī otra.|[3,*] :names ir viena atļauja, :key. Atzīmējot vienu rūtiņu, tiek atzīmētas arī pārējās.',
        'same_key_custom' => '{2} :names ir viena atļauja, :key. Ja tā ir lomai, tā attiecas uz abiem.|[3,*] :names ir viena atļauja, :key. Ja tā ir lomai, tā attiecas uz visiem.',
        'case_only' => ':keys atšķiras tikai ar lielajiem un mazajiem burtiem. Datubāze, kas salīdzina nosaukumus, neņemot vērā burtu reģistru, tos glabā kā vienu atļauju, tāpēc to rūtiņas nevar atzīmēt.',
        'ability_name' => '{0} Kam ir :key, tas iztur katru :ability pārbaudi, lai ko teiktu politika.|{1} Kam ir :key, tas iztur :ability pārbaudi modelim :models, lai ko teiktu tā politika.|[2,*] Kam ir :key, tas iztur :ability pārbaudi modeļiem :models, lai ko teiktu to politikas.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (lapa)',
            'widget' => ':label (logrīks)',
            'plugin' => 'spraudņa :plugin pielāgota atļauja',
            'config' => 'pielāgota atļauja konfigurācijā',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' un ',
        ],
        'fix' => [
            'heading' => 'Kā labot atļauju, kas norādīta vairāk nekā vienu reizi',
            'same_key' => ':key: piesaistiet vienam no tiem savu atslēgu ar key: vai keys: tā atribūtā vai sadaļā overrides konfigurācijā.',
            'case_only' => ':keys: piesaistiet abiem vienu rakstību vai vienam no tiem citu atslēgu.',
            'ability_name' => ':key: piešķiriet atļaujai atslēgu, kas nav darbības nosaukums, lai tā neatbildētu nevienai politikas pārbaudei.',
        ],
    ],
    'findings' => [
        'none' => 'Atļauju deklarācijās nav kļūdu (redzams, jo ieslēgts atkļūdošanas režīms)',
        'heading' => ':count kļūdas atļauju deklarācijās (redzams, jo ieslēgts atkļūdošanas režīms)|:count kļūda atļauju deklarācijās (redzams, jo ieslēgts atkļūdošanas režīms)|:count kļūdas atļauju deklarācijās (redzams, jo ieslēgts atkļūdošanas režīms)',
    ],
    'validation' => [
        'list' => 'Atļaujas netika nosūtītas kā saraksts.',
        'not_offered' => 'Atļaujās ir atslēgas, kas šai lomai netika piedāvātas: :keys.|Atļaujās ir atslēga, kas šai lomai netika piedāvāta: :keys.|Atļaujās ir atslēgas, kas šai lomai netika piedāvātas: :keys.',
        'not_offered_more' => 'Atļaujās ir atslēgas, kas šai lomai netika piedāvātas: :keys un vēl :count.',
        'other_spelling' => 'Datubāzē atzīmētās atļaujas glabājas citā rakstībā, un datubāze salīdzina nosaukumus, neņemot vērā burtu reģistru, tāpēc tās nevar piešķirt kā atzīmētas: :names.|Datubāzē atzīmētā atļauja glabājas citā rakstībā, un datubāze salīdzina nosaukumus, neņemot vērā burtu reģistru, tāpēc to nevar piešķirt kā atzīmētu: :names.|Datubāzē atzīmētās atļaujas glabājas citā rakstībā, un datubāze salīdzina nosaukumus, neņemot vērā burtu reģistru, tāpēc tās nevar piešķirt kā atzīmētas: :names.',
        'no_guard' => 'Šai lomai nav norādīts guard, tāpēc šeit tai nevar piešķirt nevienu atļauju. Vispirms norādiet lomai guard.',
    ],
];
