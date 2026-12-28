<?php

return [
    'model' => [
        'label' => 'peranan',
        'plural_label' => 'peranan',
    ],
    'form' => [
        'name' => 'Nama',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard tidak boleh diubah selepas peranan dicipta.',
    ],
    'table' => [
        'name' => 'Nama',
        'guard' => 'Guard',
        'permissions' => 'Kebenaran',
        'users' => 'Pengguna',
        'updated_at' => 'Dikemas kini pada',
    ],
    'teams' => [
        'heading' => 'Peranan mengikut pasukan belum disokong',
        'description' => 'Aplikasi ini menghidupkan ciri pasukan spatie/laravel-permission. Skrin ini belum mengendalikan peranan mengikut pasukan, jadi ia tidak menyenaraikan apa-apa dan tidak mengubah apa-apa.',
    ],
    'select' => [
        'label' => 'Peranan',
        'teams' => 'Peranan mengikut pasukan belum disokong, jadi peranan tidak boleh ditetapkan di sini.',
    ],
    'super_admin' => [
        'heading' => 'Peranan ini memegang semua kebenaran.',
        'description' => 'Ini ialah peranan super admin yang dinamakan dalam config/fin-protector.php. Selagi ia dinamakan di sana, ia tidak boleh disunting atau dipadam di sini.',
        'every' => 'Semua kebenaran',
        'name' => 'Ini ialah nama peranan super admin. Hanya super admin boleh menggunakannya.',
        'held' => 'Pengguna ini ialah super admin. Hanya super admin boleh mengubah perkara itu.',
    ],
    'delete' => [
        'nobody' => 'Tiada sesiapa memegang peranan ini.',
        'description' => ':count pengguna memegang peranan ini dan akan kehilangannya apabila ia dipadam.',
    ],
];
