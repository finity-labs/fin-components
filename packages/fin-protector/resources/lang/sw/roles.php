<?php

return [
    'model' => [
        'label' => 'jukumu',
        'plural_label' => 'majukumu',
    ],
    'form' => [
        'name' => 'Jina',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard haiwezi kubadilishwa baada ya jukumu kuundwa.',
    ],
    'table' => [
        'name' => 'Jina',
        'guard' => 'Guard',
        'permissions' => 'Ruhusa',
        'users' => 'Watumiaji',
        'updated_at' => 'Ilisasishwa',
    ],
    'teams' => [
        'heading' => 'Majukumu kwa kila timu bado hayaungwi mkono',
        'description' => 'Programu hii imewasha kipengele cha timu cha spatie/laravel-permission. Skrini hii bado haishughulikii majukumu kwa kila timu, kwa hivyo haiorodheshi chochote na haibadilishi chochote.',
    ],
    'select' => [
        'label' => 'Majukumu',
        'teams' => 'Majukumu kwa kila timu bado hayaungwi mkono, kwa hivyo majukumu hayawezi kugawiwa hapa.',
    ],
    'super_admin' => [
        'heading' => 'Jukumu hili lina ruhusa zote.',
        'description' => 'Ni jukumu la super admin lililotajwa katika config/fin-protector.php. Maadamu limetajwa humo, haliwezi kuhaririwa wala kufutwa hapa.',
        'every' => 'Ruhusa zote',
        'name' => 'Hili ni jina la jukumu la super admin. Ni super admin pekee anayeweza kulitumia.',
        'held' => 'Mtumiaji huyu ni super admin. Ni super admin pekee anayeweza kubadilisha hilo.',
    ],
    'delete' => [
        'nobody' => 'Hakuna mtu aliye na jukumu hili.',
        'description' => 'Mtumiaji :count ana jukumu hili na atalipoteza likifutwa.|Watumiaji :count wana jukumu hili na watalipoteza likifutwa.',
    ],
];
