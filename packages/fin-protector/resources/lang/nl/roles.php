<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'rollen',
    ],
    'form' => [
        'name' => 'Naam',
        'guard' => 'Guard',
        'guard_fixed' => 'De guard kan niet meer worden gewijzigd nadat de rol is aangemaakt.',
    ],
    'table' => [
        'name' => 'Naam',
        'guard' => 'Guard',
        'permissions' => 'Machtigingen',
        'users' => 'Gebruikers',
        'updated_at' => 'Bijgewerkt op',
    ],
    'teams' => [
        'heading' => 'Rollen per team worden nog niet ondersteund',
        'description' => 'Deze app heeft de teamfunctie van spatie/laravel-permission ingeschakeld. Dit scherm verwerkt nog geen rollen per team, dus toont het niets en wijzigt het niets.',
    ],
    'select' => [
        'label' => 'Rollen',
        'teams' => 'Rollen per team worden nog niet ondersteund, dus hier kunnen geen rollen worden toegewezen.',
    ],
    'super_admin' => [
        'heading' => 'Deze rol heeft alle machtigingen.',
        'description' => 'Het is de superadminrol die in config/fin-protector.php staat. Zolang ze daar staat, kan ze hier niet worden bewerkt of verwijderd.',
        'every' => 'Alle machtigingen',
        'name' => 'Dit is de naam van de superadminrol. Alleen een superadmin kan die gebruiken.',
        'held' => 'Deze gebruiker is een superadmin. Alleen een superadmin kan dat wijzigen.',
    ],
    'delete' => [
        'nobody' => 'Niemand heeft deze rol.',
        'description' => ':count gebruiker heeft deze rol en verliest die wanneer ze wordt verwijderd.|:count gebruikers hebben deze rol en verliezen die wanneer ze wordt verwijderd.',
    ],
];
