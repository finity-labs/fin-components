<?php

return [
    'model' => [
        'label' => 'roll',
        'plural_label' => 'roller',
    ],
    'form' => [
        'name' => 'Namn',
        'guard' => 'Guard',
        'guard_fixed' => 'Guarden kan inte ändras efter att rollen har skapats.',
    ],
    'table' => [
        'name' => 'Namn',
        'guard' => 'Guard',
        'permissions' => 'Behörigheter',
        'users' => 'Användare',
        'updated_at' => 'Uppdaterad',
    ],
    'teams' => [
        'heading' => 'Roller per team stöds inte än',
        'description' => 'Den här appen har teamfunktionen i spatie/laravel-permission påslagen. Den här vyn hanterar inte roller per team än, så den listar ingenting och ändrar ingenting.',
    ],
    'select' => [
        'label' => 'Roller',
        'teams' => 'Roller per team stöds inte än, så roller kan inte tilldelas här.',
    ],
    'delete' => [
        'nobody' => 'Ingen har den här rollen.',
        'description' => ':count användare har den här rollen och förlorar den när den raderas.|:count användare har den här rollen och förlorar den när den raderas.',
    ],
];
