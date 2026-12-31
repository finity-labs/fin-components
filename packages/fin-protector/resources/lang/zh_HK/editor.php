<?php

return [
    'panel' => ':panel 面板',
    'general' => '一般',
    'open_all' => '全部展開',
    'close_all' => '全部收起',
    'types' => [
        'page' => '頁面',
        'widget' => '小工具',
    ],
    'filters' => [
        'type' => '類型',
        'package' => '套件',
        'app' => '應用程式',
        'types' => [
            'resource' => '資源',
            'page' => '頁面',
            'widget' => '小工具',
            'custom' => '自訂權限',
        ],
    ],
    'disabled' => [
        'character' => '不可剔選：鍵名包含「:detail」，spatie 會把它當作分隔符或通配符。',
        'length' => '不可剔選：鍵名超出欄位可容納的 :detail 個字符。',
        'empty' => '不可剔選：沒有為此權限建立鍵名。',
        'digits' => '不可剔選：鍵名「:detail」只由數字組成。',
        'case' => '不可剔選：鍵名與「:detail」只有大小寫之別。',
    ],
    'count' => '已選取 :selected 項（共 :total 項）',
    'count_held' => '已授予 :selected 項（共 :total 項）',
    'marks' => [
        'none' => [
            'label' => '沒有策略',
            'text' => '此模型沒有策略，因此這些方格暫時不會影響任何授權判斷。',
        ],
        'none-strict' => [
            'label' => '沒有策略',
            'text' => '此模型沒有策略，因此這些方格暫時不會影響任何授權判斷。此面板採用嚴格授權，因此在模型設有策略之前，此資源會回應錯誤。',
        ],
        'custom' => [
            'label' => '自訂策略',
            'text' => '此策略設有自己的規則，因此剔選與否未必能完全決定結果。',
        ],
        'unenforced' => [
            'label' => '未有強制執行',
            'text' => '沒有任何程式檢查此權限，因此這個方格暫時不會影響任何授權判斷。',
        ],
        'detail' => [
            'missing-method' => '以下操作沒有策略方法：:abilities',
            'key-not-named' => '以下操作的策略方法沒有檢查此權限：:abilities',
            'before' => '此策略設有 before() 方法，可能會先作出判斷。',
        ],
    ],
    'access' => [
        'label' => '面板存取',
        'closed' => '此角色無法開啟此面板。',
    ],
    'shared' => [
        'label' => '共享',
        'all' => '已與 :panels 共享',
        'some' => '{1} :abilities 已與 :panels 共享|[2,*] :abilities 已與 :panels 共享',
        'same' => '與 :names 屬同一權限',
        'same_some' => '與 :names 屬同一權限：:abilities',
    ],
    'unlisted' => '此角色另外擁有 :count 項未在此列出的權限',
    'collisions' => [
        'heading' => ':count 項權限被重複聲明',
        'same_key' => '{2} :names 屬同一權限 :key。剔選其中一項會同時剔選另一項。|[3,*] :names 屬同一權限 :key。剔選其中一項會同時剔選其餘各項。',
        'same_key_custom' => '{2} :names 屬同一權限 :key。擁有此權限的角色會同時擁有兩者。|[3,*] :names 屬同一權限 :key。擁有此權限的角色會同時擁有所有這些項目。',
        'case_only' => ':keys 只有大小寫之別。比較名稱時不分大小寫的數據庫會把它們當作同一權限，因此不能剔選它們的方格。',
        'ability_name' => '{0} 凡擁有 :key 的用戶都能通過所有 :ability 檢查，不論策略如何規定。|{1} 凡擁有 :key 的用戶都能通過 :models 的 :ability 檢查，不論其策略如何規定。|[2,*] 凡擁有 :key 的用戶都能通過 :models 的 :ability 檢查，不論它們的策略如何規定。',
        'names' => [
            'resource' => ':label',
            'page' => ':label（頁面）',
            'widget' => ':label（小工具）',
            'plugin' => ':plugin 插件的自訂權限',
            'config' => '設定檔案中的自訂權限',
        ],
        'list' => [
            'glue' => '、',
            'last' => '及',
        ],
        'fix' => [
            'heading' => '如何修正被重複聲明的權限',
            'same_key' => ':key：在其中一項的屬性中用 key: 或 keys:，或在設定檔案的 overrides 中，為它固定一個獨立的鍵名。',
            'case_only' => ':keys：為兩者固定同一種寫法，或為其中一項固定另一個鍵名。',
            'ability_name' => ':key：為此權限設定一個並非操作名稱的鍵名，令它不會用於任何策略檢查。',
        ],
    ],
    'findings' => [
        'none' => '權限聲明中沒有錯誤（因已開啟除錯模式而顯示）',
        'heading' => '權限聲明中有 :count 項錯誤（因已開啟除錯模式而顯示）',
    ],
    'validation' => [
        'list' => '權限並非以列表形式提交。',
        'not_offered' => '權限包含此角色未獲提供的鍵名：:keys。',
        'not_offered_more' => '權限包含此角色未獲提供的鍵名：:keys，另有 :count 項。',
        'other_spelling' => '數據庫以另一種寫法儲存了已剔選的權限，而且比較名稱時不分大小寫，因此不能把它作為已剔選的權限授予：:names。',
        'no_guard' => '此角色沒有 guard，因此不能在此為它授予任何權限。請先為角色設定 guard。',
    ],
];
