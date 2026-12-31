<?php

return [
    'panel' => ':panel paneli',
    'general' => 'Umumiy',
    'open_all' => 'Barchasini ochish',
    'close_all' => 'Barchasini yopish',
    'types' => [
        'page' => 'sahifa',
        'widget' => 'vidjet',
    ],
    'filters' => [
        'type' => 'Turi',
        'package' => 'Paket',
        'app' => 'Ilova',
        'types' => [
            'resource' => 'Resurs',
            'page' => 'Sahifa',
            'widget' => 'Vidjet',
            'custom' => 'Maxsus ruxsat',
        ],
    ],
    'disabled' => [
        'character' => 'Belgilab bo\'lmaydi: kalitda ":detail" bor, spatie uni ajratuvchi yoki joker belgi deb o\'qiydi.',
        'length' => 'Belgilab bo\'lmaydi: kalit ustun sig\'diradigan :detail belgidan uzun.',
        'empty' => 'Belgilab bo\'lmaydi: bu ruxsat uchun kalit yaratilmadi.',
        'digits' => 'Belgilab bo\'lmaydi: ":detail" kaliti faqat raqamlardan iborat.',
        'case' => 'Belgilab bo\'lmaydi: bu kalit ":detail" bilan faqat katta-kichik harflarda farq qiladi.',
    ],
    'count' => 'Belgilangan: :selected / :total',
    'count_held' => 'Berilgan: :selected / :total',
    'marks' => [
        'none' => [
            'label' => 'Siyosat yo\'q',
            'text' => 'Modelda siyosat yo\'q, shuning uchun bu katakchalar hozircha hech narsani hal qilmaydi.',
        ],
        'none-strict' => [
            'label' => 'Siyosat yo\'q',
            'text' => 'Modelda siyosat yo\'q, shuning uchun bu katakchalar hozircha hech narsani hal qilmaydi. Bu panel qat\'iy avtorizatsiyadan foydalanadi, shuning uchun modelda siyosat paydo bo\'lmaguncha resurs xato bilan javob beradi.',
        ],
        'custom' => [
            'label' => 'Maxsus siyosat',
            'text' => 'Siyosatning o\'z qoidalari bor, shuning uchun belgilangan katakcha to\'liq javob bo\'lmasligi mumkin.',
        ],
        'unenforced' => [
            'label' => 'Qo\'llanilmayapti',
            'text' => 'Bu ruxsatni hech narsa tekshirmaydi, shuning uchun bu katakcha hozircha hech narsani hal qilmaydi.',
        ],
        'detail' => [
            'missing-method' => 'Quyidagilar uchun siyosat metodi yo\'q: :abilities',
            'key-not-named' => 'Siyosat metodi bu ruxsatni tekshirmaydi: :abilities',
            'before' => 'Siyosatda before() metodi bor, u birinchi bo\'lib javob berishi mumkin.',
        ],
    ],
    'access' => [
        'label' => 'Panelga kirish',
        'closed' => 'Bu rol bu panelni ocha olmaydi.',
    ],
    'shared' => [
        'label' => 'Umumiy',
        'all' => ':panels bilan umumiy',
        'some' => '{1} :panels bilan umumiy: :abilities|[2,*] :panels bilan umumiy: :abilities',
        'same' => ':names bilan bir xil ruxsat',
        'same_some' => ':names bilan bir xil ruxsat: :abilities',
    ],
    'unlisted' => 'Bu rolda bu ro\'yxatga kirmagan yana :count ta ruxsat bor',
    'collisions' => [
        'heading' => ':count ta ruxsat bir martadan ortiq e\'lon qilingan',
        'same_key' => '{2} :names bitta ruxsat, :key. Birini belgilash ikkinchisini ham belgilaydi.|[3,*] :names bitta ruxsat, :key. Birini belgilash qolganlarini ham belgilaydi.',
        'same_key_custom' => '{2} :names bitta ruxsat, :key. Unga ega bo\'lgan rol ikkalasiga ham ega.|[3,*] :names bitta ruxsat, :key. Unga ega bo\'lgan rol ularning barchasiga ega.',
        'case_only' => ':keys faqat katta-kichik harflarda farq qiladi. Nomlarni katta-kichik harfni farqlamay solishtiradigan ma\'lumotlar bazasi ularni bitta ruxsat sifatida saqlaydi, shuning uchun ularning katakchalarini belgilab bo\'lmaydi.',
        'ability_name' => '{0} Kimda :key bo\'lsa, siyosat nima deyishidan qat\'i nazar, u har bir :ability tekshiruvidan o\'tadi.|{1} Kimda :key bo\'lsa, siyosati nima deyishidan qat\'i nazar, u :models uchun :ability tekshiruvidan o\'tadi.|[2,*] Kimda :key bo\'lsa, siyosatlari nima deyishidan qat\'i nazar, u :models uchun :ability tekshiruvidan o\'tadi.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (sahifa)',
            'widget' => ':label (vidjet)',
            'plugin' => ':plugin plaginining maxsus ruxsati',
            'config' => 'konfiguratsiyadagi maxsus ruxsat',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' va ',
        ],
        'fix' => [
            'heading' => 'Bir martadan ortiq e\'lon qilingan ruxsatni qanday tuzatish mumkin',
            'same_key' => ':key: ulardan biriga o\'z kalitini biriktiring: atributidagi key: yoki keys: orqali yoki konfiguratsiyadagi overrides ostida.',
            'case_only' => ':keys: ikkalasiga bitta yozilishni biriktiring yoki ulardan biriga boshqa kalit bering.',
            'ability_name' => ':key: ruxsatga amal nomi bo\'lmagan kalit bering, shunda u hech qanday siyosat tekshiruviga javob bermaydi.',
        ],
    ],
    'findings' => [
        'none' => 'Ruxsat e\'lonlarida xato yo\'q (nosozliklarni tuzatish rejimi yoqilgani uchun ko\'rsatilmoqda)',
        'heading' => 'Ruxsat e\'lonlarida :count ta xato bor (nosozliklarni tuzatish rejimi yoqilgani uchun ko\'rsatilmoqda)',
    ],
    'validation' => [
        'list' => 'Ruxsatlar ro\'yxat sifatida yuborilmadi.',
        'not_offered' => 'Ruxsatlar ichida bu rolga taklif qilinmagan kalit bor: :keys.',
        'not_offered_more' => 'Ruxsatlar ichida bu rolga taklif qilinmagan kalitlar bor: :keys va yana :count ta.',
        'other_spelling' => 'Ma\'lumotlar bazasi nomlarni katta-kichik harfni farqlamay solishtiradi va belgilangan ruxsatni boshqa yozilishda saqlaydi, shuning uchun uni belgilangan holda berib bo\'lmaydi: :names.',
        'no_guard' => 'Bu rol uchun guard tayinlanmagan, shuning uchun bu yerda unga hech qanday ruxsat berib bo\'lmaydi. Avval rolga guard tayinlang.',
    ],
];
