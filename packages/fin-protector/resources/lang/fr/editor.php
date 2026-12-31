<?php

return [
    'panel' => 'Panneau :panel',
    'general' => 'Général',
    'open_all' => 'Tout déplier',
    'close_all' => 'Tout plier',
    'types' => [
        'page' => 'page',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Type',
        'package' => 'Paquet',
        'app' => 'Application',
        'types' => [
            'resource' => 'Ressource',
            'page' => 'Page',
            'widget' => 'Widget',
            'custom' => 'Permission personnalisée',
        ],
    ],
    'disabled' => [
        'character' => 'Non sélectionnable : la clé contient « :detail », que spatie lit comme un séparateur ou un caractère générique.',
        'length' => 'Non sélectionnable : la clé dépasse les :detail caractères que la colonne peut contenir.',
        'empty' => 'Non sélectionnable : aucune clé n\'a été construite pour cette permission.',
        'digits' => 'Non sélectionnable : la clé « :detail » ne contient que des chiffres.',
        'case' => 'Non sélectionnable : la clé ne diffère de « :detail » que par les majuscules et les minuscules.',
    ],
    'count' => 'Sélectionnées : :selected sur :total',
    'count_held' => 'Attribuées : :selected sur :total',
    'marks' => [
        'none' => [
            'label' => 'Aucune policy',
            'text' => 'Le modèle n\'a pas de policy, ces cases ne décident donc encore rien.',
        ],
        'none-strict' => [
            'label' => 'Aucune policy',
            'text' => 'Le modèle n\'a pas de policy, ces cases ne décident donc encore rien. Ce panneau utilise l\'autorisation stricte, la ressource répond donc par une erreur tant que le modèle n\'en a pas.',
        ],
        'custom' => [
            'label' => 'Policy personnalisée',
            'text' => 'La policy a ses propres règles, une case cochée n\'est donc peut-être pas toute la réponse.',
        ],
        'unenforced' => [
            'label' => 'Non appliquée',
            'text' => 'Rien ne vérifie cette permission, cette case ne décide donc encore rien.',
        ],
        'detail' => [
            'missing-method' => 'Aucune méthode de policy pour : :abilities',
            'key-not-named' => 'La méthode de policy ne vérifie pas cette permission : :abilities',
            'before' => 'La policy a une méthode before(), qui peut répondre en premier.',
        ],
    ],
    'access' => [
        'label' => 'Accès au panneau',
        'closed' => 'Ce rôle ne peut pas ouvrir ce panneau.',
    ],
    'shared' => [
        'label' => 'Partagé',
        'all' => 'Partagé avec : :panels',
        'some' => '{1} :abilities est partagé avec : :panels|[2,*] :abilities sont partagés avec : :panels',
        'same' => 'La même permission que :names',
        'same_some' => 'La même permission que :names : :abilities',
    ],
    'unlisted' => 'Ce rôle détient aussi :count permission qui n\'est pas listée ici|Ce rôle détient aussi :count permissions qui ne sont pas listées ici',
    'collisions' => [
        'heading' => ':count permission est déclarée plus d\'une fois|:count permissions sont déclarées plus d\'une fois',
        'same_key' => '{2} :names sont une seule et même permission, :key. Cocher une case coche l\'autre.|[3,*] :names sont une seule et même permission, :key. Cocher une case coche les autres.',
        'same_key_custom' => '{2} :names sont une seule et même permission, :key. Un rôle qui la détient détient les deux.|[3,*] :names sont une seule et même permission, :key. Un rôle qui la détient les détient tous.',
        'case_only' => ':keys ne diffèrent que par les majuscules et les minuscules. Une base de données qui compare les noms sans tenir compte de la casse les garde comme une seule permission, leurs cases ne peuvent donc pas être cochées.',
        'ability_name' => '{0} Quiconque détient :key passe toute vérification :ability, quoi que dise une policy.|{1} Quiconque détient :key passe la vérification :ability sur :models, quoi que dise sa policy.|[2,*] Quiconque détient :key passe la vérification :ability sur :models, quoi que disent leurs policies.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (page)',
            'widget' => ':label (widget)',
            'plugin' => 'une permission personnalisée du plugin :plugin',
            'config' => 'une permission personnalisée de la configuration',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' et ',
        ],
        'fix' => [
            'heading' => 'Comment corriger une permission déclarée plus d\'une fois',
            'same_key' => ':key : fixez une clé propre sur l\'une des entrées, avec key: ou keys: dans son attribut ou sous overrides dans la configuration.',
            'case_only' => ':keys : fixez une seule orthographe pour les deux, ou une autre clé sur l\'une des entrées.',
            'ability_name' => ':key : donnez à la permission une clé qui n\'est pas le nom d\'une action, pour qu\'elle ne réponde à aucune vérification de policy.',
        ],
    ],
    'findings' => [
        'none' => 'Aucune erreur dans les déclarations de permissions (affiché car le mode débogage est activé)',
        'heading' => ':count erreur dans les déclarations de permissions (affiché car le mode débogage est activé)|:count erreurs dans les déclarations de permissions (affiché car le mode débogage est activé)',
    ],
    'validation' => [
        'list' => 'Les permissions n\'ont pas été envoyées sous forme de liste.',
        'not_offered' => 'Les permissions contiennent une clé qui n\'a pas été proposée à ce rôle : :keys.|Les permissions contiennent des clés qui n\'ont pas été proposées à ce rôle : :keys.',
        'not_offered_more' => 'Les permissions contiennent des clés qui n\'ont pas été proposées à ce rôle : :keys et :count de plus.',
        'other_spelling' => 'La base de données contient une permission cochée sous une autre orthographe et compare les noms sans tenir compte de la casse, elle ne peut donc pas être donnée comme cochée : :names.|La base de données contient des permissions cochées sous une autre orthographe et compare les noms sans tenir compte de la casse, elles ne peuvent donc pas être données comme cochées : :names.',
        'no_guard' => 'Ce rôle n\'a pas de guard, aucune permission ne peut donc lui être donnée ici. Donnez d\'abord un guard au rôle.',
    ],
];
