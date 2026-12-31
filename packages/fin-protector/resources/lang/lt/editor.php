<?php

return [
    'panel' => ':panel skydelis',
    'general' => 'Bendra',
    'open_all' => 'Išskleisti viską',
    'close_all' => 'Suskleisti viską',
    'types' => [
        'page' => 'puslapis',
        'widget' => 'valdiklis',
    ],
    'filters' => [
        'type' => 'Tipas',
        'package' => 'Paketas',
        'app' => 'Programa',
        'types' => [
            'resource' => 'Išteklius',
            'page' => 'Puslapis',
            'widget' => 'Valdiklis',
            'custom' => 'Pasirinktinis leidimas',
        ],
    ],
    'disabled' => [
        'character' => 'Negalima pažymėti: rakte yra „:detail“, o spatie tai skaito kaip skyriklį arba pakaitos simbolį.',
        'length' => 'Negalima pažymėti: raktas ilgesnis, nei leidžia stulpelis (didžiausias simbolių skaičius: :detail).',
        'empty' => 'Negalima pažymėti: šiam leidimui nesukurtas joks raktas.',
        'digits' => 'Negalima pažymėti: raktą „:detail“ sudaro vien skaitmenys.',
        'case' => 'Negalima pažymėti: raktas nuo „:detail“ skiriasi tik didžiosiomis ir mažosiomis raidėmis.',
    ],
    'count' => 'Pažymėta: :selected iš :total',
    'count_held' => 'Suteikta: :selected iš :total',
    'marks' => [
        'none' => [
            'label' => 'Nėra politikos',
            'text' => 'Modelis neturi politikos, todėl šie langeliai kol kas nieko nelemia.',
        ],
        'none-strict' => [
            'label' => 'Nėra politikos',
            'text' => 'Modelis neturi politikos, todėl šie langeliai kol kas nieko nelemia. Šis skydelis naudoja griežtą autorizavimą, todėl išteklius grąžina klaidą, kol modelis neturės politikos.',
        ],
        'custom' => [
            'label' => 'Pasirinktinė politika',
            'text' => 'Politika turi savų taisyklių, todėl pažymėjimas gali būti ne visas atsakymas.',
        ],
        'unenforced' => [
            'label' => 'Netaikomas',
            'text' => 'Šio leidimo niekas netikrina, todėl šis langelis kol kas nieko nelemia.',
        ],
        'detail' => [
            'missing-method' => 'Politika neturi metodo šiems veiksmams: :abilities',
            'key-not-named' => 'Politikos metodas netikrina šio leidimo: :abilities',
            'before' => 'Politika turi before() metodą, kuris gali atsakyti pirmas.',
        ],
    ],
    'access' => [
        'label' => 'Prieiga prie skydelio',
        'closed' => 'Ši rolė negali atidaryti šio skydelio.',
    ],
    'shared' => [
        'label' => 'Bendrinama',
        'all' => 'Bendrinama: :panels',
        'some' => '{1} Bendrinama: :panels (:abilities)|[2,*] Bendrinama: :panels (:abilities)',
        'same' => 'Tas pats leidimas kaip :names',
        'same_some' => 'Tas pats leidimas kaip :names: :abilities',
    ],
    'unlisted' => 'Ši rolė dar turi :count leidimą, kuris čia nenurodytas|Ši rolė dar turi :count leidimus, kurie čia nenurodyti|Ši rolė dar turi :count leidimų, kurie čia nenurodyti',
    'collisions' => [
        'heading' => ':count leidimas nurodytas daugiau nei vieną kartą|:count leidimai nurodyti daugiau nei vieną kartą|:count leidimų nurodyta daugiau nei vieną kartą',
        'same_key' => '{2} :names yra vienas leidimas, :key. Pažymėjus vieną langelį, pažymimas ir kitas.|[3,*] :names yra vienas leidimas, :key. Pažymėjus vieną langelį, pažymimi ir kiti.',
        'same_key_custom' => '{2} :names yra vienas leidimas, :key. Rolė, kuri jį turi, turi abu.|[3,*] :names yra vienas leidimas, :key. Rolė, kuri jį turi, turi juos visus.',
        'case_only' => ':keys skiriasi tik didžiosiomis ir mažosiomis raidėmis. Duomenų bazė, kuri lygina pavadinimus neatsižvelgdama į raidžių dydį, juos laiko vienu leidimu, todėl jų langelių pažymėti negalima.',
        'ability_name' => '{0} Kas turi :key, praeina kiekvieną :ability patikrą, kad ir ką sakytų politika.|{1} Kas turi :key, praeina :ability patikrą modeliui :models, kad ir ką sakytų jo politika.|[2,*] Kas turi :key, praeina :ability patikrą modeliams :models, kad ir ką sakytų jų politikos.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (puslapis)',
            'widget' => ':label (valdiklis)',
            'plugin' => 'pasirinktinis įskiepio :plugin leidimas',
            'config' => 'pasirinktinis leidimas konfigūracijoje',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' ir ',
        ],
        'fix' => [
            'heading' => 'Kaip ištaisyti leidimą, nurodytą daugiau nei vieną kartą',
            'same_key' => ':key: vienam iš jų nustatykite atskirą raktą su key: arba keys: jo atribute arba skiltyje overrides konfigūracijoje.',
            'case_only' => ':keys: abiem nustatykite vienodą rašybą arba vienam iš jų kitą raktą.',
            'ability_name' => ':key: suteikite leidimui raktą, kuris nėra veiksmo pavadinimas, kad jis neatsakytų į jokią politikos patikrą.',
        ],
    ],
    'findings' => [
        'none' => 'Leidimų deklaracijose klaidų nėra (rodoma, nes įjungtas derinimo režimas)',
        'heading' => ':count klaida leidimų deklaracijose (rodoma, nes įjungtas derinimo režimas)|:count klaidos leidimų deklaracijose (rodoma, nes įjungtas derinimo režimas)|:count klaidų leidimų deklaracijose (rodoma, nes įjungtas derinimo režimas)',
    ],
    'validation' => [
        'list' => 'Leidimai nebuvo atsiųsti kaip sąrašas.',
        'not_offered' => 'Leidimuose yra raktas, kuris šiai rolei nebuvo pasiūlytas: :keys.|Leidimuose yra raktų, kurie šiai rolei nebuvo pasiūlyti: :keys.|Leidimuose yra raktų, kurie šiai rolei nebuvo pasiūlyti: :keys.',
        'not_offered_more' => 'Leidimuose yra raktų, kurie šiai rolei nebuvo pasiūlyti: :keys ir dar :count.',
        'other_spelling' => 'Duomenų bazėje pažymėtas leidimas saugomas kitokia rašyba, o pavadinimai lyginami neatsižvelgiant į raidžių dydį, todėl jo negalima suteikti kaip pažymėto: :names.|Duomenų bazėje pažymėti leidimai saugomi kitokia rašyba, o pavadinimai lyginami neatsižvelgiant į raidžių dydį, todėl jų negalima suteikti kaip pažymėtų: :names.|Duomenų bazėje pažymėti leidimai saugomi kitokia rašyba, o pavadinimai lyginami neatsižvelgiant į raidžių dydį, todėl jų negalima suteikti kaip pažymėtų: :names.',
        'no_guard' => 'Šiai rolei nenurodytas guard, todėl čia jai negalima suteikti jokio leidimo. Pirmiausia nurodykite rolei guard.',
    ],
];
