<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'roluri',
    ],
    'form' => [
        'name' => 'Nume',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard-ul nu poate fi schimbat după crearea rolului.',
    ],
    'table' => [
        'name' => 'Nume',
        'guard' => 'Guard',
        'permissions' => 'Permisiuni',
        'users' => 'Utilizatori',
        'updated_at' => 'Actualizat la',
    ],
    'teams' => [
        'heading' => 'Rolurile pe echipă nu sunt încă acceptate',
        'description' => 'Această aplicație are activată funcția de echipe din spatie/laravel-permission. Acest ecran nu gestionează încă rolurile pe echipă, așa că nu listează nimic și nu modifică nimic.',
    ],
    'select' => [
        'label' => 'Roluri',
        'teams' => 'Rolurile pe echipă nu sunt încă acceptate, așa că rolurile nu pot fi atribuite aici.',
    ],
    'delete' => [
        'nobody' => 'Niciun utilizator nu deține acest rol.',
        'description' => ':count utilizator deține acest rol și îl pierde când rolul este șters.|:count utilizatori dețin acest rol și îl pierd când rolul este șters.|:count de utilizatori dețin acest rol și îl pierd când rolul este șters.',
    ],
];
