<?php

return [
    'panel' => 'Painel :panel',
    'general' => 'Geral',
    'open_all' => 'Expandir todos',
    'close_all' => 'Recolher todos',
    'types' => [
        'page' => 'página',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Tipo',
        'package' => 'Pacote',
        'app' => 'Aplicação',
        'types' => [
            'resource' => 'Recurso',
            'page' => 'Página',
            'widget' => 'Widget',
            'custom' => 'Permissão personalizada',
        ],
    ],
    'disabled' => [
        'character' => 'Não é possível marcar: a chave contém «:detail», que spatie lê como separador ou como carácter universal.',
        'length' => 'Não é possível marcar: a chave tem mais do que os :detail caracteres que a coluna comporta.',
        'empty' => 'Não é possível marcar: não foi gerada nenhuma chave para esta permissão.',
        'digits' => 'Não é possível marcar: a chave «:detail» é composta só por dígitos.',
        'case' => 'Não é possível marcar: a chave só difere de «:detail» em maiúsculas e minúsculas.',
    ],
    'count' => 'Marcadas: :selected de :total',
    'count_held' => 'Atribuídas: :selected de :total',
    'marks' => [
        'none' => [
            'label' => 'Sem policy',
            'text' => 'O modelo não tem policy, por isso estas caixas ainda não decidem nada.',
        ],
        'none-strict' => [
            'label' => 'Sem policy',
            'text' => 'O modelo não tem policy, por isso estas caixas ainda não decidem nada. Este painel usa autorização estrita, por isso o recurso responde com um erro até o modelo ter uma.',
        ],
        'custom' => [
            'label' => 'Policy personalizada',
            'text' => 'A policy tem regras próprias, por isso uma caixa marcada pode não ser a resposta completa.',
        ],
        'unenforced' => [
            'label' => 'Não aplicada',
            'text' => 'Nada verifica esta permissão, por isso esta caixa ainda não decide nada.',
        ],
        'detail' => [
            'missing-method' => 'Nenhum método da policy para: :abilities',
            'key-not-named' => 'O método da policy não verifica esta permissão: :abilities',
            'before' => 'A policy tem um método before(), que pode responder primeiro.',
        ],
    ],
    'access' => [
        'label' => 'Acesso ao painel',
        'closed' => 'Esta função não pode abrir este painel.',
    ],
    'shared' => [
        'label' => 'Partilhado',
        'all' => 'Partilhado com: :panels',
        'some' => '{1} :abilities é partilhado com: :panels|[2,*] :abilities são partilhados com: :panels',
        'same' => 'A mesma permissão que :names',
        'same_some' => 'A mesma permissão que :names: :abilities',
    ],
    'unlisted' => 'Esta função também tem :count permissão que não está listada aqui|Esta função também tem :count permissões que não estão listadas aqui',
    'collisions' => [
        'heading' => ':count permissão é declarada mais do que uma vez|:count permissões são declaradas mais do que uma vez',
        'same_key' => '{2} :names são uma única permissão, :key. Marcar um marca o outro.|[3,*] :names são uma única permissão, :key. Marcar um marca os outros.',
        'same_key_custom' => '{2} :names são uma única permissão, :key. Uma função com esta permissão tem ambos.|[3,*] :names são uma única permissão, :key. Uma função com esta permissão tem todos.',
        'case_only' => ':keys só diferem em maiúsculas e minúsculas. Uma base de dados que compara nomes sem distinguir maiúsculas guarda-os como uma única permissão, por isso as suas caixas não podem ser marcadas.',
        'ability_name' => '{0} Quem tem :key passa todas as verificações :ability, diga o que disser uma policy.|{1} Quem tem :key passa a verificação :ability em :models, diga o que disser a sua policy.|[2,*] Quem tem :key passa a verificação :ability em :models, digam o que disserem as suas policies.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (página)',
            'widget' => ':label (widget)',
            'plugin' => 'uma permissão personalizada do plugin :plugin',
            'config' => 'uma permissão personalizada na configuração',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' e ',
        ],
        'fix' => [
            'heading' => 'Como corrigir uma permissão declarada mais do que uma vez',
            'same_key' => ':key: fixe uma chave própria num deles, com key: ou keys: no seu atributo ou em overrides na configuração.',
            'case_only' => ':keys: fixe a mesma grafia em ambos, ou outra chave num deles.',
            'ability_name' => ':key: dê à permissão uma chave que não seja o nome de uma ação, para que não responda a nenhuma verificação de policy.',
        ],
    ],
    'findings' => [
        'none' => 'Nenhum erro nas declarações de permissões (mostrado porque o modo de depuração está ligado)',
        'heading' => ':count erro nas declarações de permissões (mostrado porque o modo de depuração está ligado)|:count erros nas declarações de permissões (mostrados porque o modo de depuração está ligado)',
    ],
    'validation' => [
        'list' => 'As permissões não foram enviadas como lista.',
        'not_offered' => 'As permissões incluem uma chave que não foi oferecida a esta função: :keys.|As permissões incluem chaves que não foram oferecidas a esta função: :keys.',
        'not_offered_more' => 'As permissões incluem chaves que não foram oferecidas a esta função: :keys e mais :count.',
        'other_spelling' => 'A base de dados tem uma permissão marcada com outra grafia e compara nomes sem distinguir maiúsculas, por isso não pode ser atribuída como marcada: :names.|A base de dados tem permissões marcadas com outra grafia e compara nomes sem distinguir maiúsculas, por isso não podem ser atribuídas como marcadas: :names.',
        'no_guard' => 'Esta função não tem guard, por isso não lhe pode ser dada nenhuma permissão aqui. Dê primeiro um guard à função.',
    ],
];
