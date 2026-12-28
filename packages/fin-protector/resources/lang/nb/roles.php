<?php

return [
    'model' => [
        'label' => 'rolle',
        'plural_label' => 'roller',
    ],
    'form' => [
        'name' => 'Navn',
        'guard' => 'Guard',
        'guard_fixed' => 'Guarden kan ikke endres etter at rollen er opprettet.',
    ],
    'table' => [
        'name' => 'Navn',
        'guard' => 'Guard',
        'permissions' => 'Tillatelser',
        'users' => 'Brukere',
        'updated_at' => 'Oppdatert',
    ],
    'teams' => [
        'heading' => 'Roller per team støttes ikke ennå',
        'description' => 'Denne appen har teamfunksjonen i spatie/laravel-permission slått på. Denne siden håndterer ikke roller per team ennå, så den viser ingenting og endrer ingenting.',
    ],
    'select' => [
        'label' => 'Roller',
        'teams' => 'Roller per team støttes ikke ennå, så roller kan ikke tildeles her.',
    ],
    'super_admin' => [
        'heading' => 'Denne rollen har alle tillatelser.',
        'description' => 'Det er superadminrollen som er angitt i config/fin-protector.php. Så lenge den er angitt der, kan den ikke endres eller slettes her.',
        'every' => 'Alle tillatelser',
        'name' => 'Dette er navnet på superadminrollen. Bare en superadmin kan bruke det.',
        'held' => 'Denne brukeren er superadmin. Bare en superadmin kan endre det.',
    ],
    'delete' => [
        'nobody' => 'Ingen har denne rollen.',
        'description' => ':count bruker har denne rollen og mister den når den slettes.|:count brukere har denne rollen og mister den når den slettes.',
    ],
];
