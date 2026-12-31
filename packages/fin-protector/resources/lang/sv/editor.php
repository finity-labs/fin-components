<?php

return [
    'panel' => ':panel-panel',
    'general' => 'Allmänt',
    'open_all' => 'Expandera alla',
    'close_all' => 'Komprimera alla',
    'types' => [
        'page' => 'sida',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Typ',
        'package' => 'Paket',
        'app' => 'App',
        'types' => [
            'resource' => 'Resurs',
            'page' => 'Sida',
            'widget' => 'Widget',
            'custom' => 'Anpassad behörighet',
        ],
    ],
    'disabled' => [
        'character' => 'Kan inte markeras: nyckeln innehåller ”:detail”, som spatie läser som en avgränsare eller ett jokertecken.',
        'length' => 'Kan inte markeras: nyckeln är längre än de :detail tecken som kolumnen rymmer.',
        'empty' => 'Kan inte markeras: ingen nyckel byggdes för den här behörigheten.',
        'digits' => 'Kan inte markeras: nyckeln ”:detail” består bara av siffror.',
        'case' => 'Kan inte markeras: nyckeln skiljer sig från ”:detail” bara i versaler och gemener.',
    ],
    'count' => ':selected av :total valda',
    'count_held' => ':selected av :total tilldelade',
    'marks' => [
        'none' => [
            'label' => 'Ingen policy',
            'text' => 'Modellen har ingen policy, så de här rutorna avgör ingenting än.',
        ],
        'none-strict' => [
            'label' => 'Ingen policy',
            'text' => 'Modellen har ingen policy, så de här rutorna avgör ingenting än. Den här panelen använder strikt auktorisering, så resursen svarar med ett fel tills modellen har en.',
        ],
        'custom' => [
            'label' => 'Anpassad policy',
            'text' => 'Policyn har egna regler, så en bock är kanske inte hela svaret.',
        ],
        'unenforced' => [
            'label' => 'Upprätthålls inte',
            'text' => 'Ingenting kontrollerar den här behörigheten, så den här rutan avgör ingenting än.',
        ],
        'detail' => [
            'missing-method' => 'Ingen policymetod för: :abilities',
            'key-not-named' => 'Policymetoden kontrollerar inte den här behörigheten: :abilities',
            'before' => 'Policyn har en before()-metod, som kan svara först.',
        ],
    ],
    'access' => [
        'label' => 'Åtkomst till panelen',
        'closed' => 'Den här rollen kan inte öppna den här panelen.',
    ],
    'shared' => [
        'label' => 'Delad',
        'all' => 'Delas med :panels',
        'some' => '{1} :abilities delas med :panels|[2,*] :abilities delas med :panels',
        'same' => 'Samma behörighet som :names',
        'same_some' => 'Samma behörighet som :names: :abilities',
    ],
    'unlisted' => 'Den här rollen har också :count behörighet som inte listas här|Den här rollen har också :count behörigheter som inte listas här',
    'collisions' => [
        'heading' => ':count behörighet deklareras mer än en gång|:count behörigheter deklareras mer än en gång',
        'same_key' => '{2} :names är en och samma behörighet, :key. Markerar du den ena markeras också den andra.|[3,*] :names är en och samma behörighet, :key. Markerar du en av dem markeras också de andra.',
        'same_key_custom' => '{2} :names är en och samma behörighet, :key. En roll som har den har båda.|[3,*] :names är en och samma behörighet, :key. En roll som har den har alla.',
        'case_only' => ':keys skiljer sig bara i versaler och gemener. En databas som jämför namn utan hänsyn till skiftläge håller dem som en enda behörighet, så deras rutor kan inte markeras.',
        'ability_name' => '{0} Den som har :key klarar varje :ability-kontroll, oavsett vad en policy säger.|{1} Den som har :key klarar :ability-kontrollen på :models, oavsett vad dess policy säger.|[2,*] Den som har :key klarar :ability-kontrollen på :models, oavsett vad deras policyer säger.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (sida)',
            'widget' => ':label (widget)',
            'plugin' => 'en anpassad behörighet från tillägget :plugin',
            'config' => 'en anpassad behörighet i konfigurationen',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' och ',
        ],
        'fix' => [
            'heading' => 'Så rättar du en behörighet som deklareras mer än en gång',
            'same_key' => ':key: ange en egen nyckel för en av dem, med key: eller keys: i dess attribut eller under overrides i konfigurationen.',
            'case_only' => ':keys: ange samma stavning för båda, eller en annan nyckel för en av dem.',
            'ability_name' => ':key: ge behörigheten en nyckel som inte är namnet på en åtgärd, så att den inte svarar på någon policykontroll.',
        ],
    ],
    'findings' => [
        'none' => 'Inga fel i behörighetsdeklarationerna (visas eftersom felsökningsläget är på)',
        'heading' => ':count fel i behörighetsdeklarationerna (visas eftersom felsökningsläget är på)|:count fel i behörighetsdeklarationerna (visas eftersom felsökningsläget är på)',
    ],
    'validation' => [
        'list' => 'Behörigheterna skickades inte som en lista.',
        'not_offered' => 'Behörigheterna innehåller en nyckel som den här rollen inte erbjöds: :keys.|Behörigheterna innehåller nycklar som den här rollen inte erbjöds: :keys.',
        'not_offered_more' => 'Behörigheterna innehåller nycklar som den här rollen inte erbjöds: :keys och :count till.',
        'other_spelling' => 'Databasen har en markerad behörighet under en annan stavning och jämför namn utan hänsyn till skiftläge, så den kan inte ges som markerad: :names.|Databasen har markerade behörigheter under en annan stavning och jämför namn utan hänsyn till skiftläge, så de kan inte ges som markerade: :names.',
        'no_guard' => 'Den här rollen har ingen guard, så ingen behörighet kan ges till den här. Ge rollen en guard först.',
    ],
];
