<?php

return [
    'model' => [
        'label' => 'função',
        'plural_label' => 'funções',
    ],
    'form' => [
        'name' => 'Nome',
        'guard' => 'Guard',
        'guard_fixed' => 'O guard não pode ser alterado depois de a função ser criada.',
    ],
    'table' => [
        'name' => 'Nome',
        'guard' => 'Guard',
        'permissions' => 'Permissões',
        'users' => 'Utilizadores',
        'updated_at' => 'Alterado em',
    ],
    'teams' => [
        'heading' => 'As funções por equipa ainda não são suportadas',
        'description' => 'Esta aplicação tem ligada a funcionalidade de equipas de spatie/laravel-permission. Este ecrã ainda não trata funções por equipa, por isso não lista nada e não altera nada.',
    ],
    'select' => [
        'label' => 'Funções',
        'teams' => 'As funções por equipa ainda não são suportadas, por isso não é possível atribuir funções aqui.',
    ],
    'delete' => [
        'nobody' => 'Ninguém tem esta função.',
        'description' => ':count utilizador tem esta função e perde-a quando for eliminada.|:count utilizadores têm esta função e perdem-na quando for eliminada.',
    ],
];
