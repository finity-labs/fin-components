<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Allgemein',
    'open_all' => 'Alle ausklappen',
    'close_all' => 'Alle einklappen',
    'types' => [
        'page' => 'Seite',
        'widget' => 'Widget',
    ],
    'filters' => [
        'type' => 'Typ',
        'package' => 'Paket',
        'app' => 'App',
        'types' => [
            'resource' => 'Ressource',
            'page' => 'Seite',
            'widget' => 'Widget',
            'custom' => 'Eigene Berechtigung',
        ],
    ],
    'disabled' => [
        'character' => 'Nicht auswählbar: Der Schlüssel enthält „:detail“, was spatie als Trennzeichen oder Platzhalter liest.',
        'length' => 'Nicht auswählbar: Der Schlüssel ist länger als die :detail Zeichen, die die Spalte fasst.',
        'empty' => 'Nicht auswählbar: Für diese Berechtigung wurde kein Schlüssel gebildet.',
        'digits' => 'Nicht auswählbar: Der Schlüssel „:detail“ besteht nur aus Ziffern.',
        'case' => 'Nicht auswählbar: Der Schlüssel unterscheidet sich von „:detail“ nur in der Groß- und Kleinschreibung.',
    ],
    'count' => ':selected von :total ausgewählt',
    'count_held' => ':selected von :total zugewiesen',
    'marks' => [
        'none' => [
            'label' => 'Keine Policy',
            'text' => 'Das Modell hat keine Policy, daher entscheiden diese Kästchen noch nichts.',
        ],
        'none-strict' => [
            'label' => 'Keine Policy',
            'text' => 'Das Modell hat keine Policy, daher entscheiden diese Kästchen noch nichts. Dieses Panel nutzt strikte Autorisierung, daher antwortet die Ressource mit einem Fehler, bis das Modell eine hat.',
        ],
        'custom' => [
            'label' => 'Eigene Policy',
            'text' => 'Die Policy hat eigene Regeln, daher ist ein Häkchen womöglich nicht die ganze Antwort.',
        ],
        'unenforced' => [
            'label' => 'Nicht durchgesetzt',
            'text' => 'Nichts prüft diese Berechtigung, daher entscheidet dieses Kästchen noch nichts.',
        ],
        'detail' => [
            'missing-method' => 'Keine Policy-Methode für: :abilities',
            'key-not-named' => 'Die Policy-Methode prüft diese Berechtigung nicht: :abilities',
            'before' => 'Die Policy hat eine before()-Methode, die zuerst antworten kann.',
        ],
    ],
    'access' => [
        'label' => 'Panel-Zugriff',
        'closed' => 'Diese Rolle kann dieses Panel nicht öffnen.',
    ],
    'shared' => [
        'label' => 'Geteilt',
        'all' => 'Geteilt mit :panels',
        'some' => '{1} :abilities ist mit :panels geteilt|[2,*] :abilities sind mit :panels geteilt',
        'same' => 'Dieselbe Berechtigung wie :names',
        'same_some' => 'Dieselbe Berechtigung wie :names: :abilities',
    ],
    'unlisted' => 'Diese Rolle hat außerdem :count Berechtigung, die hier nicht aufgeführt ist|Diese Rolle hat außerdem :count Berechtigungen, die hier nicht aufgeführt sind',
    'collisions' => [
        'heading' => ':count Berechtigung wird mehrfach beansprucht|:count Berechtigungen werden mehrfach beansprucht',
        'same_key' => '{2} :names sind eine Berechtigung, :key. Ein Häkchen bei einem setzt es auch beim anderen.|[3,*] :names sind eine Berechtigung, :key. Ein Häkchen bei einem setzt es auch bei den anderen.',
        'same_key_custom' => '{2} :names sind eine Berechtigung, :key. Eine Rolle, die sie hat, hat beide.|[3,*] :names sind eine Berechtigung, :key. Eine Rolle, die sie hat, hat alle.',
        'case_only' => ':keys unterscheiden sich nur in der Groß- und Kleinschreibung. Eine Datenbank, die Namen ohne Beachtung der Groß- und Kleinschreibung vergleicht, behält sie als eine Berechtigung, daher können ihre Kästchen nicht angehakt werden.',
        'ability_name' => '{0} Wer :key hat, besteht jede :ability-Prüfung, egal was eine Policy sagt.|{1} Wer :key hat, besteht die :ability-Prüfung für :models, egal was dessen Policy sagt.|[2,*] Wer :key hat, besteht die :ability-Prüfung für :models, egal was deren Policies sagen.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (Seite)',
            'widget' => ':label (Widget)',
            'plugin' => 'eine eigene Berechtigung des Plugins :plugin',
            'config' => 'eine eigene Berechtigung in der Konfiguration',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' und ',
        ],
        'fix' => [
            'heading' => 'So beheben Sie eine mehrfach beanspruchte Berechtigung',
            'same_key' => ':key: Legen Sie bei einem von ihnen einen eigenen Schlüssel fest, mit key: oder keys: in seinem Attribut oder unter overrides in der Konfiguration.',
            'case_only' => ':keys: Legen Sie für beide eine Schreibweise fest, oder einen anderen Schlüssel für einen von ihnen.',
            'ability_name' => ':key: Geben Sie der Berechtigung einen Schlüssel, der nicht der Name einer Aktion ist, damit sie keine Policy-Prüfung entscheidet.',
        ],
    ],
    'findings' => [
        'none' => 'Keine Fehler in den Berechtigungsdeklarationen (angezeigt, weil der Debug-Modus aktiv ist)',
        'heading' => ':count Fehler in den Berechtigungsdeklarationen (angezeigt, weil der Debug-Modus aktiv ist)|:count Fehler in den Berechtigungsdeklarationen (angezeigt, weil der Debug-Modus aktiv ist)',
    ],
    'validation' => [
        'list' => 'Die Berechtigungen wurden nicht als Liste gesendet.',
        'not_offered' => 'Die Berechtigungen enthalten einen Schlüssel, der dieser Rolle nicht angeboten wurde: :keys.|Die Berechtigungen enthalten Schlüssel, die dieser Rolle nicht angeboten wurden: :keys.',
        'not_offered_more' => 'Die Berechtigungen enthalten Schlüssel, die dieser Rolle nicht angeboten wurden: :keys und :count weitere.',
        'other_spelling' => 'Die Datenbank enthält eine angehakte Berechtigung in anderer Schreibweise und vergleicht Namen ohne Groß- und Kleinschreibung, daher kann sie nicht als angehakt vergeben werden: :names.|Die Datenbank enthält angehakte Berechtigungen in anderer Schreibweise und vergleicht Namen ohne Groß- und Kleinschreibung, daher können sie nicht als angehakt vergeben werden: :names.',
        'no_guard' => 'Diese Rolle hat keinen Guard, daher kann ihr hier keine Berechtigung gegeben werden. Geben Sie der Rolle zuerst einen Guard.',
    ],
];
