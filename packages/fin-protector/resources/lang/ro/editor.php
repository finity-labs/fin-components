<?php

return [
    'panel' => 'Panoul :panel',
    'general' => 'General',
    'open_all' => 'Expandare toate',
    'close_all' => 'Comprimare toate',
    'types' => [
        'page' => 'pagină',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Tip',
        'package' => 'Pachet',
        'app' => 'Aplicație',
        'types' => [
            'resource' => 'Resursă',
            'page' => 'Pagină',
            'widget' => 'Widget',
            'custom' => 'Permisiune personalizată',
        ],
    ],
    'disabled' => [
        'character' => 'Nu se poate selecta: cheia conține „:detail”, pe care spatie îl citește ca separator sau ca metacaracter.',
        'length' => 'Nu se poate selecta: cheia este mai lungă decât permite coloana (numărul maxim de caractere: :detail).',
        'empty' => 'Nu se poate selecta: nu s-a construit nicio cheie pentru această permisiune.',
        'digits' => 'Nu se poate selecta: cheia „:detail” este formată numai din cifre.',
        'case' => 'Nu se poate selecta: cheia diferă de „:detail” doar prin litere mari și mici.',
    ],
    'count' => ':selected din :total selectate',
    'count_held' => ':selected din :total atribuite',
    'marks' => [
        'none' => [
            'label' => 'Fără politică',
            'text' => 'Modelul nu are o politică, deci aceste căsuțe nu decid încă nimic.',
        ],
        'none-strict' => [
            'label' => 'Fără politică',
            'text' => 'Modelul nu are o politică, deci aceste căsuțe nu decid încă nimic. Acest panou folosește autorizarea strictă, așa că resursa răspunde cu o eroare până când modelul are una.',
        ],
        'custom' => [
            'label' => 'Politică personalizată',
            'text' => 'Politica are reguli proprii, așa că o bifă poate să nu fie întregul răspuns.',
        ],
        'unenforced' => [
            'label' => 'Neaplicată',
            'text' => 'Nimic nu verifică această permisiune, deci această căsuță nu decide încă nimic.',
        ],
        'detail' => [
            'missing-method' => 'Nicio metodă a politicii pentru: :abilities',
            'key-not-named' => 'Metoda politicii nu verifică această permisiune: :abilities',
            'before' => 'Politica are o metodă before(), care poate răspunde prima.',
        ],
    ],
    'access' => [
        'label' => 'Acces la panou',
        'closed' => 'Acest rol nu poate deschide acest panou.',
    ],
    'shared' => [
        'label' => 'Partajat',
        'all' => 'Partajat cu :panels',
        'some' => '{1} Partajat cu :panels: :abilities|[2,*] Partajat cu :panels: :abilities',
        'same' => 'Aceeași permisiune ca :names',
        'same_some' => 'Aceeași permisiune ca :names: :abilities',
    ],
    'unlisted' => 'Acest rol mai deține :count permisiune care nu este listată aici|Acest rol mai deține :count permisiuni care nu sunt listate aici|Acest rol mai deține :count de permisiuni care nu sunt listate aici',
    'collisions' => [
        'heading' => ':count permisiune este revendicată de mai multe ori|:count permisiuni sunt revendicate de mai multe ori|:count de permisiuni sunt revendicate de mai multe ori',
        'same_key' => '{2} :names sunt o singură permisiune, :key. Bifarea unei căsuțe o bifează și pe cealaltă.|[3,*] :names sunt o singură permisiune, :key. Bifarea unei căsuțe le bifează și pe celelalte.',
        'same_key_custom' => '{2} :names sunt o singură permisiune, :key. Un rol care o deține le deține pe ambele.|[3,*] :names sunt o singură permisiune, :key. Un rol care o deține le deține pe toate.',
        'case_only' => ':keys diferă doar prin litere mari și mici. O bază de date care compară numele fără a ține cont de majuscule le păstrează ca o singură permisiune, așa că aceste căsuțe nu pot fi bifate.',
        'ability_name' => '{0} Cine deține :key trece orice verificare :ability, indiferent ce spune o politică.|{1} Cine deține :key trece verificarea :ability pentru :models, indiferent ce spune politica modelului.|[2,*] Cine deține :key trece verificarea :ability pentru :models, indiferent ce spun politicile modelelor.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (pagină)',
            'widget' => ':label (widget)',
            'plugin' => 'o permisiune personalizată a pluginului :plugin',
            'config' => 'o permisiune personalizată din configurație',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' și ',
        ],
        'fix' => [
            'heading' => 'Cum se rezolvă o permisiune revendicată de mai multe ori',
            'same_key' => ':key: fixați o cheie proprie pentru una dintre ele, cu key: sau keys: în atributul acesteia sau sub overrides în configurație.',
            'case_only' => ':keys: fixați aceeași grafie pentru ambele sau o altă cheie pentru una dintre ele.',
            'ability_name' => ':key: dați permisiunii o cheie care nu este numele unei acțiuni, astfel încât să nu răspundă la nicio verificare a unei politici.',
        ],
    ],
    'findings' => [
        'none' => 'Nicio greșeală în declarațiile de permisiuni (se afișează pentru că modul debug este activ)',
        'heading' => ':count greșeală în declarațiile de permisiuni (se afișează pentru că modul debug este activ)|:count greșeli în declarațiile de permisiuni (se afișează pentru că modul debug este activ)|:count de greșeli în declarațiile de permisiuni (se afișează pentru că modul debug este activ)',
    ],
    'validation' => [
        'list' => 'Permisiunile nu au fost trimise ca listă.',
        'not_offered' => 'Permisiunile conțin o cheie care nu a fost oferită acestui rol: :keys.|Permisiunile conțin chei care nu au fost oferite acestui rol: :keys.|Permisiunile conțin chei care nu au fost oferite acestui rol: :keys.',
        'not_offered_more' => 'Permisiunile conțin chei care nu au fost oferite acestui rol: :keys și încă :count.',
        'other_spelling' => 'Baza de date conține o permisiune bifată sub o altă grafie și compară numele fără a ține cont de majuscule, așa că nu poate fi dată ca bifată: :names.|Baza de date conține permisiuni bifate sub o altă grafie și compară numele fără a ține cont de majuscule, așa că nu pot fi date ca bifate: :names.|Baza de date conține permisiuni bifate sub o altă grafie și compară numele fără a ține cont de majuscule, așa că nu pot fi date ca bifate: :names.',
        'no_guard' => 'Acest rol nu are un guard, așa că nu i se poate da nicio permisiune aici. Dați mai întâi rolului un guard.',
    ],
];
