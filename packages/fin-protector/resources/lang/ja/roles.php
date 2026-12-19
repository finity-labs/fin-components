<?php

return [
    'model' => [
        'label' => 'ロール',
        'plural_label' => 'ロール',
    ],
    'form' => [
        'name' => '名前',
        'guard' => 'ガード',
        'guard_fixed' => 'ロールの作成後はガードを変更できません。',
    ],
    'table' => [
        'name' => '名前',
        'guard' => 'ガード',
        'permissions' => '権限',
        'users' => 'ユーザー',
        'updated_at' => '更新日時',
    ],
    'teams' => [
        'heading' => 'チームごとのロールにはまだ対応していません',
        'description' => 'このアプリではspatie/laravel-permissionのチーム機能が有効になっています。この画面はまだチームごとのロールを扱えないため、何も表示せず、何も変更しません。',
    ],
    'select' => [
        'label' => 'ロール',
        'teams' => 'チームごとのロールにはまだ対応していないため、ここではロールを割り当てられません。',
    ],
    'delete' => [
        'nobody' => 'このロールを持つユーザーはいません。',
        'description' => ':count人のユーザーがこのロールを持っており、削除されるとこのロールを失います。',
    ],
];
