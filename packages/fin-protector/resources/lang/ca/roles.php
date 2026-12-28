<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'rols',
    ],
    'form' => [
        'name' => 'Nom',
        'guard' => 'Guard',
        'guard_fixed' => 'El guard no es pot canviar després de crear el rol.',
    ],
    'table' => [
        'name' => 'Nom',
        'guard' => 'Guard',
        'permissions' => 'Permisos',
        'users' => 'Usuaris',
        'updated_at' => 'Actualitzat el',
    ],
    'teams' => [
        'heading' => 'Els rols per equip encara no són compatibles',
        'description' => 'Aquesta aplicació té activada la funció d\'equips de spatie/laravel-permission. Aquesta pantalla encara no gestiona rols per equip, així que no llista res ni canvia res.',
    ],
    'select' => [
        'label' => 'Rols',
        'teams' => 'Els rols per equip encara no són compatibles, així que aquí no es poden assignar rols.',
    ],
    'super_admin' => [
        'heading' => 'Aquest rol té tots els permisos.',
        'description' => 'És el rol de superadmin indicat a config/fin-protector.php. Mentre hi consti, aquí no es pot editar ni esborrar.',
        'every' => 'Tots els permisos',
        'name' => 'Aquest és el nom del rol de superadmin. Només un superadmin el pot fer servir.',
        'held' => 'Aquest usuari és superadmin. Només un superadmin ho pot canviar.',
    ],
    'delete' => [
        'nobody' => 'Ningú no té aquest rol.',
        'description' => ':count usuari té aquest rol i el perd quan s\'esborra.|:count usuaris tenen aquest rol i el perden quan s\'esborra.',
    ],
];
