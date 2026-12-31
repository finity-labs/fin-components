<?php

return [
    'panel' => ':panel 패널',
    'general' => '일반',
    'open_all' => '모두 펼치기',
    'close_all' => '모두 접기',
    'types' => [
        'page' => '페이지',
        'widget' => '위젯',
    ],
    'filters' => [
        'type' => '유형',
        'package' => '패키지',
        'app' => '앱',
        'types' => [
            'resource' => '리소스',
            'page' => '페이지',
            'widget' => '위젯',
            'custom' => '사용자 지정 권한',
        ],
    ],
    'disabled' => [
        'character' => '선택할 수 없음: 키에 포함된 ":detail" 문자를 spatie가 구분자나 와일드카드로 읽습니다.',
        'length' => '선택할 수 없음: 키가 열에 저장할 수 있는 :detail자보다 깁니다.',
        'empty' => '선택할 수 없음: 이 권한에 대해 만들어진 키가 없습니다.',
        'digits' => '선택할 수 없음: ":detail" 키는 숫자로만 이루어져 있습니다.',
        'case' => '선택할 수 없음: 키가 ":detail" 키와 대소문자만 다릅니다.',
    ],
    'count' => ':total개 중 :selected개 선택됨',
    'count_held' => ':total개 중 :selected개 부여됨',
    'marks' => [
        'none' => [
            'label' => '정책 없음',
            'text' => '모델에 정책이 없으므로 이 체크박스는 아직 어떤 판단에도 쓰이지 않습니다.',
        ],
        'none-strict' => [
            'label' => '정책 없음',
            'text' => '모델에 정책이 없으므로 이 체크박스는 아직 어떤 판단에도 쓰이지 않습니다. 이 패널은 엄격한 인가를 사용하므로, 모델에 정책이 생길 때까지 리소스가 오류로 응답합니다.',
        ],
        'custom' => [
            'label' => '사용자 지정 정책',
            'text' => '정책에 자체 규칙이 있으므로 선택만으로는 결과가 정해지지 않을 수 있습니다.',
        ],
        'unenforced' => [
            'label' => '적용되지 않음',
            'text' => '이 권한을 확인하는 곳이 없으므로 이 체크박스는 아직 어떤 판단에도 쓰이지 않습니다.',
        ],
        'detail' => [
            'missing-method' => '정책 메서드가 없는 작업: :abilities',
            'key-not-named' => '정책 메서드가 이 권한을 확인하지 않는 작업: :abilities',
            'before' => '정책에 before() 메서드가 있어 먼저 응답할 수 있습니다.',
        ],
    ],
    'access' => [
        'label' => '패널 접근',
        'closed' => '이 역할은 이 패널을 열 수 없습니다.',
    ],
    'shared' => [
        'label' => '공유됨',
        'all' => ':panels과 공유됨',
        'some' => '{1} :panels과 공유됨: :abilities|[2,*] :panels과 공유됨: :abilities',
        'same' => ':names 항목과 같은 권한',
        'same_some' => ':names 항목과 같은 권한: :abilities',
    ],
    'unlisted' => '이 역할에는 여기에 표시되지 않은 권한도 :count개 있습니다',
    'collisions' => [
        'heading' => '권한 :count개가 중복으로 선언되었습니다',
        'same_key' => '{2} :names 항목은 하나의 권한 :key입니다. 하나를 선택하면 다른 하나도 선택됩니다.|[3,*] :names 항목은 하나의 권한 :key입니다. 하나를 선택하면 나머지도 선택됩니다.',
        'same_key_custom' => '{2} :names 항목은 하나의 권한 :key입니다. 이 권한을 가진 역할은 둘 다 가집니다.|[3,*] :names 항목은 하나의 권한 :key입니다. 이 권한을 가진 역할은 모두 가집니다.',
        'case_only' => ':keys 키는 대소문자만 다릅니다. 이름의 대소문자를 구분하지 않는 데이터베이스는 이 키들을 하나의 권한으로 저장하므로 해당 체크박스를 선택할 수 없습니다.',
        'ability_name' => '{0} :key 권한을 가진 사용자는 정책과 관계없이 모든 :ability 검사를 통과합니다.|{1} :key 권한을 가진 사용자는 해당 정책과 관계없이 :models의 :ability 검사를 통과합니다.|[2,*] :key 권한을 가진 사용자는 각 정책과 관계없이 :models의 :ability 검사를 통과합니다.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (페이지)',
            'widget' => ':label (위젯)',
            'plugin' => ':plugin 플러그인의 사용자 지정 권한',
            'config' => '설정 파일의 사용자 지정 권한',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' 및 ',
        ],
        'fix' => [
            'heading' => '중복으로 선언된 권한을 고치는 방법',
            'same_key' => ':key: 그중 하나에 고유한 키를 고정하세요. 속성의 key: 또는 keys:, 또는 설정 파일의 overrides를 사용합니다.',
            'case_only' => ':keys: 둘 다 같은 표기로 고정하거나, 그중 하나에 다른 키를 고정하세요.',
            'ability_name' => ':key: 이 권한에 작업 이름이 아닌 키를 지정해 어떤 정책 검사에도 쓰이지 않게 하세요.',
        ],
    ],
    'findings' => [
        'none' => '권한 선언에 오류가 없습니다 (디버그가 켜져 있어 표시됨)',
        'heading' => '권한 선언에 오류가 :count개 있습니다 (디버그가 켜져 있어 표시됨)',
    ],
    'validation' => [
        'list' => '권한이 목록으로 전송되지 않았습니다.',
        'not_offered' => '권한에 이 역할에 제공되지 않은 키가 있습니다: :keys.',
        'not_offered_more' => '권한에 이 역할에 제공되지 않은 키가 있습니다: :keys 외 :count개.',
        'other_spelling' => '데이터베이스에 선택한 권한이 다른 표기로 저장되어 있고 이름의 대소문자를 구분하지 않으므로, 선택한 상태로 부여할 수 없습니다: :names.',
        'no_guard' => '이 역할에는 가드가 없으므로 여기에서 권한을 부여할 수 없습니다. 먼저 역할에 가드를 지정하세요.',
    ],
];
