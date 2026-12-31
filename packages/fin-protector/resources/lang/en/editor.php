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
    'filters' => [
        'type' => 'Type',
        'package' => 'Package',
        'app' => 'App',
        'types' => [
            'resource' => 'Resource',
            'page' => 'Page',
            'widget' => 'Widget',
            'custom' => 'Custom permission',
        ],
    ],
    'disabled' => [
        'character' => 'Not selectable: the key contains ":detail", which spatie reads as a separator or a wildcard.',
        'length' => 'Not selectable: the key is longer than the :detail characters the column holds.',
        'empty' => 'Not selectable: no key was built for this permission.',
        'digits' => 'Not selectable: the key ":detail" is made only of digits.',
        'case' => 'Not selectable: the key differs from ":detail" only in upper and lower case.',
    ],
    'count' => ':selected of :total selected',
    'count_held' => ':selected of :total held',
    'marks' => [
        'none' => [
            'label' => 'No policy',
            'text' => 'The model has no policy, so these boxes decide nothing yet.',
        ],
        'none-strict' => [
            'label' => 'No policy',
            'text' => 'The model has no policy, so these boxes decide nothing yet. This panel uses strict authorization, so the resource answers with an error until the model has one.',
        ],
        'custom' => [
            'label' => 'Custom policy',
            'text' => 'The policy has rules of its own, so a tick may not be the whole answer.',
        ],
        'unenforced' => [
            'label' => 'Not enforced',
            'text' => 'Nothing checks this permission, so this box decides nothing yet.',
        ],
        'detail' => [
            'missing-method' => 'No policy method for: :abilities',
            'key-not-named' => 'The policy method does not check this permission: :abilities',
            'before' => 'The policy has a before() method, which can answer first.',
        ],
    ],
    'access' => [
        'label' => 'Panel access',
        'closed' => 'This role can\'t open this panel.',
    ],
    'shared' => [
        'label' => 'Shared',
        'all' => 'Shared with the :panels',
        'some' => '{1} :abilities is shared with the :panels|[2,*] :abilities are shared with the :panels',
        'same' => 'The same permission as :names',
        'same_some' => 'The same permission as :names: :abilities',
    ],
    'unlisted' => 'This role also holds :count permission that isn\'t listed here|This role also holds :count permissions that aren\'t listed here',
    'collisions' => [
        'heading' => ':count permission is claimed more than once|:count permissions are claimed more than once',
        'same_key' => '{2} :names are one permission, :key. Ticking one ticks the other.|[3,*] :names are one permission, :key. Ticking one ticks the others.',
        'same_key_custom' => '{2} :names are one permission, :key. A role that holds it holds both.|[3,*] :names are one permission, :key. A role that holds it holds all of them.',
        'case_only' => ':keys differ only in upper and lower case. A database that compares names without case keeps them as one permission, so their boxes can\'t be ticked.',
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
        'none' => 'No mistakes in permission declarations (shown because debug is on)',
        'heading' => ':count mistake in permission declarations (shown because debug is on)|:count mistakes in permission declarations (shown because debug is on)',
    ],
    'validation' => [
        'list' => 'The permissions were not sent as a list.',
        'not_offered' => 'The permissions hold a key this role was not offered: :keys.|The permissions hold keys this role was not offered: :keys.',
        'not_offered_more' => 'The permissions hold keys this role was not offered: :keys and :count more.',
        'other_spelling' => 'The database holds a ticked permission under another spelling and compares names without case, so it cannot be given as ticked: :names.|The database holds ticked permissions under another spelling and compares names without case, so they cannot be given as ticked: :names.',
        'no_guard' => 'This role has no guard, so no permission can be given to it here. Give the role a guard first.',
    ],
];
