<?php

return [
    'model' => [
        'label' => 'lomu',
        'plural_label' => 'lomas',
    ],
    'form' => [
        'name' => 'Nosaukums',
        'guard' => 'Guard',
        'guard_fixed' => 'Pēc lomas izveides guard nevar mainīt.',
    ],
    'table' => [
        'name' => 'Nosaukums',
        'guard' => 'Guard',
        'permissions' => 'Atļaujas',
        'users' => 'Lietotāji',
        'updated_at' => 'Atjaunināts',
    ],
    'teams' => [
        'heading' => 'Lomas pa komandām vēl netiek atbalstītas',
        'description' => 'Šajā lietotnē ir ieslēgta spatie/laravel-permission komandu funkcija. Šis ekrāns vēl neapstrādā lomas pa komandām, tāpēc tas neko neuzskaita un neko nemaina.',
    ],
    'select' => [
        'label' => 'Lomas',
        'teams' => 'Lomas pa komandām vēl netiek atbalstītas, tāpēc lomas šeit nevar piešķirt.',
    ],
    'super_admin' => [
        'heading' => 'Šai lomai ir visas atļaujas.',
        'description' => 'Tā ir superadministratora loma, kas norādīta failā config/fin-protector.php. Kamēr tā tur ir norādīta, to šeit nevar ne rediģēt, ne dzēst.',
        'every' => 'Visas atļaujas',
        'name' => 'Šis ir superadministratora lomas nosaukums. To var izmantot tikai superadministrators.',
        'held' => 'Šis lietotājs ir superadministrators. To var mainīt tikai superadministrators.',
    ],
    'delete' => [
        'nobody' => 'Šī loma nav nevienam lietotājam.',
        'description' => ':count lietotājiem ir šī loma, un, to dzēšot, tā viņiem tiks atņemta.|:count lietotājam ir šī loma, un, to dzēšot, tā tiks atņemta.|:count lietotājiem ir šī loma, un, to dzēšot, tā viņiem tiks atņemta.',
    ],
];
