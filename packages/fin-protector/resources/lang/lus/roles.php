<?php

return [
    'model' => [
        'label' => 'chanvo',
        'plural_label' => 'chanvote',
    ],
    'form' => [
        'name' => 'Hming',
        'guard' => 'Guard',
        'guard_fixed' => 'Chanvo siam zawh hnuah guard thlak theih a ni lo.',
    ],
    'table' => [
        'name' => 'Hming',
        'guard' => 'Guard',
        'permissions' => 'Phalnate',
        'users' => 'Hmangtute',
        'updated_at' => 'Siamthat hun',
    ],
    'teams' => [
        'heading' => 'Team tin atana chanvo hman theih a la ni lo',
        'description' => 'He app hian spatie/laravel-permission team feature a hmang a. He screen hian team tin atana chanvo a la enkawl thei lo, chuvangin engmah a tarlang lo va, engmah a thlak lo.',
    ],
    'select' => [
        'label' => 'Chanvote',
        'teams' => 'Team tin atana chanvo hman theih a la ni lo, chuvangin heta hian chanvo pek theih a ni lo.',
    ],
    'super_admin' => [
        'heading' => 'He chanvo hian phalna zawng zawng a nei.',
        'description' => 'He chanvo hi config/fin-protector.php-a super admin chanvo atana ziah a ni. Chutah chuan ziah a nih chhung chuan heta hian tihdanglam emaw thai bo emaw theih a ni lo.',
        'every' => 'Phalna zawng zawng',
        'name' => 'Hei hi super admin chanvo hming a ni. Super admin chauhin a hmang thei.',
        'held' => 'He hmangtu hi super admin a ni. Super admin chauhin a thlak thei.',
    ],
    'delete' => [
        'nobody' => 'He chanvo hi tumahin an nei lo.',
        'description' => 'Hmangtu :count-in he chanvo hi an nei a, thai bo a nih chuan an hloh ang.',
    ],
];
