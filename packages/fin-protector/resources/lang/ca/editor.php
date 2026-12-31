<?php

return [
    'panel' => 'Panell :panel',
    'general' => 'General',
    'open_all' => 'Desplegar tots',
    'close_all' => 'Replegar tots',
    'types' => [
        'page' => 'pàgina',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Tipus',
        'package' => 'Paquet',
        'app' => 'Aplicació',
        'types' => [
            'resource' => 'Recurs',
            'page' => 'Pàgina',
            'widget' => 'Widget',
            'custom' => 'Permís personalitzat',
        ],
    ],
    'disabled' => [
        'character' => 'No es pot seleccionar: la clau conté «:detail», que spatie llegeix com a separador o com a comodí.',
        'length' => 'No es pot seleccionar: la clau supera els :detail caràcters que admet la columna.',
        'empty' => 'No es pot seleccionar: no s\'ha generat cap clau per a aquest permís.',
        'digits' => 'No es pot seleccionar: la clau «:detail» només conté dígits.',
        'case' => 'No es pot seleccionar: la clau només es diferencia de «:detail» en majúscules i minúscules.',
    ],
    'count' => 'Seleccionats: :selected de :total',
    'count_held' => 'Assignats: :selected de :total',
    'marks' => [
        'none' => [
            'label' => 'Sense política',
            'text' => 'El model no té cap política, així que aquestes caselles encara no decideixen res.',
        ],
        'none-strict' => [
            'label' => 'Sense política',
            'text' => 'El model no té cap política, així que aquestes caselles encara no decideixen res. Aquest panell fa servir l\'autorització estricta, així que el recurs respon amb un error fins que el model en tingui una.',
        ],
        'custom' => [
            'label' => 'Política personalitzada',
            'text' => 'La política té regles pròpies, així que una casella marcada potser no és tota la resposta.',
        ],
        'unenforced' => [
            'label' => 'No exigit',
            'text' => 'Res no comprova aquest permís, així que aquesta casella encara no decideix res.',
        ],
        'detail' => [
            'missing-method' => 'Cap mètode de la política per a: :abilities',
            'key-not-named' => 'El mètode de la política no comprova aquest permís: :abilities',
            'before' => 'La política té un mètode before(), que pot respondre primer.',
        ],
    ],
    'access' => [
        'label' => 'Accés al panell',
        'closed' => 'Aquest rol no pot obrir aquest panell.',
    ],
    'shared' => [
        'label' => 'Compartit',
        'all' => 'Compartit amb: :panels',
        'some' => '{1} :abilities es comparteix amb: :panels|[2,*] :abilities es comparteixen amb: :panels',
        'same' => 'El mateix permís que :names',
        'same_some' => 'El mateix permís que :names: :abilities',
    ],
    'unlisted' => 'Aquest rol també té :count permís que no apareix aquí|Aquest rol també té :count permisos que no apareixen aquí',
    'collisions' => [
        'heading' => ':count permís es declara més d\'una vegada|:count permisos es declaren més d\'una vegada',
        'same_key' => '{2} :names són un sol permís, :key. Marcar-ne un marca l\'altre.|[3,*] :names són un sol permís, :key. Marcar-ne un marca els altres.',
        'same_key_custom' => '{2} :names són un sol permís, :key. Un rol que el té els té tots dos.|[3,*] :names són un sol permís, :key. Un rol que el té els té tots.',
        'case_only' => ':keys només es diferencien en majúscules i minúscules. Una base de dades que compara els noms sense distingir majúscules els desa com un sol permís, així que les seves caselles no es poden marcar.',
        'ability_name' => '{0} Qui té :key supera tota comprovació de :ability, digui el que digui una política.|{1} Qui té :key supera la comprovació de :ability a :models, digui el que digui la seva política.|[2,*] Qui té :key supera la comprovació de :ability a :models, digui el que diguin les seves polítiques.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (pàgina)',
            'widget' => ':label (widget)',
            'plugin' => 'un permís personalitzat del plugin :plugin',
            'config' => 'un permís personalitzat de la configuració',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' i ',
        ],
        'fix' => [
            'heading' => 'Com resoldre un permís que es declara més d\'una vegada',
            'same_key' => ':key: cal fixar una clau pròpia en un d\'ells, amb key: o keys: al seu atribut o a overrides de la configuració.',
            'case_only' => ':keys: cal fixar una sola grafia per a tots dos, o una altra clau per a un d\'ells.',
            'ability_name' => ':key: cal donar al permís una clau que no sigui el nom d\'una acció, perquè no respongui a cap comprovació de política.',
        ],
    ],
    'findings' => [
        'none' => 'Cap error en les declaracions de permisos (es mostra perquè el mode de depuració està activat)',
        'heading' => ':count error en les declaracions de permisos (es mostra perquè el mode de depuració està activat)|:count errors en les declaracions de permisos (es mostren perquè el mode de depuració està activat)',
    ],
    'validation' => [
        'list' => 'Els permisos no s\'han enviat com a llista.',
        'not_offered' => 'Els permisos inclouen una clau que no s\'ha ofert a aquest rol: :keys.|Els permisos inclouen claus que no s\'han ofert a aquest rol: :keys.',
        'not_offered_more' => 'Els permisos inclouen claus que no s\'han ofert a aquest rol: :keys i :count més.',
        'other_spelling' => 'La base de dades té un permís marcat amb una altra grafia i compara els noms sense distingir majúscules, així que no es pot assignar com a marcat: :names.|La base de dades té permisos marcats amb una altra grafia i compara els noms sense distingir majúscules, així que no es poden assignar com a marcats: :names.',
        'no_guard' => 'Aquest rol no té cap guard, així que aquí no se li pot donar cap permís. Primer cal donar un guard al rol.',
    ],
];
