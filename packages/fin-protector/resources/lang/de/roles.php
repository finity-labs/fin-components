<?php

return [
    'model' => [
        'label' => 'Rolle',
        'plural_label' => 'Rollen',
    ],
    'form' => [
        'name' => 'Name',
        'guard' => 'Guard',
        'guard_fixed' => 'Der Guard kann nach dem Erstellen der Rolle nicht mehr geändert werden.',
    ],
    'table' => [
        'name' => 'Name',
        'guard' => 'Guard',
        'permissions' => 'Berechtigungen',
        'users' => 'Benutzer',
        'updated_at' => 'Aktualisiert am',
    ],
    'teams' => [
        'heading' => 'Rollen pro Team werden noch nicht unterstützt',
        'description' => 'In dieser App ist die Team-Funktion von spatie/laravel-permission aktiviert. Diese Seite verwaltet noch keine Rollen pro Team, daher listet sie nichts auf und ändert nichts.',
    ],
    'select' => [
        'label' => 'Rollen',
        'teams' => 'Rollen pro Team werden noch nicht unterstützt, daher können hier keine Rollen zugewiesen werden.',
    ],
    'delete' => [
        'nobody' => 'Niemand hat diese Rolle.',
        'description' => ':count Benutzer hat diese Rolle und verliert sie, wenn sie gelöscht wird.|:count Benutzer haben diese Rolle und verlieren sie, wenn sie gelöscht wird.',
    ],
];
