<?php

return [
    'model' => [
        'label' => 'rolu',
        'plural_label' => 'roly',
    ],
    'form' => [
        'name' => 'Názov',
        'guard' => 'Guard',
        'guard_fixed' => 'Guard nie je možné po vytvorení roly zmeniť.',
    ],
    'table' => [
        'name' => 'Názov',
        'guard' => 'Guard',
        'permissions' => 'Oprávnenia',
        'users' => 'Používatelia',
        'updated_at' => 'Upravené',
    ],
    'teams' => [
        'heading' => 'Roly podľa tímov zatiaľ nie sú podporované',
        'description' => 'Táto aplikácia má zapnutú funkciu tímov zo spatie/laravel-permission. Táto obrazovka roly podľa tímov zatiaľ nespracúva, takže nič nezobrazuje a nič nemení.',
    ],
    'select' => [
        'label' => 'Roly',
        'teams' => 'Roly podľa tímov zatiaľ nie sú podporované, takže tu roly nemožno priraďovať.',
    ],
    'delete' => [
        'nobody' => 'Túto rolu nikto nemá.',
        'description' => ':count používateľ má túto rolu a jej odstránením ju stratí.|:count používatelia majú túto rolu a jej odstránením ju stratia.|:count používateľov má túto rolu a jej odstránením ju stratí.',
    ],
];
