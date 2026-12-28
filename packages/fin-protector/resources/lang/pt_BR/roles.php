<?php

return [
    'model' => [
        'label' => 'função',
        'plural_label' => 'funções',
    ],
    'form' => [
        'name' => 'Nome',
        'guard' => 'Guard',
        'guard_fixed' => 'O guard não pode ser alterado depois que a função é criada.',
    ],
    'table' => [
        'name' => 'Nome',
        'guard' => 'Guard',
        'permissions' => 'Permissões',
        'users' => 'Usuários',
        'updated_at' => 'Atualizado em',
    ],
    'teams' => [
        'heading' => 'Funções por equipe ainda não são suportadas',
        'description' => 'Este aplicativo está com a funcionalidade de equipes do spatie/laravel-permission ativada. Esta tela ainda não trata funções por equipe, então não lista nada e não altera nada.',
    ],
    'select' => [
        'label' => 'Funções',
        'teams' => 'Funções por equipe ainda não são suportadas, então não é possível atribuir funções aqui.',
    ],
    'super_admin' => [
        'heading' => 'Esta função tem todas as permissões.',
        'description' => 'É a função de super admin definida em config/fin-protector.php. Enquanto estiver definida lá, ela não pode ser editada nem excluída aqui.',
        'every' => 'Todas as permissões',
        'name' => 'Este é o nome da função de super admin. Somente um super admin pode usá-lo.',
        'held' => 'Este usuário é super admin. Somente um super admin pode mudar isso.',
    ],
    'delete' => [
        'nobody' => 'Ninguém tem esta função.',
        'description' => ':count usuário tem esta função e a perde quando ela for excluída.|:count usuários têm esta função e a perdem quando ela for excluída.',
    ],
];
