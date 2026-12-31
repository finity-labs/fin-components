<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Obecné',
    'open_all' => 'Rozbalit vše',
    'close_all' => 'Sbalit vše',
    'types' => [
        'page' => 'stránka',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Typ',
        'package' => 'Balíček',
        'app' => 'Aplikace',
        'types' => [
            'resource' => 'Zdroj',
            'page' => 'Stránka',
            'widget' => 'Widget',
            'custom' => 'Vlastní oprávnění',
        ],
    ],
    'disabled' => [
        'character' => 'Nelze vybrat: klíč obsahuje „:detail“, což spatie čte jako oddělovač nebo zástupný znak.',
        'length' => 'Nelze vybrat: klíč je delší než :detail znaků, které sloupec pojme.',
        'empty' => 'Nelze vybrat: pro toto oprávnění nebyl sestaven žádný klíč.',
        'digits' => 'Nelze vybrat: klíč „:detail“ se skládá pouze z číslic.',
        'case' => 'Nelze vybrat: klíč se od „:detail“ liší jen velikostí písmen.',
    ],
    'count' => 'Vybráno :selected z :total',
    'count_held' => 'Přiděleno :selected z :total',
    'marks' => [
        'none' => [
            'label' => 'Bez policy',
            'text' => 'Model nemá žádnou policy, takže tato políčka zatím o ničem nerozhodují.',
        ],
        'none-strict' => [
            'label' => 'Bez policy',
            'text' => 'Model nemá žádnou policy, takže tato políčka zatím o ničem nerozhodují. Tento panel používá striktní autorizaci, takže zdroj odpovídá chybou, dokud model nějakou policy nemá.',
        ],
        'custom' => [
            'label' => 'Vlastní policy',
            'text' => 'Policy má vlastní pravidla, takže zaškrtnutí nemusí rozhodovat samo.',
        ],
        'unenforced' => [
            'label' => 'Nevynucuje se',
            'text' => 'Toto oprávnění se nikde nekontroluje, takže toto políčko zatím o ničem nerozhoduje.',
        ],
        'detail' => [
            'missing-method' => 'Chybí metoda policy pro: :abilities',
            'key-not-named' => 'Metoda policy nekontroluje toto oprávnění: :abilities',
            'before' => 'Policy má metodu before(), která může odpovědět jako první.',
        ],
    ],
    'access' => [
        'label' => 'Přístup do panelu',
        'closed' => 'Tato role nemůže tento panel otevřít.',
    ],
    'shared' => [
        'label' => 'Sdíleno',
        'all' => 'Sdíleno: :panels',
        'some' => '{1} Sdíleno: :panels (:abilities)|[2,*] Sdíleno: :panels (:abilities)',
        'same' => 'Stejné oprávnění jako :names',
        'same_some' => 'Stejné oprávnění jako :names: :abilities',
    ],
    'unlisted' => 'Tato role má také :count oprávnění, které zde není uvedeno|Tato role má také :count oprávnění, která zde nejsou uvedena|Tato role má také :count oprávnění, která zde nejsou uvedena',
    'collisions' => [
        'heading' => ':count oprávnění je deklarováno vícekrát|:count oprávnění jsou deklarována vícekrát|:count oprávnění je deklarováno vícekrát',
        'same_key' => '{2} :names jsou jedno oprávnění, :key. Zaškrtnutím jednoho políčka se zaškrtne i druhé.|[3,*] :names jsou jedno oprávnění, :key. Zaškrtnutím jednoho políčka se zaškrtnou i ostatní.',
        'same_key_custom' => '{2} :names jsou jedno oprávnění, :key. Role, která ho má, má tím obě.|[3,*] :names jsou jedno oprávnění, :key. Role, která ho má, má tím všechna.',
        'case_only' => ':keys se liší jen velikostí písmen. Databáze, která při porovnávání názvů nerozlišuje velikost písmen, je uchovává jako jedno oprávnění, a proto jejich políčka nelze zaškrtnout.',
        'ability_name' => '{0} Kdo má :key, projde každou kontrolou :ability bez ohledu na to, co říká policy.|{1} Kdo má :key, projde kontrolou :ability u modelu :models bez ohledu na to, co říká jeho policy.|[2,*] Kdo má :key, projde kontrolou :ability u modelů :models bez ohledu na to, co říkají jejich policy.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (stránka)',
            'widget' => ':label (widget)',
            'plugin' => 'vlastní oprávnění pluginu :plugin',
            'config' => 'vlastní oprávnění v konfiguraci',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' a ',
        ],
        'fix' => [
            'heading' => 'Jak opravit oprávnění deklarované vícekrát',
            'same_key' => ':key: přiřaďte jednomu z nich vlastní klíč pomocí key: nebo keys: v jeho atributu nebo pod overrides v konfiguraci.',
            'case_only' => ':keys: nastavte oběma jeden zápis, nebo jednomu z nich jiný klíč.',
            'ability_name' => ':key: dejte oprávnění klíč, který není názvem žádné schopnosti, aby neprocházelo žádnou kontrolou policy.',
        ],
    ],
    'findings' => [
        'none' => 'Žádné chyby v deklaracích oprávnění (zobrazeno, protože je zapnutý režim ladění)',
        'heading' => ':count chyba v deklaracích oprávnění (zobrazeno, protože je zapnutý režim ladění)|:count chyby v deklaracích oprávnění (zobrazeno, protože je zapnutý režim ladění)|:count chyb v deklaracích oprávnění (zobrazeno, protože je zapnutý režim ladění)',
    ],
    'validation' => [
        'list' => 'Oprávnění nebyla odeslána jako seznam.',
        'not_offered' => 'Oprávnění obsahují klíč, který této roli nebyl nabídnut: :keys.|Oprávnění obsahují klíče, které této roli nebyly nabídnuty: :keys.|Oprávnění obsahují klíče, které této roli nebyly nabídnuty: :keys.',
        'not_offered_more' => 'Oprávnění obsahují klíče, které této roli nebyly nabídnuty: :keys a ještě :count.',
        'other_spelling' => 'Databáze uchovává zaškrtnuté oprávnění pod jiným zápisem a při porovnávání názvů nerozlišuje velikost písmen, takže ho nelze přidělit jako zaškrtnuté: :names.|Databáze uchovává zaškrtnutá oprávnění pod jiným zápisem a při porovnávání názvů nerozlišuje velikost písmen, takže je nelze přidělit jako zaškrtnutá: :names.|Databáze uchovává zaškrtnutá oprávnění pod jiným zápisem a při porovnávání názvů nerozlišuje velikost písmen, takže je nelze přidělit jako zaškrtnutá: :names.',
        'no_guard' => 'Tato role nemá žádný guard, takže jí zde nelze přidělit žádné oprávnění. Nejprve roli přiřaďte guard.',
    ],
];
