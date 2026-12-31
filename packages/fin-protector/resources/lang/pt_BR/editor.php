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
        'character' => 'Não é possível marcar: a chave contém “:detail”, que o spatie interpreta como separador ou como curinga.',
        'length' => 'Não é possível marcar: a chave é maior que os :detail caracteres que a coluna comporta.',
        'empty' => 'Não é possível marcar: nenhuma chave foi gerada para esta permissão.',
        'digits' => 'Não é possível marcar: a chave “:detail” contém apenas dígitos.',
        'case' => 'Não é possível marcar: a chave só difere de “:detail” em maiúsculas e minúsculas.',
    ],
    'count' => 'Marcadas: :selected de :total',
    'count_held' => 'Atribuídas: :selected de :total',
    'marks' => [
        'none' => [
            'label' => 'Sem policy',
            'text' => 'O modelo não tem policy, então essas caixas ainda não decidem nada.',
        ],
        'none-strict' => [
            'label' => 'Sem policy',
            'text' => 'O modelo não tem policy, então essas caixas ainda não decidem nada. Este painel usa autorização estrita, então o recurso responde com um erro até que o modelo tenha uma.',
        ],
        'custom' => [
            'label' => 'Policy personalizada',
            'text' => 'A policy tem regras próprias, então uma caixa marcada pode não ser a resposta completa.',
        ],
        'unenforced' => [
            'label' => 'Não aplicada',
            'text' => 'Nada verifica esta permissão, então essa caixa ainda não decide nada.',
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
        'label' => 'Compartilhado',
        'all' => 'Compartilhado com: :panels',
        'some' => '{1} :abilities é compartilhado com: :panels|[2,*] :abilities são compartilhados com: :panels',
        'same' => 'A mesma permissão que :names',
        'same_some' => 'A mesma permissão que :names: :abilities',
    ],
    'unlisted' => 'Esta função também tem :count permissão que não está listada aqui|Esta função também tem :count permissões que não estão listadas aqui',
    'collisions' => [
        'heading' => ':count permissão é declarada mais de uma vez|:count permissões são declaradas mais de uma vez',
        'same_key' => '{2} :names são uma única permissão, :key. Marcar um marca o outro.|[3,*] :names são uma única permissão, :key. Marcar um marca os outros.',
        'same_key_custom' => '{2} :names são uma única permissão, :key. Uma função com essa permissão tem os dois.|[3,*] :names são uma única permissão, :key. Uma função com essa permissão tem todos.',
        'case_only' => ':keys diferem apenas em maiúsculas e minúsculas. Um banco de dados que compara nomes sem diferenciar maiúsculas os armazena como uma única permissão, então suas caixas não podem ser marcadas.',
        'ability_name' => '{0} Quem tem :key passa em toda verificação :ability, não importa o que diga uma policy.|{1} Quem tem :key passa na verificação :ability em :models, não importa o que diga a policy do modelo.|[2,*] Quem tem :key passa na verificação :ability em :models, não importa o que digam as policies dos modelos.',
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
            'heading' => 'Como corrigir uma permissão declarada mais de uma vez',
            'same_key' => ':key: defina uma chave própria em um deles, com key: ou keys: no atributo dele ou em overrides na configuração.',
            'case_only' => ':keys: defina a mesma grafia nos dois, ou outra chave em um deles.',
            'ability_name' => ':key: dê à permissão uma chave que não seja o nome de uma ação, para que ela não responda a nenhuma verificação de policy.',
        ],
    ],
    'findings' => [
        'none' => 'Nenhum erro nas declarações de permissões (exibido porque o modo de depuração está ativado)',
        'heading' => ':count erro nas declarações de permissões (exibido porque o modo de depuração está ativado)|:count erros nas declarações de permissões (exibidos porque o modo de depuração está ativado)',
    ],
    'validation' => [
        'list' => 'As permissões não foram enviadas como lista.',
        'not_offered' => 'As permissões incluem uma chave que não foi oferecida a esta função: :keys.|As permissões incluem chaves que não foram oferecidas a esta função: :keys.',
        'not_offered_more' => 'As permissões incluem chaves que não foram oferecidas a esta função: :keys e mais :count.',
        'other_spelling' => 'O banco de dados tem uma permissão marcada com outra grafia e compara nomes sem diferenciar maiúsculas, então ela não pode ser atribuída como marcada: :names.|O banco de dados tem permissões marcadas com outra grafia e compara nomes sem diferenciar maiúsculas, então elas não podem ser atribuídas como marcadas: :names.',
        'no_guard' => 'Esta função não tem guard, então nenhuma permissão pode ser dada a ela aqui. Primeiro, dê um guard à função.',
    ],
];
