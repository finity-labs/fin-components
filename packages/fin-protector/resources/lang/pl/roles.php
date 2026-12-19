<?php

return [
    'model' => [
        'label' => 'rolę',
        'plural_label' => 'role',
    ],
    'form' => [
        'name' => 'Nazwa',
        'guard' => 'Guard',
        'guard_fixed' => 'Guarda nie można zmienić po utworzeniu roli.',
    ],
    'table' => [
        'name' => 'Nazwa',
        'guard' => 'Guard',
        'permissions' => 'Uprawnienia',
        'users' => 'Użytkownicy',
        'updated_at' => 'Zaktualizowano',
    ],
    'teams' => [
        'heading' => 'Role dla zespołów nie są jeszcze obsługiwane',
        'description' => 'Ta aplikacja ma włączoną funkcję zespołów ze spatie/laravel-permission. Ten ekran nie obsługuje jeszcze ról dla zespołów, więc niczego nie wyświetla i niczego nie zmienia.',
    ],
    'select' => [
        'label' => 'Role',
        'teams' => 'Role dla zespołów nie są jeszcze obsługiwane, więc nie można tu przypisywać ról.',
    ],
    'delete' => [
        'nobody' => 'Nikt nie ma tej roli.',
        'description' => ':count użytkownik ma tę rolę i straci ją po jej usunięciu.|:count użytkownicy mają tę rolę i stracą ją po jej usunięciu.|:count użytkowników ma tę rolę i straci ją po jej usunięciu.',
    ],
];
