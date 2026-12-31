<?php

return [
    'panel' => ':panel-panel',
    'general' => 'Generelt',
    'open_all' => 'Udvid alle',
    'close_all' => 'Skjul alle',
    'types' => [
        'page' => 'side',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Type',
        'package' => 'Pakke',
        'app' => 'App',
        'types' => [
            'resource' => 'Ressource',
            'page' => 'Side',
            'widget' => 'Widget',
            'custom' => 'Brugerdefineret tilladelse',
        ],
    ],
    'disabled' => [
        'character' => 'Kan ikke vælges: Nøglen indeholder »:detail«, som spatie læser som skilletegn eller jokertegn.',
        'length' => 'Kan ikke vælges: Nøglen er længere end de :detail tegn, kolonnen kan rumme.',
        'empty' => 'Kan ikke vælges: Der blev ikke dannet en nøgle til denne tilladelse.',
        'digits' => 'Kan ikke vælges: Nøglen »:detail« består kun af cifre.',
        'case' => 'Kan ikke vælges: Nøglen adskiller sig kun fra »:detail« ved store og små bogstaver.',
    ],
    'count' => ':selected af :total valgt',
    'count_held' => ':selected af :total tildelt',
    'marks' => [
        'none' => [
            'label' => 'Ingen policy',
            'text' => 'Modellen har ingen policy, så disse felter afgør ikke noget endnu.',
        ],
        'none-strict' => [
            'label' => 'Ingen policy',
            'text' => 'Modellen har ingen policy, så disse felter afgør ikke noget endnu. Dette panel bruger streng autorisation, så ressourcen svarer med en fejl, indtil modellen har en.',
        ],
        'custom' => [
            'label' => 'Tilpasset policy',
            'text' => 'Policyen har sine egne regler, så et flueben er måske ikke hele svaret.',
        ],
        'unenforced' => [
            'label' => 'Håndhæves ikke',
            'text' => 'Der er intet, der tjekker denne tilladelse, så dette felt afgør ikke noget endnu.',
        ],
        'detail' => [
            'missing-method' => 'Ingen policy-metode for: :abilities',
            'key-not-named' => 'Policy-metoden tjekker ikke denne tilladelse: :abilities',
            'before' => 'Policyen har en before()-metode, som kan svare først.',
        ],
    ],
    'access' => [
        'label' => 'Adgang til panelet',
        'closed' => 'Denne rolle kan ikke åbne dette panel.',
    ],
    'shared' => [
        'label' => 'Delt',
        'all' => 'Delt med :panels',
        'some' => '{1} :abilities er delt med :panels|[2,*] :abilities er delt med :panels',
        'same' => 'Samme tilladelse som :names',
        'same_some' => 'Samme tilladelse som :names: :abilities',
    ],
    'unlisted' => 'Denne rolle har også :count tilladelse, som ikke er vist her|Denne rolle har også :count tilladelser, som ikke er vist her',
    'collisions' => [
        'heading' => ':count tilladelse er erklæret mere end én gang|:count tilladelser er erklæret mere end én gang',
        'same_key' => '{2} :names er én tilladelse, :key. Markerer du den ene, markeres den anden også.|[3,*] :names er én tilladelse, :key. Markerer du én, markeres de andre også.',
        'same_key_custom' => '{2} :names er én tilladelse, :key. En rolle, der har den, har dem begge.|[3,*] :names er én tilladelse, :key. En rolle, der har den, har dem alle.',
        'case_only' => ':keys adskiller sig kun ved store og små bogstaver. En database, der sammenligner navne uden hensyn til store og små bogstaver, gemmer dem som én tilladelse, så deres felter kan ikke markeres.',
        'ability_name' => '{0} Enhver, der har :key, består ethvert :ability-tjek, uanset hvad en policy siger.|{1} Enhver, der har :key, består :ability-tjekket på :models, uanset hvad dens policy siger.|[2,*] Enhver, der har :key, består :ability-tjekket på :models, uanset hvad deres policyer siger.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (side)',
            'widget' => ':label (widget)',
            'plugin' => 'en brugerdefineret tilladelse fra pluginet :plugin',
            'config' => 'en brugerdefineret tilladelse i konfigurationen',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' og ',
        ],
        'fix' => [
            'heading' => 'Sådan retter du en tilladelse, der er erklæret mere end én gang',
            'same_key' => ':key: Giv en af dem sin egen nøgle, med key: eller keys: i dens attribut eller under overrides i konfigurationen.',
            'case_only' => ':keys: Fastsæt én stavemåde for dem begge, eller en anden nøgle for en af dem.',
            'ability_name' => ':key: Giv tilladelsen en nøgle, der ikke er navnet på en handling, så den ikke afgør noget policy-tjek.',
        ],
    ],
    'findings' => [
        'none' => 'Ingen fejl i tilladelseserklæringer (vist, fordi debug-tilstand er slået til)',
        'heading' => ':count fejl i tilladelseserklæringer (vist, fordi debug-tilstand er slået til)|:count fejl i tilladelseserklæringer (vist, fordi debug-tilstand er slået til)',
    ],
    'validation' => [
        'list' => 'Tilladelserne blev ikke sendt som en liste.',
        'not_offered' => 'Tilladelserne indeholder en nøgle, som denne rolle ikke blev tilbudt: :keys.|Tilladelserne indeholder nøgler, som denne rolle ikke blev tilbudt: :keys.',
        'not_offered_more' => 'Tilladelserne indeholder nøgler, som denne rolle ikke blev tilbudt: :keys og :count til.',
        'other_spelling' => 'Databasen har en markeret tilladelse med en anden stavemåde og sammenligner navne uden hensyn til store og små bogstaver, så den kan ikke gives som markeret: :names.|Databasen har markerede tilladelser med en anden stavemåde og sammenligner navne uden hensyn til store og små bogstaver, så de kan ikke gives som markerede: :names.',
        'no_guard' => 'Denne rolle har ingen guard, så der kan ikke gives tilladelser til den her. Giv først rollen en guard.',
    ],
];
