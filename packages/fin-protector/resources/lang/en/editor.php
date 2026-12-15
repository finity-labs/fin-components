<?php

return [
    'panel' => ':panel panel',
    'general' => 'General',
    'open_all' => 'Open all',
    'close_all' => 'Close all',
    'types' => [
        'page' => 'page',
        'widget' => 'widget',
    ],
    'disabled' => [
        'character' => 'Not selectable: the key contains ":detail", which spatie reads as a separator or a wildcard.',
        'length' => 'Not selectable: the key is longer than the :detail characters the column holds.',
        'empty' => 'Not selectable: no key was built for this permission.',
        'digits' => 'Not selectable: the key ":detail" is made only of digits.',
    ],
    'unlisted' => 'This role also holds :count permission that isn\'t listed here|This role also holds :count permissions that aren\'t listed here',
    'collisions' => [
        'heading' => ':count permission is claimed more than once|:count permissions are claimed more than once',
        'same_key' => '{2} :names are one permission, :key. Ticking one ticks the other.|[3,*] :names are one permission, :key. Ticking one ticks the others.',
        'same_key_custom' => '{2} :names are one permission, :key. A role that holds it holds both.|[3,*] :names are one permission, :key. A role that holds it holds all of them.',
        'case_only' => ':keys differ only in upper and lower case. A database that compares names without case keeps them as one permission, and there ticking either box gives it.',
        'ability_name' => '{0} Whoever holds :key passes every :ability check, whatever a policy says.|{1} Whoever holds :key passes the :ability check on :models, whatever its policy says.|[2,*] Whoever holds :key passes the :ability check on :models, whatever their policies say.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (page)',
            'widget' => ':label (widget)',
            'plugin' => 'a custom permission of the :plugin plugin',
            'config' => 'a custom permission in the config',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' and ',
        ],
        'fix' => [
            'heading' => 'How to fix a permission that is claimed more than once',
            'same_key' => ':key: pin a key of its own on one of them, with key: or keys: in its attribute or under overrides in the config.',
            'case_only' => ':keys: pin one spelling on both, or another key on one of them.',
            'ability_name' => ':key: give the permission a key that isn\'t the name of an ability, so it answers no policy check.',
        ],
    ],
    'findings' => [
        'heading' => '{0} No mistakes in permission declarations (shown because debug is on)|{1} :count mistake in permission declarations (shown because debug is on)|[2,*] :count mistakes in permission declarations (shown because debug is on)',
    ],
    'validation' => [
        'list' => 'The permissions were not sent as a list.',
        'not_offered' => 'The permissions hold a key this role was not offered: :keys.|The permissions hold keys this role was not offered: :keys.',
        'not_offered_more' => 'The permissions hold keys this role was not offered: :keys and :count more.',
    ],
];
