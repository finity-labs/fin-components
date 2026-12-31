<?php

return [
    'panel' => 'Pannello :panel',
    'general' => 'Generale',
    'open_all' => 'Espandi tutti',
    'close_all' => 'Comprimi tutti',
    'types' => [
        'page' => 'pagina',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Tipo',
        'package' => 'Pacchetto',
        'app' => 'Applicazione',
        'types' => [
            'resource' => 'Risorsa',
            'page' => 'Pagina',
            'widget' => 'Widget',
            'custom' => 'Permesso personalizzato',
        ],
    ],
    'disabled' => [
        'character' => 'Non selezionabile: la chiave contiene «:detail», che spatie interpreta come separatore o come carattere jolly.',
        'length' => 'Non selezionabile: la chiave supera i :detail caratteri che la colonna può contenere.',
        'empty' => 'Non selezionabile: non è stata generata nessuna chiave per questo permesso.',
        'digits' => 'Non selezionabile: la chiave «:detail» è composta solo da cifre.',
        'case' => 'Non selezionabile: la chiave differisce da «:detail» solo per maiuscole e minuscole.',
    ],
    'count' => 'Selezionati: :selected su :total',
    'count_held' => 'Assegnati: :selected su :total',
    'marks' => [
        'none' => [
            'label' => 'Nessuna policy',
            'text' => 'Il modello non ha una policy, quindi queste caselle per ora non decidono nulla.',
        ],
        'none-strict' => [
            'label' => 'Nessuna policy',
            'text' => 'Il modello non ha una policy, quindi queste caselle per ora non decidono nulla. Questo pannello usa l\'autorizzazione rigorosa, quindi la risorsa risponde con un errore finché il modello non ne avrà una.',
        ],
        'custom' => [
            'label' => 'Policy personalizzata',
            'text' => 'La policy ha regole proprie, quindi una casella selezionata potrebbe non essere tutta la risposta.',
        ],
        'unenforced' => [
            'label' => 'Non applicato',
            'text' => 'Nulla verifica questo permesso, quindi questa casella per ora non decide nulla.',
        ],
        'detail' => [
            'missing-method' => 'Nessun metodo della policy per: :abilities',
            'key-not-named' => 'Il metodo della policy non verifica questo permesso: :abilities',
            'before' => 'La policy ha un metodo before(), che può rispondere per primo.',
        ],
    ],
    'access' => [
        'label' => 'Accesso al pannello',
        'closed' => 'Questo ruolo non può aprire questo pannello.',
    ],
    'shared' => [
        'label' => 'Condiviso',
        'all' => 'Condiviso con: :panels',
        'some' => '{1} :abilities è condiviso con: :panels|[2,*] :abilities sono condivisi con: :panels',
        'same' => 'Lo stesso permesso di :names',
        'same_some' => 'Lo stesso permesso di :names: :abilities',
    ],
    'unlisted' => 'Questo ruolo ha anche :count permesso che non è elencato qui|Questo ruolo ha anche :count permessi che non sono elencati qui',
    'collisions' => [
        'heading' => ':count permesso è dichiarato più di una volta|:count permessi sono dichiarati più di una volta',
        'same_key' => '{2} :names sono un unico permesso, :key. Selezionarne uno seleziona anche l\'altro.|[3,*] :names sono un unico permesso, :key. Selezionarne uno seleziona anche gli altri.',
        'same_key_custom' => '{2} :names sono un unico permesso, :key. Un ruolo che lo possiede li possiede entrambi.|[3,*] :names sono un unico permesso, :key. Un ruolo che lo possiede li possiede tutti.',
        'case_only' => ':keys differiscono solo per maiuscole e minuscole. Un database che confronta i nomi senza distinguere le maiuscole li conserva come un unico permesso, quindi le loro caselle non si possono selezionare.',
        'ability_name' => '{0} Chi possiede :key supera ogni controllo :ability, qualunque cosa dica una policy.|{1} Chi possiede :key supera il controllo :ability su :models, qualunque cosa dica la sua policy.|[2,*] Chi possiede :key supera il controllo :ability su :models, qualunque cosa dicano le loro policy.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (pagina)',
            'widget' => ':label (widget)',
            'plugin' => 'un permesso personalizzato del plugin :plugin',
            'config' => 'un permesso personalizzato nella configurazione',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' e ',
        ],
        'fix' => [
            'heading' => 'Come correggere un permesso dichiarato più di una volta',
            'same_key' => ':key: assegna una chiave propria a uno di essi, con key: o keys: nel suo attributo o sotto overrides nella configurazione.',
            'case_only' => ':keys: assegna a entrambi la stessa grafia, oppure a uno di essi un\'altra chiave.',
            'ability_name' => ':key: dai al permesso una chiave che non sia il nome di un\'azione, così non risponde a nessun controllo di una policy.',
        ],
    ],
    'findings' => [
        'none' => 'Nessun errore nelle dichiarazioni dei permessi (mostrato perché la modalità debug è attiva)',
        'heading' => ':count errore nelle dichiarazioni dei permessi (mostrato perché la modalità debug è attiva)|:count errori nelle dichiarazioni dei permessi (mostrati perché la modalità debug è attiva)',
    ],
    'validation' => [
        'list' => 'I permessi non sono stati inviati come lista.',
        'not_offered' => 'I permessi contengono una chiave che non è stata offerta a questo ruolo: :keys.|I permessi contengono chiavi che non sono state offerte a questo ruolo: :keys.',
        'not_offered_more' => 'I permessi contengono chiavi che non sono state offerte a questo ruolo: :keys e :count in più.',
        'other_spelling' => 'Il database contiene un permesso selezionato con un\'altra grafia e confronta i nomi senza distinguere le maiuscole, quindi non può essere assegnato come selezionato: :names.|Il database contiene permessi selezionati con un\'altra grafia e confronta i nomi senza distinguere le maiuscole, quindi non possono essere assegnati come selezionati: :names.',
        'no_guard' => 'Questo ruolo non ha un guard, quindi qui non gli si può assegnare nessun permesso. Assegna prima un guard al ruolo.',
    ],
];
