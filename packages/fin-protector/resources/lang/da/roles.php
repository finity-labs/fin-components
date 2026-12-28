<?php

return [
    'model' => [
        'label' => 'rolle',
        'plural_label' => 'roller',
    ],
    'form' => [
        'name' => 'Navn',
        'guard' => 'Guard',
        'guard_fixed' => 'Guarden kan ikke ændres, efter rollen er oprettet.',
    ],
    'table' => [
        'name' => 'Navn',
        'guard' => 'Guard',
        'permissions' => 'Tilladelser',
        'users' => 'Brugere',
        'updated_at' => 'Opdateret',
    ],
    'teams' => [
        'heading' => 'Roller pr. team understøttes ikke endnu',
        'description' => 'Denne app har teamfunktionen i spatie/laravel-permission slået til. Denne side håndterer endnu ikke roller pr. team, så den viser intet og ændrer intet.',
    ],
    'select' => [
        'label' => 'Roller',
        'teams' => 'Roller pr. team understøttes ikke endnu, så roller kan ikke tildeles her.',
    ],
    'super_admin' => [
        'heading' => 'Denne rolle har alle tilladelser.',
        'description' => 'Det er superadminrollen, som er angivet i config/fin-protector.php. Så længe den er angivet der, kan den ikke redigeres eller slettes her.',
        'every' => 'Alle tilladelser',
        'name' => 'Dette er navnet på superadminrollen. Kun en superadmin kan bruge det.',
        'held' => 'Denne bruger er superadmin. Kun en superadmin kan ændre det.',
    ],
    'delete' => [
        'nobody' => 'Ingen har denne rolle.',
        'description' => ':count bruger har denne rolle og mister den, når den slettes.|:count brugere har denne rolle og mister den, når den slettes.',
    ],
];
