<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'roles',
    ],
    'form' => [
        'name' => 'Nombre',
        'guard' => 'Guard',
        'guard_fixed' => 'El guard no se puede cambiar después de crear el rol.',
    ],
    'table' => [
        'name' => 'Nombre',
        'guard' => 'Guard',
        'permissions' => 'Permisos',
        'users' => 'Usuarios',
        'updated_at' => 'Actualizado el',
    ],
    'teams' => [
        'heading' => 'Aún no se admiten roles por equipo',
        'description' => 'Esta aplicación tiene activada la función de equipos de spatie/laravel-permission. Esta pantalla aún no gestiona roles por equipo, así que no lista nada ni cambia nada.',
    ],
    'select' => [
        'label' => 'Roles',
        'teams' => 'Aún no se admiten roles por equipo, así que aquí no se pueden asignar roles.',
    ],
    'super_admin' => [
        'heading' => 'Este rol tiene todos los permisos.',
        'description' => 'Es el rol de superadmin indicado en config/fin-protector.php. Mientras figure allí, no se puede editar ni borrar aquí.',
        'every' => 'Todos los permisos',
        'name' => 'Este es el nombre del rol de superadmin. Solo un superadmin puede usarlo.',
        'held' => 'Este usuario es superadmin. Solo un superadmin puede cambiar eso.',
    ],
    'delete' => [
        'nobody' => 'Nadie tiene este rol.',
        'description' => ':count usuario tiene este rol y lo pierde cuando se borra.|:count usuarios tienen este rol y lo pierden cuando se borra.',
    ],
];
