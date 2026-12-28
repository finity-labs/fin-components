<?php

return [
    'model' => [
        'label' => 'vlogo',
        'plural_label' => 'vloge',
    ],
    'form' => [
        'name' => 'Ime',
        'guard' => 'Guard',
        'guard_fixed' => 'Guarda po ustvarjanju vloge ni mogoče spremeniti.',
    ],
    'table' => [
        'name' => 'Ime',
        'guard' => 'Guard',
        'permissions' => 'Dovoljenja',
        'users' => 'Uporabniki',
        'updated_at' => 'Posodobljeno',
    ],
    'teams' => [
        'heading' => 'Vloge po ekipah še niso podprte',
        'description' => 'Ta aplikacija ima vklopljeno funkcijo ekip paketa spatie/laravel-permission. Ta zaslon vlog po ekipah še ne podpira, zato ničesar ne prikaže in ničesar ne spremeni.',
    ],
    'select' => [
        'label' => 'Vloge',
        'teams' => 'Vloge po ekipah še niso podprte, zato tu vlog ni mogoče dodeliti.',
    ],
    'super_admin' => [
        'heading' => 'Ta vloga ima vsa dovoljenja.',
        'description' => 'To je vloga superadmina, navedena v config/fin-protector.php. Dokler je tam navedena, je tu ni mogoče urediti ali izbrisati.',
        'every' => 'Vsa dovoljenja',
        'name' => 'To je ime vloge superadmina. Uporabi ga lahko samo superadmin.',
        'held' => 'Ta uporabnik je superadmin. To lahko spremeni samo superadmin.',
    ],
    'delete' => [
        'nobody' => 'Te vloge nima nihče.',
        'description' => ':count uporabnik ima to vlogo in jo bo izgubil, ko bo izbrisana.|:count uporabnika imata to vlogo in jo bosta izgubila, ko bo izbrisana.|:count uporabniki imajo to vlogo in jo bodo izgubili, ko bo izbrisana.|:count uporabnikov ima to vlogo in jo bo izgubilo, ko bo izbrisana.',
    ],
];
