<?php

return [
    'panel' => ':panel panel',
    'general' => 'Pangngai',
    'open_all' => 'Avaia hawnna',
    'close_all' => 'Avaia khârna',
    'types' => [
        'page' => 'phek',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Chi',
        'package' => 'Package',
        'app' => 'App',
        'types' => [
            'resource' => 'Resource',
            'page' => 'Phek',
            'widget' => 'Widget',
            'custom' => 'Phalna bik',
        ],
    ],
    'disabled' => [
        'character' => 'Thlan theih a ni lo: key-ah ":detail" a tel a, spatie chuan chu chu inthenna emaw wildcard angin a chhiar.',
        'length' => 'Thlan theih a ni lo: key hi column-in a dawh theih hawrawp :detail aiin a sei zawk.',
        'empty' => 'Thlan theih a ni lo: he phalna atan hian key siam a ni lo.',
        'digits' => 'Thlan theih a ni lo: key ":detail" hi nambar chauhin siam a ni.',
        'case' => 'Thlan theih a ni lo: key hi ":detail" nen hawrawp lian leh hawrawp te-ah chauh a inang lo.',
    ],
    'count' => ':total zinga :selected thlan',
    'count_held' => ':total zinga :selected neih',
    'marks' => [
        'none' => [
            'label' => 'Policy a awm lo',
            'text' => 'Model hian policy a nei lo, chuvangin heng box-te hian tunah engmah an rel lo.',
        ],
        'none-strict' => [
            'label' => 'Policy a awm lo',
            'text' => 'Model hian policy a nei lo, chuvangin heng box-te hian tunah engmah an rel lo. He panel hian authorization khauh tak a hmang a, chuvangin model-in policy a neih hma chuan resource hian error-in a chhang ang.',
        ],
        'custom' => [
            'label' => 'Policy bik',
            'text' => 'Policy hian mahni dan a nei a, chuvangin box thlan chauh hi chhanna kim a ni lo thei.',
        ],
        'unenforced' => [
            'label' => 'Kenkawh a ni lo',
            'text' => 'Engmahin he phalna hi a endik lo, chuvangin he box hian tunah engmah a rel lo.',
        ],
        'detail' => [
            'missing-method' => 'Heng atan hian policy method a awm lo: :abilities',
            'key-not-named' => 'Policy method hian he phalna hi a endik lo: :abilities',
            'before' => 'Policy hian before() method a nei a, chu chuan a hmaah a chhang thei.',
        ],
    ],
    'access' => [
        'label' => 'Panel luh theihna',
        'closed' => 'He chanvo hian he panel hi a hawng thei lo.',
    ],
    'shared' => [
        'label' => 'Hman tlan',
        'all' => ':panels nen hman tlan a ni',
        'some' => '{1} :abilities hi :panels nen hman tlan a ni|[2,*] :abilities hi :panels nen hman tlan a ni',
        'same' => 'Phalna hi :names nen a inang',
        'same_some' => 'Phalna hi :names nen a inang: :abilities',
    ],
    'unlisted' => 'He chanvo hian heta tarlan loh phalna :count a nei bawk',
    'collisions' => [
        'heading' => 'Phalna :count hi vawi khat aia tamin chuh a ni',
        'same_key' => '{2} :names hi phalna pakhat, :key an ni. Pakhat i thlan chuan a dang pawh thlan a ni nghal.|[3,*] :names hi phalna pakhat, :key an ni. Pakhat i thlan chuan a dangte pawh thlan an ni nghal.',
        'same_key_custom' => '{2} :names hi phalna pakhat, :key an ni. He phalna nei chanvo chuan a pahnih hi a nei.|[3,*] :names hi phalna pakhat, :key an ni. He phalna nei chanvo chuan an zavai hi a nei.',
        'case_only' => ':keys hi hawrawp lian leh hawrawp te-ah chauh an inang lo. Database hawrawp lian leh te thliar hrang lova hming khaikhin chuan phalna pakhat angin a vawng a, chuvangin an box-te thlan theih a ni lo.',
        'ability_name' => '{0} :key nei apiang chu :ability endikna zawng zawngah an hlawhtling vek, policy-in eng pawh sawi se.|{1} :key nei apiang chu :models-ah :ability endiknaah an hlawhtling, a policy-in eng pawh sawi se.|[2,*] :key nei apiang chu :models-ah :ability endiknaah an hlawhtling, an policy-te\'n eng pawh sawi se.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (phek)',
            'widget' => ':label (widget)',
            'plugin' => ':plugin plugin-a phalna bik pakhat',
            'config' => 'config-a phalna bik pakhat',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' leh ',
        ],
        'fix' => [
            'heading' => 'Vawi khat aia tama chuh phalna siamthat dan',
            'same_key' => ':key: an zinga pakhatah key bik pe rawh, a attribute-ah key: emaw keys: hmangin, emaw config-a overrides hnuaiah.',
            'case_only' => ':keys: a pahnih-ah hian ziak dan pakhat pe rawh, emaw an zinga pakhatah key dang.',
            'ability_name' => ':key: phalna hi thiltih hming ni lo key pe rawh, policy endikna engmah a chhan loh nan.',
        ],
    ],
    'findings' => [
        'none' => 'Phalna puanchhuahnaah dik lohna a awm lo (debug a on avangin a lang)',
        'heading' => 'Phalna puanchhuahnaah dik lohna :count a awm (debug a on avangin a lang)',
    ],
    'validation' => [
        'list' => 'Phalnate hi list angin thawn a ni lo.',
        'not_offered' => 'Phalnate-ah hian he chanvo hnena hlan loh key a awm: :keys.',
        'not_offered_more' => 'Phalnate-ah hian he chanvo hnena hlan loh key-te a awm: :keys leh a dang :count.',
        'other_spelling' => 'Database-ah hian phalna thlan chu ziak dan dangin a awm a, hawrawp lian leh te thliar hrang lovin hming a khaikhin a, chuvangin thlan angin pek theih a ni lo: :names.',
        'no_guard' => 'He chanvo hian guard a nei lo, chuvangin heta hian phalna engmah pek theih a ni lo. Chanvo hi guard pe hmasa rawh.',
    ],
];
