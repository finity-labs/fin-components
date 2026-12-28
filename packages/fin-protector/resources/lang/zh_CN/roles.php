<?php

return [
    'model' => [
        'label' => '角色',
        'plural_label' => '角色',
    ],
    'form' => [
        'name' => '名称',
        'guard' => 'Guard',
        'guard_fixed' => '角色创建后无法更改 Guard。',
    ],
    'table' => [
        'name' => '名称',
        'guard' => 'Guard',
        'permissions' => '权限',
        'users' => '用户',
        'updated_at' => '更新时间',
    ],
    'teams' => [
        'heading' => '尚不支持按团队划分的角色',
        'description' => '此应用开启了 spatie/laravel-permission 的团队功能。此页面尚不能处理按团队划分的角色，因此不列出任何内容，也不做任何更改。',
    ],
    'select' => [
        'label' => '角色',
        'teams' => '尚不支持按团队划分的角色，因此无法在此分配角色。',
    ],
    'super_admin' => [
        'heading' => '此角色拥有所有权限。',
        'description' => '这是 config/fin-protector.php 中指定的超级管理员角色。只要其中仍指定此角色，就无法在此编辑或删除。',
        'every' => '所有权限',
        'name' => '这是超级管理员角色的名称。只有超级管理员可以使用。',
        'held' => '此用户是超级管理员。只有超级管理员可以更改这一点。',
    ],
    'delete' => [
        'nobody' => '没有用户拥有此角色。',
        'description' => ':count 名用户拥有此角色，删除后他们将失去此角色。',
    ],
];
