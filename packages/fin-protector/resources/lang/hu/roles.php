<?php

return [
    'model' => [
        'label' => 'szerepkör',
        'plural_label' => 'szerepkörök',
    ],
    'form' => [
        'name' => 'Név',
        'guard' => 'Guard',
        'guard_fixed' => 'A guard a szerepkör létrehozása után nem módosítható.',
    ],
    'table' => [
        'name' => 'Név',
        'guard' => 'Guard',
        'permissions' => 'Jogosultságok',
        'users' => 'Felhasználók',
        'updated_at' => 'Módosítva',
    ],
    'teams' => [
        'heading' => 'A csapatonkénti szerepkörök még nem támogatottak',
        'description' => 'Ebben az alkalmazásban be van kapcsolva a spatie/laravel-permission csapatok funkciója. Ez a képernyő még nem kezeli a csapatonkénti szerepköröket, ezért nem listáz és nem módosít semmit.',
    ],
    'select' => [
        'label' => 'Szerepkörök',
        'teams' => 'A csapatonkénti szerepkörök még nem támogatottak, ezért itt nem rendelhetők hozzá szerepkörök.',
    ],
    'delete' => [
        'nobody' => 'Ezzel a szerepkörrel senki sem rendelkezik.',
        'description' => ':count felhasználó rendelkezik ezzel a szerepkörrel, és törléskor elveszíti.|:count felhasználó rendelkezik ezzel a szerepkörrel, és törléskor elveszíti.',
    ],
];
