<?php

return [
    'panel' => 'Panel de :panel',
    'general' => 'General',
    'open_all' => 'Expandir todo',
    'close_all' => 'Contraer todo',
    'types' => [
        'page' => 'página',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Tipo',
        'package' => 'Paquete',
        'app' => 'Aplicación',
        'types' => [
            'resource' => 'Recurso',
            'page' => 'Página',
            'widget' => 'Widget',
            'custom' => 'Permiso personalizado',
        ],
    ],
    'disabled' => [
        'character' => 'No seleccionable: la clave contiene «:detail», que spatie lee como separador o comodín.',
        'length' => 'No seleccionable: la clave supera los :detail caracteres que admite la columna.',
        'empty' => 'No seleccionable: no se generó ninguna clave para este permiso.',
        'digits' => 'No seleccionable: la clave «:detail» consta solo de dígitos.',
        'case' => 'No seleccionable: la clave solo se diferencia de «:detail» en mayúsculas y minúsculas.',
    ],
    'count' => ':selected de :total seleccionados',
    'count_held' => ':selected de :total asignados',
    'marks' => [
        'none' => [
            'label' => 'Sin política',
            'text' => 'El modelo no tiene política, así que estas casillas aún no deciden nada.',
        ],
        'none-strict' => [
            'label' => 'Sin política',
            'text' => 'El modelo no tiene política, así que estas casillas aún no deciden nada. Este panel usa autorización estricta, así que el recurso responde con un error hasta que el modelo tenga una.',
        ],
        'custom' => [
            'label' => 'Política personalizada',
            'text' => 'La política tiene reglas propias, así que una casilla marcada puede no ser toda la respuesta.',
        ],
        'unenforced' => [
            'label' => 'No exigido',
            'text' => 'Nada comprueba este permiso, así que esta casilla aún no decide nada.',
        ],
        'detail' => [
            'missing-method' => 'La política no tiene método para: :abilities',
            'key-not-named' => 'El método de la política no comprueba este permiso: :abilities',
            'before' => 'La política tiene un método before(), que puede responder primero.',
        ],
    ],
    'access' => [
        'label' => 'Acceso al panel',
        'closed' => 'Este rol no puede abrir este panel.',
    ],
    'shared' => [
        'label' => 'Compartido',
        'all' => 'Compartido con: :panels',
        'some' => '{1} :abilities se comparte con: :panels|[2,*] :abilities se comparten con: :panels',
        'same' => 'El mismo permiso que :names',
        'same_some' => 'El mismo permiso que :names: :abilities',
    ],
    'unlisted' => 'Este rol también tiene :count permiso que no aparece aquí|Este rol también tiene :count permisos que no aparecen aquí',
    'collisions' => [
        'heading' => ':count permiso se declara más de una vez|:count permisos se declaran más de una vez',
        'same_key' => '{2} :names son un mismo permiso, :key. Al marcar uno se marca el otro.|[3,*] :names son un mismo permiso, :key. Al marcar uno se marcan los demás.',
        'same_key_custom' => '{2} :names son un mismo permiso, :key. Un rol que lo tiene tiene ambos.|[3,*] :names son un mismo permiso, :key. Un rol que lo tiene los tiene todos.',
        'case_only' => ':keys solo se diferencian en mayúsculas y minúsculas. Una base de datos que compara nombres sin distinguir mayúsculas los guarda como un solo permiso, así que sus casillas no se pueden marcar.',
        'ability_name' => '{0} Quien tenga :key supera toda comprobación :ability, diga lo que diga una política.|{1} Quien tenga :key supera la comprobación :ability en :models, diga lo que diga su política.|[2,*] Quien tenga :key supera la comprobación :ability en :models, digan lo que digan sus políticas.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (página)',
            'widget' => ':label (widget)',
            'plugin' => 'un permiso personalizado del plugin :plugin',
            'config' => 'un permiso personalizado de la configuración',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' y ',
        ],
        'fix' => [
            'heading' => 'Cómo corregir un permiso que se declara más de una vez',
            'same_key' => ':key: fije una clave propia en uno de ellos, con key: o keys: en su atributo o en overrides de la configuración.',
            'case_only' => ':keys: fije una misma grafía en ambos, u otra clave en uno de ellos.',
            'ability_name' => ':key: dé al permiso una clave que no sea el nombre de una acción, para que no responda a ninguna comprobación de política.',
        ],
    ],
    'findings' => [
        'none' => 'No hay errores en las declaraciones de permisos (se muestra porque el modo de depuración está activado)',
        'heading' => ':count error en las declaraciones de permisos (se muestra porque el modo de depuración está activado)|:count errores en las declaraciones de permisos (se muestra porque el modo de depuración está activado)',
    ],
    'validation' => [
        'list' => 'Los permisos no se enviaron como una lista.',
        'not_offered' => 'Los permisos incluyen una clave que no se ofreció a este rol: :keys.|Los permisos incluyen claves que no se ofrecieron a este rol: :keys.',
        'not_offered_more' => 'Los permisos incluyen claves que no se ofrecieron a este rol: :keys y :count más.',
        'other_spelling' => 'La base de datos tiene un permiso marcado con otra grafía y compara nombres sin distinguir mayúsculas, así que no se puede dar como marcado: :names.|La base de datos tiene permisos marcados con otra grafía y compara nombres sin distinguir mayúsculas, así que no se pueden dar como marcados: :names.',
        'no_guard' => 'Este rol no tiene guard, así que aquí no se le puede dar ningún permiso. Asigne primero un guard al rol.',
    ],
];
