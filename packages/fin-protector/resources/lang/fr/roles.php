<?php

return [
    'model' => [
        'label' => 'rôle',
        'plural_label' => 'rôles',
    ],
    'form' => [
        'name' => 'Nom',
        'guard' => 'Guard',
        'guard_fixed' => 'Le guard ne peut plus être modifié une fois le rôle créé.',
    ],
    'table' => [
        'name' => 'Nom',
        'guard' => 'Guard',
        'permissions' => 'Permissions',
        'users' => 'Utilisateurs',
        'updated_at' => 'Mis à jour le',
    ],
    'teams' => [
        'heading' => 'Les rôles par équipe ne sont pas encore pris en charge',
        'description' => 'Cette application a activé la fonctionnalité d\'équipes de spatie/laravel-permission. Cet écran ne gère pas encore les rôles par équipe, il ne liste donc rien et ne modifie rien.',
    ],
    'select' => [
        'label' => 'Rôles',
        'teams' => 'Les rôles par équipe ne sont pas encore pris en charge, les rôles ne peuvent donc pas être attribués ici.',
    ],
    'delete' => [
        'nobody' => 'Personne ne détient ce rôle.',
        'description' => ':count utilisateur détient ce rôle et le perd lorsqu\'il est supprimé.|:count utilisateurs détiennent ce rôle et le perdent lorsqu\'il est supprimé.',
    ],
];
