<?php

return [
    'panel' => ':panel panel',
    'general' => 'Általános',
    'open_all' => 'Összes kibontása',
    'close_all' => 'Összes becsukása',
    'types' => [
        'page' => 'oldal',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Típus',
        'package' => 'Csomag',
        'app' => 'Alkalmazás',
        'types' => [
            'resource' => 'Erőforrás',
            'page' => 'Oldal',
            'widget' => 'Widget',
            'custom' => 'Egyedi jogosultság',
        ],
    ],
    'disabled' => [
        'character' => 'Nem jelölhető ki: a kulcsban szereplő „:detail” karaktert a spatie elválasztóként vagy helyettesítő karakterként olvassa.',
        'length' => 'Nem jelölhető ki: a kulcs hosszabb, mint az oszlopba férő :detail karakter.',
        'empty' => 'Nem jelölhető ki: ehhez a jogosultsághoz nem készült kulcs.',
        'digits' => 'Nem jelölhető ki: a kulcs („:detail”) csak számjegyekből áll.',
        'case' => 'Nem jelölhető ki: a kulcs csak a kis- és nagybetűkben tér el ettől: „:detail”.',
    ],
    'count' => ':total közül :selected kijelölve',
    'count_held' => ':total közül :selected hozzárendelve',
    'marks' => [
        'none' => [
            'label' => 'Nincs policy',
            'text' => 'A modellhez nem tartozik policy, így ezek a jelölőnégyzetek egyelőre semmiről sem döntenek.',
        ],
        'none-strict' => [
            'label' => 'Nincs policy',
            'text' => 'A modellhez nem tartozik policy, így ezek a jelölőnégyzetek egyelőre semmiről sem döntenek. Ez a panel szigorú hozzáférés-ellenőrzést használ, ezért az erőforrás hibával válaszol, amíg a modellhez nem tartozik policy.',
        ],
        'custom' => [
            'label' => 'Egyedi policy',
            'text' => 'A policy saját szabályokat is tartalmaz, így a kijelölés önmagában nem feltétlenül dönt.',
        ],
        'unenforced' => [
            'label' => 'Nem érvényesül',
            'text' => 'Ezt a jogosultságot semmi sem ellenőrzi, így ez a jelölőnégyzet egyelőre semmiről sem dönt.',
        ],
        'detail' => [
            'missing-method' => 'Nincs policy-metódus a következőkhöz: :abilities',
            'key-not-named' => 'A policy-metódus nem ezt a jogosultságot ellenőrzi: :abilities',
            'before' => 'A policy tartalmaz before() metódust, amely előbb válaszolhat.',
        ],
    ],
    'access' => [
        'label' => 'Hozzáférés a panelhez',
        'closed' => 'Ez a szerepkör nem tudja megnyitni ezt a panelt.',
    ],
    'shared' => [
        'label' => 'Megosztott',
        'all' => 'Megosztva: :panels',
        'some' => '{1} :abilities megosztva: :panels|[2,*] :abilities megosztva: :panels',
        'same' => 'Ugyanaz a jogosultság, mint :names',
        'same_some' => 'Ugyanaz a jogosultság, mint :names: :abilities',
    ],
    'unlisted' => 'Ez a szerepkör :count olyan jogosultsággal is rendelkezik, amely itt nem szerepel|Ez a szerepkör :count olyan jogosultsággal is rendelkezik, amely itt nem szerepel',
    'collisions' => [
        'heading' => ':count jogosultság több helyen is szerepel|:count jogosultság több helyen is szerepel',
        'same_key' => '{2} :names egyetlen jogosultság: :key. Ha az egyiket kijelölöd, a másik is kijelölődik.|[3,*] :names egyetlen jogosultság: :key. Ha az egyiket kijelölöd, a többi is kijelölődik.',
        'same_key_custom' => '{2} :names egyetlen jogosultság: :key. Az a szerepkör, amely rendelkezik vele, mindkettővel rendelkezik.|[3,*] :names egyetlen jogosultság: :key. Az a szerepkör, amely rendelkezik vele, mindegyikkel rendelkezik.',
        'case_only' => ':keys csak a kis- és nagybetűkben térnek el egymástól. Egy adatbázis, amely nem különbözteti meg a kis- és nagybetűket a nevekben, ezeket egyetlen jogosultságként tárolja, ezért a jelölőnégyzeteik nem jelölhetők ki.',
        'ability_name' => '{0} :key birtokosa minden :ability ellenőrzésen átmegy, bármit mond is a policy.|{1} :key birtokosa átmegy :models :ability ellenőrzésén, bármit mond is a hozzá tartozó policy.|[2,*] :key birtokosa átmegy :models :ability ellenőrzésén, bármit mondanak is a hozzájuk tartozó policyk.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (oldal)',
            'widget' => ':label (widget)',
            'plugin' => ':plugin bővítmény egyedi jogosultsága',
            'config' => 'a konfigurációban megadott egyedi jogosultság',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' és ',
        ],
        'fix' => [
            'heading' => 'Több helyen szereplő jogosultság javítása',
            'same_key' => ':key: rögzíts saját kulcsot az egyiküknek, a key: vagy a keys: megadásával az attribútumában, vagy a konfigurációban az overrides alatt.',
            'case_only' => ':keys: rögzíts egy írásmódot mindkettőnek, vagy egy másik kulcsot az egyiküknek.',
            'ability_name' => ':key: adj a jogosultságnak olyan kulcsot, amely nem egy képesség neve, így semmilyen policy-ellenőrzésen nem enged át.',
        ],
    ],
    'findings' => [
        'none' => 'Nincs hiba a jogosultság-deklarációkban (azért látható, mert a debug mód be van kapcsolva)',
        'heading' => ':count hiba a jogosultság-deklarációkban (azért látható, mert a debug mód be van kapcsolva)|:count hiba a jogosultság-deklarációkban (azért látható, mert a debug mód be van kapcsolva)',
    ],
    'validation' => [
        'list' => 'A jogosultságok nem listaként érkeztek.',
        'not_offered' => 'A jogosultságok között van egy kulcs, amely ennél a szerepkörnél nem választható: :keys.|A jogosultságok között vannak kulcsok, amelyek ennél a szerepkörnél nem választhatók: :keys.',
        'not_offered_more' => 'A jogosultságok között vannak kulcsok, amelyek ennél a szerepkörnél nem választhatók: :keys és még :count.',
        'other_spelling' => 'Az adatbázis egy kijelölt jogosultságot más írásmóddal tárol, és a nevekben nem különbözteti meg a kis- és nagybetűket, ezért az nem adható meg kijelöltként: :names.|Az adatbázis kijelölt jogosultságokat más írásmóddal tárol, és a nevekben nem különbözteti meg a kis- és nagybetűket, ezért azok nem adhatók meg kijelöltként: :names.',
        'no_guard' => 'Ehhez a szerepkörhöz nincs guard megadva, ezért itt nem adható neki jogosultság. Előbb adj meg guardot a szerepkörhöz.',
    ],
];
