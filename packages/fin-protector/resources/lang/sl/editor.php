<?php

return [
    'panel' => 'Plošča :panel',
    'general' => 'Splošno',
    'open_all' => 'Razširi vse',
    'close_all' => 'Strni vse',
    'types' => [
        'page' => 'stran',
        'widget' => 'gradnik',
    ],
    'filters' => [
        'type' => 'Vrsta',
        'package' => 'Paket',
        'app' => 'Aplikacija',
        'types' => [
            'resource' => 'Vir',
            'page' => 'Stran',
            'widget' => 'Gradnik',
            'custom' => 'Dovoljenje po meri',
        ],
    ],
    'disabled' => [
        'character' => 'Ni mogoče označiti: ključ vsebuje „:detail“, kar spatie bere kot ločilo ali nadomestni znak.',
        'length' => 'Ni mogoče označiti: ključ je daljši, kot ga stolpec dopušča (največ znakov: :detail).',
        'empty' => 'Ni mogoče označiti: za to dovoljenje ni bil sestavljen noben ključ.',
        'digits' => 'Ni mogoče označiti: ključ „:detail“ je sestavljen samo iz števk.',
        'case' => 'Ni mogoče označiti: ključ se od „:detail“ razlikuje samo po velikih in malih črkah.',
    ],
    'count' => 'Označeno: :selected od :total',
    'count_held' => 'Dodeljeno: :selected od :total',
    'marks' => [
        'none' => [
            'label' => 'Brez razreda policy',
            'text' => 'Model nima razreda policy, zato ta polja zaenkrat ne odločajo ničesar.',
        ],
        'none-strict' => [
            'label' => 'Brez razreda policy',
            'text' => 'Model nima razreda policy, zato ta polja zaenkrat ne odločajo ničesar. Ta plošča uporablja strogo avtorizacijo, zato vir vrača napako, dokler model ne dobi razreda policy.',
        ],
        'custom' => [
            'label' => 'Policy po meri',
            'text' => 'Razred policy ima lastna pravila, zato kljukica morda ni celoten odgovor.',
        ],
        'unenforced' => [
            'label' => 'Se ne uveljavlja',
            'text' => 'Nič ne preverja tega dovoljenja, zato to polje zaenkrat ne odloča ničesar.',
        ],
        'detail' => [
            'missing-method' => 'Ni metode razreda policy za: :abilities',
            'key-not-named' => 'Metoda razreda policy ne preverja tega dovoljenja: :abilities',
            'before' => 'Razred policy ima metodo before(), ki lahko odgovori prva.',
        ],
    ],
    'access' => [
        'label' => 'Dostop do plošče',
        'closed' => 'Ta vloga ne more odpreti te plošče.',
    ],
    'shared' => [
        'label' => 'Deljeno',
        'all' => 'Deljeno: :panels',
        'some' => '{1} Deljeno: :panels (:abilities)|[2,*] Deljeno: :panels (:abilities)',
        'same' => 'Isto dovoljenje kot :names',
        'same_some' => 'Isto dovoljenje kot :names: :abilities',
    ],
    'unlisted' => 'Ta vloga ima še :count dovoljenje, ki tu ni navedeno|Ta vloga ima še :count dovoljenji, ki tu nista navedeni|Ta vloga ima še :count dovoljenja, ki tu niso navedena|Ta vloga ima še :count dovoljenj, ki tu niso navedena',
    'collisions' => [
        'heading' => ':count dovoljenje je prijavljeno večkrat|:count dovoljenji sta prijavljeni večkrat|:count dovoljenja so prijavljena večkrat|:count dovoljenj je prijavljenih večkrat',
        'same_key' => '{2} :names sta eno dovoljenje, :key. Če označite eno polje, se označi tudi drugo.|[3,*] :names so eno dovoljenje, :key. Če označite eno polje, se označijo tudi ostala.',
        'same_key_custom' => '{2} :names sta eno dovoljenje, :key. Vloga, ki ga ima, ima oboje.|[3,*] :names so eno dovoljenje, :key. Vloga, ki ga ima, ima vse.',
        'case_only' => ':keys: razlika je le v velikih in malih črkah. Podatkovna baza, ki imen ne razlikuje po velikosti črk, takšna imena hrani kot eno dovoljenje, zato teh polj ni mogoče označiti.',
        'ability_name' => '{0} Kdor ima :key, opravi vsako preverjanje :ability, ne glede na to, kaj pravi razred policy.|{1} Kdor ima :key, opravi preverjanje :ability za :models, ne glede na to, kaj pravi njegov razred policy.|[2,*] Kdor ima :key, opravi preverjanje :ability za :models, ne glede na to, kaj pravijo njihovi razredi policy.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (stran)',
            'widget' => ':label (gradnik)',
            'plugin' => 'dovoljenje po meri vtičnika :plugin',
            'config' => 'dovoljenje po meri v konfiguraciji',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' in ',
        ],
        'fix' => [
            'heading' => 'Kako popraviti dovoljenje, ki je prijavljeno večkrat',
            'same_key' => ':key: enemu od njih določite lasten ključ, s key: ali keys: v njegovem atributu ali pod overrides v konfiguraciji.',
            'case_only' => ':keys: določite en zapis za vse ali drug ključ za enega od njih.',
            'ability_name' => ':key: dovoljenju določite ključ, ki ni ime nobenega dejanja, da ne odgovarja na nobeno preverjanje razreda policy.',
        ],
    ],
    'findings' => [
        'none' => 'V deklaracijah dovoljenj ni napak (prikazano, ker je vklopljen način razhroščevanja)',
        'heading' => ':count napaka v deklaracijah dovoljenj (prikazano, ker je vklopljen način razhroščevanja)|:count napaki v deklaracijah dovoljenj (prikazano, ker je vklopljen način razhroščevanja)|:count napake v deklaracijah dovoljenj (prikazano, ker je vklopljen način razhroščevanja)|:count napak v deklaracijah dovoljenj (prikazano, ker je vklopljen način razhroščevanja)',
    ],
    'validation' => [
        'list' => 'Dovoljenja niso bila poslana kot seznam.',
        'not_offered' => 'Dovoljenja vsebujejo ključ, ki ni bil ponujen tej vlogi: :keys.|Dovoljenja vsebujejo ključa, ki nista bila ponujena tej vlogi: :keys.|Dovoljenja vsebujejo ključe, ki niso bili ponujeni tej vlogi: :keys.|Dovoljenja vsebujejo ključe, ki niso bili ponujeni tej vlogi: :keys.',
        'not_offered_more' => 'Dovoljenja vsebujejo ključe, ki niso bili ponujeni tej vlogi: :keys in še :count.',
        'other_spelling' => 'Podatkovna baza hrani označeno dovoljenje pod drugim zapisom in imen ne razlikuje po velikosti črk, zato ga vlogi ni mogoče dodeliti: :names.|Podatkovna baza hrani označeni dovoljenji pod drugim zapisom in imen ne razlikuje po velikosti črk, zato ju vlogi ni mogoče dodeliti: :names.|Podatkovna baza hrani označena dovoljenja pod drugim zapisom in imen ne razlikuje po velikosti črk, zato jih vlogi ni mogoče dodeliti: :names.|Podatkovna baza hrani označena dovoljenja pod drugim zapisom in imen ne razlikuje po velikosti črk, zato jih vlogi ni mogoče dodeliti: :names.',
        'no_guard' => 'Ta vloga nima guarda, zato ji tu ni mogoče dodeliti nobenega dovoljenja. Najprej ji določite guard.',
    ],
];
