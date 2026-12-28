<?php

return [
    'model' => [
        'label' => 'rol',
        'plural_label' => 'rollar',
    ],
    'form' => [
        'name' => 'Nomi',
        'guard' => 'Guard',
        'guard_fixed' => 'Rol yaratilgandan keyin guardni o\'zgartirib bo\'lmaydi.',
    ],
    'table' => [
        'name' => 'Nomi',
        'guard' => 'Guard',
        'permissions' => 'Ruxsatlar',
        'users' => 'Foydalanuvchilar',
        'updated_at' => 'Yangilangan vaqti',
    ],
    'teams' => [
        'heading' => 'Jamoa bo\'yicha rollar hali qo\'llab-quvvatlanmaydi',
        'description' => 'Bu ilovada spatie/laravel-permission paketining jamoalar funksiyasi yoqilgan. Bu ekran hali jamoa bo\'yicha rollarni boshqarmaydi, shuning uchun hech narsani ro\'yxatga chiqarmaydi va hech narsani o\'zgartirmaydi.',
    ],
    'select' => [
        'label' => 'Rollar',
        'teams' => 'Jamoa bo\'yicha rollar hali qo\'llab-quvvatlanmaydi, shuning uchun bu yerda rol tayinlab bo\'lmaydi.',
    ],
    'super_admin' => [
        'heading' => 'Bu rolda barcha ruxsatlar bor.',
        'description' => 'Bu config/fin-protector.php faylida ko\'rsatilgan super admin roli. U yerda ko\'rsatilgan ekan, uni bu yerda tahrirlab yoki o\'chirib bo\'lmaydi.',
        'every' => 'Barcha ruxsatlar',
        'name' => 'Bu super admin rolining nomi. Undan faqat super admin foydalana oladi.',
        'held' => 'Bu foydalanuvchi super admin. Buni faqat super admin o\'zgartira oladi.',
    ],
    'delete' => [
        'nobody' => 'Bu rol hech kimda yo\'q.',
        'description' => 'Bu rol :count ta foydalanuvchida bor va o\'chirilganda hech kimda qolmaydi.',
    ],
];
