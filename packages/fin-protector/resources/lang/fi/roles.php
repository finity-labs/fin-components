<?php

return [
    'model' => [
        'label' => 'rooli',
        'plural_label' => 'roolit',
    ],
    'form' => [
        'name' => 'Nimi',
        'guard' => 'Guard',
        'guard_fixed' => 'Guardia ei voi muuttaa roolin luomisen jälkeen.',
    ],
    'table' => [
        'name' => 'Nimi',
        'guard' => 'Guard',
        'permissions' => 'Käyttöoikeudet',
        'users' => 'Käyttäjät',
        'updated_at' => 'Päivitetty',
    ],
    'teams' => [
        'heading' => 'Tiimikohtaisia rooleja ei vielä tueta',
        'description' => 'Tässä sovelluksessa on paketin spatie/laravel-permission tiimiominaisuus käytössä. Tämä näkymä ei vielä käsittele tiimikohtaisia rooleja, joten se ei listaa mitään eikä muuta mitään.',
    ],
    'select' => [
        'label' => 'Roolit',
        'teams' => 'Tiimikohtaisia rooleja ei vielä tueta, joten rooleja ei voi määrittää tässä.',
    ],
    'super_admin' => [
        'heading' => 'Tällä roolilla on kaikki käyttöoikeudet.',
        'description' => 'Se on superadmin-rooli, joka on nimetty tiedostossa config/fin-protector.php. Niin kauan kuin se on nimetty siellä, sitä ei voi muokata tai poistaa tässä.',
        'every' => 'Kaikki käyttöoikeudet',
        'name' => 'Tämä on superadmin-roolin nimi. Vain superadmin voi käyttää sitä.',
        'held' => 'Tämä käyttäjä on superadmin. Vain superadmin voi muuttaa sen.',
    ],
    'delete' => [
        'nobody' => 'Kenelläkään ei ole tätä roolia.',
        'description' => ':count käyttäjällä on tämä rooli, ja hän menettää sen, kun rooli poistetaan.|:count käyttäjällä on tämä rooli, ja he menettävät sen, kun rooli poistetaan.',
    ],
];
