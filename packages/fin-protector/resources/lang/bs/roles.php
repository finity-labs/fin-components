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
    'delete' => [
        'nobody' => 'Ovu ulogu nema niko.',
        'description' => ':count korisnik ima ovu ulogu i izgubit će je kada uloga bude izbrisana.|:count korisnika imaju ovu ulogu i izgubit će je kada uloga bude izbrisana.|:count korisnika ima ovu ulogu i izgubit će je kada uloga bude izbrisana.',
    ],
];
