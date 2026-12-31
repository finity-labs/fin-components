<?php

return [
    'panel' => ':panel 面板',
    'general' => '一般',
    'open_all' => '全部展開',
    'close_all' => '全部收合',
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
        'character' => '無法勾選：鍵名包含「:detail」，spatie 會將其視為分隔字元或萬用字元。',
        'length' => '無法勾選：鍵名超過資料欄位可容納的 :detail 個字元。',
        'empty' => '無法勾選：未替此權限產生鍵名。',
        'digits' => '無法勾選：鍵名「:detail」僅由數字組成。',
        'case' => '無法勾選：鍵名與「:detail」僅有大小寫不同。',
    ],
    'count' => '已選取 :selected 項，共 :total 項',
    'count_held' => '已授予 :selected 項，共 :total 項',
    'marks' => [
        'none' => [
            'label' => '無策略',
            'text' => '此模型沒有策略，因此這些核取方塊目前不影響任何授權判斷。',
        ],
        'none-strict' => [
            'label' => '無策略',
            'text' => '此模型沒有策略，因此這些核取方塊目前不影響任何授權判斷。此面板使用嚴格授權，因此在模型有策略之前，此資源會回應錯誤。',
        ],
        'custom' => [
            'label' => '自訂策略',
            'text' => '此策略有自己的規則，因此勾選與否未必能完全決定結果。',
        ],
        'unenforced' => [
            'label' => '未強制執行',
            'text' => '沒有任何程式碼檢查此權限，因此這個核取方塊目前不影響任何授權判斷。',
        ],
        'detail' => [
            'missing-method' => '沒有對應策略方法的操作：:abilities',
            'key-not-named' => '策略方法未檢查此權限的操作：:abilities',
            'before' => '此策略有 before() 方法，可能會先行作出判斷。',
        ],
    ],
    'access' => [
        'label' => '面板存取',
        'closed' => '此角色無法開啟此面板。',
    ],
    'shared' => [
        'label' => '共用',
        'all' => '已與 :panels 共用',
        'some' => '{1} :abilities 已與 :panels 共用|[2,*] :abilities 已與 :panels 共用',
        'same' => '與 :names 為同一個權限',
        'same_some' => '與 :names 為同一個權限：:abilities',
    ],
    'unlisted' => '此角色還擁有 :count 個未在此列出的權限',
    'collisions' => [
        'heading' => ':count 個權限被重複宣告',
        'same_key' => '{2} :names 是同一個權限 :key。勾選其中一個會同時勾選另一個。|[3,*] :names 是同一個權限 :key。勾選其中一個會同時勾選其他各項。',
        'same_key_custom' => '{2} :names 是同一個權限 :key。擁有此權限的角色會同時擁有兩者。|[3,*] :names 是同一個權限 :key。擁有此權限的角色會同時擁有全部各項。',
        'case_only' => ':keys 僅有大小寫不同。比較名稱時不區分大小寫的資料庫會將它們存為同一個權限，因此無法勾選它們的核取方塊。',
        'ability_name' => '{0} 擁有 :key 的使用者可通過所有 :ability 檢查，不論策略如何規定。|{1} 擁有 :key 的使用者可通過 :models 的 :ability 檢查，不論其策略如何規定。|[2,*] 擁有 :key 的使用者可通過 :models 的 :ability 檢查，不論它們的策略如何規定。',
        'names' => [
            'resource' => ':label',
            'page' => ':label（頁面）',
            'widget' => ':label（小工具）',
            'plugin' => ':plugin 外掛程式的自訂權限',
            'config' => '設定檔中的自訂權限',
        ],
        'list' => [
            'glue' => '、',
            'last' => '和',
        ],
        'fix' => [
            'heading' => '如何修正被重複宣告的權限',
            'same_key' => ':key：在其中一個的屬性中以 key: 或 keys:，或在設定檔的 overrides 中，為它固定一個專屬的鍵名。',
            'case_only' => ':keys：為兩者固定同一種寫法，或為其中一個固定另一個鍵名。',
            'ability_name' => ':key：為此權限設定一個不是操作名稱的鍵名，使它不會用於任何策略檢查。',
        ],
    ],
    'findings' => [
        'none' => '權限宣告中沒有錯誤（因已開啟偵錯模式而顯示）',
        'heading' => '權限宣告中有 :count 個錯誤（因已開啟偵錯模式而顯示）',
    ],
    'validation' => [
        'list' => '權限未以清單形式送出。',
        'not_offered' => '權限中包含未提供給此角色的鍵名：:keys。',
        'not_offered_more' => '權限中包含未提供給此角色的鍵名：:keys，以及另外 :count 個。',
        'other_spelling' => '資料庫以另一種寫法儲存了已勾選的權限，且比較名稱時不區分大小寫，因此無法將其作為已勾選的權限授予：:names。',
        'no_guard' => '此角色沒有 guard，因此無法在此授予任何權限。請先為角色設定 guard。',
    ],
];
