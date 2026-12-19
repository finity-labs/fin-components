<?php

return [
    'model' => [
        'label' => 'ሚና',
        'plural_label' => 'ሚናዎች',
    ],
    'form' => [
        'name' => 'ስም',
        'guard' => 'Guard',
        'guard_fixed' => 'ሚናው ከተፈጠረ በኋላ Guard መቀየር አይቻልም።',
    ],
    'table' => [
        'name' => 'ስም',
        'guard' => 'Guard',
        'permissions' => 'ፈቃዶች',
        'users' => 'ተጠቃሚዎች',
        'updated_at' => 'የተሻሻለበት ጊዜ',
    ],
    'teams' => [
        'heading' => 'በቡድን የተለዩ ሚናዎች ገና አይደገፉም',
        'description' => 'ይህ መተግበሪያ spatie/laravel-permission የሚያቀርበውን የቡድን ባህሪ አብርቷል። ይህ ማያ ገጽ በቡድን የተለዩ ሚናዎችን ገና አያስተናግድም፤ ስለዚህ ምንም አይዘረዝርም፣ ምንም አይለውጥም።',
    ],
    'select' => [
        'label' => 'ሚናዎች',
        'teams' => 'በቡድን የተለዩ ሚናዎች ገና አይደገፉም፤ ስለዚህ እዚህ ሚናዎችን መመደብ አይቻልም።',
    ],
    'delete' => [
        'nobody' => 'ይህን ሚና የያዘ ማንም የለም።',
        'description' => ':count ተጠቃሚ ይህን ሚና ይዟል፤ ሚናው ሲጠፋ ያጣዋል።|:count ተጠቃሚዎች ይህን ሚና ይዘዋል፤ ሚናው ሲጠፋ ያጡታል።',
    ],
];
