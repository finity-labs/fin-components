<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Umum',
    'open_all' => 'Buka semua',
    'close_all' => 'Tutup semua',
    'types' => [
        'page' => 'halaman',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Jenis',
        'package' => 'Pakej',
        'app' => 'Aplikasi',
        'types' => [
            'resource' => 'Sumber',
            'page' => 'Halaman',
            'widget' => 'Widget',
            'custom' => 'Kebenaran tersuai',
        ],
    ],
    'disabled' => [
        'character' => 'Tidak boleh dipilih: kunci mengandungi ":detail", yang dibaca oleh spatie sebagai pemisah atau aksara kad bebas.',
        'length' => 'Tidak boleh dipilih: kunci lebih panjang daripada :detail aksara yang boleh dimuatkan oleh lajur.',
        'empty' => 'Tidak boleh dipilih: tiada kunci dibina untuk kebenaran ini.',
        'digits' => 'Tidak boleh dipilih: kunci ":detail" hanya terdiri daripada digit.',
        'case' => 'Tidak boleh dipilih: kunci ini berbeza daripada ":detail" hanya pada huruf besar dan kecil.',
    ],
    'count' => ':selected daripada :total dipilih',
    'count_held' => ':selected daripada :total diberikan',
    'marks' => [
        'none' => [
            'label' => 'Tiada polisi',
            'text' => 'Model ini tiada polisi, jadi kotak-kotak ini belum menentukan apa-apa.',
        ],
        'none-strict' => [
            'label' => 'Tiada polisi',
            'text' => 'Model ini tiada polisi, jadi kotak-kotak ini belum menentukan apa-apa. Panel ini menggunakan pemberian kuasa yang ketat, jadi sumber ini akan menjawab dengan ralat sehingga model mempunyai polisi.',
        ],
        'custom' => [
            'label' => 'Polisi tersuai',
            'text' => 'Polisi ini mempunyai peraturan sendiri, jadi kotak yang dipilih mungkin bukan jawapan sepenuhnya.',
        ],
        'unenforced' => [
            'label' => 'Tidak dikuatkuasakan',
            'text' => 'Tiada apa-apa yang menyemak kebenaran ini, jadi kotak ini belum menentukan apa-apa.',
        ],
        'detail' => [
            'missing-method' => 'Tiada kaedah polisi untuk: :abilities',
            'key-not-named' => 'Kaedah polisi tidak menyemak kebenaran ini: :abilities',
            'before' => 'Polisi ini mempunyai kaedah before(), yang boleh menjawab terlebih dahulu.',
        ],
    ],
    'access' => [
        'label' => 'Akses panel',
        'closed' => 'Peranan ini tidak boleh membuka panel ini.',
    ],
    'shared' => [
        'label' => 'Dikongsi',
        'all' => 'Dikongsi dengan :panels',
        'some' => '{1} :abilities dikongsi dengan :panels|[2,*] :abilities dikongsi dengan :panels',
        'same' => 'Kebenaran yang sama dengan :names',
        'same_some' => 'Kebenaran yang sama dengan :names: :abilities',
    ],
    'unlisted' => 'Peranan ini juga memegang :count kebenaran yang tidak disenaraikan di sini',
    'collisions' => [
        'heading' => ':count kebenaran dituntut lebih daripada sekali',
        'same_key' => '{2} :names ialah satu kebenaran, :key. Memilih satu turut memilih yang satu lagi.|[3,*] :names ialah satu kebenaran, :key. Memilih satu turut memilih yang lain.',
        'same_key_custom' => '{2} :names ialah satu kebenaran, :key. Peranan yang memegangnya memegang kedua-duanya.|[3,*] :names ialah satu kebenaran, :key. Peranan yang memegangnya memegang kesemuanya.',
        'case_only' => ':keys hanya berbeza pada huruf besar dan kecil. Pangkalan data yang membandingkan nama tanpa membezakan huruf besar dan kecil menyimpannya sebagai satu kebenaran, jadi kotaknya tidak boleh dipilih.',
        'ability_name' => '{0} Sesiapa yang memegang :key lulus setiap semakan :ability, walau apa pun kata polisi.|{1} Sesiapa yang memegang :key lulus semakan :ability pada :models, walau apa pun kata polisinya.|[2,*] Sesiapa yang memegang :key lulus semakan :ability pada :models, walau apa pun kata polisi masing-masing.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (halaman)',
            'widget' => ':label (widget)',
            'plugin' => 'kebenaran tersuai pemalam :plugin',
            'config' => 'kebenaran tersuai dalam konfigurasi',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' dan ',
        ],
        'fix' => [
            'heading' => 'Cara membetulkan kebenaran yang dituntut lebih daripada sekali',
            'same_key' => ':key: tetapkan kunci tersendiri pada salah satu daripadanya, dengan key: atau keys: dalam atributnya atau di bawah overrides dalam konfigurasi.',
            'case_only' => ':keys: tetapkan satu ejaan untuk kedua-duanya, atau kunci lain untuk salah satu daripadanya.',
            'ability_name' => ':key: berikan kebenaran ini kunci yang bukan nama tindakan, supaya ia tidak menjawab sebarang semakan polisi.',
        ],
    ],
    'findings' => [
        'none' => 'Tiada kesilapan dalam pengisytiharan kebenaran (dipaparkan kerana mod nyahpepijat dihidupkan)',
        'heading' => ':count kesilapan dalam pengisytiharan kebenaran (dipaparkan kerana mod nyahpepijat dihidupkan)',
    ],
    'validation' => [
        'list' => 'Kebenaran tidak dihantar sebagai senarai.',
        'not_offered' => 'Kebenaran mengandungi kunci yang tidak ditawarkan kepada peranan ini: :keys.',
        'not_offered_more' => 'Kebenaran mengandungi kunci yang tidak ditawarkan kepada peranan ini: :keys dan :count lagi.',
        'other_spelling' => 'Pangkalan data menyimpan kebenaran yang dipilih dengan ejaan lain dan membandingkan nama tanpa membezakan huruf besar dan kecil, jadi kebenaran itu tidak boleh diberikan walaupun dipilih: :names.',
        'no_guard' => 'Peranan ini tiada guard, jadi tiada kebenaran boleh diberikan kepadanya di sini. Tetapkan guard untuk peranan ini terlebih dahulu.',
    ],
];
