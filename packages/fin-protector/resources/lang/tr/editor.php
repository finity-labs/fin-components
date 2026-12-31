<?php

return [
    'panel' => ':panel paneli',
    'general' => 'Genel',
    'open_all' => 'Tümünü aç',
    'close_all' => 'Tümünü kapat',
    'types' => [
        'page' => 'sayfa',
        'widget' => 'bileşen',
    ],
    'filters' => [
        'type' => 'Tür',
        'package' => 'Paket',
        'app' => 'Uygulama',
        'types' => [
            'resource' => 'Kaynak',
            'page' => 'Sayfa',
            'widget' => 'Bileşen',
            'custom' => 'Özel yetki',
        ],
    ],
    'disabled' => [
        'character' => 'Seçilemez: anahtar ":detail" içeriyor ve spatie bunu ayırıcı ya da joker karakter olarak okur.',
        'length' => 'Seçilemez: anahtar, sütunun alabildiği :detail karakterden uzun.',
        'empty' => 'Seçilemez: bu yetki için anahtar oluşturulmadı.',
        'digits' => 'Seçilemez: ":detail" anahtarı yalnızca rakamlardan oluşuyor.',
        'case' => 'Seçilemez: anahtarın ":detail" anahtarından tek farkı büyük ve küçük harfler.',
    ],
    'count' => ':total içinden :selected seçili',
    'count_held' => ':total içinden :selected atanmış',
    'marks' => [
        'none' => [
            'label' => 'Politika yok',
            'text' => 'Modelin politikası yok, bu yüzden bu kutular henüz hiçbir şeye karar vermiyor.',
        ],
        'none-strict' => [
            'label' => 'Politika yok',
            'text' => 'Modelin politikası yok, bu yüzden bu kutular henüz hiçbir şeye karar vermiyor. Bu panel katı yetkilendirme kullanıyor, bu yüzden model bir politikaya sahip olana kadar kaynak hata ile yanıt veriyor.',
        ],
        'custom' => [
            'label' => 'Özel politika',
            'text' => 'Politikanın kendi kuralları var, bu yüzden bir seçim yanıtın tamamı olmayabilir.',
        ],
        'unenforced' => [
            'label' => 'Uygulanmıyor',
            'text' => 'Bu yetkiyi hiçbir şey denetlemiyor, bu yüzden bu kutu henüz hiçbir şeye karar vermiyor.',
        ],
        'detail' => [
            'missing-method' => 'Şunlar için politika metodu yok: :abilities',
            'key-not-named' => 'Politika metodu bu yetkiyi denetlemiyor: :abilities',
            'before' => 'Politikanın, ilk yanıtı verebilen bir before() metodu var.',
        ],
    ],
    'access' => [
        'label' => 'Panel erişimi',
        'closed' => 'Bu rol bu paneli açamaz.',
    ],
    'shared' => [
        'label' => 'Paylaşılan',
        'all' => ':panels ile paylaşılıyor',
        'some' => '{1} :abilities, :panels ile paylaşılıyor|[2,*] :abilities, :panels ile paylaşılıyor',
        'same' => ':names ile aynı yetki',
        'same_some' => ':names ile aynı yetki: :abilities',
    ],
    'unlisted' => 'Bu rolün burada listelenmeyen :count yetkisi daha var',
    'collisions' => [
        'heading' => ':count yetki birden fazla kez tanımlanmış',
        'same_key' => '{2} :names tek bir yetkidir, :key. Birini seçmek diğerini de seçer.|[3,*] :names tek bir yetkidir, :key. Birini seçmek diğerlerini de seçer.',
        'same_key_custom' => '{2} :names tek bir yetkidir, :key. Ona sahip bir rol ikisine de sahiptir.|[3,*] :names tek bir yetkidir, :key. Ona sahip bir rol hepsine sahiptir.',
        'case_only' => ':keys yalnızca büyük ve küçük harflerde farklı. Adları büyük/küçük harf ayırmadan karşılaştıran bir veritabanı bunları tek bir yetki olarak tutar, bu yüzden kutuları seçilemez.',
        'ability_name' => '{0} :key yetkisine sahip olan, politika ne derse desin her :ability denetiminden geçer.|{1} :key yetkisine sahip olan, politikası ne derse desin :models üzerindeki :ability denetiminden geçer.|[2,*] :key yetkisine sahip olan, politikaları ne derse desin :models üzerindeki :ability denetiminden geçer.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (sayfa)',
            'widget' => ':label (bileşen)',
            'plugin' => ':plugin eklentisinin özel bir yetkisi',
            'config' => 'yapılandırmadaki özel bir yetki',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' ve ',
        ],
        'fix' => [
            'heading' => 'Birden fazla kez tanımlanmış bir yetki nasıl düzeltilir',
            'same_key' => ':key: birine kendi anahtarını sabitleyin; özniteliğinde key: ya da keys: ile veya yapılandırmada overrides altında.',
            'case_only' => ':keys: ikisine tek bir yazım sabitleyin ya da birine başka bir anahtar verin.',
            'ability_name' => ':key: yetkiye bir eylem adı olmayan bir anahtar verin, böylece hiçbir politika denetimine yanıt vermez.',
        ],
    ],
    'findings' => [
        'none' => 'Yetki tanımlarında hata yok (hata ayıklama açık olduğu için gösteriliyor)',
        'heading' => 'Yetki tanımlarında :count hata (hata ayıklama açık olduğu için gösteriliyor)',
    ],
    'validation' => [
        'list' => 'Yetkiler liste olarak gönderilmedi.',
        'not_offered' => 'Yetkiler, bu role sunulmamış anahtar içeriyor: :keys.',
        'not_offered_more' => 'Yetkiler, bu role sunulmamış anahtar içeriyor: :keys ve :count tane daha.',
        'other_spelling' => 'Veritabanında başka bir yazımla tutulan seçili yetki var ve veritabanı adları büyük/küçük harf ayırmadan karşılaştırıyor, bu yüzden seçili olarak verilemez: :names.',
        'no_guard' => 'Bu rolün guard\'ı yok, bu yüzden burada ona yetki verilemez. Önce role bir guard verin.',
    ],
];
