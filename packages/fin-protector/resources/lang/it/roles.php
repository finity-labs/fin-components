<?php

return [
    'model' => [
        'label' => 'ruolo',
        'plural_label' => 'ruoli',
    ],
    'form' => [
        'name' => 'Nome',
        'guard' => 'Guard',
        'guard_fixed' => 'Il guard non può essere modificato dopo la creazione del ruolo.',
    ],
    'table' => [
        'name' => 'Nome',
        'guard' => 'Guard',
        'permissions' => 'Permessi',
        'users' => 'Utenti',
        'updated_at' => 'Aggiornato il',
    ],
    'teams' => [
        'heading' => 'I ruoli per team non sono ancora supportati',
        'description' => 'Questa app ha attivato la funzione dei team di spatie/laravel-permission. Questa schermata non gestisce ancora i ruoli per team, quindi non elenca nulla e non modifica nulla.',
    ],
    'select' => [
        'label' => 'Ruoli',
        'teams' => 'I ruoli per team non sono ancora supportati, quindi qui non si possono assegnare ruoli.',
    ],
    'delete' => [
        'nobody' => 'Nessuno ha questo ruolo.',
        'description' => ':count utente ha questo ruolo e lo perde quando viene eliminato.|:count utenti hanno questo ruolo e lo perdono quando viene eliminato.',
    ],
];
