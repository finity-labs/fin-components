<?php

return [
    'panel' => 'Paneli ya :panel',
    'general' => 'Jumla',
    'open_all' => 'Fungua vyote',
    'close_all' => 'Funga vyote',
    'types' => [
        'page' => 'ukurasa',
        'widget' => 'wijeti',
    ],
    'filters' => [
        'type' => 'Aina',
        'package' => 'Kifurushi',
        'app' => 'Programu',
        'types' => [
            'resource' => 'Rasilimali',
            'page' => 'Ukurasa',
            'widget' => 'Wijeti',
            'custom' => 'Ruhusa maalum',
        ],
    ],
    'disabled' => [
        'character' => 'Haiwezi kuchaguliwa: ufunguo una herufi ":detail", ambayo spatie huisoma kama kitenganishi au kadi-pori.',
        'length' => 'Haiwezi kuchaguliwa: ufunguo ni mrefu kuliko herufi :detail ambazo safu inaweza kuhifadhi.',
        'empty' => 'Haiwezi kuchaguliwa: hakuna ufunguo uliotengenezwa kwa ruhusa hii.',
        'digits' => 'Haiwezi kuchaguliwa: ufunguo ":detail" umeundwa kwa tarakimu pekee.',
        'case' => 'Haiwezi kuchaguliwa: ufunguo unatofautiana na ":detail" kwa herufi kubwa na ndogo pekee.',
    ],
    'count' => 'Zilizochaguliwa: :selected kati ya :total',
    'count_held' => 'Zilizotolewa: :selected kati ya :total',
    'marks' => [
        'none' => [
            'label' => 'Hakuna sera',
            'text' => 'Modeli haina sera, kwa hivyo visanduku hivi haviamui chochote kwa sasa.',
        ],
        'none-strict' => [
            'label' => 'Hakuna sera',
            'text' => 'Modeli haina sera, kwa hivyo visanduku hivi haviamui chochote kwa sasa. Paneli hii inatumia uidhinishaji mkali, kwa hivyo rasilimali hujibu kwa hitilafu hadi modeli iwe na sera.',
        ],
        'custom' => [
            'label' => 'Sera maalum',
            'text' => 'Sera ina kanuni zake maalum, kwa hivyo kuchagua huenda kusiwe jibu kamili.',
        ],
        'unenforced' => [
            'label' => 'Haitekelezwi',
            'text' => 'Hakuna kinachokagua ruhusa hii, kwa hivyo kisanduku hiki hakiamui chochote kwa sasa.',
        ],
        'detail' => [
            'missing-method' => 'Hakuna mbinu ya sera kwa: :abilities',
            'key-not-named' => 'Mbinu ya sera haikagui ruhusa hii: :abilities',
            'before' => 'Sera ina mbinu ya before(), ambayo inaweza kujibu kwanza.',
        ],
    ],
    'access' => [
        'label' => 'Ufikiaji wa paneli',
        'closed' => 'Jukumu hili haliwezi kufungua paneli hii.',
    ],
    'shared' => [
        'label' => 'Inashirikiwa',
        'all' => 'Inashirikiwa na :panels',
        'some' => '{1} Inashirikiwa na :panels: :abilities|[2,*] Zinashirikiwa na :panels: :abilities',
        'same' => 'Ruhusa sawa na :names',
        'same_some' => 'Ruhusa sawa na :names: :abilities',
    ],
    'unlisted' => 'Jukumu hili pia lina ruhusa :count ambayo haijaorodheshwa hapa|Jukumu hili pia lina ruhusa :count ambazo hazijaorodheshwa hapa',
    'collisions' => [
        'heading' => 'Ruhusa :count imetangazwa zaidi ya mara moja|Ruhusa :count zimetangazwa zaidi ya mara moja',
        'same_key' => '{2} :names ni ruhusa moja, :key. Ukichagua mojawapo, nyingine inachaguliwa pia.|[3,*] :names ni ruhusa moja, :key. Ukichagua mojawapo, nyingine zote zinachaguliwa pia.',
        'same_key_custom' => '{2} :names ni ruhusa moja, :key. Jukumu lenye ruhusa hii lina zote mbili.|[3,*] :names ni ruhusa moja, :key. Jukumu lenye ruhusa hii lina zote.',
        'case_only' => ':keys zinatofautiana kwa herufi kubwa na ndogo pekee. Hifadhidata inayolinganisha majina bila kujali herufi kubwa na ndogo huzihifadhi kama ruhusa moja, kwa hivyo visanduku vyake haviwezi kuchaguliwa.',
        'ability_name' => '{0} Yeyote aliye na :key hupita kila ukaguzi wa :ability, bila kujali sera inasema nini.|{1} Yeyote aliye na :key hupita ukaguzi wa :ability kwenye :models, bila kujali sera yake inasema nini.|[2,*] Yeyote aliye na :key hupita ukaguzi wa :ability kwenye :models, bila kujali sera zao zinasema nini.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (ukurasa)',
            'widget' => ':label (wijeti)',
            'plugin' => 'ruhusa maalum ya programu-jalizi :plugin',
            'config' => 'ruhusa maalum katika faili ya usanidi',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' na ',
        ],
        'fix' => [
            'heading' => 'Jinsi ya kurekebisha ruhusa iliyotangazwa zaidi ya mara moja',
            'same_key' => ':key: weka ufunguo wake mwenyewe kwenye mojawapo, kwa key: au keys: katika sifa yake, au chini ya overrides katika faili ya usanidi.',
            'case_only' => ':keys: weka tahajia moja kwa zote mbili, au ufunguo mwingine kwa mojawapo.',
            'ability_name' => ':key: ipe ruhusa ufunguo ambao si jina la kitendo, ili isitumike katika ukaguzi wowote wa sera.',
        ],
    ],
    'findings' => [
        'none' => 'Hakuna makosa katika matamko ya ruhusa (inaonyeshwa kwa sababu hali ya utatuzi imewashwa)',
        'heading' => 'Kosa :count katika matamko ya ruhusa (inaonyeshwa kwa sababu hali ya utatuzi imewashwa)|Makosa :count katika matamko ya ruhusa (inaonyeshwa kwa sababu hali ya utatuzi imewashwa)',
    ],
    'validation' => [
        'list' => 'Ruhusa hazikutumwa kama orodha.',
        'not_offered' => 'Ruhusa zina ufunguo ambao haukutolewa kwa jukumu hili: :keys.|Ruhusa zina funguo ambazo hazikutolewa kwa jukumu hili: :keys.',
        'not_offered_more' => 'Ruhusa zina funguo ambazo hazikutolewa kwa jukumu hili: :keys na :count zaidi.',
        'other_spelling' => 'Hifadhidata ina ruhusa iliyochaguliwa kwa tahajia nyingine na hulinganisha majina bila kujali herufi kubwa na ndogo, kwa hivyo haiwezi kutolewa kama iliyochaguliwa: :names.|Hifadhidata ina ruhusa zilizochaguliwa kwa tahajia nyingine na hulinganisha majina bila kujali herufi kubwa na ndogo, kwa hivyo haziwezi kutolewa kama zilizochaguliwa: :names.',
        'no_guard' => 'Jukumu hili halina guard, kwa hivyo hakuna ruhusa inayoweza kupewa hapa. Lipe jukumu guard kwanza.',
    ],
];
