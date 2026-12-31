<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Všeobecné',
    'open_all' => 'Rozbaliť všetko',
    'close_all' => 'Zabaliť všetko',
    'types' => [
        'page' => 'stránka',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Typ',
        'package' => 'Balík',
        'app' => 'Aplikácia',
        'types' => [
            'resource' => 'Zdroj',
            'page' => 'Stránka',
            'widget' => 'Widget',
            'custom' => 'Vlastné oprávnenie',
        ],
    ],
    'disabled' => [
        'character' => 'Nedá sa označiť: kľúč obsahuje „:detail“, čo spatie číta ako oddeľovač alebo zástupný znak.',
        'length' => 'Nedá sa označiť: kľúč je dlhší ako :detail znakov, ktoré stĺpec pojme.',
        'empty' => 'Nedá sa označiť: pre toto oprávnenie sa nevytvoril žiadny kľúč.',
        'digits' => 'Nedá sa označiť: kľúč „:detail“ sa skladá iba z číslic.',
        'case' => 'Nedá sa označiť: kľúč sa od „:detail“ líši iba veľkosťou písmen.',
    ],
    'count' => 'Označené :selected z :total',
    'count_held' => 'Pridelené :selected z :total',
    'marks' => [
        'none' => [
            'label' => 'Bez policy',
            'text' => 'Model nemá žiadnu policy, takže tieto políčka zatiaľ o ničom nerozhodujú.',
        ],
        'none-strict' => [
            'label' => 'Bez policy',
            'text' => 'Model nemá žiadnu policy, takže tieto políčka zatiaľ o ničom nerozhodujú. Tento panel používa striktnú autorizáciu, takže zdroj odpovedá chybou, kým model nebude mať policy.',
        ],
        'custom' => [
            'label' => 'Vlastná policy',
            'text' => 'Policy má vlastné pravidlá, takže označenie nemusí rozhodovať samo.',
        ],
        'unenforced' => [
            'label' => 'Nevynucuje sa',
            'text' => 'Toto oprávnenie sa nikde nekontroluje, takže toto políčko zatiaľ o ničom nerozhoduje.',
        ],
        'detail' => [
            'missing-method' => 'Chýba metóda policy pre: :abilities',
            'key-not-named' => 'Metóda policy nekontroluje toto oprávnenie: :abilities',
            'before' => 'Policy má metódu before(), ktorá môže odpovedať ako prvá.',
        ],
    ],
    'access' => [
        'label' => 'Prístup do panela',
        'closed' => 'Táto rola nemôže tento panel otvoriť.',
    ],
    'shared' => [
        'label' => 'Zdieľané',
        'all' => 'Zdieľané: :panels',
        'some' => '{1} Zdieľané: :panels (:abilities)|[2,*] Zdieľané: :panels (:abilities)',
        'same' => 'Rovnaké oprávnenie ako :names',
        'same_some' => 'Rovnaké oprávnenie ako :names: :abilities',
    ],
    'unlisted' => 'Táto rola má aj :count oprávnenie, ktoré tu nie je uvedené|Táto rola má aj :count oprávnenia, ktoré tu nie sú uvedené|Táto rola má aj :count oprávnení, ktoré tu nie sú uvedené',
    'collisions' => [
        'heading' => ':count oprávnenie je deklarované viackrát|:count oprávnenia sú deklarované viackrát|:count oprávnení je deklarovaných viackrát',
        'same_key' => '{2} :names sú jedno oprávnenie, :key. Označením jedného políčka sa označí aj druhé.|[3,*] :names sú jedno oprávnenie, :key. Označením jedného políčka sa označia aj ostatné.',
        'same_key_custom' => '{2} :names sú jedno oprávnenie, :key. Rola, ktorá ho má, má tým obe.|[3,*] :names sú jedno oprávnenie, :key. Rola, ktorá ho má, má tým všetky.',
        'case_only' => ':keys sa líšia iba veľkosťou písmen. Databáza, ktorá pri porovnávaní názvov nerozlišuje veľkosť písmen, ich uchováva ako jedno oprávnenie, a preto ich políčka nemožno označiť.',
        'ability_name' => '{0} Kto má :key, prejde každou kontrolou :ability bez ohľadu na to, čo hovorí policy.|{1} Kto má :key, prejde kontrolou :ability pri modeli :models bez ohľadu na to, čo hovorí jeho policy.|[2,*] Kto má :key, prejde kontrolou :ability pri modeloch :models bez ohľadu na to, čo hovoria ich policy.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (stránka)',
            'widget' => ':label (widget)',
            'plugin' => 'vlastné oprávnenie pluginu :plugin',
            'config' => 'vlastné oprávnenie v konfigurácii',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' a ',
        ],
        'fix' => [
            'heading' => 'Ako opraviť oprávnenie deklarované viackrát',
            'same_key' => ':key: priraďte jednému z nich vlastný kľúč pomocou key: alebo keys: v jeho atribúte alebo pod overrides v konfigurácii.',
            'case_only' => ':keys: nastavte obom jeden zápis, alebo jednému z nich iný kľúč.',
            'ability_name' => ':key: dajte oprávneniu kľúč, ktorý nie je názvom žiadnej schopnosti, aby neprechádzalo žiadnou kontrolou policy.',
        ],
    ],
    'findings' => [
        'none' => 'Žiadne chyby v deklaráciách oprávnení (zobrazené, pretože je zapnutý režim ladenia)',
        'heading' => ':count chyba v deklaráciách oprávnení (zobrazené, pretože je zapnutý režim ladenia)|:count chyby v deklaráciách oprávnení (zobrazené, pretože je zapnutý režim ladenia)|:count chýb v deklaráciách oprávnení (zobrazené, pretože je zapnutý režim ladenia)',
    ],
    'validation' => [
        'list' => 'Oprávnenia neboli odoslané ako zoznam.',
        'not_offered' => 'Oprávnenia obsahujú kľúč, ktorý tejto role nebol ponúknutý: :keys.|Oprávnenia obsahujú kľúče, ktoré tejto role neboli ponúknuté: :keys.|Oprávnenia obsahujú kľúče, ktoré tejto role neboli ponúknuté: :keys.',
        'not_offered_more' => 'Oprávnenia obsahujú kľúče, ktoré tejto role neboli ponúknuté: :keys a ešte :count.',
        'other_spelling' => 'Databáza uchováva označené oprávnenie pod iným zápisom a pri porovnávaní názvov nerozlišuje veľkosť písmen, takže ho nemožno prideliť ako označené: :names.|Databáza uchováva označené oprávnenia pod iným zápisom a pri porovnávaní názvov nerozlišuje veľkosť písmen, takže ich nemožno prideliť ako označené: :names.|Databáza uchováva označené oprávnenia pod iným zápisom a pri porovnávaní názvov nerozlišuje veľkosť písmen, takže ich nemožno prideliť ako označené: :names.',
        'no_guard' => 'Táto rola nemá žiadny guard, takže jej tu nemožno prideliť žiadne oprávnenie. Najprv priraďte role guard.',
    ],
];
