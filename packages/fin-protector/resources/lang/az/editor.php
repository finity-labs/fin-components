<?php

return [
    'panel' => ':panel paneli',
    'general' => 'Ümumi',
    'open_all' => 'Hamısını aç',
    'close_all' => 'Hamısını bağla',
    'types' => [
        'page' => 'səhifə',
        'widget' => 'vidjet',
    ],
    'filters' => [
        'type' => 'Növ',
        'package' => 'Paket',
        'app' => 'Tətbiq',
        'types' => [
            'resource' => 'Resurs',
            'page' => 'Səhifə',
            'widget' => 'Vidjet',
            'custom' => 'Xüsusi icazə',
        ],
    ],
    'disabled' => [
        'character' => 'Seçilə bilməz: açarda ":detail" var və spatie bunu ayırıcı və ya joker simvol kimi oxuyur.',
        'length' => 'Seçilə bilməz: açar sütunun saxlaya bildiyi :detail simvoldan uzundur.',
        'empty' => 'Seçilə bilməz: bu icazə üçün açar yaradılmayıb.',
        'digits' => 'Seçilə bilməz: ":detail" açarı yalnız rəqəmlərdən ibarətdir.',
        'case' => 'Seçilə bilməz: açar ":detail" açarından yalnız böyük və kiçik hərflərlə fərqlənir.',
    ],
    'count' => ':total arasından :selected seçilib',
    'count_held' => ':total arasından :selected verilib',
    'marks' => [
        'none' => [
            'label' => 'Siyasət yoxdur',
            'text' => 'Modelin siyasəti yoxdur, ona görə də bu xanalar hələ heç nəyə qərar vermir.',
        ],
        'none-strict' => [
            'label' => 'Siyasət yoxdur',
            'text' => 'Modelin siyasəti yoxdur, ona görə də bu xanalar hələ heç nəyə qərar vermir. Bu panel ciddi avtorizasiyadan istifadə edir, ona görə də modelin siyasəti olana qədər resurs xəta ilə cavab verir.',
        ],
        'custom' => [
            'label' => 'Xüsusi siyasət',
            'text' => 'Siyasətin öz qaydaları var, ona görə də bir seçim tam cavab olmaya bilər.',
        ],
        'unenforced' => [
            'label' => 'Tətbiq olunmur',
            'text' => 'Bu icazəni heç nə yoxlamır, ona görə də bu xana hələ heç nəyə qərar vermir.',
        ],
        'detail' => [
            'missing-method' => 'Bunlar üçün siyasət metodu yoxdur: :abilities',
            'key-not-named' => 'Siyasət metodu bu icazəni yoxlamır: :abilities',
            'before' => 'Siyasətin birinci cavab verə bilən before() metodu var.',
        ],
    ],
    'access' => [
        'label' => 'Panelə giriş',
        'closed' => 'Bu rol bu paneli aça bilməz.',
    ],
    'shared' => [
        'label' => 'Paylaşılan',
        'all' => ':panels ilə paylaşılır',
        'some' => '{1} :abilities, :panels ilə paylaşılır|[2,*] :abilities, :panels ilə paylaşılır',
        'same' => ':names ilə eyni icazə',
        'same_some' => ':names ilə eyni icazə: :abilities',
    ],
    'unlisted' => 'Bu rolun burada göstərilməyən daha :count icazəsi var',
    'collisions' => [
        'heading' => ':count icazə bir dəfədən çox təyin edilib',
        'same_key' => '{2} :names bir icazədir, :key. Birini seçmək digərini də seçir.|[3,*] :names bir icazədir, :key. Birini seçmək digərlərini də seçir.',
        'same_key_custom' => '{2} :names bir icazədir, :key. Ona sahib olan rol hər ikisinə sahibdir.|[3,*] :names bir icazədir, :key. Ona sahib olan rol hamısına sahibdir.',
        'case_only' => ':keys yalnız böyük və kiçik hərflərlə fərqlənir. Adları böyük-kiçik hərf fərqi qoymadan müqayisə edən verilənlər bazası onları bir icazə kimi saxlayır, ona görə də onların xanaları seçilə bilməz.',
        'ability_name' => '{0} :key icazəsinə sahib olan, siyasət nə desə də, hər :ability yoxlamasından keçir.|{1} :key icazəsinə sahib olan, siyasəti nə desə də, :models üzərində :ability yoxlamasından keçir.|[2,*] :key icazəsinə sahib olan, siyasətləri nə desə də, :models üzərində :ability yoxlamasından keçir.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (səhifə)',
            'widget' => ':label (vidjet)',
            'plugin' => ':plugin plagininin xüsusi icazəsi',
            'config' => 'konfiqurasiyadakı xüsusi icazə',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' və ',
        ],
        'fix' => [
            'heading' => 'Bir dəfədən çox təyin edilmiş icazəni necə düzəltmək olar',
            'same_key' => ':key: onlardan birinə öz açarını sabitləyin: atributunda key: və ya keys: ilə, ya da konfiqurasiyada overrides altında.',
            'case_only' => ':keys: hər ikisinə bir yazılış sabitləyin və ya onlardan birinə başqa açar verin.',
            'ability_name' => ':key: icazəyə əməliyyat adı olmayan açar verin ki, heç bir siyasət yoxlamasına cavab verməsin.',
        ],
    ],
    'findings' => [
        'none' => 'İcazə təyinatlarında səhv yoxdur (sazlama rejimi açıq olduğu üçün göstərilir)',
        'heading' => 'İcazə təyinatlarında :count səhv (sazlama rejimi açıq olduğu üçün göstərilir)',
    ],
    'validation' => [
        'list' => 'İcazələr siyahı şəklində göndərilməyib.',
        'not_offered' => 'İcazələrdə bu rola təklif edilməmiş açar var: :keys.',
        'not_offered_more' => 'İcazələrdə bu rola təklif edilməmiş açar var: :keys və daha :count.',
        'other_spelling' => 'Verilənlər bazasında başqa yazılışla saxlanılan seçilmiş icazə var və baza adları böyük-kiçik hərf fərqi qoymadan müqayisə edir, ona görə də seçilmiş kimi verilə bilməz: :names.',
        'no_guard' => 'Bu rolun guard-ı yoxdur, ona görə də burada ona icazə verilə bilməz. Əvvəlcə rola guard verin.',
    ],
];
