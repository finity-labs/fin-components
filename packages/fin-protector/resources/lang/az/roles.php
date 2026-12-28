<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'rollar',
    ],
    'form' => [
        'name' => 'Ad',
        'guard' => 'Guard',
        'guard_fixed' => 'Rol yaradıldıqdan sonra guard dəyişdirilə bilməz.',
    ],
    'table' => [
        'name' => 'Ad',
        'guard' => 'Guard',
        'permissions' => 'İcazələr',
        'users' => 'İstifadəçilər',
        'updated_at' => 'Yenilənmə tarixi',
    ],
    'teams' => [
        'heading' => 'Komandalar üzrə rollar hələ dəstəklənmir',
        'description' => 'Bu tətbiqdə spatie/laravel-permission paketinin komandalar funksiyası aktivdir. Bu ekran komandalar üzrə rolları hələ idarə etmir, ona görə də heç nəyi siyahıya almır və heç nəyi dəyişmir.',
    ],
    'select' => [
        'label' => 'Rollar',
        'teams' => 'Komandalar üzrə rollar hələ dəstəklənmir, ona görə də burada rol təyin etmək olmaz.',
    ],
    'super_admin' => [
        'heading' => 'Bu rol bütün icazələrə sahibdir.',
        'description' => 'Bu, config/fin-protector.php faylında göstərilən super admin roludur. Orada göstərildiyi müddətcə onu burada redaktə etmək və ya silmək olmaz.',
        'every' => 'Bütün icazələr',
        'name' => 'Bu, super admin rolunun adıdır. Ondan yalnız super admin istifadə edə bilər.',
        'held' => 'Bu istifadəçi super admindir. Bunu yalnız super admin dəyişə bilər.',
    ],
    'delete' => [
        'nobody' => 'Bu rol heç kimdə yoxdur.',
        'description' => ':count istifadəçi bu rola sahibdir və rol silindikdə onu itirir.',
    ],
];
