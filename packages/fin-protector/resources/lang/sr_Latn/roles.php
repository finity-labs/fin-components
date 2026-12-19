<?php

return [
    'model' => [
        'label' => 'ulogu',
        'plural_label' => 'uloge',
    ],
    'form' => [
        'name' => 'Naziv',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard se ne može promeniti nakon što je uloga kreirana.',
    ],
    'table' => [
        'name' => 'Naziv',
        'guard' => 'Guard',
        'permissions' => 'Dozvole',
        'users' => 'Korisnici',
        'updated_at' => 'Ažurirano',
    ],
    'teams' => [
        'heading' => 'Uloge po timovima još nisu podržane',
        'description' => 'Ova aplikacija ima uključenu funkciju timova paketa spatie/laravel-permission. Ovaj ekran još ne podržava uloge po timovima, pa ništa ne prikazuje i ništa ne menja.',
    ],
    'select' => [
        'label' => 'Uloge',
        'teams' => 'Uloge po timovima još nisu podržane, pa se uloge ovde ne mogu dodeliti.',
    ],
    'delete' => [
        'nobody' => 'Ovu ulogu nema niko.',
        'description' => 'Korisnika koji imaju ovu ulogu i izgubiće je kada bude izbrisana: :count',
    ],
];
