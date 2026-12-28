<?php

return [
    'model' => [
        'label' => 'ulogu',
        'plural_label' => 'uloge',
    ],
    'form' => [
        'name' => 'Naziv',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard se ne može promijeniti nakon što je uloga kreirana.',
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
        'description' => 'Ova aplikacija ima uključenu funkciju timova paketa spatie/laravel-permission. Ovaj ekran još ne podržava uloge po timovima, pa ništa ne prikazuje i ništa ne mijenja.',
    ],
    'select' => [
        'label' => 'Uloge',
        'teams' => 'Uloge po timovima još nisu podržane, pa se uloge ovdje ne mogu dodijeliti.',
    ],
    'super_admin' => [
        'heading' => 'Ova uloga ima sve dozvole.',
        'description' => 'To je uloga superadmina navedena u config/fin-protector.php. Dok je tamo navedena, ovdje se ne može urediti ni izbrisati.',
        'every' => 'Sve dozvole',
        'name' => 'Ovo je naziv uloge superadmina. Može ga koristiti samo superadmin.',
        'held' => 'Ovaj korisnik je superadmin. To može promijeniti samo superadmin.',
    ],
    'delete' => [
        'nobody' => 'Ovu ulogu nema niko.',
        'description' => ':count korisnik ima ovu ulogu i izgubit će je kada uloga bude izbrisana.|:count korisnika imaju ovu ulogu i izgubit će je kada uloga bude izbrisana.|:count korisnika ima ovu ulogu i izgubit će je kada uloga bude izbrisana.',
    ],
];
