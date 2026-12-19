<?php
/* Mabi speaks the language the person uses in beciportal (🌐).
   English answers are written in lib/mabi.php itself; these are the same answers in the other languages.
   {name} = a value filled in. Names of courses, rooms and students stay as they are. */

const MB_LANGS = ['en' => 'English', 'ko' => 'Korean', 'ja' => 'Japanese', 'tw' => 'Traditional Chinese (Taiwan)', 'zh' => 'Simplified Chinese', 'vi' => 'Vietnamese', 'mn' => 'Mongolian (Cyrillic)'];

function mb_lang(?string $l = null): string { static $L = 'en'; if ($l !== null) $L = isset(MB_LANGS[$l]) ? $l : 'en'; return $L; }

const MB_T = [
 'campus'   => ['ko' => '{c} 캠퍼스', 'ja' => '{c}キャンパス', 'tw' => '{c} 校區', 'zh' => '{c} 校区', 'vi' => 'Cơ sở {c}', 'mn' => '{c} кампус'],
 'allc'     => ['ko' => '전체 캠퍼스', 'ja' => '全キャンパス', 'tw' => '所有校區', 'zh' => '所有校区', 'vi' => 'Tất cả cơ sở', 'mn' => 'Бүх кампус'],
 'beds'     => ['ko' => '{where}: {d}부터 {w}주 동안 빈 침대 {n}개.', 'ja' => '{where}:{d}から{w}週間、空きベッド{n}台。', 'tw' => '{where}:{d} 起 {w} 週,共 {n} 床空位。', 'zh' => '{where}:{d} 起 {w} 周,共 {n} 床空位。',
                'vi' => '{where}: {n} giường trống trong {w} tuần từ {d}.', 'mn' => '{where}: {d}-өөс {w} долоо хоногт {n} сул ор.'],
 'h_campus' => ['ko' => '캠퍼스', 'ja' => 'キャンパス', 'tw' => '校區', 'zh' => '校区', 'vi' => 'Cơ sở', 'mn' => 'Кампус'],
 'h_room'   => ['ko' => '객실 유형', 'ja' => '部屋タイプ', 'tw' => '房型', 'zh' => '房型', 'vi' => 'Loại phòng', 'mn' => 'Өрөөний төрөл'],
 'h_free'   => ['ko' => '빈 침대', 'ja' => '空きベッド', 'tw' => '空床', 'zh' => '空床', 'vi' => 'Giường trống', 'mn' => 'Сул ор'],
 'h_total'  => ['ko' => '합계', 'ja' => '合計', 'tw' => '總計', 'zh' => '总计', 'vi' => 'Tổng', 'mn' => 'Нийт'],
 'h_what'   => ['ko' => '항목', 'ja' => '項目', 'tw' => '項目', 'zh' => '项目', 'vi' => 'Mục', 'mn' => 'Юу'],
 'h_price'  => ['ko' => '가격', 'ja' => '料金', 'tw' => '價格', 'zh' => '价格', 'vi' => 'Giá', 'mn' => 'Үнэ'],
 'h_student'=> ['ko' => '학생', 'ja' => '学生', 'tw' => '學生', 'zh' => '学生', 'vi' => 'Học viên', 'mn' => 'Оюутан'],
 'h_starts' => ['ko' => '시작', 'ja' => '開始', 'tw' => '開始', 'zh' => '开始', 'vi' => 'Bắt đầu', 'mn' => 'Эхлэх'],
 'h_from'   => ['ko' => '국적', 'ja' => '国籍', 'tw' => '國籍', 'zh' => '国籍', 'vi' => 'Quốc tịch', 'mn' => 'Иргэншил'],
 'course'   => ['ko' => '코스', 'ja' => 'コース', 'tw' => '課程', 'zh' => '课程', 'vi' => 'Khóa học', 'mn' => 'Хөтөлбөр'],
 'week'     => ['ko' => '/주', 'ja' => '/週', 'tw' => '/週', 'zh' => '/周', 'vi' => '/tuần', 'mn' => '/д.х'],
 'wk'       => ['ko' => '{n}주', 'ja' => '{n}週', 'tw' => '{n}週', 'zh' => '{n}周', 'vi' => '{n} tuần', 'mn' => '{n} д/х'],
 'go_rooms' => ['ko' => '객실 확인 열기', 'ja' => 'ルームチェックを開く', 'tw' => '開啟房況查詢', 'zh' => '打开房况查询', 'vi' => 'Mở Kiểm tra phòng', 'mn' => 'Өрөө шалгах нээх'],
 'go_quote' => ['ko' => '견적 만들기', 'ja' => '見積書を作成', 'tw' => '建立報價', 'zh' => '创建报价', 'vi' => 'Tạo báo giá', 'mn' => 'Үнийн санал гаргах'],
 'go_appr'  => ['ko' => '승인 열기', 'ja' => '承認を開く', 'tw' => '開啟審核', 'zh' => '打开审核', 'vi' => 'Mở Phê duyệt', 'mn' => 'Батлах нээх'],
 'go_stud'  => ['ko' => '학생 열기', 'ja' => '学生を開く', 'tw' => '開啟學生', 'zh' => '打开学生', 'vi' => 'Mở Học viên', 'mn' => 'Оюутнууд нээх'],
 'go_inv'   => ['ko' => '인보이스 열기', 'ja' => '請求書を開く', 'tw' => '開啟發票', 'zh' => '打开发票', 'vi' => 'Mở Hóa đơn', 'mn' => 'Нэхэмжлэх нээх'],
 'tot'      => ['ko' => '{course} {w}주{at}, 학생 1인 기준, 등록비 포함. 다른 코스는 코스 이름을 말해 주세요. 예: "{ex} 8주".', 'ja' => '{course} {w}週間{at}、学生1人あたり、登録料込み。他のコースはコース名を入れてください。例:「{ex} 8週間」。',
                'tw' => '{course} {w} 週{at},每位學生,含報名費。其他課程請輸入課程名稱,例如「{ex} 8週」。', 'zh' => '{course} {w} 周{at},每位学生,含报名费。其他课程请输入课程名称,例如“{ex} 8周”。',
                'vi' => '{w} tuần {course}{at}, mỗi học viên, đã gồm phí đăng ký. Khóa khác: hãy nói tên khóa, vd. "{ex} 8 tuần".', 'mn' => '{course} {w} долоо хоног{at}, нэг оюутанд, бүртгэлийн хураамжтай. Өөр хөтөлбөр бол нэрийг нь бичнэ үү, жишээ нь "{ex} 8 долоо хоног".'],
 'tot_at'   => ['ko' => ' ({c} 캠퍼스)', 'ja' => '({c}キャンパス)', 'tw' => '({c} 校區)', 'zh' => '({c} 校区)', 'vi' => ' tại cơ sở {c}', 'mn' => ' ({c} кампус)'],
 'prices'   => ['ko' => '학생 1인 주당 가격. 등록비는 학생당 1회 ${fee}입니다. 날짜별 정확한 합계는 견적을 이용하세요.', 'ja' => '学生1人・1週あたりの料金。登録料は学生1人につき1回 ${fee} です。日程を入れた正確な合計は見積書をご利用ください。',
                'tw' => '每位學生每週價格。報名費為每位學生一次 ${fee}。如需含日期的準確總額,請使用報價。', 'zh' => '每位学生每周价格。报名费为每位学生一次 ${fee}。如需含日期的准确总额,请使用报价。',
                'vi' => 'Giá mỗi học viên mỗi tuần. Phí đăng ký là ${fee}, một lần mỗi học viên. Để có tổng chính xác theo ngày, hãy dùng Báo giá.', 'mn' => 'Нэг оюутны долоо хоногийн үнэ. Бүртгэлийн хураамж оюутан бүрт нэг удаа ${fee}. Огноотой яг дүнг Үнийн санал хэсгээс авна уу.'],
 'pend'     => ['ko' => 'BECI 승인을 기다리는 등록 {n}건{ag}.', 'ja' => 'BECIの承認待ちの登録 {n} 件{ag}。', 'tw' => '{n} 筆報名等待BECI審核{ag}。', 'zh' => '{n} 笔报名等待BECI审核{ag}。', 'vi' => '{n} đăng ký đang chờ BECI duyệt{ag}.', 'mn' => 'BECI-ийн батлахыг хүлээж буй {n} бүртгэл{ag}.'],
 'pend_ag'  => ['ko' => ' · 새 에이전시 {a}곳 대기', 'ja' => ' · 新しいエージェンシー {a} 社が待機中', 'tw' => ' · {a} 家新代理商等待中', 'zh' => ' · {a} 家新代理商等待中', 'vi' => ' · {a} đại lý mới đang chờ', 'mn' => ' · {a} шинэ агентлаг хүлээгдэж байна'],
 'arr'      => ['ko' => '{d}까지{at} 도착하는 확정 학생 {n}명.', 'ja' => '{d}までに{at}到着する確定学生 {n} 名。', 'tw' => '{d} 前{at}抵達的已確認學生 {n} 位。', 'zh' => '{d} 前{at}抵达的已确认学生 {n} 位。', 'vi' => '{n} học viên đã xác nhận sẽ đến{at} đến hết {d}.', 'mn' => '{d} хүртэл{at} ирэх баталгаажсан {n} оюутан.'],
 'arr_at'   => ['ko' => ' {c}에', 'ja' => '{c}に', 'tw' => '在 {c} ', 'zh' => '在 {c} ', 'vi' => ' tại {c}', 'mn' => ' {c}-д'],
 'inv'      => ['ko' => '미결제 인보이스 {n}건, 합계 ${sum}{o}.', 'ja' => '未払いの請求書 {n} 件、合計 ${sum}{o}。', 'tw' => '{n} 張未付發票,共 ${sum}{o}。', 'zh' => '{n} 张未付发票,共 ${sum}{o}。', 'vi' => '{n} hóa đơn chưa trả, tổng ${sum}{o}.', 'mn' => '{n} төлөгдөөгүй нэхэмжлэх, нийт ${sum}{o}.'],
 'inv_o'    => ['ko' => ' – {o}건은 기한 초과', 'ja' => ' – うち {o} 件は期限切れ', 'tw' => ' – 其中 {o} 張已逾期', 'zh' => ' – 其中 {o} 张已逾期', 'vi' => ' – {o} hóa đơn quá hạn', 'mn' => ' – {o} нь хугацаа хэтэрсэн'],
 'nokey'    => ['ko' => '빈 침대, 가격, 승인, 도착, 인보이스에 대한 질문과 가이드의 “어떻게 …하나요” 질문에 답할 수 있어요. 아래 버튼 중 하나를 눌러 보세요.', 'ja' => '空きベッド、料金、承認、到着、請求書についての質問と、ガイドの「…するには?」に答えられます。下のボタンを試してください。',
                'tw' => '我可以回答空床、價格、審核、抵達和發票的問題,以及指南中的「如何……」。試試下面的按鈕。', 'zh' => '我可以回答空床、价格、审核、抵达和发票的问题,以及指南中的“如何……”。试试下面的按钮。',
                'vi' => 'Mình trả lời được câu hỏi về giường trống, giá, phê duyệt, người đến, hóa đơn – và “làm sao để …” từ Hướng dẫn. Hãy thử một nút bên dưới.', 'mn' => 'Би сул ор, үнэ, батлах, ирэлт, нэхэмжлэх болон Зааврын «… яаж хийх вэ» асуултад хариулж чадна. Доорх товчнуудаас аль нэгийг туршаарай.'],
 'aierr'    => ['ko' => '지금은 스마트 마비가 답할 수 없습니다. 잠시 후 다시 시도하거나 침대, 가격, 승인, 도착, 인보이스에 대해 물어보세요.', 'ja' => '今はスマートMabiが回答できません。少し後でもう一度試すか、ベッド、料金、承認、到着、請求書について聞いてください。',
                'tw' => '智慧 Mabi 目前無法回答。請稍後再試,或問我床位、價格、審核、抵達或發票。', 'zh' => '智能 Mabi 目前无法回答。请稍后再试,或问我床位、价格、审核、抵达或发票。',
                'vi' => 'Smart Mabi chưa trả lời được lúc này. Vui lòng thử lại sau, hoặc hỏi mình về giường, giá, phê duyệt, người đến hay hóa đơn.', 'mn' => 'Ухаалаг Mabi одоо хариулж чадахгүй байна. Түр хүлээгээд дахин оролдох эсвэл ор, үнэ, батлах, ирэлт, нэхэмжлэхийн талаар асуугаарай.'],
 'lim_team' => ['ko' => '오늘 스마트 마비가 질문을 많이 받았어요. 내일 다시 시도하거나 침대, 가격, 승인, 도착, 인보이스에 대해 물어보세요.', 'ja' => '今日はスマートMabiへの質問が多くなりました。明日もう一度試すか、ベッド、料金、承認、到着、請求書について聞いてください。',
                'tw' => '智慧 Mabi 今天已回答很多問題。請明天再試,或問我床位、價格、審核、抵達或發票。', 'zh' => '智能 Mabi 今天已回答很多问题。请明天再试,或问我床位、价格、审核、抵达或发票。',
                'vi' => 'Hôm nay Smart Mabi đã trả lời rất nhiều câu hỏi. Hãy thử lại vào ngày mai, hoặc hỏi về giường, giá, phê duyệt, người đến hay hóa đơn.', 'mn' => 'Ухаалаг Mabi өнөөдөр олон асуултад хариуллаа. Маргааш дахин оролдох эсвэл ор, үнэ, батлах, ирэлт, нэхэмжлэхийн талаар асуугаарай.'],
 'lim_user' => ['ko' => '오늘 스마트 마비에게 질문을 많이 하셨어요. 내일 다시 시도하세요.', 'ja' => '今日はスマートMabiにたくさん質問しました。明日もう一度お試しください。', 'tw' => '您今天已問了智慧 Mabi 很多問題,請明天再試。', 'zh' => '您今天已问了智能 Mabi 很多问题,请明天再试。', 'vi' => 'Hôm nay bạn đã hỏi Smart Mabi nhiều câu. Vui lòng thử lại vào ngày mai.', 'mn' => 'Та өнөөдөр Ухаалаг Mabi-аас олон асуулт асуусан. Маргааш дахин оролдоно уу.'],
];

/* the answer in the person's language; English stays as written in mabi.php */
function mt(string $k, array $v, string $en): string {
    $L = mb_lang(); if ($L === 'en' || !isset(MB_T[$k][$L])) return $en;
    return preg_replace_callback('/\{(\w+)\}/', fn($m) => (string)($v[$m[1]] ?? ''), MB_T[$k][$L]);
}

/* dates the way each language writes them */
function mb_date(string $d, bool $year = true): string {
    $t = strtotime($d); $y = date('Y', $t); $n = date('n', $t); $j = date('j', $t);
    switch (mb_lang()) {
        case 'ko': return ($year ? "{$y}년 " : '') . "{$n}월 {$j}일";
        case 'ja': case 'tw': case 'zh': return ($year ? "{$y}年" : '') . "{$n}月{$j}日";
        case 'vi': return $year ? "$j/$n/$y" : "$j/$n";
        case 'mn': return ($year ? "$y." : '') . date('m.d', $t);
        default: return date($year ? 'M j, Y' : 'M j', $t);
    }
}

/* people ask in their own language: the same questions, other words */
const MB_Q = [
 'beds'  => '침대|빈\s*방|빈방|방\s*있|자리|ベッド|空き|空室|部屋|床位|空床|房間|房间|空位|giường|phòng|chỗ trống|\bор\b|өрөө|сул',
 'price' => '가격|얼마|비용|요금|학비|料金|いくら|値段|費用|價格|价格|多少|費用|费用|學費|学费|giá|bao nhiêu|chi phí|học phí|үнэ|хэд вэ',
 'total' => '합계|총|合計|總|总|tổng|нийт',
 'pend'  => '승인|대기|기다|承認|待ち|審核|审核|等待|chờ|duyệt|батла|хүлээ',
 'arr'   => '도착|입학|오는|到着|来る|抵達|抵达|入住|đến|nhập học|ирэх|ирж',
 'inv'   => '인보이스|청구|결제|미납|請求|支払|發票|发票|付款|未付|hóa đơn|thanh toán|chưa trả|нэхэмжл|төлбөр|төлөөгүй',
 'month' => '달|개월|か月|ヶ月|個月|个月|tháng|сар',
];
function mb_has(string $k, string $q): bool { return (bool)preg_match('/' . MB_Q[$k] . '/iu', $q); }
