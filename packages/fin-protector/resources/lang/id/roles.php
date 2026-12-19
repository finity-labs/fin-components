<?php

return [
    'model' => [
        'label' => 'peran',
        'plural_label' => 'peran',
    ],
    'form' => [
        'name' => 'Nama',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard tidak dapat diubah setelah peran dibuat.',
    ],
    'table' => [
        'name' => 'Nama',
        'guard' => 'Guard',
        'permissions' => 'Izin',
        'users' => 'Pengguna',
        'updated_at' => 'Diperbarui pada',
    ],
    'teams' => [
        'heading' => 'Peran per tim belum didukung',
        'description' => 'Aplikasi ini mengaktifkan fitur tim dari spatie/laravel-permission. Layar ini belum menangani peran per tim, jadi tidak menampilkan apa pun dan tidak mengubah apa pun.',
    ],
    'select' => [
        'label' => 'Peran',
        'teams' => 'Peran per tim belum didukung, jadi peran tidak dapat ditetapkan di sini.',
    ],
    'delete' => [
        'nobody' => 'Tidak ada yang memiliki peran ini.',
        'description' => ':count pengguna memiliki peran ini dan akan kehilangannya saat peran ini dihapus.',
    ],
];
