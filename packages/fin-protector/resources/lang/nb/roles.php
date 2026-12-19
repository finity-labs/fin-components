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
    'delete' => [
        'nobody' => 'Ingen har denne rollen.',
        'description' => ':count bruker har denne rollen og mister den når den slettes.|:count brukere har denne rollen og mister den når den slettes.',
    ],
];
