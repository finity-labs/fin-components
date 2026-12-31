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
        'package' => 'Paket',
        'app' => 'Aplikasi',
        'types' => [
            'resource' => 'Sumber daya',
            'page' => 'Halaman',
            'widget' => 'Widget',
            'custom' => 'Izin khusus',
        ],
    ],
    'disabled' => [
        'character' => 'Tidak dapat dipilih: kunci berisi ":detail", yang dibaca spatie sebagai pemisah atau karakter pengganti.',
        'length' => 'Tidak dapat dipilih: kunci lebih panjang dari :detail karakter yang dapat ditampung kolom.',
        'empty' => 'Tidak dapat dipilih: tidak ada kunci yang dibuat untuk izin ini.',
        'digits' => 'Tidak dapat dipilih: kunci ":detail" hanya terdiri dari angka.',
        'case' => 'Tidak dapat dipilih: kunci ini berbeda dari ":detail" hanya pada huruf besar dan kecil.',
    ],
    'count' => ':selected dari :total dipilih',
    'count_held' => ':selected dari :total diberikan',
    'marks' => [
        'none' => [
            'label' => 'Tanpa kebijakan',
            'text' => 'Model ini tidak memiliki kebijakan, jadi kotak-kotak ini belum menentukan apa pun.',
        ],
        'none-strict' => [
            'label' => 'Tanpa kebijakan',
            'text' => 'Model ini tidak memiliki kebijakan, jadi kotak-kotak ini belum menentukan apa pun. Panel ini menggunakan otorisasi ketat, jadi sumber daya ini menjawab dengan kesalahan sampai modelnya memiliki kebijakan.',
        ],
        'custom' => [
            'label' => 'Kebijakan khusus',
            'text' => 'Kebijakan ini memiliki aturan sendiri, jadi kotak yang dipilih mungkin bukan jawaban sepenuhnya.',
        ],
        'unenforced' => [
            'label' => 'Tidak diberlakukan',
            'text' => 'Tidak ada yang memeriksa izin ini, jadi kotak ini belum menentukan apa pun.',
        ],
        'detail' => [
            'missing-method' => 'Tidak ada metode kebijakan untuk: :abilities',
            'key-not-named' => 'Metode kebijakan tidak memeriksa izin ini: :abilities',
            'before' => 'Kebijakan ini memiliki metode before(), yang dapat menjawab lebih dulu.',
        ],
    ],
    'access' => [
        'label' => 'Akses panel',
        'closed' => 'Peran ini tidak dapat membuka panel ini.',
    ],
    'shared' => [
        'label' => 'Digunakan bersama',
        'all' => 'Digunakan bersama dengan :panels',
        'some' => '{1} :abilities digunakan bersama dengan :panels|[2,*] :abilities digunakan bersama dengan :panels',
        'same' => 'Izin yang sama dengan :names',
        'same_some' => 'Izin yang sama dengan :names: :abilities',
    ],
    'unlisted' => 'Peran ini juga memiliki :count izin yang tidak tercantum di sini',
    'collisions' => [
        'heading' => ':count izin diklaim lebih dari sekali',
        'same_key' => '{2} :names adalah satu izin, :key. Memilih salah satunya juga memilih yang satunya lagi.|[3,*] :names adalah satu izin, :key. Memilih salah satunya juga memilih semua yang lain.',
        'same_key_custom' => '{2} :names adalah satu izin, :key. Peran yang memilikinya memiliki keduanya.|[3,*] :names adalah satu izin, :key. Peran yang memilikinya memiliki semuanya.',
        'case_only' => ':keys hanya berbeda pada huruf besar dan kecil. Basis data yang membandingkan nama tanpa membedakan huruf besar dan kecil menyimpannya sebagai satu izin, jadi kotaknya tidak dapat dipilih.',
        'ability_name' => '{0} Siapa pun yang memiliki :key lolos setiap pemeriksaan :ability, apa pun yang dikatakan kebijakan.|{1} Siapa pun yang memiliki :key lolos pemeriksaan :ability pada :models, apa pun yang dikatakan kebijakannya.|[2,*] Siapa pun yang memiliki :key lolos pemeriksaan :ability pada :models, apa pun yang dikatakan kebijakan masing-masing.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (halaman)',
            'widget' => ':label (widget)',
            'plugin' => 'izin khusus dari plugin :plugin',
            'config' => 'izin khusus di konfigurasi',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' dan ',
        ],
        'fix' => [
            'heading' => 'Cara memperbaiki izin yang diklaim lebih dari sekali',
            'same_key' => ':key: tetapkan kunci tersendiri pada salah satunya, dengan key: atau keys: di atributnya atau di bawah overrides dalam konfigurasi.',
            'case_only' => ':keys: tetapkan satu ejaan untuk keduanya, atau kunci lain untuk salah satunya.',
            'ability_name' => ':key: beri izin ini kunci yang bukan nama tindakan, agar tidak menjawab pemeriksaan kebijakan apa pun.',
        ],
    ],
    'findings' => [
        'none' => 'Tidak ada kesalahan dalam deklarasi izin (ditampilkan karena mode debug aktif)',
        'heading' => ':count kesalahan dalam deklarasi izin (ditampilkan karena mode debug aktif)',
    ],
    'validation' => [
        'list' => 'Izin tidak dikirim sebagai daftar.',
        'not_offered' => 'Izin berisi kunci yang tidak ditawarkan untuk peran ini: :keys.',
        'not_offered_more' => 'Izin berisi kunci yang tidak ditawarkan untuk peran ini: :keys dan :count lainnya.',
        'other_spelling' => 'Basis data menyimpan izin yang dipilih dengan ejaan lain dan membandingkan nama tanpa membedakan huruf besar dan kecil, jadi izin tersebut tidak dapat diberikan meskipun dipilih: :names.',
        'no_guard' => 'Peran ini tidak memiliki guard, jadi tidak ada izin yang dapat diberikan kepadanya di sini. Tetapkan guard untuk peran ini terlebih dahulu.',
    ],
];
