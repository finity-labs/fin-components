<?php

return [
    'panel' => ':panel-panel',
    'general' => 'Generelt',
    'open_all' => 'Utvid alle',
    'close_all' => 'Fold sammen alle',
    'types' => [
        'page' => 'side',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Type',
        'package' => 'Pakke',
        'app' => 'App',
        'types' => [
            'resource' => 'Ressurs',
            'page' => 'Side',
            'widget' => 'Widget',
            'custom' => 'Egendefinert tillatelse',
        ],
    ],
    'disabled' => [
        'character' => 'Kan ikke velges: Nøkkelen inneholder «:detail», som spatie leser som skilletegn eller jokertegn.',
        'length' => 'Kan ikke velges: Nøkkelen er lengre enn de :detail tegnene kolonnen har plass til.',
        'empty' => 'Kan ikke velges: Det ble ikke laget noen nøkkel for denne tillatelsen.',
        'digits' => 'Kan ikke velges: Nøkkelen «:detail» består bare av sifre.',
        'case' => 'Kan ikke velges: Nøkkelen skiller seg fra «:detail» bare i store og små bokstaver.',
    ],
    'count' => ':selected av :total valgt',
    'count_held' => ':selected av :total tildelt',
    'marks' => [
        'none' => [
            'label' => 'Ingen policy',
            'text' => 'Modellen har ingen policy, så disse boksene avgjør ingenting ennå.',
        ],
        'none-strict' => [
            'label' => 'Ingen policy',
            'text' => 'Modellen har ingen policy, så disse boksene avgjør ingenting ennå. Dette panelet bruker streng autorisasjon, så ressursen svarer med en feil til modellen har en.',
        ],
        'custom' => [
            'label' => 'Egen policy',
            'text' => 'Policyen har egne regler, så et kryss er kanskje ikke hele svaret.',
        ],
        'unenforced' => [
            'label' => 'Håndheves ikke',
            'text' => 'Ingenting sjekker denne tillatelsen, så denne boksen avgjør ingenting ennå.',
        ],
        'detail' => [
            'missing-method' => 'Ingen policy-metode for: :abilities',
            'key-not-named' => 'Policy-metoden sjekker ikke denne tillatelsen: :abilities',
            'before' => 'Policyen har en before()-metode, som kan svare først.',
        ],
    ],
    'access' => [
        'label' => 'Tilgang til panelet',
        'closed' => 'Denne rollen kan ikke åpne dette panelet.',
    ],
    'shared' => [
        'label' => 'Delt',
        'all' => 'Delt med :panels',
        'some' => '{1} :abilities er delt med :panels|[2,*] :abilities er delt med :panels',
        'same' => 'Samme tillatelse som :names',
        'same_some' => 'Samme tillatelse som :names: :abilities',
    ],
    'unlisted' => 'Denne rollen har også :count tillatelse som ikke er oppført her|Denne rollen har også :count tillatelser som ikke er oppført her',
    'collisions' => [
        'heading' => ':count tillatelse er deklarert mer enn én gang|:count tillatelser er deklarert mer enn én gang',
        'same_key' => '{2} :names er én tillatelse, :key. Krysser du av den ene, krysses den andre også av.|[3,*] :names er én tillatelse, :key. Krysser du av én, krysses de andre også av.',
        'same_key_custom' => '{2} :names er én tillatelse, :key. En rolle som har den, har begge.|[3,*] :names er én tillatelse, :key. En rolle som har den, har alle.',
        'case_only' => ':keys skiller seg bare i store og små bokstaver. En database som sammenligner navn uten å skille mellom store og små bokstaver, lagrer dem som én tillatelse, så boksene deres kan ikke krysses av.',
        'ability_name' => '{0} Den som har :key, består enhver :ability-sjekk, uansett hva en policy sier.|{1} Den som har :key, består :ability-sjekken på :models, uansett hva policyen dens sier.|[2,*] Den som har :key, består :ability-sjekken på :models, uansett hva policyene deres sier.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (side)',
            'widget' => ':label (widget)',
            'plugin' => 'en egendefinert tillatelse fra utvidelsen :plugin',
            'config' => 'en egendefinert tillatelse i konfigurasjonen',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' og ',
        ],
        'fix' => [
            'heading' => 'Slik retter du en tillatelse som er deklarert mer enn én gang',
            'same_key' => ':key: Gi en av dem sin egen nøkkel, med key: eller keys: i attributtet eller under overrides i konfigurasjonen.',
            'case_only' => ':keys: Fastsett én stavemåte for begge, eller en annen nøkkel for en av dem.',
            'ability_name' => ':key: Gi tillatelsen en nøkkel som ikke er navnet på en handling, så den ikke avgjør noen policy-sjekk.',
        ],
    ],
    'findings' => [
        'none' => 'Ingen feil i tillatelsesdeklarasjoner (vises fordi feilsøkingsmodus er på)',
        'heading' => ':count feil i tillatelsesdeklarasjoner (vises fordi feilsøkingsmodus er på)|:count feil i tillatelsesdeklarasjoner (vises fordi feilsøkingsmodus er på)',
    ],
    'validation' => [
        'list' => 'Tillatelsene ble ikke sendt som en liste.',
        'not_offered' => 'Tillatelsene inneholder en nøkkel som denne rollen ikke ble tilbudt: :keys.|Tillatelsene inneholder nøkler som denne rollen ikke ble tilbudt: :keys.',
        'not_offered_more' => 'Tillatelsene inneholder nøkler som denne rollen ikke ble tilbudt: :keys og :count til.',
        'other_spelling' => 'Databasen har en avkrysset tillatelse med en annen stavemåte og sammenligner navn uten å skille mellom store og små bokstaver, så den kan ikke gis som avkrysset: :names.|Databasen har avkryssede tillatelser med en annen stavemåte og sammenligner navn uten å skille mellom store og små bokstaver, så de kan ikke gis som avkrysset: :names.',
        'no_guard' => 'Denne rollen har ingen guard, så ingen tillatelse kan gis til den her. Gi rollen en guard først.',
    ],
];
