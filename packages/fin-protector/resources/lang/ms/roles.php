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
    'delete' => [
        'nobody' => 'Tiada sesiapa memegang peranan ini.',
        'description' => ':count pengguna memegang peranan ini dan akan kehilangannya apabila ia dipadam.',
    ],
];
