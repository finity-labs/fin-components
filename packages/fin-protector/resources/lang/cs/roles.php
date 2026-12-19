<?php

return [
    'model' => [
        'label' => 'roli',
        'plural_label' => 'role',
    ],
    'form' => [
        'name' => 'Název',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard nelze po vytvoření role změnit.',
    ],
    'table' => [
        'name' => 'Název',
        'guard' => 'Guard',
        'permissions' => 'Oprávnění',
        'users' => 'Uživatelé',
        'updated_at' => 'Upraveno',
    ],
    'teams' => [
        'heading' => 'Role podle týmů zatím nejsou podporovány',
        'description' => 'Tato aplikace má zapnutou funkci týmů ze spatie/laravel-permission. Tato obrazovka role podle týmů zatím nezpracovává, takže nic nezobrazuje a nic nemění.',
    ],
    'select' => [
        'label' => 'Role',
        'teams' => 'Role podle týmů zatím nejsou podporovány, takže zde role nelze přiřazovat.',
    ],
    'delete' => [
        'nobody' => 'Tuto roli nikdo nemá.',
        'description' => ':count uživatel má tuto roli a jejím smazáním ji ztratí.|:count uživatelé mají tuto roli a jejím smazáním ji ztratí.|:count uživatelů má tuto roli a jejím smazáním ji ztratí.',
    ],
];
