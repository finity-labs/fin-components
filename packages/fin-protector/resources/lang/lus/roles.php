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
    'delete' => [
        'nobody' => 'He chanvo hi tumahin an nei lo.',
        'description' => 'Hmangtu :count-in he chanvo hi an nei a, thai bo a nih chuan an hloh ang.',
    ],
];
