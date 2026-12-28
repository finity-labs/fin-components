<?php

return [
    'model' => [
        'label' => 'role',
        'plural_label' => 'roles',
    ],
    'form' => [
        'name' => 'Name',
        'guard' => 'Guard',
        'guard_fixed' => 'The guard can\'t be changed after the role is created.',
    ],
    'table' => [
        'name' => 'Name',
        'guard' => 'Guard',
        'permissions' => 'Permissions',
        'users' => 'Users',
        'updated_at' => 'Updated at',
    ],
    'teams' => [
        'heading' => 'Roles per team are not supported yet',
        'description' => 'This app has the teams feature of spatie/laravel-permission switched on. This screen does not handle roles per team yet, so it lists nothing and changes nothing.',
    ],
    'select' => [
        'label' => 'Roles',
        'teams' => 'Roles per team are not supported yet, so roles cannot be assigned here.',
    ],
    'super_admin' => [
        'heading' => 'This role has every permission.',
        'description' => 'It is the super admin role named in config/fin-protector.php. While it is named there, it cannot be edited or deleted here.',
        'every' => 'Every permission',
        'name' => 'This is the name of the super admin role. Only a super admin can use it.',
        'held' => 'This user is a super admin. Only a super admin can change that.',
    ],
    'delete' => [
        'nobody' => 'Nobody holds this role.',
        'description' => ':count user holds this role and loses it when it is deleted.|:count users hold this role and lose it when it is deleted.',
    ],
];
