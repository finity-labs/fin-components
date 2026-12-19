<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'roller',
    ],
    'form' => [
        'name' => 'Ad',
        'guard' => 'Guard',
        'guard_fixed' => 'Rol oluşturulduktan sonra guard değiştirilemez.',
    ],
    'table' => [
        'name' => 'Ad',
        'guard' => 'Guard',
        'permissions' => 'Yetkiler',
        'users' => 'Kullanıcılar',
        'updated_at' => 'Güncellenme tarihi',
    ],
    'teams' => [
        'heading' => 'Takım bazında roller henüz desteklenmiyor',
        'description' => 'Bu uygulamada spatie/laravel-permission paketinin takımlar özelliği açık. Bu ekran takım bazında rolleri henüz işlemiyor, bu yüzden hiçbir şey listelemiyor ve hiçbir şeyi değiştirmiyor.',
    ],
    'select' => [
        'label' => 'Roller',
        'teams' => 'Takım bazında roller henüz desteklenmiyor, bu yüzden burada rol atanamaz.',
    ],
    'delete' => [
        'nobody' => 'Bu role kimse sahip değil.',
        'description' => ':count kullanıcı bu role sahip ve rol silindiğinde onu kaybeder.',
    ],
];
