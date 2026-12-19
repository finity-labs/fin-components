<?php

return [
    'model' => [
        'label' => 'vai trò',
        'plural_label' => 'vai trò',
    ],
    'form' => [
        'name' => 'Tên',
        'guard' => 'Guard',
        'guard_fixed' => 'Không thể thay đổi guard sau khi vai trò đã được tạo.',
    ],
    'table' => [
        'name' => 'Tên',
        'guard' => 'Guard',
        'permissions' => 'Quyền',
        'users' => 'Người dùng',
        'updated_at' => 'Cập nhật lúc',
    ],
    'teams' => [
        'heading' => 'Chưa hỗ trợ vai trò theo nhóm',
        'description' => 'Ứng dụng này đang bật tính năng nhóm của spatie/laravel-permission. Màn hình này chưa xử lý vai trò theo nhóm, nên không liệt kê và không thay đổi gì.',
    ],
    'select' => [
        'label' => 'Vai trò',
        'teams' => 'Chưa hỗ trợ vai trò theo nhóm, nên không thể gán vai trò ở đây.',
    ],
    'delete' => [
        'nobody' => 'Không ai có vai trò này.',
        'description' => ':count người dùng có vai trò này và sẽ mất nó khi vai trò bị xóa.',
    ],
];
