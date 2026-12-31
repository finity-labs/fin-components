<?php

return [
    'panel' => ':panel-paneel',
    'general' => 'Algemeen',
    'open_all' => 'Alles uitklappen',
    'close_all' => 'Alles inklappen',
    'types' => [
        'page' => 'pagina',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Type',
        'package' => 'Pakket',
        'app' => 'App',
        'types' => [
            'resource' => 'Resource',
            'page' => 'Pagina',
            'widget' => 'Widget',
            'custom' => 'Eigen machtiging',
        ],
    ],
    'disabled' => [
        'character' => 'Niet selecteerbaar: de sleutel bevat “:detail”, dat spatie leest als scheidingsteken of jokerteken.',
        'length' => 'Niet selecteerbaar: de sleutel is langer dan de :detail tekens die de kolom kan bevatten.',
        'empty' => 'Niet selecteerbaar: voor deze machtiging is geen sleutel opgebouwd.',
        'digits' => 'Niet selecteerbaar: de sleutel “:detail” bestaat alleen uit cijfers.',
        'case' => 'Niet selecteerbaar: de sleutel verschilt alleen in hoofdletters en kleine letters van “:detail”.',
    ],
    'count' => ':selected van :total geselecteerd',
    'count_held' => ':selected van :total toegekend',
    'marks' => [
        'none' => [
            'label' => 'Geen policy',
            'text' => 'Het model heeft geen policy, dus deze vakjes beslissen nog niets.',
        ],
        'none-strict' => [
            'label' => 'Geen policy',
            'text' => 'Het model heeft geen policy, dus deze vakjes beslissen nog niets. Dit paneel gebruikt strikte autorisatie, dus de resource antwoordt met een fout totdat het model er een heeft.',
        ],
        'custom' => [
            'label' => 'Eigen policy',
            'text' => 'De policy heeft eigen regels, dus een vinkje is misschien niet het hele antwoord.',
        ],
        'unenforced' => [
            'label' => 'Niet afgedwongen',
            'text' => 'Niets controleert deze machtiging, dus dit vakje beslist nog niets.',
        ],
        'detail' => [
            'missing-method' => 'Geen policy-methode voor: :abilities',
            'key-not-named' => 'De policy-methode controleert deze machtiging niet: :abilities',
            'before' => 'De policy heeft een before()-methode, die als eerste kan antwoorden.',
        ],
    ],
    'access' => [
        'label' => 'Toegang tot het paneel',
        'closed' => 'Deze rol kan dit paneel niet openen.',
    ],
    'shared' => [
        'label' => 'Gedeeld',
        'all' => 'Gedeeld met :panels',
        'some' => '{1} :abilities wordt gedeeld met :panels|[2,*] :abilities worden gedeeld met :panels',
        'same' => 'Dezelfde machtiging als :names',
        'same_some' => 'Dezelfde machtiging als :names: :abilities',
    ],
    'unlisted' => 'Deze rol heeft ook :count machtiging die hier niet vermeld staat|Deze rol heeft ook :count machtigingen die hier niet vermeld staan',
    'collisions' => [
        'heading' => ':count machtiging wordt meer dan eens geclaimd|:count machtigingen worden meer dan eens geclaimd',
        'same_key' => '{2} :names zijn één machtiging, :key. Vink je de ene aan, dan is de andere ook aangevinkt.|[3,*] :names zijn één machtiging, :key. Vink je er één aan, dan zijn de andere ook aangevinkt.',
        'same_key_custom' => '{2} :names zijn één machtiging, :key. Een rol die deze machtiging heeft, heeft ze allebei.|[3,*] :names zijn één machtiging, :key. Een rol die deze machtiging heeft, heeft ze allemaal.',
        'case_only' => ':keys verschillen alleen in hoofdletters en kleine letters. Een database die namen zonder onderscheid in hoofdletters vergelijkt, houdt ze als één machtiging, dus hun vakjes kunnen niet worden aangevinkt.',
        'ability_name' => '{0} Wie :key heeft, slaagt voor elke :ability-controle, wat een policy ook zegt.|{1} Wie :key heeft, slaagt voor de :ability-controle op :models, wat de policy ervan ook zegt.|[2,*] Wie :key heeft, slaagt voor de :ability-controle op :models, wat hun policies ook zeggen.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (pagina)',
            'widget' => ':label (widget)',
            'plugin' => 'een eigen machtiging van de plugin :plugin',
            'config' => 'een eigen machtiging in de configuratie',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' en ',
        ],
        'fix' => [
            'heading' => 'Zo los je een machtiging op die meer dan eens wordt geclaimd',
            'same_key' => ':key: leg bij een ervan een eigen sleutel vast, met key: of keys: in het attribuut of onder overrides in de configuratie.',
            'case_only' => ':keys: leg op beide één schrijfwijze vast, of een andere sleutel op een ervan.',
            'ability_name' => ':key: geef de machtiging een sleutel die niet de naam van een actie is, zodat ze geen policy-controle beantwoordt.',
        ],
    ],
    'findings' => [
        'none' => 'Geen fouten in machtigingsdeclaraties (getoond omdat de debugmodus aan staat)',
        'heading' => ':count fout in machtigingsdeclaraties (getoond omdat de debugmodus aan staat)|:count fouten in machtigingsdeclaraties (getoond omdat de debugmodus aan staat)',
    ],
    'validation' => [
        'list' => 'De machtigingen zijn niet als lijst verstuurd.',
        'not_offered' => 'De machtigingen bevatten een sleutel die deze rol niet is aangeboden: :keys.|De machtigingen bevatten sleutels die deze rol niet zijn aangeboden: :keys.',
        'not_offered_more' => 'De machtigingen bevatten sleutels die deze rol niet zijn aangeboden: :keys en nog :count.',
        'other_spelling' => 'De database bevat een aangevinkte machtiging in een andere schrijfwijze en vergelijkt namen zonder onderscheid in hoofdletters, dus kan deze niet als aangevinkt worden toegekend: :names.|De database bevat aangevinkte machtigingen in een andere schrijfwijze en vergelijkt namen zonder onderscheid in hoofdletters, dus kunnen deze niet als aangevinkt worden toegekend: :names.',
        'no_guard' => 'Deze rol heeft geen guard, dus kan hier geen machtiging aan worden gegeven. Geef de rol eerst een guard.',
    ],
];
