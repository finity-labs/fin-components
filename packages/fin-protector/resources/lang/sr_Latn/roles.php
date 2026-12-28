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
    'super_admin' => [
        'heading' => 'Ova uloga ima sve dozvole.',
        'description' => 'To je uloga super admina navedena u config/fin-protector.php. Dok je tamo navedena, ovde se ne može urediti ni izbrisati.',
        'every' => 'Sve dozvole',
        'name' => 'Ovo je naziv uloge super admina. Može ga koristiti samo super admin.',
        'held' => 'Ovaj korisnik je super admin. To može promeniti samo super admin.',
    ],
    'delete' => [
        'nobody' => 'Ovu ulogu nema niko.',
        'description' => 'Korisnika koji imaju ovu ulogu i izgubiće je kada bude izbrisana: :count',
    ],
];
