<?php

return [
    'model' => [
        'label' => '角色',
        'plural_label' => '角色',
    ],
    'form' => [
        'name' => '名稱',
        'guard' => 'Guard',
        'guard_fixed' => '角色建立後無法更改 Guard。',
    ],
    'table' => [
        'name' => '名稱',
        'guard' => 'Guard',
        'permissions' => '權限',
        'users' => '用戶',
        'updated_at' => '更新時間',
    ],
    'teams' => [
        'heading' => '暫不支援按團隊劃分的角色',
        'description' => '此應用程式已啟用 spatie/laravel-permission 的團隊功能。此頁面暫時未能處理按團隊劃分的角色，因此不會列出任何內容，亦不會作出任何更改。',
    ],
    'select' => [
        'label' => '角色',
        'teams' => '暫不支援按團隊劃分的角色，因此不能在此分配角色。',
    ],
    'delete' => [
        'nobody' => '沒有用戶擁有此角色。',
        'description' => '有 :count 名用戶擁有此角色，刪除後他們將失去此角色。',
    ],
];
