<?php

return [
    'model' => [
        'label' => 'rolę',
        'plural_label' => 'rolės',
    ],
    'form' => [
        'name' => 'Pavadinimas',
        'guard' => 'Guard',
        'guard_fixed' => 'Sukūrus rolę, guard pakeisti negalima.',
    ],
    'table' => [
        'name' => 'Pavadinimas',
        'guard' => 'Guard',
        'permissions' => 'Leidimai',
        'users' => 'Naudotojai',
        'updated_at' => 'Atnaujinta',
    ],
    'teams' => [
        'heading' => 'Rolės pagal komandas dar nepalaikomos',
        'description' => 'Šioje programoje įjungta spatie/laravel-permission komandų funkcija. Šis ekranas dar netvarko rolių pagal komandas, todėl nieko nerodo ir nieko nekeičia.',
    ],
    'select' => [
        'label' => 'Rolės',
        'teams' => 'Rolės pagal komandas dar nepalaikomos, todėl čia rolių priskirti negalima.',
    ],
    'delete' => [
        'nobody' => 'Šios rolės neturi nė vienas naudotojas.',
        'description' => ':count naudotojas turi šią rolę ir ją praras, kai ji bus ištrinta.|:count naudotojai turi šią rolę ir ją praras, kai ji bus ištrinta.|:count naudotojų turi šią rolę ir ją praras, kai ji bus ištrinta.',
    ],
];
