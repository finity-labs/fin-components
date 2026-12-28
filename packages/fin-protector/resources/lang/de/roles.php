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
    'super_admin' => [
        'heading' => 'Diese Rolle hat alle Berechtigungen.',
        'description' => 'Es ist die Super-Admin-Rolle, die in config/fin-protector.php steht. Solange sie dort steht, kann sie hier weder bearbeitet noch gelöscht werden.',
        'every' => 'Alle Berechtigungen',
        'name' => 'Das ist der Name der Super-Admin-Rolle. Nur ein Super-Admin kann ihn verwenden.',
        'held' => 'Dieser Benutzer ist ein Super-Admin. Nur ein Super-Admin kann das ändern.',
    ],
    'delete' => [
        'nobody' => 'Niemand hat diese Rolle.',
        'description' => ':count Benutzer hat diese Rolle und verliert sie, wenn sie gelöscht wird.|:count Benutzer haben diese Rolle und verlieren sie, wenn sie gelöscht wird.',
    ],
];
