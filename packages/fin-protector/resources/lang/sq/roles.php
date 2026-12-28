<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'role',
    ],
    'form' => [
        'name' => 'Emri',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard-i nuk mund të ndryshohet pasi të jetë krijuar roli.',
    ],
    'table' => [
        'name' => 'Emri',
        'guard' => 'Guard',
        'permissions' => 'Lejet',
        'users' => 'Përdoruesit',
        'updated_at' => 'Përditësuar më',
    ],
    'teams' => [
        'heading' => 'Rolet sipas ekipit nuk mbështeten ende',
        'description' => 'Ky aplikacion e ka të aktivizuar veçorinë e ekipeve të spatie/laravel-permission. Ky ekran ende nuk i trajton rolet sipas ekipit, ndaj nuk liston asgjë dhe nuk ndryshon asgjë.',
    ],
    'select' => [
        'label' => 'Rolet',
        'teams' => 'Rolet sipas ekipit nuk mbështeten ende, ndaj rolet nuk mund të caktohen këtu.',
    ],
    'super_admin' => [
        'heading' => 'Ky rol i ka të gjitha lejet.',
        'description' => 'Është roli i super adminit i përcaktuar në config/fin-protector.php. Për sa kohë është i përcaktuar atje, nuk mund të modifikohet ose të fshihet këtu.',
        'every' => 'Të gjitha lejet',
        'name' => 'Ky është emri i rolit të super adminit. Vetëm një super admin mund ta përdorë.',
        'held' => 'Ky përdorues është super admin. Vetëm një super admin mund ta ndryshojë këtë.',
    ],
    'delete' => [
        'nobody' => 'Askush nuk e ka këtë rol.',
        'description' => ':count përdorues e ka këtë rol dhe e humbet kur roli fshihet.|:count përdorues e kanë këtë rol dhe e humbasin kur roli fshihet.',
    ],
];
