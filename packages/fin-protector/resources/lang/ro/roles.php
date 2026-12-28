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
    'super_admin' => [
        'heading' => 'Acest rol deține toate permisiunile.',
        'description' => 'Este rolul de super admin indicat în config/fin-protector.php. Cât timp este indicat acolo, nu poate fi editat sau șters aici.',
        'every' => 'Toate permisiunile',
        'name' => 'Acesta este numele rolului de super admin. Doar un super admin îl poate folosi.',
        'held' => 'Acest utilizator este super admin. Doar un super admin poate schimba acest lucru.',
    ],
    'delete' => [
        'nobody' => 'Niciun utilizator nu deține acest rol.',
        'description' => ':count utilizator deține acest rol și îl pierde când rolul este șters.|:count utilizatori dețin acest rol și îl pierd când rolul este șters.|:count de utilizatori dețin acest rol și îl pierd când rolul este șters.',
    ],
];
