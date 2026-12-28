<?php

return [
    'model' => [
        'label' => '역할',
        'plural_label' => '역할',
    ],
    'form' => [
        'name' => '이름',
        'guard' => '가드',
        'guard_fixed' => '역할을 만든 후에는 가드를 변경할 수 없습니다.',
    ],
    'table' => [
        'name' => '이름',
        'guard' => '가드',
        'permissions' => '권한',
        'users' => '사용자',
        'updated_at' => '수정 일시',
    ],
    'teams' => [
        'heading' => '팀별 역할은 아직 지원되지 않습니다',
        'description' => '이 앱은 spatie/laravel-permission의 팀 기능을 켜 두었습니다. 이 화면은 아직 팀별 역할을 처리하지 않으므로 아무것도 표시하지 않고 아무것도 변경하지 않습니다.',
    ],
    'select' => [
        'label' => '역할',
        'teams' => '팀별 역할은 아직 지원되지 않으므로 여기에서 역할을 할당할 수 없습니다.',
    ],
    'super_admin' => [
        'heading' => '이 역할에는 모든 권한이 있습니다.',
        'description' => 'config/fin-protector.php에 지정된 슈퍼 관리자 역할입니다. 그곳에 지정되어 있는 동안에는 여기에서 수정하거나 삭제할 수 없습니다.',
        'every' => '모든 권한',
        'name' => '슈퍼 관리자 역할의 이름입니다. 슈퍼 관리자만 사용할 수 있습니다.',
        'held' => '이 사용자는 슈퍼 관리자입니다. 슈퍼 관리자만 이를 변경할 수 있습니다.',
    ],
    'delete' => [
        'nobody' => '이 역할을 가진 사용자가 없습니다.',
        'description' => '사용자 :count명이 이 역할을 가지고 있으며, 역할이 삭제되면 이 역할을 잃습니다.',
    ],
];
