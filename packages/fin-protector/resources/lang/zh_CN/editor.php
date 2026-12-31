<?php

return [
    'panel' => ':panel 面板',
    'general' => '通用',
    'open_all' => '全部展开',
    'close_all' => '全部收起',
    'types' => [
        'page' => '页面',
        'widget' => '小部件',
    ],
    'filters' => [
        'type' => '类型',
        'package' => '扩展包',
        'app' => '应用',
        'types' => [
            'resource' => '资源',
            'page' => '页面',
            'widget' => '小部件',
            'custom' => '自定义权限',
        ],
    ],
    'disabled' => [
        'character' => '不可勾选：键名包含“:detail”，spatie 会将其视为分隔符或通配符。',
        'length' => '不可勾选：键名超过了数据列可容纳的 :detail 个字符。',
        'empty' => '不可勾选：未为此权限生成键名。',
        'digits' => '不可勾选：键名“:detail”仅由数字组成。',
        'case' => '不可勾选：键名与“:detail”仅有大小写不同。',
    ],
    'count' => ':total 项中已选 :selected 项',
    'count_held' => ':total 项中已授予 :selected 项',
    'marks' => [
        'none' => [
            'label' => '无策略',
            'text' => '该模型没有策略，因此这些复选框尚不影响任何授权判断。',
        ],
        'none-strict' => [
            'label' => '无策略',
            'text' => '该模型没有策略，因此这些复选框尚不影响任何授权判断。此面板启用了严格授权，因此在模型拥有策略之前，该资源会返回错误。',
        ],
        'custom' => [
            'label' => '自定义策略',
            'text' => '该策略有自己的规则，因此仅凭勾选可能无法决定最终结果。',
        ],
        'unenforced' => [
            'label' => '未强制执行',
            'text' => '没有任何代码检查此权限，因此该复选框尚不影响任何授权判断。',
        ],
        'detail' => [
            'missing-method' => '没有对应策略方法的操作：:abilities',
            'key-not-named' => '策略方法未检查此权限的操作：:abilities',
            'before' => '该策略有 before() 方法，可能会先给出结果。',
        ],
    ],
    'access' => [
        'label' => '面板访问',
        'closed' => '此角色无法打开此面板。',
    ],
    'shared' => [
        'label' => '共享',
        'all' => '已与 :panels 共享',
        'some' => '{1} :abilities 已与 :panels 共享|[2,*] :abilities 已与 :panels 共享',
        'same' => '与 :names 相同的权限',
        'same_some' => '与 :names 相同的权限：:abilities',
    ],
    'unlisted' => '此角色还拥有 :count 个未在此列出的权限',
    'collisions' => [
        'heading' => ':count 个权限被多次声明',
        'same_key' => '{2} :names 是同一个权限 :key。勾选其中一个会同时勾选另一个。|[3,*] :names 是同一个权限 :key。勾选其中一个会同时勾选其余各项。',
        'same_key_custom' => '{2} :names 是同一个权限 :key。拥有它的角色同时拥有两者。|[3,*] :names 是同一个权限 :key。拥有它的角色同时拥有全部各项。',
        'case_only' => ':keys 仅有大小写不同。比较名称时不区分大小写的数据库会将它们存为同一个权限，因此无法勾选它们的复选框。',
        'ability_name' => '{0} 拥有 :key 的用户可通过所有 :ability 检查，无论策略如何规定。|{1} 拥有 :key 的用户可通过 :models 上的 :ability 检查，无论其策略如何规定。|[2,*] 拥有 :key 的用户可通过 :models 上的 :ability 检查，无论它们的策略如何规定。',
        'names' => [
            'resource' => ':label',
            'page' => ':label（页面）',
            'widget' => ':label（小部件）',
            'plugin' => ':plugin 插件的自定义权限',
            'config' => '配置文件中的自定义权限',
        ],
        'list' => [
            'glue' => '、',
            'last' => '和',
        ],
        'fix' => [
            'heading' => '如何修复被多次声明的权限',
            'same_key' => ':key：为其中一个固定一个独立的键名，可在其属性中使用 key: 或 keys:，或在配置文件的 overrides 中设置。',
            'case_only' => ':keys：为两者固定同一种写法，或为其中一个固定另一个键名。',
            'ability_name' => ':key：为该权限设置一个不是操作名称的键名，使其不再用于任何策略检查。',
        ],
    ],
    'findings' => [
        'none' => '权限声明中没有错误（因调试模式已开启而显示）',
        'heading' => '权限声明中有 :count 个错误（因调试模式已开启而显示）',
    ],
    'validation' => [
        'list' => '权限未以列表形式提交。',
        'not_offered' => '权限中包含未向此角色提供的键名：:keys。',
        'not_offered_more' => '权限中包含未向此角色提供的键名：:keys 以及另外 :count 个。',
        'other_spelling' => '数据库以另一种写法保存了已勾选的权限，且比较名称时不区分大小写，因此无法将其作为已勾选项授予：:names。',
        'no_guard' => '此角色没有 guard，因此无法在此为其授予权限。请先为角色设置 guard。',
    ],
];
