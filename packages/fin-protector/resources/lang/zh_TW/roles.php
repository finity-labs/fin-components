<?php

return [
    'model' => [
        'label' => '角色',
        'plural_label' => '角色',
    ],
    'form' => [
        'name' => '名稱',
        'guard' => 'Guard',
        'guard_fixed' => '角色建立後無法變更 Guard。',
    ],
    'table' => [
        'name' => '名稱',
        'guard' => 'Guard',
        'permissions' => '權限',
        'users' => '使用者',
        'updated_at' => '更新時間',
    ],
    'teams' => [
        'heading' => '尚不支援依團隊區分的角色',
        'description' => '此應用程式已啟用 spatie/laravel-permission 的團隊功能。此畫面尚無法處理依團隊區分的角色，因此不會列出任何項目，也不會做任何變更。',
    ],
    'select' => [
        'label' => '角色',
        'teams' => '尚不支援依團隊區分的角色，因此無法在此指派角色。',
    ],
    'delete' => [
        'nobody' => '沒有使用者擁有此角色。',
        'description' => '有 :count 位使用者擁有此角色，刪除後他們將失去此角色。',
    ],
];
