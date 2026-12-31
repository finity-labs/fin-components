<?php

return [
    'panel' => 'Panel :panel',
    'general' => 'Chung',
    'open_all' => 'Mở tất cả',
    'close_all' => 'Đóng tất cả',
    'types' => [
        'page' => 'trang',
        'widget' => 'tiện ích',
    ],
    'filters' => [
        'type' => 'Loại',
        'package' => 'Gói',
        'app' => 'Ứng dụng',
        'types' => [
            'resource' => 'Tài nguyên',
            'page' => 'Trang',
            'widget' => 'Tiện ích',
            'custom' => 'Quyền tùy chỉnh',
        ],
    ],
    'disabled' => [
        'character' => 'Không thể chọn: khóa chứa ":detail", ký tự mà spatie hiểu là dấu phân cách hoặc ký tự đại diện.',
        'length' => 'Không thể chọn: khóa dài hơn :detail ký tự mà cột có thể chứa.',
        'empty' => 'Không thể chọn: không có khóa nào được tạo cho quyền này.',
        'digits' => 'Không thể chọn: khóa ":detail" chỉ gồm chữ số.',
        'case' => 'Không thể chọn: khóa này chỉ khác ":detail" ở chữ hoa và chữ thường.',
    ],
    'count' => 'Đã chọn :selected trên :total',
    'count_held' => 'Đã cấp :selected trên :total',
    'marks' => [
        'none' => [
            'label' => 'Không có chính sách',
            'text' => 'Model không có chính sách, nên các ô này hiện chưa quyết định điều gì.',
        ],
        'none-strict' => [
            'label' => 'Không có chính sách',
            'text' => 'Model không có chính sách, nên các ô này hiện chưa quyết định điều gì. Panel này dùng phân quyền nghiêm ngặt, nên tài nguyên sẽ trả về lỗi cho đến khi model có chính sách.',
        ],
        'custom' => [
            'label' => 'Chính sách tùy chỉnh',
            'text' => 'Chính sách có quy tắc riêng, nên một ô được chọn có thể chưa phải là toàn bộ câu trả lời.',
        ],
        'unenforced' => [
            'label' => 'Không được thực thi',
            'text' => 'Không có gì kiểm tra quyền này, nên ô này hiện chưa quyết định điều gì.',
        ],
        'detail' => [
            'missing-method' => 'Không có phương thức chính sách cho: :abilities',
            'key-not-named' => 'Phương thức chính sách không kiểm tra quyền này: :abilities',
            'before' => 'Chính sách có phương thức before(), phương thức này có thể trả lời trước.',
        ],
    ],
    'access' => [
        'label' => 'Truy cập panel',
        'closed' => 'Vai trò này không thể mở panel này.',
    ],
    'shared' => [
        'label' => 'Dùng chung',
        'all' => 'Dùng chung với :panels',
        'some' => '{1} :abilities được dùng chung với :panels|[2,*] :abilities được dùng chung với :panels',
        'same' => 'Cùng một quyền với :names',
        'same_some' => 'Cùng một quyền với :names: :abilities',
    ],
    'unlisted' => 'Vai trò này còn có :count quyền không được liệt kê ở đây',
    'collisions' => [
        'heading' => ':count quyền được khai báo nhiều hơn một lần',
        'same_key' => '{2} :names là một quyền, :key. Chọn một ô sẽ chọn luôn ô kia.|[3,*] :names là một quyền, :key. Chọn một ô sẽ chọn luôn các ô còn lại.',
        'same_key_custom' => '{2} :names là một quyền, :key. Vai trò nào có quyền này thì có cả hai.|[3,*] :names là một quyền, :key. Vai trò nào có quyền này thì có tất cả.',
        'case_only' => ':keys chỉ khác nhau ở chữ hoa và chữ thường. Cơ sở dữ liệu so sánh tên không phân biệt hoa thường sẽ giữ chúng là một quyền, nên không thể chọn các ô của chúng.',
        'ability_name' => '{0} Ai có :key sẽ vượt qua mọi kiểm tra :ability, bất kể chính sách nói gì.|{1} Ai có :key sẽ vượt qua kiểm tra :ability trên :models, bất kể chính sách của nó nói gì.|[2,*] Ai có :key sẽ vượt qua kiểm tra :ability trên :models, bất kể chính sách của chúng nói gì.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (trang)',
            'widget' => ':label (tiện ích)',
            'plugin' => 'một quyền tùy chỉnh của plugin :plugin',
            'config' => 'một quyền tùy chỉnh trong cấu hình',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' và ',
        ],
        'fix' => [
            'heading' => 'Cách sửa một quyền được khai báo nhiều hơn một lần',
            'same_key' => ':key: gán một khóa riêng cho một trong số chúng, bằng key: hoặc keys: trong thuộc tính của nó hoặc dưới overrides trong cấu hình.',
            'case_only' => ':keys: gán một cách viết cho cả hai, hoặc một khóa khác cho một trong số chúng.',
            'ability_name' => ':key: đặt cho quyền một khóa không trùng tên thao tác nào, để nó không trả lời kiểm tra chính sách nào.',
        ],
    ],
    'findings' => [
        'none' => 'Không có lỗi trong khai báo quyền (hiển thị vì chế độ gỡ lỗi đang bật)',
        'heading' => 'Có :count lỗi trong khai báo quyền (hiển thị vì chế độ gỡ lỗi đang bật)',
    ],
    'validation' => [
        'list' => 'Các quyền không được gửi dưới dạng danh sách.',
        'not_offered' => 'Các quyền chứa khóa không được đề xuất cho vai trò này: :keys.',
        'not_offered_more' => 'Các quyền chứa khóa không được đề xuất cho vai trò này: :keys và :count khóa khác.',
        'other_spelling' => 'Cơ sở dữ liệu lưu quyền được chọn dưới một cách viết khác và so sánh tên không phân biệt hoa thường, nên không thể cấp ở trạng thái đã chọn: :names.',
        'no_guard' => 'Vai trò này không có guard, nên không thể cấp quyền nào cho nó ở đây. Hãy gán guard cho vai trò trước.',
    ],
];
