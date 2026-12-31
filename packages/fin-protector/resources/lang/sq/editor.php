<?php

return [
    'panel' => 'Paneli :panel',
    'general' => 'Të përgjithshme',
    'open_all' => 'Hap të gjitha',
    'close_all' => 'Mbyll të gjitha',
    'types' => [
        'page' => 'faqe',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Lloji',
        'package' => 'Paketa',
        'app' => 'Aplikacioni',
        'types' => [
            'resource' => 'Burim',
            'page' => 'Faqe',
            'widget' => 'Widget',
            'custom' => 'Leje e personalizuar',
        ],
    ],
    'disabled' => [
        'character' => 'Nuk mund të zgjidhet: çelësi përmban „:detail“, që spatie e lexon si ndarës ose si shenjë zëvendësuese.',
        'length' => 'Nuk mund të zgjidhet: çelësi është më i gjatë se sa lejon kolona (:detail karaktere).',
        'empty' => 'Nuk mund të zgjidhet: për këtë leje nuk u krijua asnjë çelës.',
        'digits' => 'Nuk mund të zgjidhet: çelësi „:detail“ përbëhet vetëm nga shifra.',
        'case' => 'Nuk mund të zgjidhet: çelësi ndryshon nga „:detail“ vetëm te shkronjat e mëdha dhe të vogla.',
    ],
    'count' => ':selected nga :total të zgjedhura',
    'count_held' => ':selected nga :total të caktuara',
    'marks' => [
        'none' => [
            'label' => 'Pa politikë',
            'text' => 'Modeli nuk ka politikë, ndaj këto kuti ende nuk vendosin asgjë.',
        ],
        'none-strict' => [
            'label' => 'Pa politikë',
            'text' => 'Modeli nuk ka politikë, ndaj këto kuti ende nuk vendosin asgjë. Ky panel përdor autorizim të rreptë, ndaj burimi përgjigjet me gabim derisa modeli të ketë një politikë.',
        ],
        'custom' => [
            'label' => 'Politikë e personalizuar',
            'text' => 'Politika ka rregulla të vetat, ndaj një zgjedhje mund të mos jetë e gjithë përgjigjja.',
        ],
        'unenforced' => [
            'label' => 'Nuk zbatohet',
            'text' => 'Asgjë nuk e kontrollon këtë leje, ndaj kjo kuti ende nuk vendos asgjë.',
        ],
        'detail' => [
            'missing-method' => 'Asnjë metodë e politikës për: :abilities',
            'key-not-named' => 'Metoda e politikës nuk e kontrollon këtë leje: :abilities',
            'before' => 'Politika ka një metodë before(), e cila mund të përgjigjet e para.',
        ],
    ],
    'access' => [
        'label' => 'Qasja në panel',
        'closed' => 'Ky rol nuk mund ta hapë këtë panel.',
    ],
    'shared' => [
        'label' => 'Ndarë',
        'all' => 'Ndarë me: :panels',
        'some' => '{1} Ndarë me: :panels (:abilities)|[2,*] Ndarë me: :panels (:abilities)',
        'same' => 'E njëjta leje si :names',
        'same_some' => 'E njëjta leje si :names: :abilities',
    ],
    'unlisted' => 'Ky rol ka edhe :count leje që nuk shfaqet këtu|Ky rol ka edhe :count leje që nuk shfaqen këtu',
    'collisions' => [
        'heading' => ':count leje pretendohet më shumë se një herë|:count leje pretendohen më shumë se një herë',
        'same_key' => '{2} :names janë një leje e vetme, :key. Zgjedhja e njërës kuti zgjedh edhe tjetrën.|[3,*] :names janë një leje e vetme, :key. Zgjedhja e njërës kuti zgjedh edhe të tjerat.',
        'same_key_custom' => '{2} :names janë një leje e vetme, :key. Një rol që e ka atë i ka të dyja.|[3,*] :names janë një leje e vetme, :key. Një rol që e ka atë i ka të gjitha.',
        'case_only' => ':keys ndryshojnë vetëm te shkronjat e mëdha dhe të vogla. Një bazë të dhënash që i krahason emrat pa dalluar shkronjat e mëdha i mban si një leje të vetme, ndaj kutitë e tyre nuk mund të zgjidhen.',
        'ability_name' => '{0} Kushdo që ka :key kalon çdo kontroll :ability, çfarëdo që thotë një politikë.|{1} Kushdo që ka :key kalon kontrollin :ability për :models, çfarëdo që thotë politika e modelit.|[2,*] Kushdo që ka :key kalon kontrollin :ability për :models, çfarëdo që thonë politikat e modeleve.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (faqe)',
            'widget' => ':label (widget)',
            'plugin' => 'një leje e personalizuar e shtojcës :plugin',
            'config' => 'një leje e personalizuar në konfigurim',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' dhe ',
        ],
        'fix' => [
            'heading' => 'Si të rregulloni një leje që pretendohet më shumë se një herë',
            'same_key' => ':key: vendosni një çelës më vete për njërën prej tyre, me key: ose keys: në atributin e saj ose nën overrides në konfigurim.',
            'case_only' => ':keys: vendosni të njëjtin drejtshkrim për të dyja, ose një çelës tjetër për njërën prej tyre.',
            'ability_name' => ':key: jepini lejes një çelës që nuk është emri i një veprimi, që të mos i përgjigjet asnjë kontrolli të politikës.',
        ],
    ],
    'findings' => [
        'none' => 'Asnjë gabim në deklarimet e lejeve (shfaqet sepse modaliteti debug është aktiv)',
        'heading' => ':count gabim në deklarimet e lejeve (shfaqet sepse modaliteti debug është aktiv)|:count gabime në deklarimet e lejeve (shfaqen sepse modaliteti debug është aktiv)',
    ],
    'validation' => [
        'list' => 'Lejet nuk u dërguan si listë.',
        'not_offered' => 'Lejet përmbajnë një çelës që nuk iu ofrua këtij roli: :keys.|Lejet përmbajnë çelësa që nuk iu ofruan këtij roli: :keys.',
        'not_offered_more' => 'Lejet përmbajnë çelësa që nuk iu ofruan këtij roli: :keys dhe :count të tjerë.',
        'other_spelling' => 'Baza e të dhënave ka një leje të zgjedhur me një drejtshkrim tjetër dhe i krahason emrat pa dalluar shkronjat e mëdha, ndaj ajo nuk mund të jepet si e zgjedhur: :names.|Baza e të dhënave ka leje të zgjedhura me një drejtshkrim tjetër dhe i krahason emrat pa dalluar shkronjat e mëdha, ndaj ato nuk mund të jepen si të zgjedhura: :names.',
        'no_guard' => 'Ky rol nuk ka guard, ndaj këtu nuk mund t\'i jepet asnjë leje. Fillimisht jepini rolit një guard.',
    ],
];
