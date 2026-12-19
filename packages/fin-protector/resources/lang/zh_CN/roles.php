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
    'delete' => [
        'nobody' => '没有用户拥有此角色。',
        'description' => ':count 名用户拥有此角色，删除后他们将失去此角色。',
    ],
];
