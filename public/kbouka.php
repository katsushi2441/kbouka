<?php
/**
 * Kurage 防火管理台帳（kbouka）
 *
 * 店・ビル・福祉施設の防火管理者の仕事の記録を、建物ごとに1つの台帳にする。消防設備会社が、受け持ちの建物をまとめて見る使い方と、
 * 建物の側が自分の建物だけを記録する使い方の、両方ができる。
 *   防火管理者の選任と講習 / 消防計画と届出 / 自衛消防訓練と前もっての通報 / 日常の火元・避難経路の確認 / 点検の報告の控え / 指摘と直した記録
 *
 *   ?p=              ホーム            ?p=bs 建物          ?p=b&id= 建物の画面      ?p=edit&t=&b=&id= 記録の登録と直し
 *   ?p=check&b=      日常の確認        ?p=month&b=&ym= 月の表   ?p=items&b= 確認の項目
 *   ?p=drills 訓練   ?p=insps 点検の報告   ?p=finds 指摘    ?p=due 期限             ?p=report&b=&ym= 月の報告
 *   ?p=entry&id=     建物の担当の合言葉 ?p=print&f=         ?p=rules 決まりと出どころ
 *
 * 入る合言葉は2種類：事務（全部の建物）と、建物の担当（自分の建物だけ。建物の番号と、その建物の合言葉で入る）。
 * 目安は「当たる見込み・当たらない見込み・未確認」で出す。法令に適合しているかの判定や証明はしない。届出書も作らない。
 *
 * 置くもの: kbouka.php / kbouka_seido.php / kbouka_print.php / kbouka-mascot.png / kbouka_config.php
 * データ : kbouka_data/（SQLite と写真・PDF。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring・GD
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/kbouka_seido.php';
require __DIR__ . '/kbouka_print.php';
define('BK_HOME', PHP_SAPI === 'cli' && !getenv('BK_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(BK_HOME . '/kbouka_config.php')) require BK_HOME . '/kbouka_config.php';
function bk_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
bk_def('BK_ORG_NAME', '見本防災設備');               // 画面と印刷に出す、消防設備会社（または建物を持つ会社）の名前
bk_def('BK_ORG_TEL', '');                            // 報告に出す電話番号
bk_def('BK_ORG_ADDR', '');                           // 報告に出す住所
bk_def('BK_PASS', '');                               // 事務の合言葉（空のままでは入れない。デモを除く）
bk_def('BK_DATA_DIR', BK_HOME . '/kbouka_data');
bk_def('BK_DEMO', false);                            // デモ（訪問者ごとに別のデータを作り、2日で消す）
bk_def('BK_API_TOKEN', '');                          // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
bk_def('BK_FILE_MAX_MB', 10);
bk_def('BK_BRAND_COLOR', '#a84a2a');
const BK_NAME = 'Kurage 防火管理台帳';
const BK_CHECK_EDIT_DAYS = 7;                        // 建物の担当が、日常の確認を直せる日数（それより前は事務が直す）
const BK_CHILD = array('mgr' => 'mgrs', 'plan' => 'plans', 'drill' => 'drills', 'insp' => 'insps', 'find' => 'finds', 'note' => 'notes');

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function bk_get_s(string $k): string { return is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : ''; }
function bk_get_i(string $k): int { return is_scalar($_GET[$k] ?? null) ? (int)$_GET[$k] : 0; }
function bk_post_s(string $k, int $n = 300): string { return is_string($_POST[$k] ?? null) ? mb_substr(trim(mb_scrub($_POST[$k], 'UTF-8')), 0, $n) : ''; }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・明治45年7月1日・20260401）。読めない・暦に無い日付は ''。明治は、今の暦になった6年から。 */
function bk_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925, '大正' => 1911, 'T' => 1911, '明治' => 1867, 'M' => 1867);
    $rng = array(2018 => array('2019-05-01', '9999-12-31'), 1988 => array('1989-01-08', '2019-04-30'), 1925 => array('1926-12-25', '1989-01-07'), 1911 => array('1912-07-30', '1926-12-25'), 1867 => array('1873-01-01', '1912-07-30'));
    if (preg_match('/^(令和|平成|昭和|大正|明治|[RHSTM])\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/Du', $s, $m)) {
        $b = $era[$m[1]]; $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $b; $mo = (int)$m[3]; $d = (int)$m[4];
        if (!checkdate($mo, $d, $y)) return '';
        $r = sprintf('%04d-%02d-%02d', $y, $mo, $d); return $r >= $rng[$b][0] && $r <= $rng[$b][1] ? $r : '';
    }
    if (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/Du', $s, $m) || preg_match('/^(\d{4})(\d{2})(\d{2})$/D', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return $y >= 1873 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function bk_self(): string { return (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/kbouka.php'), '?'); }
function bk_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return bk_self() . ($q ? '?' . http_build_query($q) : ''); }
function bk_https(): bool { return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'; }
function bk_path(): string { return rtrim(str_replace('\\', '/', dirname(bk_self())), '/') . '/'; }
function bk_now(): string { return date('Y-m-d H:i:s'); }
function bk_today(): string { return defined('BK_TODAY') ? BK_TODAY : date('Y-m-d'); }
function bk_ym(string $s): string { return preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 && (int)$m[1] >= 2000 ? $s : ''; }
function bk_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function bk_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function bk_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[1] * 12 + (int)$m[2] - 1 + $months; $y = intdiv($t, 12); $mo = $t % 12 + 1;
    return sprintf('%04d-%02d-%02d', $y, $mo, min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y))));
}
/** 整数の入力（全角も）。読めなければ null。 */
function bk_int(string $s): ?int { $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); return preg_match('/^\d{1,5}$/', $s) ? (int)$s : null; }
/** 0以上の数の入力（全角・カンマも）。$dec なら小数も。空は ''（未確認）、読めなければ null。 */
function bk_cnt(string $s, bool $dec = false): ?string
{
    $s = (string)preg_replace('/[,\s人㎡]/u', '', trim(mb_convert_kana($s, 'as', 'UTF-8'))); if ($s === '') return '';
    if (!preg_match($dec ? '/^\d{1,7}(\.\d{1,2})?$/D' : '/^\d{1,6}$/D', $s)) return null;
    return $dec && str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : (string)(int)$s;
}
/** AI の窓口と写真の説明に出さないほうがよい言葉（電話番号・メール）。 */
function bk_private(string $s): string
{
    $s = (string)preg_replace('/(?<=\d)[ー－−‐–—―](?=\d)/u', '-', mb_convert_kana($s, 'asKV', 'UTF-8'));
    if (preg_match('/(?<!\d)0\d{1,4}[-() ]{0,2}\d{1,4}[-() ]{0,2}\d{3,4}(?!\d)/', $s, $m)) return $m[0];
    return preg_match('/[A-Za-z0-9._+-]+@[A-Za-z0-9-]+\.[A-Za-z]/', $s) ? 'メールアドレス' : '';
}

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|cnt|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し */
function bk_spec(string $t): array
{
    $no = array('' => '（未確認）'); $pick = array('' => '（選ぶ）'); $claim = array('k' => 'claim_ok', 'l' => '「適合している」「違反はない」などの言い切りを読み直した', 't' => 'check', 'w' => 1, 'help' => '言い切りの言葉があると、ここに印を付けるまで保存しません');
    switch ($t) {
        case 'b': return array(
            array('k' => 'name', 'l' => '建物・店・施設の名前', 'req' => 1, 'ph' => '例：見本ビル', 'w' => 2), array('k' => 'client', 'l' => 'お客様（会社・法人）の名前', 'w' => 2),
            array('k' => 'owner', 'l' => '管理権原者（会社名と役職・氏名）', 'ph' => '例：株式会社見本 代表取締役 見本太郎', 'w' => 2, 'help' => '防火管理者を定める責任のある人'), array('k' => 'station', 'l' => '所轄の消防署', 'ph' => '例：見本消防署 予防係', 'w' => 2),
            array('k' => 'pref', 'l' => '都道府県', 't' => 'select', 'o' => $pick + array_combine(bk_prefs(), bk_prefs()), 'w' => 3), array('k' => 'address', 'l' => '市区町村・番地', 'w' => 3), array('k' => 'contact', 'l' => '連絡先（AI の窓口には出ません）', 'w' => 3),
            array('g' => '目安を出すための情報（分からない所は空のまま。空は「未確認」と出ます）', 'k' => 'use_code', 'l' => '用途の区分（令 別表第一）', 't' => 'select', 'o' => $no + array_map(fn($x) => $x[0], bk_uses()), 'w' => 1, 'help' => '消防署に出した書類か、消防用設備等の点検結果報告書に書いてある区分を入れます'),
            array('k' => 'cap', 'l' => '収容人員（人）', 't' => 'cnt', 'w' => 3, 'help' => '定員や席の数ではなく、消防の決まりで数えた人数'), array('k' => 'area', 'l' => '延べ面積（平方メートル）', 't' => 'num', 'w' => 3), array('k' => 'floors', 'l' => '階数（地階を除く）', 't' => 'cnt', 'w' => 3),
            array('k' => 'split', 'l' => '管理の権原が分かれているか', 't' => 'select', 'o' => bk_yn('分かれている', '分かれていない'), 'w' => 3, 'help' => 'テナントごとに責任者が違うなど'), array('k' => 'tall', 'l' => '高さが31メートルを超えるか', 't' => 'select', 'o' => bk_yn('超える', '超えない'), 'w' => 3),
            array('k' => 'onestair', 'l' => '3階以上か地階に店・施設などがあり、下りる階段が1つだけか', 't' => 'select', 'o' => bk_yn('そうである', '違う'), 'w' => 3, 'help' => '屋外階段などの例外があるので、所轄か点検の会社に確かめて入れます'),
            array('k' => 'eq', 'l' => '消防用設備等（消火器・自動火災報知設備など）', 't' => 'select', 'o' => bk_yn('ある', '無い'), 'w' => 3), array('k' => 'eq_sougou', 'l' => '総合点検の対象の設備', 't' => 'select', 'o' => bk_yn('ある', '無い（消火器・誘導灯などだけ）'), 'w' => 3),
            array('g' => '所轄の消防署に確かめた結果（入れると、目安より先に使います）', 'k' => 'ov_mgr', 'l' => '防火管理者', 't' => 'select', 'o' => bk_yn('要る', '要らない'), 'w' => 3), array('k' => 'ov_tou', 'l' => '統括防火管理者', 't' => 'select', 'o' => bk_yn('要る', '要らない'), 'w' => 3), array('k' => 'ov_tai', 'l' => '防火対象物点検', 't' => 'select', 'o' => bk_yn('要る', '要らない（特例認定を含む）'), 'w' => 3),
            array('k' => 'asked_on', 'l' => '確かめた日', 't' => 'date', 'w' => 3), array('k' => 'asked_to', 'l' => '確かめた先・人', 'w' => 3), array('k' => 'asked_memo', 'l' => '確かめた中身', 'w' => 3),
            array('g' => '記録のしかた', 'k' => 'check_alert', 'l' => '日常の確認が何日無いと知らせるか', 't' => 'cnt', 'w' => 3, 'help' => '空なら知らせません。休みの日に合わせて決めます'), array('k' => 'memo', 'l' => '事務のメモ（建物の担当・印刷・AI には出ません）', 't' => 'textarea', 'w' => 1));
        case 'mgr': return array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => bk_mgr_kinds(), 'req' => 1, 'w' => 3), array('k' => 'name', 'l' => '氏名', 'req' => 1, 'w' => 3), array('k' => 'post', 'l' => '役職・立場', 'ph' => '例：店長', 'w' => 3, 'help' => '管理的か監督的な立場の人'),
            array('k' => 'appointed_on', 'l' => '選任した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'filed_on', 'l' => '選任の届出の日', 't' => 'date', 'w' => 3), array('k' => 'filed_no', 'l' => '受付の番号・届出の先', 'w' => 3),
            array('g' => '資格', 'k' => 'course', 'l' => '最後に修了した講習', 't' => 'select', 'o' => $no + bk_courses(), 'w' => 3), array('k' => 'course_on', 'l' => '修了した日', 't' => 'date', 'w' => 3), array('k' => 'cert_no', 'l' => '修了証の番号・発行元', 'w' => 3),
            array('g' => '解任したとき', 'k' => 'end_on', 'l' => '解任した日', 't' => 'date', 'w' => 3), array('k' => 'end_filed_on', 'l' => '解任の届出の日', 't' => 'date', 'w' => 3), array('k' => 'memo', 'l' => 'メモ', 'w' => 3));
        case 'plan': $a = array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => bk_plan_kinds(), 'req' => 1, 'w' => 2), array('k' => 'why', 'l' => '新しく作った・変更した', 't' => 'select', 'o' => bk_plan_whys(), 'req' => 1, 'w' => 2),
            array('k' => 'made_on', 'l' => '作った日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'boss_on', 'l' => '管理権原者の指示（確認）を受けた日', 't' => 'date', 'w' => 3), array('k' => 'filed_on', 'l' => '消防署に届け出た日', 't' => 'date', 'w' => 3), array('k' => 'filed_no', 'l' => '受付の番号・届出の先', 'w' => 3), array('k' => 'drills_n', 'l' => '計画に書いた訓練の回数（年）', 't' => 'cnt', 'w' => 3), array('k' => 'what', 'l' => '変更した所', 'w' => 3));
            $g = '計画に書いてあること（規則 第3条第1項第1号の並び。建物に当てはまらない事は「書いていない」のまま、わけをメモに）';
            foreach (bk_plan_items() as $k => $l) { $x = array('k' => 'i_' . $k, 'l' => $l, 't' => 'select', 'o' => bk_yn('書いてある', '書いていない'), 'w' => 3); if ($g !== '') { $x = array('g' => $g) + $x; $g = ''; } $a[] = $x; }
            return array_merge($a, array(array('g' => '業務の一部を外に任せているとき', 'k' => 'itaku', 'l' => '外への委託', 't' => 'select', 'o' => bk_yn('ある', '無い'), 'w' => 3), array('k' => 'itaku_who', 'l' => '受けた会社・人（名前と住所）', 'w' => 3), array('k' => 'itaku_what', 'l' => '任せた範囲と方法', 'w' => 3), array('k' => 'memo', 'l' => 'メモ', 't' => 'textarea', 'w' => 1)));
        case 'drill': return array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => bk_drill_types(), 'req' => 1, 'w' => 3), array('k' => 'plan_on', 'l' => '予定の日', 't' => 'date', 'w' => 3), array('k' => 'done_on', 'l' => '行った日', 't' => 'date', 'w' => 3, 'help' => '空なら「予定」です'),
            array('k' => 'k_fire', 'l' => '消火訓練', 't' => 'check', 'w' => 3), array('k' => 'k_evac', 'l' => '避難訓練', 't' => 'check', 'w' => 3), array('k' => 'k_call', 'l' => '通報訓練', 't' => 'check', 'w' => 3), array('k' => 'k_other', 'l' => 'そのほかの中身・教育の題', 'ph' => '例：夜間を想定した誘導', 'w' => 1),
            array('g' => '消防機関への通報（訓練の前）', 'k' => 'notify_on', 'l' => '通報した日', 't' => 'date', 'w' => 3), array('k' => 'notify_how', 'l' => '方法', 't' => 'select', 'o' => $no + bk_notify_ways(), 'w' => 3), array('k' => 'notify_to', 'l' => '通報した先・受けた人', 'w' => 3),
            array('g' => '行ったこと', 'k' => 'people', 'l' => '参加した人数', 't' => 'cnt', 'w' => 3), array('k' => 'leader', 'l' => '指揮した人', 'w' => 3), array('k' => 'evac_time', 'l' => '避難にかかった時間', 'ph' => '例：4分30秒', 'w' => 3), array('k' => 'scene', 'l' => '想定（出火の場所・時間帯）', 'ph' => '例：1階の厨房・昼の営業中', 'w' => 1),
            array('k' => 'good', 'l' => 'できたこと', 't' => 'textarea', 'w' => 2), array('k' => 'bad', 'l' => '次に直すこと', 't' => 'textarea', 'w' => 2, 'help' => '保存したあと「指摘と直した記録」に足せます'), $claim);
        case 'insp': return array(
            array('k' => 'kind', 'l' => '点検の種類', 't' => 'select', 'o' => $pick + bk_insp_kinds(), 'req' => 1, 'w' => 3), array('k' => 'done_on', 'l' => '点検した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'result', 'l' => '報告書にある結果', 't' => 'select', 'o' => $no + bk_insp_results(), 'w' => 3, 'help' => '点検した人の報告書を写します。この台帳は良し悪しを決めません'),
            array('k' => 'vendor', 'l' => '点検した会社', 'w' => 3), array('k' => 'person', 'l' => '点検した人・資格', 'ph' => '例：消防設備士 乙種第6類', 'w' => 3), array('k' => 'targets', 'l' => '対象の設備', 'ph' => '例：消火器・自動火災報知設備・誘導灯', 'w' => 3),
            array('g' => '消防署への報告', 'k' => 'reported_on', 'l' => '報告した日', 't' => 'date', 'w' => 3), array('k' => 'report_no', 'l' => '受付の番号・報告の先', 'w' => 3), array('k' => 'memo', 'l' => 'メモ', 'w' => 3), $claim);
        case 'find': return array(
            array('k' => 'src', 'l' => '見つけたきっかけ', 't' => 'select', 'o' => $pick + bk_find_srcs(), 'req' => 1, 'w' => 3), array('k' => 'found_on', 'l' => '見つけた日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'place', 'l' => '場所', 'ph' => '例：2階 東側の階段', 'w' => 3), array('k' => 'what', 'l' => '指摘の中身', 't' => 'textarea', 'req' => 1, 'w' => 1),
            array('g' => '直した記録', 'k' => 'who', 'l' => '直す人', 't' => 'select', 'o' => $no + bk_find_whos(), 'w' => 3), array('k' => 'plan_on', 'l' => '直す予定の日', 't' => 'date', 'w' => 3), array('k' => 'fixed_on', 'l' => '直した日', 't' => 'date', 'w' => 3), array('k' => 'fixed_how', 'l' => '直した中身', 't' => 'textarea', 'w' => 1), array('k' => 'checked_by', 'l' => '直ったことを確かめた人', 'w' => 2, 'help' => '直した日・中身・確かめた人の3つがそろうまで「まだ」に残ります'), array('k' => 'told_on', 'l' => '消防署に改修を報告した日（求められたとき）', 't' => 'date', 'w' => 2), $claim);
        case 'note': return array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $pick + bk_note_kinds(), 'req' => 1, 'w' => 3), array('k' => 'on_date', 'l' => '日付', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'person', 'l' => '記録した人・立ち会った人', 'w' => 3), array('k' => 'place', 'l' => '場所・相手', 'w' => 1), array('k' => 'body', 'l' => '中身', 't' => 'textarea', 'req' => 1, 'w' => 1), $claim);
    }
    return array();
}
function bk_child_name(string $t): string { return array('mgr' => '防火管理者の選任', 'plan' => '消防計画', 'drill' => '訓練・教育', 'insp' => '点検の報告の控え', 'find' => '指摘と直した記録', 'note' => 'そのほかの記録')[$t]; }

/* ================= データの置き場 ================= */
function bk_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!BK_DEMO) return $id;
    $c = (string)($_COOKIE['bk_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(BK_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('bk_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(bk_self())), '/') . '/', 'secure' => bk_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function bk_dir(): string
{
    $d = BK_DATA_DIR . (BK_DEMO ? '/demo/' . bk_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (BK_DEMO) bk_demo_sweep();
    }
    if (!is_file(BK_DATA_DIR . '/.htaccess')) @file_put_contents(BK_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function bk_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? bk_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function bk_demo_sweep(): void { foreach (glob(BK_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) bk_rmtree($d); }
function bk_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) if (!in_array($f['k'], $have, true)) $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($f['t'] ?? 'text', array('check', 'int'), true) ? 'INTEGER NOT NULL DEFAULT 0' : "TEXT NOT NULL DEFAULT ''"));
}
function bk_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = bk_dir() . '/kbouka.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA busy_timeout=5000; PRAGMA journal_mode=' . (BK_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    bk_ensure_table($db, 'bs', bk_spec('b'), "once TEXT, pass_hash TEXT NOT NULL DEFAULT '', end_on TEXT NOT NULL DEFAULT ''");
    $x = array('mgr' => '', 'plan' => ", snap TEXT NOT NULL DEFAULT ''", 'drill' => ", status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT ''", 'insp' => '', 'find' => ", src_id INTEGER NOT NULL DEFAULT 0, src_item INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT ''", 'note' => '');
    foreach (BK_CHILD as $t => $tb) bk_ensure_table($db, $tb, bk_spec($t), 'once TEXT, b_id INTEGER NOT NULL REFERENCES bs(id)' . $x[$t]);
    $db->exec("CREATE TABLE IF NOT EXISTS items (id INTEGER PRIMARY KEY AUTOINCREMENT, b_id INTEGER NOT NULL REFERENCES bs(id), name TEXT NOT NULL, freq TEXT NOT NULL DEFAULT 'day', off_on TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    // 1回の確認。marks は {項目の番号: [印, 書いたこと, そのときの項目の言葉]}
    $db->exec("CREATE TABLE IF NOT EXISTS checks (id INTEGER PRIMARY KEY AUTOINCREMENT, once TEXT, b_id INTEGER NOT NULL REFERENCES bs(id), on_date TEXT NOT NULL, slot TEXT NOT NULL DEFAULT 'any', person TEXT NOT NULL, marks TEXT NOT NULL DEFAULT '{}', memo TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    $db->exec("CREATE TABLE IF NOT EXISTS docs (id INTEGER PRIMARY KEY AUTOINCREMENT, b_id INTEGER NOT NULL REFERENCES bs(id), kind TEXT NOT NULL, on_date TEXT NOT NULL DEFAULT '', name TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    $db->exec("CREATE TABLE IF NOT EXISTS reports (id INTEGER PRIMARY KEY AUTOINCREMENT, b_id INTEGER NOT NULL REFERENCES bs(id), ym TEXT NOT NULL, comment TEXT NOT NULL DEFAULT '', sent_on TEXT NOT NULL DEFAULT '', draft TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT, UNIQUE(b_id, ym))");
    $db->exec("CREATE TABLE IF NOT EXISTS files (id INTEGER PRIMARY KEY AUTOINCREMENT, b_id INTEGER NOT NULL, owner TEXT NOT NULL, owner_id INTEGER NOT NULL, name TEXT NOT NULL, path TEXT NOT NULL, mime TEXT NOT NULL DEFAULT '', size INTEGER NOT NULL DEFAULT 0, caption TEXT NOT NULL DEFAULT '', pub INTEGER NOT NULL DEFAULT 0, created_at TEXT, updated_at TEXT)");
    $db->exec('CREATE TABLE IF NOT EXISTS logs (id INTEGER PRIMARY KEY AUTOINCREMENT, b_id INTEGER NOT NULL, at TEXT NOT NULL, who TEXT NOT NULL, act TEXT NOT NULL)');
    foreach (array_merge(array('bs', 'checks'), array_values(BK_CHILD)) as $t) $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS once_$t ON $t(once)");   // 同じ画面から2回送られても1件だけ
    foreach (array_values(BK_CHILD) as $t) $db->exec("CREATE INDEX IF NOT EXISTS b_$t ON $t(b_id)");
    $db->exec('CREATE INDEX IF NOT EXISTS c_b ON checks(b_id, on_date); CREATE INDEX IF NOT EXISTS i_b ON items(b_id); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id); CREATE INDEX IF NOT EXISTS l_b ON logs(b_id, id)');
    if ($new && BK_DEMO) bk_demo_seed($db);
    if (BK_DEMO) @touch(bk_dir());
    return $db;
}
function bk_one(string $sql, array $a = array()): ?array { $s = bk_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function bk_all(string $sql, array $a = array()): array { $s = bk_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function bk_exec(string $sql, array $a = array()): void { bk_db()->prepare($sql)->execute($a); }
function bk_count(string $sql, array $a = array()): int { return (int)array_values(bk_one($sql, $a) ?? array(0))[0]; }
function bk_set(string $k, ?string $v = null): string
{
    if ($v !== null) { bk_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(bk_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function bk_insert(string $table, array $v): int
{
    $v += array('created_at' => bk_now(), 'updated_at' => bk_now());
    bk_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)bk_db()->lastInsertId();
}
function bk_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = bk_now();
    bk_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function bk_get(string $table, int $id): ?array { return $id ? bk_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function bk_json(string $s): array { $a = json_decode($s, true); return is_array($a) ? $a : array(); }
/** ひとまとまりで書く。先に書き込みの順番を取るので、同時に送られても数え違えない。 */
function bk_tx(callable $f)
{
    static $in = false; if ($in) return $f();
    $db = bk_db(); $db->exec('BEGIN IMMEDIATE'); $in = true;
    try { $r = $f(); $db->exec('COMMIT'); return $r; } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; } finally { $in = false; }
}
/** 送信1回ごとの印。同じ印の記録は1件しか入らない。 */
function bk_once(): string { static $o = null; $p = $_POST['once'] ?? null; return $o ??= is_string($p) && preg_match('/^[a-f0-9]{24}$/D', $p) ? $p : bin2hex(random_bytes(12)); }
function bk_once_id(string $table): int { return bk_count('SELECT id FROM ' . $table . ' WHERE once = ?', array(bk_once())); }
/** 会社が決める値（法令の値ではない）。戻り値 [初めの値, 下限, 上限, 見出し]。 */
function bk_num_spec(): array { return array('fy' => array(4, 1, 12, '1年の始まりの月（訓練の回数を数える年の区切り）'), 'near' => array(60, 1, 365, '期限が「近い」とみる日数'), 'call' => array(14, 1, 60, '訓練の何日前から、通報がまだのものを知らせるか')); }
function bk_num(string $k): int { [$d, $lo, $hi] = bk_num_spec()[$k]; $s = bk_set('n_' . $k); return $s !== '' && (int)$s >= $lo && (int)$s <= $hi ? (int)$s : $d; }
/** その日が入る1年。[始まり, 終わり, 見出し] */
function bk_fy(string $on): array { $m = bk_num('fy'); $y = (int)substr($on, 0, 4); if ((int)substr($on, 5, 2) < $m) $y--; $a = sprintf('%04d-%02d-01', $y, $m); return array($a, bk_add_days(bk_add_months($a, 12), -1), $y . '年' . ($m === 1 ? '' : $m . '月からの1年')); }

/* ================= ログイン ================= */
// 入った印は、置いたフォルダ・役割・合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function bk_fp(string $role, string $secret): string { return hash('sha256', BK_HOME . "\0" . $role . "\0" . $secret); }
function bk_csrf(): string { if (empty($_SESSION['bk_csrf'])) $_SESSION['bk_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['bk_csrf']) . '">'; }
function bk_csrf_ok(): bool { return isset($_SESSION['bk_csrf'], $_POST['csrf']) && is_string($_POST['csrf']) && hash_equals((string)$_SESSION['bk_csrf'], $_POST['csrf']); }
function bk_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function bk_go(string $url): void { header('Location: ' . $url); }
/**
 * 合言葉を試す回数（同じ接続元から10分で10回まちがえるまで）。確かめる前に1回と数え、合っていたら消す。
 * ファイルに鍵を掛けて読み書きするので、同時に何本送られても数え落とさない。false なら止めている。
 */
function bk_gate(string $file): bool
{
    $h = @fopen(bk_dir() . '/' . $file, 'c+'); if (!$h) return false;
    flock($h, LOCK_EX); $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $a = json_decode((string)stream_get_contents($h), true) ?: array();
    foreach ($a as $k => $ts) { $a[$k] = array_values(array_filter((array)$ts, fn($t) => $t > $now - 600)); if (!$a[$k]) unset($a[$k]); }
    $ok = count($a[$ip] ?? array()) < 10; if ($ok) $a[$ip][] = $now;
    ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($a)); fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}
/** 合っていた1回を数えから外す（まちがいの回数は残す）。 */
function bk_gate_ok(string $file): void
{
    $h = @fopen(bk_dir() . '/' . $file, 'c+'); if (!$h) return;
    flock($h, LOCK_EX); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? ''); $a = json_decode((string)stream_get_contents($h), true) ?: array();
    if (!empty($a[$ip])) { array_pop($a[$ip]); if (!$a[$ip]) unset($a[$ip]); }
    ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($a)); fflush($h); flock($h, LOCK_UN); fclose($h);
}
function bk_session_start(): void
{
    session_name('kbouka_' . substr(hash('sha256', BK_HOME . "\0" . BK_PASS), 0, 12));
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(array('lifetime' => 0, 'path' => bk_path(), 'secure' => bk_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_start();
}
/** 'office'（事務）・'site'（建物の担当）・''（入っていない）。デモは画面で切り替える。 */
function bk_role(): string
{
    if (BK_DEMO) return bk_demo_site() ? 'site' : 'office';
    $in = $_SESSION['bk_in'] ?? null; if (!is_string($in)) return '';
    if (BK_PASS !== '' && hash_equals(bk_fp('office', (string)BK_PASS), $in)) return 'office';
    $b = bk_get('bs', (int)($_SESSION['bk_site'] ?? 0));
    return $b && $b['pass_hash'] !== '' && $b['end_on'] === '' && hash_equals(bk_fp('site' . $b['id'], $b['pass_hash']), $in) ? 'site' : '';
}
function bk_demo_site(): int { $i = (int)($_SESSION['bk_demo_site'] ?? 0); return $i && bk_get('bs', $i) ? $i : 0; }
function bk_site_id(): int { return bk_role() === 'site' ? (BK_DEMO ? bk_demo_site() : (int)$_SESSION['bk_site']) : 0; }
function bk_in(): bool { return bk_role() !== ''; }
function bk_office(): bool { return bk_role() === 'office'; }
/** 見てよい建物だけを返す。建物の担当には、自分の建物しか返さない。 */
function bk_b(int $id): ?array { $b = bk_get('bs', $id); return $b && (bk_office() || bk_site_id() === $id) ? $b : null; }
/** 見てよい建物の記録だけを返す。 */
function bk_rec(string $table, int $id): ?array { $r = bk_get($table, $id); return $r && bk_b((int)$r['b_id']) ? $r : null; }
/** 見てよい建物の一覧。初めは、受け持ちが続いている建物だけ。 */
function bk_bs(bool $all = false): array { $s = bk_site_id(); return $s ? array(bk_get('bs', $s)) : bk_all('SELECT * FROM bs' . ($all ? '' : " WHERE end_on = ''") . ' ORDER BY client, name, id'); }
function bk_log(int $b, string $act): void { bk_exec('INSERT INTO logs (b_id, at, who, act) VALUES (?, ?, ?, ?)', array($b, bk_now(), bk_office() ? '事務' : '建物の担当', $act)); }

/* ================= 選任・消防計画・訓練・点検 ================= */
function bk_mgrs(int $b, string $kind = '', bool $active = false): array { return bk_all('SELECT * FROM mgrs WHERE b_id = ?' . ($kind !== '' ? ' AND kind = ?' : '') . ($active ? " AND (end_on = '' OR end_on > ?) AND appointed_on <= ?" : '') . ' ORDER BY appointed_on DESC, id DESC', array_merge(array($b), $kind !== '' ? array($kind) : array(), $active ? array(bk_today(), bk_today()) : array())); }
/** いまの防火管理者（統括は kind='toukatsu'）。 */
function bk_mgr_now(int $b, string $kind = 'bouka'): ?array { return bk_mgrs($b, $kind, true)[0] ?? null; }
function bk_plans(int $b, string $kind = ''): array { return bk_all('SELECT * FROM plans WHERE b_id = ?' . ($kind !== '' ? ' AND kind = ?' : '') . ' ORDER BY made_on DESC, id DESC', $kind !== '' ? array($b, $kind) : array($b)); }
/** 消防計画を作ったときの、建物の様子。あとで変わったことを知らせるために残す。 */
function bk_snap(array $b): array { $m = bk_mgr_now((int)$b['id']); return array('用途の区分' => bk_uses()[$b['use_code']][0] ?? '', '収容人員' => $b['cap'], '延べ面積' => $b['area'], '階数' => $b['floors'], '管理の権原' => bk_yn('分かれている', '分かれていない')[$b['split']] ?? '', '防火管理者' => $m['name'] ?? ''); }
/** いちばん新しい消防計画のあとで変わったこと。[見出し => [前, 今]] */
function bk_changed(array $b): array
{
    $p = bk_plans((int)$b['id'], 'bouka')[0] ?? null; if (!$p) return array(); $o = array(); $now = bk_snap($b);
    foreach (bk_json($p['snap']) as $k => $v) if (isset($now[$k]) && (string)$v !== '' && (string)$v !== $now[$k]) $o[$k] = array((string)$v, $now[$k]);
    return $o;
}
function bk_drills(int $b = 0, string $where = '1=1', array $a = array()): array { $s = bk_site_id(); if ($s) $b = $s; return bk_all('SELECT d.*, b.name bname FROM drills d JOIN bs b ON b.id = d.b_id WHERE ' . ($b ? 'd.b_id = ' . $b : "b.end_on = ''") . ' AND ' . $where . " ORDER BY CASE WHEN d.done_on <> '' THEN d.done_on ELSE d.plan_on END DESC, d.id DESC", $a); }
/** 1年の、行った訓練の数。[消火, 避難, 通報, 全部] */
function bk_drill_count(int $b, string $from, string $to): array
{
    $n = array(0, 0, 0, 0);
    foreach (bk_drills($b, "d.kind = 'drill' AND d.status = '' AND d.done_on >= ? AND d.done_on <= ?", array($from, $to)) as $d) { $n[0] += (int)$d['k_fire']; $n[1] += (int)$d['k_evac']; $n[2] += (int)$d['k_call']; $n[3]++; }
    return $n;
}
/** 訓練1件の状態。[クラス, 言葉] $must=前もっての通報の決まりがある建物か */
function bk_drill_state(array $d, bool $must): array
{
    if ($d['status'] === 'draft') return array('draft', 'AI の下書き'); $t = bk_today(); $legal = $must && $d['kind'] === 'drill' && ((int)$d['k_fire'] || (int)$d['k_evac']);
    if ($d['done_on'] !== '') { if ($legal && $d['notify_on'] === '') return array('unknown', '通報の日が未確認'); if ($legal && $d['notify_on'] > $d['done_on']) return array('over', '通報の日が訓練より後'); return array('ok', '行った'); }
    if ($d['plan_on'] === '') return array('unknown', '日が決まっていない'); if ($d['plan_on'] < $t) return array('over', '予定の日を過ぎた');
    if ($legal && $d['notify_on'] === '' && bk_days($t, $d['plan_on']) <= bk_num('call')) return array('near', '通報がまだ');
    return array('gray', '予定' . ($d['notify_on'] !== '' ? '・通報した' : ''));
}
function bk_must_call(array $b): bool { return bk_guide($b)['drill'][0] === 'yes'; }
function bk_insps(int $b = 0, string $kind = ''): array { $s = bk_site_id(); if ($s) $b = $s; return bk_all('SELECT i.*, b.name bname FROM insps i JOIN bs b ON b.id = i.b_id WHERE ' . ($b ? 'i.b_id = ' . $b : "b.end_on = ''") . ($kind !== '' ? ' AND i.kind = ?' : '') . ' ORDER BY i.done_on DESC, i.id DESC', $kind !== '' ? array($kind) : array()); }
function bk_finds(int $b = 0, bool $open = false): array { $s = bk_site_id(); if ($s) $b = $s; $r = bk_all('SELECT f.*, b.name bname FROM finds f JOIN bs b ON b.id = f.b_id WHERE ' . ($b ? 'f.b_id = ' . $b : "b.end_on = ''") . ' ORDER BY f.found_on DESC, f.id DESC'); return $open ? array_values(array_filter($r, 'bk_find_open')) : $r; }
function bk_find_open(array $f): bool { return $f['status'] === '' && ($f['fixed_on'] === '' || trim($f['fixed_how']) === '' || trim($f['checked_by']) === ''); }
function bk_find_state(array $f): array
{
    if ($f['status'] === 'draft') return array('draft', 'AI の下書き'); if (!bk_find_open($f)) return array('fixed', '直した ' . $f['fixed_on']);
    if ($f['fixed_on'] !== '') return array('near', '直した中身か、確かめた人がまだ'); if ($f['plan_on'] !== '' && $f['plan_on'] < bk_today()) return array('over', '予定 ' . $f['plan_on'] . ' を過ぎた');
    return array('notfixed', $f['plan_on'] !== '' ? 'まだ（予定 ' . $f['plan_on'] . '）' : 'まだ（予定なし）');
}
/** 期限の日から状態を出す。 */
function bk_lv(string $due): string { $t = bk_today(); return $due < $t ? 'over' : ($due <= bk_add_days($t, bk_num('near')) ? 'near' : 'ok'); }

/**
 * 建物1つの、期限と確かめること。[[状態 over|near|unknown|ok|gray, 見出し, 言葉, 日付か '', 画面, 引数], …]
 * 記録が無いことを「していない」とは書かない。
 */
function bk_dues(array $b): array
{
    $id = (int)$b['id']; $g = bk_guide($b); $t = bk_today(); $o = array(); $e = fn(string $k, int $i = 0, array $x = array()) => array('t' => $k) + ($i ? array('id' => $i) : array('b' => $id)) + $x;
    $add = function (string $st, string $h, string $w, string $d, string $p, array $q) use (&$o): void { $o[] = array($st, $h, $w, $d, $p, $q); };
    foreach (array('bouka' => 'mgr', 'toukatsu' => 'tou') as $k => $gk) {
        $n = bk_mgr_kinds()[$k]; $m = bk_mgr_now($id, $k);
        if (!$m) { if ($g[$gk][0] === 'yes') $add('over', $n . 'の選任', 'いまの' . $n . 'の記録がありません', '', 'edit', $e('mgr', 0, array('kind' => $k))); }
        else {
            if ($m['filed_on'] === '') $add('unknown', $n . 'の届出', '選任の届出の日が入っていません（' . $m['name'] . '）', '', 'edit', $e('mgr', (int)$m['id']));
            if ($m['course'] === '') $add('unknown', $n . 'の資格', '修了した講習か資格が入っていません', '', 'edit', $e('mgr', (int)$m['id']));
            if ($k === 'bouka' && $m['course'] === 'otsu' && $g['kou'][0] === 'yes') $add('over', '防火管理者の資格', '乙種の講習になっています。この建物は甲種の資格が要る見込みです', '', 'edit', $e('mgr', (int)$m['id']));
            if ($k === 'bouka' && $g['sai'][0] === 'yes' && in_array($m['course'], array('kou', 'sai'), true)) { $d = bk_sai_due($m['course_on'], $m['appointed_on'], $m['course'] === 'sai'); $d === '' ? $add('unknown', '再講習の期限', '講習を修了した日と選任の日を確かめてください', '', 'edit', $e('mgr', (int)$m['id'])) : $add(bk_lv($d), '再講習の期限', $m['name'], $d, 'edit', $e('mgr', (int)$m['id'])); }
        }
        foreach (bk_mgrs($id, $k) as $x) if ($x['end_on'] !== '' && $x['end_on'] <= $t && $x['end_filed_on'] === '') $add('unknown', $n . 'の解任の届出', '解任の届出の日が入っていません（' . $x['name'] . '）', '', 'edit', $e('mgr', (int)$x['id']));
    }
    foreach (array('bouka' => 'mgr', 'zentai' => 'tou') as $k => $gk) {
        $p = bk_plans($id, $k)[0] ?? null; $n = bk_plan_kinds()[$k];
        if (!$p) { if ($g[$gk][0] === 'yes') $add('over', '消防計画', $n . 'の記録がありません', '', 'edit', $e('plan', 0, array('kind' => $k))); }
        elseif ($p['filed_on'] === '') $add('near', '消防計画の届出', $n . '（' . $p['made_on'] . ' 作成）の届出の日が入っていません', '', 'edit', $e('plan', (int)$p['id']));
    }
    if ($c = bk_changed($b)) $add('near', '消防計画の見直し', '計画を作ったあとで変わったこと：' . implode('・', array_keys($c)) . '。変更の届出が要るかを確かめてください', '', 'b', array('id' => $id));
    [$fa, $fz, $fl] = bk_fy($t);
    if ($g['drill'][0] === 'yes') { $n = bk_drill_count($id, $fa, $fz); if ($n[0] < 2 || $n[1] < 2) $add(bk_days($t, $fz) <= 90 ? 'near' : 'gray', '年2回の訓練', $fl . '：消火 ' . $n[0] . ' 回・避難 ' . $n[1] . ' 回', $fz, 'drills', array('b' => $id)); }
    foreach (bk_drills($id, "d.done_on = ''") as $d) { [$c, $w] = bk_drill_state($d, $g['drill'][0] === 'yes'); if (in_array($c, array('over', 'near', 'unknown'), true)) $add($c, bk_drill_types()[$d['kind']], $w . ($d['k_other'] !== '' ? '（' . $d['k_other'] . '）' : ''), $d['plan_on'], 'edit', $e('drill', (int)$d['id'])); }
    if ($b['eq'] === 'yes') {
        foreach (array('kiki' => 6, 'sougou' => 12) as $k => $mo) {
            if ($k === 'sougou' && $b['eq_sougou'] === 'no') continue; $n = $k === 'kiki' ? '機器点検' : '総合点検';
            if ($k === 'sougou' && $b['eq_sougou'] === '') { $add('unknown', $n, '総合点検の対象の設備があるかが、未確認です', '', 'b_edit', array('id' => $id)); continue; }
            $l = bk_insps($id, $k)[0] ?? null; $l ? $add(bk_lv($d = bk_add_months($l['done_on'], $mo)), $n, '前回 ' . $l['done_on'], $d, 'insps', array('b' => $id)) : $add('unknown', $n, 'まだ記録がありません', '', 'edit', $e('insp', 0, array('kind' => $k)));
        }
        $mo = bk_report_months($b['use_code']); $r = array_filter(array_merge(bk_insps($id, 'kiki'), bk_insps($id, 'sougou')), fn($x) => $x['reported_on'] !== ''); $last = $r ? max(array_column($r, 'reported_on')) : '';
        if (!$mo) $add('unknown', '設備の点検の報告', '用途の区分が未確認なので、1年に1回か3年に1回かを出せません', '', 'b_edit', array('id' => $id));
        elseif ($last === '') $add('unknown', '設備の点検の報告', '消防署に報告した日の記録がありません（' . ($mo === 12 ? '1年' : '3年') . 'に1回）', '', 'insps', array('b' => $id));
        else $add(bk_lv($d = bk_add_months($last, $mo)), '設備の点検の報告', '前回 ' . $last . '（' . ($mo === 12 ? '1年' : '3年') . 'に1回）', $d, 'insps', array('b' => $id));
    } elseif ($b['eq'] === '') $add('unknown', '消防用設備等', 'あるか無いかが未確認です', '', 'b_edit', array('id' => $id));
    if ($g['tai'][0] === 'yes') {
        $l = bk_insps($id, 'tai')[0] ?? null;
        if (!$l) $add('unknown', '防火対象物点検', 'まだ記録がありません（1年に1回）', '', 'edit', $e('insp', 0, array('kind' => 'tai')));
        else { $add(bk_lv($d = bk_add_months($l['done_on'], 12)), '防火対象物点検', '前回 ' . $l['done_on'], $d, 'insps', array('b' => $id)); if ($l['reported_on'] === '') $add('near', '防火対象物点検の報告', $l['done_on'] . ' の点検の、報告した日が入っていません', '', 'edit', $e('insp', (int)$l['id'])); }
    }
    foreach (array('mgr' => '防火管理者', 'tou' => '統括防火管理者', 'tai' => '防火対象物点検') as $k => $n) if ($g[$k][0] === 'unknown') $add('unknown', $n . 'が要るか', $g[$k][2], '', 'b_edit', array('id' => $id));
    if ($b['check_alert'] !== '' && (int)$b['check_alert'] > 0) { $l = (string)(bk_one('SELECT MAX(on_date) d FROM checks WHERE b_id = ?', array($id))['d'] ?? ''); if ($l === '') $add('unknown', '日常の確認', 'まだ記録がありません', '', 'check', array('b' => $id)); elseif (($n = bk_days($l, $t)) >= (int)$b['check_alert']) $add('near', '日常の確認', '最後の記録から ' . $n . ' 日たっています（' . $l . '）', '', 'check', array('b' => $id)); }
    foreach (bk_finds($id, true) as $f) { [$c, $w] = bk_find_state($f); if ($c !== 'draft') $add($c === 'notfixed' ? 'near' : $c, '指摘', trim($f['place'] . ' ' . mb_strimwidth(str_replace(array("\r", "\n"), ' ', $f['what']), 0, 60, '…')) . '：' . $w, $f['plan_on'], 'edit', $e('find', (int)$f['id'])); }
    $r = array('over' => 0, 'near' => 1, 'unknown' => 2, 'gray' => 3, 'ok' => 4); $i = 0; $o = array_map(function ($x) use (&$i) { $x[] = $i++; return $x; }, $o);
    usort($o, fn($x, $y) => array($r[$x[0]], $x[3] === '' ? '9' : $x[3], $x[6]) <=> array($r[$y[0]], $y[3] === '' ? '9' : $y[3], $y[6])); return $o;
}
function bk_due_word(string $s): string { return array('over' => '過ぎた・無い', 'near' => '近い・まだ', 'unknown' => '未確認', 'gray' => '今年の分', 'ok' => '先')[$s]; }

/* ================= 日常の確認 ================= */
function bk_items(int $b, bool $all = false): array { return bk_all('SELECT * FROM items WHERE b_id = ?' . ($all ? '' : " AND off_on = ''") . " ORDER BY CASE freq WHEN 'day' THEN 0 WHEN 'week' THEN 1 ELSE 2 END, id", array($b)); }
function bk_add_items(int $b): void { foreach (bk_default_items() as [$n, $f]) bk_insert('items', array('b_id' => $b, 'name' => $n, 'freq' => $f)); }
/** 項目ごとの、いちばん新しい「見た日」（見られない、は数えない）。 */
function bk_item_last(int $b): array { $o = array(); foreach (bk_all('SELECT on_date, marks FROM checks WHERE b_id = ? AND on_date >= ? ORDER BY on_date', array($b, bk_add_days(bk_today(), -70))) as $c) foreach (bk_json($c['marks']) as $i => $m) if ($m[0] !== 'na') $o[(int)$i] = $c['on_date']; return $o; }
/** 送られた印を読む。押していない項目は入れない（未確認のまま）。[marks, エラー] */
function bk_read_marks(array $items, $mk, $nt): array
{
    $o = array(); $err = '';
    foreach ($items as $i) {
        $k = (int)$i['id']; $m = is_array($mk) && is_string($mk[$k] ?? null) ? $mk[$k] : ''; $t = is_array($nt) && is_string($nt[$k] ?? null) ? mb_substr(trim(mb_scrub($nt[$k], 'UTF-8')), 0, 300) : '';
        if (!isset(bk_marks()[$m])) { if ($t !== '' && $err === '') $err = '「' . $i['name'] . '」に書いた言葉がありますが、印が付いていません。'; continue; }
        if ($m === 'ng' && $t === '' && $err === '') $err = '「' . $i['name'] . '」が「気になる」のときは、見つけたことを書いてください。';
        $o[$k] = array($m, $t, $i['name']);
    }
    return array($o, $err);
}
/** 「気になる」を、指摘に足す。同じ確認の同じ項目は1件だけ。 */
function bk_marks_to_finds(int $b, int $check, string $on, array $marks): int
{
    $n = 0;
    foreach ($marks as $i => $m) {
        if ($m[0] !== 'ng') continue; $f = bk_one("SELECT * FROM finds WHERE src = 'check' AND src_id = ? AND src_item = ?", array($check, (int)$i));
        if (!$f) { bk_insert('finds', array('b_id' => $b, 'src' => 'check', 'src_id' => $check, 'src_item' => (int)$i, 'found_on' => $on, 'place' => mb_substr($m[2], 0, 100), 'what' => $m[1])); $n++; }
        elseif (bk_find_open($f) && $f['what'] !== $m[1]) bk_update('finds', (int)$f['id'], array('what' => $m[1]));
    }
    return $n;
}
/** 月の表。[項目 [id=>[名前, 頻度]], 日 [日=>[項目=>印]], 日 [日=>[した人]]]。同じ日に何回かあれば、気になる→異常なし→見られない の順に強い。 */
function bk_month(int $b, string $ym): array
{
    $it = array(); foreach (bk_items($b, true) as $i) $it[(int)$i['id']] = array($i['name'], $i['freq'], $i['off_on']); $d = array(); $who = array(); $r = array('ng' => 3, 'ok' => 2, 'na' => 1);
    foreach (bk_all('SELECT * FROM checks WHERE b_id = ? AND substr(on_date, 1, 7) = ? ORDER BY on_date, id', array($b, $ym)) as $c) { $x = (int)substr($c['on_date'], 8, 2); $who[$x][$c['person']] = 1; foreach (bk_json($c['marks']) as $i => $m) if ($r[$m[0]] > ($r[$d[$x][(int)$i] ?? ''] ?? 0)) $d[$x][(int)$i] = $m[0]; }
    $used = array(); foreach ($d as $x) $used += $x; foreach ($it as $i => $x) if ($x[2] !== '' && !isset($used[$i])) unset($it[$i]);
    return array($it, $d, array_map('array_keys', $who));
}
function bk_sym(string $m): string { return array('ok' => '○', 'ng' => '×', 'na' => '－')[$m] ?? ''; }

/* ================= 記録の綴り（防火管理維持台帳の並び） ================= */
/** 規則 第4条の2の4第2項の並びの目次。[号, 名前, 件数, 言葉, 画面, 引数]。0件は「記録なし」と書き、足りているかは判定しない。 */
function bk_binder(array $b, string $from, string $to): array
{
    $id = (int)$b['id']; $fc = fn(string $o, string $sql) => bk_count("SELECT COUNT(DISTINCT x.id) FROM $sql", array($id)); $q = array('b' => $id); $o = array();
    $has = fn(string $tb, string $ow, string $w) => bk_count("SELECT COUNT(DISTINCT x.id) FROM $tb x JOIN files f ON f.owner = '$ow' AND f.owner_id = x.id WHERE x.b_id = ? AND ($w)", array($id));
    $doc = fn(string $k) => bk_count("SELECT COUNT(DISTINCT x.id) FROM docs x JOIN files f ON f.owner = 'doc' AND f.owner_id = x.id WHERE x.b_id = ? AND x.kind = ?", array($id, $k));
    $o[] = array('1', '甲種防火管理再講習の修了証の写し', $has('mgrs', 'mgr', "x.course = 'sai'"), 'ファイルの付いた記録', 'b', array('id' => $id));
    $o[] = array('1の2', '選任・消防計画などの届出の写し', $has('mgrs', 'mgr', '1=1') + $has('plans', 'plan', '1=1') + $doc('soshiki'), 'ファイルの付いた記録', 'b', array('id' => $id));
    $o[] = array('2', '防火対象物点検の報告書の写し', $has('insps', 'insp', "x.kind = 'tai'"), 'ファイルの付いた記録', 'insps', $q);
    $o[] = array('3・4', '特例認定の申請書の写しと通知', $doc('tokurei'), '書類', 'docs', $q); $o[] = array('5', '消防用設備等の設置届の写し', $doc('secchi'), '書類', 'docs', $q); $o[] = array('6', '検査済証', $doc('kensa'), '書類', 'docs', $q);
    $o[] = array('7', '消防用設備等の点検結果報告書の写し', $has('insps', 'insp', "x.kind IN ('kiki', 'sougou')"), 'ファイルの付いた記録', 'insps', $q);
    $n = fn(string $k) => bk_count('SELECT COUNT(*) FROM notes WHERE b_id = ? AND kind = ? AND on_date BETWEEN ? AND ?', array($id, $k, $from, $to)); $yr = 'この1年の記録';
    $o[] = array('8イ', '火災予防の自主検査（日常の確認）', bk_count('SELECT COUNT(DISTINCT on_date) FROM checks WHERE b_id = ? AND on_date BETWEEN ? AND ?', array($id, $from, $to)), 'この1年の、記録のある日', 'month', $q);
    $o[] = array('8ロ', '消防用設備等の点検と整備', bk_count("SELECT COUNT(*) FROM insps WHERE b_id = ? AND kind IN ('kiki', 'sougou') AND done_on BETWEEN ? AND ?", array($id, $from, $to)) + $n('seibi'), $yr, 'insps', $q);
    $o[] = array('8ハ', '避難施設の維持管理', $n('hinan'), $yr . '（日常の確認のほか）', 'notes', $q); $o[] = array('8ニ', '防火上の構造の維持管理', $n('kouzou'), $yr . '（日常の確認のほか）', 'notes', $q); $o[] = array('8ホ', '定員・収容人員の適正化', $n('teiin'), $yr, 'notes', $q);
    $dr = fn(string $k) => bk_count("SELECT COUNT(*) FROM drills WHERE b_id = ? AND kind = ? AND status = '' AND done_on BETWEEN ? AND ?", array($id, $k, $from, $to));
    $o[] = array('8ヘ', '防火管理上必要な教育', $dr('edu'), $yr, 'drills', $q); $o[] = array('8ト', '消火・通報・避難などの訓練', $dr('drill'), $yr, 'drills', $q); $o[] = array('8チ', '工事中の立会い・火気の監督', $n('kouji'), $yr, 'notes', $q); $o[] = array('8リ', '大きな地震の訓練・教育（決まった地域の決まった施設）', $n('jishin'), $yr, 'notes', $q);
    $o[] = array('9', '設備の工事・整備などの経過', bk_count("SELECT COUNT(*) FROM notes WHERE b_id = ? AND kind = 'seibi'", array($id)), '記録', 'notes', $q);
    return $o;
}

/* ================= 画面の共通部品 ================= */
function bk_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    $robots = !BK_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(BK_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#6d2c16;--ink:#1b2329;--mut:#55626c;--line:#e6dcd7;--paper:#faf8f7;--soft:#f8ece6}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #ccd7de}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px;white-space:nowrap}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.leak,.lv.trouble,.lv.notfixed,.lv.ng{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.draft,.lv.unknown,.lv.hold{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.fixed{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=time],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#f6ece7;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d,.nw{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#fbf3ef;border:1px solid #e3c4b7;color:#6d2c16;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . '.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}.photos figure{margin:0;background:#f5f7f8;border:1px solid var(--line);border-radius:10px;padding:6px}.photos img{width:100%;height:130px;object-fit:cover;border-radius:6px;display:block}.photos figcaption{font-size:12.5px;color:var(--mut);margin-top:4px;word-break:break-all}.photos .pdf{display:flex;align-items:center;justify-content:center;height:130px;background:#fff;border:1px dashed var(--line);border-radius:6px;font-weight:900;color:var(--bd);text-decoration:none}'
       . 'details.box{background:#f8fafb;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}.scroll-x>table.stack{min-width:0}.stack,.stack tbody,.stack tr,.stack td{display:block}.stack tr:first-child{display:none}.stack tr{border-bottom:1px solid var(--line);padding:8px 0}.stack td{border:0;padding:3px 0}}'
       . '@media print{header.top,.noprint,footer,.demo,.owner-bar{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . 'table.mon th.n,table.mon td.n{text-align:center;padding:6px 3px;min-width:24px}@media(max-width:760px){.lv{white-space:normal}table.stack td[data-l]::before{content:attr(data-l);display:block;font-size:12px;color:var(--mut)}}.it{border-top:1px solid var(--line);padding:10px 0}.it b{display:block;margin-bottom:6px}.seg{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px}.seg label{position:relative;display:block}.seg input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}.seg span{display:block;text-align:center;border:2px solid var(--line);border-radius:11px;padding:10px 2px;font-size:14px;font-weight:800;background:#fff;color:var(--mut)}.seg input:focus-visible+span{outline:3px solid #7ba3b5}.seg input:checked+span{border-color:#8a949b;background:#eef0f2;color:var(--ink)}.seg input[value=ok]:checked+span{border-color:#2f8a4a;background:#e7f5ea;color:#1c5e2c}.seg input[value=ng]:checked+span{border-color:#c03b3b;background:#fdeaea;color:#a11d1d}.seg input[value=na]:checked+span{border-color:#c79a2a;background:#fff4d6;color:#7a5200}.it textarea{min-height:56px;margin-top:8px}@media(max-width:760px){.seg span{font-size:13px;padding:11px 0;letter-spacing:-.02em;white-space:nowrap}.save{position:sticky;bottom:0;background:#fff;padding:10px 0;margin:0;border-top:1px solid var(--line)}.save .btn{width:100%}}'
       . '</style></head><body>';
}
function bk_top(string $on = ''): void
{
    $s = bk_site_id(); $tabs = $s ? array('' => 'ホーム', 'check' => '日常の確認', 'drills' => '訓練', 'finds' => '指摘', 'insps' => '点検の報告', 'b' => '建物の記録') : array('' => 'ホーム', 'bs' => '建物', 'check' => '日常の確認', 'drills' => '訓練', 'insps' => '点検の報告', 'finds' => '指摘', 'due' => '期限');
    $q = fn(string $p) => $s && in_array($p, array('check', 'b'), true) ? array($p === 'b' ? 'id' : 'b' => $s) : array();
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(bk_u()) . '"><img src="kbouka-mascot.png" width="32" height="36" alt="Kurage"><span>' . BK_NAME . '<small>' . h($s ? (bk_get('bs', $s)['name'] ?? '') . '・建物の担当' : BK_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ((string)$p === $on ? 'on' : '') . '" href="' . h(bk_u((string)$p, $q((string)$p))) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (BK_DEMO) echo '<div class="demo bar" style="justify-content:space-between"><span>これはデモです。入っている会社・建物・人は、すべて架空の見本です。あなた専用で、ほかの人には見えません。2日たつと消えます。実在の方の情報は入れないでください。</span><form method="post" action="' . h(bk_u('role')) . '">' . bk_csrf() . '<button class="btn gray sm" name="role" value="' . ($s ? 'office' : 'site') . '">' . ($s ? '消防設備会社の画面に戻す' : '建物の担当の画面にする') . '</button></form></div>';
}
/** 画面と印刷の下に必ず出す断り。 */
function bk_disclaimer(): string { return 'この台帳は、入れた人の書いたとおりに残す記録です。目安は、入れた情報から決まりの数字に当てはめただけのもので、法令に適合していることの判定や証明ではありません。防火管理者を定め、消防計画を作って届け出る責任は、建物の側にあります。'; }
function bk_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">' . h(bk_disclaimer()) . (bk_in() ? '迷うときの確かめ先は <a href="' . h(bk_u('rules')) . '">決まりと出どころ</a> に載せています。' : '') . '</p></div><footer>' . BK_NAME;
    if (bk_in()) echo '　<a href="' . h(bk_u('rules')) . '">決まりと出どころ</a>'; if (bk_office()) echo '　<a href="' . h(bk_u('settings')) . '">設定・CSV</a>';
    if (!BK_DEMO && bk_in()) echo '　<a href="' . h(bk_u('logout')) . '">ログアウト</a>';
    if (BK_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kbouka-demo-foot">製品の説明を見る</a></p>';
    echo '</footer><script>document.querySelectorAll("form[method=post]").forEach(function(f){f.addEventListener("submit",function(e){if(e.defaultPrevented)return;if(f.dataset.sent){e.preventDefault();return}f.dataset.sent=1})});addEventListener("pageshow",function(){document.querySelectorAll("form[data-sent]").forEach(function(f){delete f.dataset.sent})})</script></body></html>';
}
function bk_404(string $why = '見つかりません', int $code = 404): void { http_response_code($code); bk_head($why . '｜' . BK_NAME); bk_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(bk_u()) . '">はじめの画面へ</a></div>'; bk_foot(); }
function bk_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . nl2br(h($err)) . '</div>' : ''); }
function bk_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function bk_flash(?string $s = null): string { if ($s !== null) { $_SESSION['bk_flash'] = $s; return ''; } $m = (string)($_SESSION['bk_flash'] ?? ''); unset($_SESSION['bk_flash']); return $m; }
function bk_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        if (!empty($f['g'])) $o .= '<h3 class="g" data-g="' . h($k) . '">' . h($f['g']) . '</h3>';
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : ''); $help = !empty($f['help']) ? '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>' : '';
        if ($t === 'check') { $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . $help . '</div>'; continue; }
        $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || $t === 'ref') { $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($f['o'] ?? array('' => '（なし）') as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>'; }
        elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '" placeholder="' . h($f['ph'] ?? ($t === 'date' ? '2026-04-01' : '')) . '"' . ($t === 'num' || $t === 'cnt' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        $o .= $help . '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。戻り値は [値, エラー]。読めない値は、黙って空にしない。 */
function bk_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $in = $src[$k] ?? ''; $in = is_scalar($in) ? (string)$in : '';
        if ($t === 'check') { $v[$k] = $in !== '' && $in !== '0' ? 1 : 0; continue; }
        $raw = trim(mb_scrub($in, 'UTF-8')); $e = '';
        if (!empty($f['req']) && $raw === '') $e = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        if ($t === 'date' && $raw !== '') { $d = bk_date($raw); if ($d === '') $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、暦に無いか読めない日付です。2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if (($t === 'cnt' || $t === 'num') && $raw !== '') { $x = bk_cnt($raw, $t === 'num'); if ($x === null) $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、読めない数です。'; $raw = $x ?? $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) { $e = $f['l'] . 'の値が選ぶ欄にありません。'; $raw = ''; }
        if ($e !== '' && $err === '') $err = $e;
        $v[$k] = mb_substr((string)$raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
function bk_h1(string $t, string $btn = ''): string { return '<div class="bar" style="justify-content:space-between"><h1>' . h($t) . '</h1><div class="bar noprint">' . $btn . '</div></div>'; }
function bk_a(string $label, string $p, array $q = array(), string $cls = 'btn ghost sm'): string { return '<a class="' . $cls . '" href="' . h(bk_u($p, $q)) . '">' . h($label) . '</a>'; }
/** $stack=true は、スマホで1行ずつ縦に並べる（押す所が画面の外に出ないように）。 */
function bk_table(array $head, array $rows, string $empty, bool $stack = false): string
{
    if (!$rows) return '<p class="mut">' . h($empty) . '</p>';
    $o = '<div class="scroll-x"><table' . ($stack ? ' class="stack"' : '') . '><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach (array_values($r) as $i => $c) $o .= '<td' . ($stack && $i && ($head[$i] ?? '') !== '' ? ' data-l="' . h($head[$i]) . '"' : '') . '>' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</table></div>';
}
function bk_files(string $owner, int $id, bool $pub = false): array { return bk_all('SELECT * FROM files WHERE owner = ? AND owner_id = ?' . ($pub ? ' AND pub = 1' : '') . ' ORDER BY id', array($owner, $id)); }
/** 写真を読み直して書き出す。スマホの写真に入っている撮影の場所（GPS）などの情報は、ここで落ちる。長い辺は 1600px まで。戻り値はエラーの言葉。 */
function bk_photo_write(string $src, string $mime, string $dst): string
{
    $s = @getimagesize($src); if (!$s || $s[0] < 1 || $s[1] < 1) return '写真を読めませんでした。';
    if ($s[0] * $s[1] > 50000000) return '写真の画素数が大きすぎます（5,000万画素まで）。';
    @ini_set('memory_limit', '512M'); $im = $mime === 'image/png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src); if (!$im) return '写真を読めませんでした。';
    $o = 1; if ($mime === 'image/jpeg' && function_exists('exif_read_data')) $o = (int)((@exif_read_data($src) ?: array())['Orientation'] ?? 1);
    $k = min(1, 1600 / max($s[0], $s[1])); $w = max(1, (int)round($s[0] * $k)); $h = max(1, (int)round($s[1] * $k));
    $n = imagecreatetruecolor($w, $h); imagefill($n, 0, 0, imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $im, 0, 0, 0, 0, $w, $h, $s[0], $s[1]); imagedestroy($im);
    $deg = array(3 => 180, 6 => -90, 8 => 90)[$o] ?? 0; if ($deg) { $r = imagerotate($n, $deg, 0); if ($r) $n = $r; }
    return imagejpeg($n, $dst, 82) ? '' : '写真を置けませんでした。';
}
/** アップロードされたファイルを置く。写真は JPEG に書き直す。戻り値はエラーの言葉（'' なら置けた・送られていない）。 */
function bk_save_file(string $owner, int $id, array $f, string $caption = '', int $pub = 0): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return 'ファイルを受け取れませんでした（大きすぎる可能性があります）。';
    $max = (BK_DEMO ? 3 : (int)BK_FILE_MAX_MB) * 1024 * 1024; if ($f['size'] > $max) return 'ファイルは ' . ($max / 1048576) . 'MB までです。';
    $w = bk_private($caption); if ($w !== '') return '写真の説明に、人に見せないほうがよい言葉（' . $w . '）があります。写真は置いていません。';
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8); $dir = bk_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $mime = str_starts_with($head, "\xFF\xD8\xFF") ? 'image/jpeg' : ($head === "\x89PNG\r\n\x1A\n" ? 'image/png' : (str_starts_with($head, '%PDF-') ? 'application/pdf' : ''));
    if ($mime === '') return 'ファイルは PDF・JPEG・PNG を選んでください。';
    $name = bin2hex(random_bytes(12)) . ($mime === 'application/pdf' ? '.pdf' : '.jpg');
    if ($mime === 'application/pdf') { if (!copy($f['tmp_name'], $dir . '/' . $name)) return 'ファイルを置けませんでした。'; }
    else { $e = bk_photo_write($f['tmp_name'], $mime, $dir . '/' . $name); if ($e !== '') return $e; $mime = 'image/jpeg'; }
    bk_insert('files', array('owner' => $owner, 'owner_id' => $id, 'name' => mb_substr(basename((string)$f['name']), 0, 120), 'path' => $name, 'mime' => $mime, 'size' => (int)filesize($dir . '/' . $name), 'caption' => mb_substr(trim(mb_scrub($caption, 'UTF-8')), 0, 120), 'pub' => $pub, 'b_id' => bk_owner_b($owner, $id)));
    return '';
}
/** 複数のファイル（name="photo[]"）をまとめて置く。 */
function bk_save_files(string $owner, int $id, array $files, string $cap, int $pub): string
{
    if (!isset($files['name']) || !is_array($files['name'])) return ''; $errs = array();
    foreach (array_keys($files['name']) as $i) { $e = bk_save_file($owner, $id, array('name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]), $cap, $pub); if ($e !== '') $errs[] = $e; }
    return implode(' ', array_unique($errs));
}
function bk_delete_files(string $owner, int $id): void { foreach (bk_files($owner, $id) as $f) @unlink(bk_dir() . '/files/' . basename((string)$f['path'])); bk_exec('DELETE FROM files WHERE owner = ? AND owner_id = ?', array($owner, $id)); }
/** 送る前に、スマホの中で写真を小さくする（電波の弱い所でも送れるように）。できない端末では、そのまま送る。 */
function bk_shrink_js(): string
{
    return '<script>document.querySelectorAll("input[type=file][data-shrink]").forEach(function(el){el.addEventListener("change",async function(){if(el.dataset.busy||!window.createImageBitmap||!window.DataTransfer)return;var f=el.closest("form"),bs=f.querySelectorAll("button"),n=el.parentNode.querySelector(".shr");el.dataset.busy=1;bs.forEach(function(b){b.disabled=true});n.textContent="写真を準備しています…";try{var dt=new DataTransfer();for(var x of el.files){if(!/^image\/(jpeg|png)$/.test(x.type)){dt.items.add(x);continue}try{var b=await createImageBitmap(x,{imageOrientation:"from-image"}),k=Math.min(1,1600/Math.max(b.width,b.height)),c=document.createElement("canvas");c.width=Math.round(b.width*k);c.height=Math.round(b.height*k);var g=c.getContext("2d");g.fillStyle="#fff";g.fillRect(0,0,c.width,c.height);g.drawImage(b,0,0,c.width,c.height);var y=await new Promise(function(r){c.toBlob(r,"image/jpeg",0.82)});dt.items.add(y?new File([y],x.name.replace(/\.\w+$/,"")+".jpg",{type:"image/jpeg"}):x)}catch(e){dt.items.add(x)}}el.files=dt.files}catch(e){}n.textContent=el.files.length+" 枚";bs.forEach(function(b){b.disabled=false});delete el.dataset.busy})})</script>';
}
function bk_u_(string $x): string { return $x !== '' ? h($x) : bk_tag('unknown', '未確認'); }
function bk_dl(array $a): string { $o = '<dl class="meta">'; foreach ($a as $k => $v) $o .= '<dt>' . h($k) . '</dt><dd>' . $v . '</dd>'; return $o . '</dl>'; }
function bk_card(string $title, string $body): string { return '<div class="card">' . ($title !== '' ? '<h2>' . h($title) . '</h2>' : '') . $body . '</div>'; }
function bk_link(string $label, string $p, array $q = array()): string { return '<a href="' . h(bk_u($p, $q)) . '"><b>' . h($label) . '</b></a>'; }
function bk_begin(string $title, string $tab, string $btn = '', string $lead = '', string $err = ''): void { bk_head($title . '｜' . BK_NAME); bk_top($tab); echo bk_msgs(bk_flash(), $err) . $lead . bk_h1($title, $btn); }
/** 新しく入れる。同じ画面から2回送られていたら、1回目の id を返す。 */
function bk_add(string $table, array $v): int
{
    return bk_tx(function () use ($table, $v) { $o = bk_once_id($table); if ($o) { bk_flash('この記録は、もう保存されています。'); return $o; } $id = bk_insert($table, $v + array('once' => bk_once())); bk_flash('保存しました。'); return $id; });
}
function bk_stat(string $p, array $q, int $n, string $l, bool $ng): string { return '<a class="stat" href="' . h(bk_u($p, $q)) . '"><b' . ($ng && $n ? ' class="ng"' : '') . '>' . $n . '</b><span>' . h($l) . '</span></a>'; }
/** ファイルの持ち主の記録がある建物。 */
function bk_owner_b(string $owner, int $id): int { $t = (BK_CHILD + array('doc' => 'docs', 'check' => 'checks'))[$owner] ?? ''; return $t !== '' ? (int)(bk_get($t, $id)['b_id'] ?? 0) : 0; }
function bk_files_block(string $owner, int $id): string
{
    $fs = bk_files($owner, $id); if (!$fs) return '<p class="mut">まだありません。</p>'; $o = '<div class="photos">';
    foreach ($fs as $f) {
        $u = h(bk_u('file', array('id' => $f['id']))); $n = h($f['caption'] !== '' ? $f['caption'] : ($f['mime'] === 'application/pdf' ? $f['name'] : '写真 ' . $f['id']));
        $o .= '<figure><a ' . ($f['mime'] === 'application/pdf' ? 'class="pdf" ' : '') . 'href="' . $u . '" target="_blank" rel="noopener">' . ($f['mime'] === 'application/pdf' ? 'PDF' : '<img src="' . $u . '" alt="' . $n . '" loading="lazy">') . '</a><figcaption>' . $n . ((int)$f['pub'] ? '<br>' . bk_tag('ok', '月の報告に載せる') : '') . '</figcaption>';
        if (bk_office()) $o .= '<form method="post" class="bar" action="' . h(bk_u('file_edit', array('id' => $f['id']))) . '">' . bk_csrf() . ($f['mime'] === 'image/jpeg' && in_array($owner, array('find', 'drill'), true) ? '<button class="btn gray sm" name="pub" value="' . ((int)$f['pub'] ? 0 : 1) . '">' . ((int)$f['pub'] ? '載せない' : '報告に載せる') . '</button>' : '') . '<button class="btn gray sm" name="del" value="1" onclick="return confirm(\'このファイルを消します。元に戻せません。\')">消す</button></form>';
        $o .= '</figure>';
    }
    return $o . '</div>';
}
function bk_upload_form(string $owner, int $id, string $ph): string { return '<form method="post" enctype="multipart/form-data" action="' . h(bk_u('upload', array('owner' => $owner, 'id' => $id))) . '">' . bk_csrf() . '<div class="bar" style="margin-top:10px"><input type="file" name="photo[]" multiple accept="image/jpeg,image/png,application/pdf" data-shrink aria-label="ファイル" style="max-width:330px"><span class="mut shr"></span><input type="text" name="caption" aria-label="説明" placeholder="' . h($ph) . '" style="max-width:220px"><button class="btn sm">足す</button></div></form>'; }
function bk_sel(string $name, array $o, string $cur, bool $auto = false): string { $s = '<select name="' . h($name) . '" aria-label="' . h($name) . '"' . ($auto ? ' onchange="this.form.submit()"' : '') . '>'; foreach ($o as $k => $l) $s .= '<option value="' . h($k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . h($l) . '</option>'; return $s . '</select>'; }
/** 建物を選ぶ欄（事務だけ）。 */
function bk_b_filter(string $p, int $b, array $more = array()): string
{
    if (!bk_office()) return ''; $o = array('' => '全部の建物'); foreach (bk_bs() as $x) $o[$x['id']] = $x['name']; $h = ''; foreach ($more as $k => $v) $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return '<form class="bar noprint" style="margin-bottom:10px"><input type="hidden" name="p" value="' . h($p) . '">' . $h . bk_sel('b', $o, $b ? (string)$b : '', true) . '<noscript><button class="btn gray sm">選ぶ</button></noscript></form>';
}
function bk_blink(array $r): string { return bk_link($r['bname'] ?? $r['name'], 'b', array('id' => $r['b_id'] ?? $r['id'])); }
function bk_due_table(array $rows, bool $who): string
{
    return bk_table(array_merge($who ? array('建物') : array(), array('状態', 'こと', '中身', '日')), array_map(function ($x) use ($who) { [$b, $d] = $x; return array_merge($who ? array(bk_blink($b)) : array(), array(bk_tag($d[0], bk_due_word($d[0])), bk_link($d[1], $d[4], $d[5]), h($d[2]), '<span class="nw">' . h($d[3]) . '</span>')); }, $rows), '知らせることはありません（入っている記録の範囲で）。', true);
}

/* ================= 入口 ================= */
/** 建物の担当が開ける画面。ここに無い画面は、サーバー側で断る。中の記録も、自分の建物のものしか開けない（bk_b・bk_rec）。 */
function bk_site_pages(): array { return array('', 'b', 'edit', 'check', 'check_edit', 'month', 'drills', 'insps', 'finds', 'notes', 'docs', 'file', 'upload', 'print', 'rules', 'role'); }
if (PHP_SAPI !== 'cli' || getenv('BK_WEB_TEST')) {
    if (($_GET['api'] ?? '') === 'mcp') { bk_api_mcp(); exit; }
    bk_session_start();
    $p = bk_get_s('p'); $id = bk_get_i('id');
    if ($p === 'logout') { $_SESSION = array(); session_regenerate_id(true); bk_go(bk_u()); exit; }
    if ($p === 'login' || !bk_in()) { bk_page_login(); exit; }
    if (bk_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { bk_404('送ったファイルが大きすぎて、受け取れませんでした。枚数を減らして、もう一度送ってください（記録は保存されていません）', 413); exit; }
    if (bk_post() && !bk_csrf_ok()) { bk_404('画面が古くなっています。前の画面を開き直して、もう一度送ってください', 400); exit; }
    $pages = array('' => 'home'); foreach (array('bs', 'b', 'b_edit', 'b_end', 'entry', 'edit', 'check', 'check_edit', 'month', 'items', 'drills', 'insps', 'finds', 'notes', 'docs', 'due', 'reports', 'report', 'import', 'csv', 'print', 'file', 'file_edit', 'upload', 'settings', 'rules', 'role') as $x) $pages[$x] = $x;
    if (!isset($pages[$p]) || ($p === 'role' && !BK_DEMO)) bk_404();
    elseif (!bk_office() && !in_array($p, bk_site_pages(), true)) bk_404('この画面は、事務の合言葉で入ったときだけ開けます', 403);
    else ('bk_page_' . $pages[$p])($id);
    exit;
}

function bk_page_role(): void { if (bk_post()) $_SESSION['bk_demo_site'] = ($_POST['role'] ?? '') === 'site' ? (int)(bk_one("SELECT id FROM bs WHERE pass_hash <> '' ORDER BY id LIMIT 1")['id'] ?? 0) : 0; bk_go(bk_u()); }
function bk_page_login(): void
{
    $err = ''; $no = bk_post_s('no', 10); $no = (string)(bk_int($no) ?? '');
    if (bk_post() && !BK_DEMO) {
        $pw = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
        if (!bk_gate('login_fail.json')) { http_response_code(429); $err = '合言葉の間違いが続いたため、しばらく止めています。10分ほどたってから入ってください。'; }
        elseif ($no === '' && BK_PASS !== '' && hash_equals((string)BK_PASS, $pw)) { bk_gate_ok('login_fail.json'); session_regenerate_id(true); $_SESSION = array('bk_in' => bk_fp('office', (string)BK_PASS)); bk_go(bk_u()); return; }
        elseif ($no !== '' && ($b = bk_get('bs', (int)$no)) && $b['pass_hash'] !== '' && $b['end_on'] === '' && password_verify($pw, $b['pass_hash'])) { bk_gate_ok('login_fail.json'); session_regenerate_id(true); $_SESSION = array('bk_in' => bk_fp('site' . $b['id'], $b['pass_hash']), 'bk_site' => (int)$b['id']); bk_go(bk_u()); return; }
        else { $err = BK_PASS === '' ? '合言葉（BK_PASS）が設定されていません。kbouka_config.php に書いてください。' : '建物の番号か、合言葉が違います。'; usleep(400000); }
    }
    bk_head('ログイン｜' . BK_NAME); bk_top('login');
    echo '<div class="card" style="max-width:460px;margin:30px auto"><h1>ログイン</h1>' . bk_msgs('', $err) . '<form method="post" action="' . h(bk_u('login')) . '"><label class="f" for="no">建物の番号（建物の担当の方だけ。事務の方は空のまま）</label><input type="text" id="no" name="no" inputmode="numeric" value="' . h($no) . '" autocomplete="username"><label class="f" for="pass">合言葉</label><input type="password" id="pass" name="pass" autocomplete="current-password"><p style="margin-top:12px"><button class="btn">入る</button></p></form></div>';
    bk_foot();
}

/* ----- ホーム ----- */
function bk_page_home(): void
{
    $s = bk_site_id(); $bs = bk_bs(); $rows = array(); foreach ($bs as $b) foreach (bk_dues($b) as $d) $rows[] = array($b, $d);
    $r = array('over' => 0, 'near' => 1, 'unknown' => 2, 'gray' => 3, 'ok' => 4); $c = array_count_values(array_map(fn($x) => $x[1][0], $rows)); $todo = array_values(array_filter($rows, fn($x) => in_array($x[1][0], array('over', 'near'), true))); usort($todo, fn($x, $y) => array($r[$x[1][0]], $x[1][3] === '' ? '9' : $x[1][3]) <=> array($r[$y[1][0]], $y[1][3] === '' ? '9' : $y[1][3]));
    if ($s) {
        $b = $bs[0]; bk_begin($b['name'], '', bk_a('きょうの確認を付ける', 'check', array('b' => $s), 'btn')); $n = bk_count('SELECT COUNT(*) FROM checks WHERE b_id = ? AND on_date = ?', array($s, bk_today()));
        echo bk_card('', '<p>' . ($n ? bk_tag('ok', 'きょうの記録 ' . $n . ' 回') : bk_tag('unknown', 'きょうの記録はまだです')) . '</p><p class="bar">' . bk_a('月の表', 'month', array('b' => $s)) . bk_a('訓練を記録', 'edit', array('t' => 'drill', 'b' => $s)) . bk_a('指摘を足す', 'edit', array('t' => 'find', 'b' => $s)) . bk_a('記録の綴り', 'print', array('f' => 'binder', 'b' => $s)) . '</p>') . bk_card('確かめること', bk_due_table($todo, false));
        if ($c['unknown'] ?? 0) echo bk_card('未確認のこと', bk_due_table(array_values(array_filter($rows, fn($x) => $x[1][0] === 'unknown')), false)); bk_foot(); return;
    }
    bk_begin('きょうの確認', '', bk_a('建物を足す', 'b_edit') . bk_a('月の報告', 'reports'));
    echo '<div class="grid4">' . bk_stat('bs', array(), count($bs), '受け持ちの建物', false) . bk_stat('due', array('f' => 'over'), $c['over'] ?? 0, '過ぎた・記録が無い', true) . bk_stat('due', array('f' => 'near'), $c['near'] ?? 0, '近い・まだ', false) . bk_stat('due', array('f' => 'unknown'), $c['unknown'] ?? 0, '未確認', false) . '</div>';
    if (!$bs) echo '<div class="info">はじめに「建物を足す」で、建物を1つ入れます。用途の区分と収容人員が分からないときは、空のままで進められます。いまの一覧があれば「設定・CSV」から CSV で入れられます。</div>';
    $dr = array_merge(array_map(fn($x) => array('drill', $x['done_on'] ?: $x['plan_on'], '訓練', $x), bk_drills(0, "d.status = 'draft'")), array_map(fn($x) => array('find', $x['found_on'], '指摘', $x), array_values(array_filter(bk_finds(), fn($x) => $x['status'] === 'draft')))); $rd = bk_all("SELECT r.*, b.name bname FROM reports r JOIN bs b ON b.id = r.b_id WHERE r.draft <> ''");
    if ($dr || $rd) { $o = '<ul>'; foreach ($dr as $x) $o .= '<li>' . bk_link($x[1] . ' ' . $x[2] . '：' . $x[3]['bname'], 'edit', array('t' => $x[0], 'id' => $x[3]['id'])) . ' <span class="mut">' . h($x[3]['draft_by']) . '</span></li>'; foreach ($rd as $x) $o .= '<li>' . bk_link($x['ym'] . ' 月の報告のひとこと：' . $x['bname'], 'report', array('b' => $x['b_id'], 'ym' => $x['ym'])) . ' <span class="mut">' . h($x['draft_by']) . '</span></li>'; echo bk_card('AI の下書き（まだ記録になっていません）', $o . '</ul>'); }
    echo bk_card('先に見ること', bk_due_table(array_slice($todo, 0, 20), true) . (count($todo) > 20 ? '<p>' . bk_a('全部見る（' . count($todo) . '件）', 'due') . '</p>' : '')); bk_foot();
}
function bk_page_due(): void
{
    $f = bk_get_s('f'); $o = array('' => '過ぎた・近い・未確認', 'over' => '過ぎた・無い', 'near' => '近い・まだ', 'unknown' => '未確認', 'all' => '先のものも'); $b = bk_get_i('b'); $rows = array();
    foreach (bk_bs() as $x) if (!$b || (int)$x['id'] === $b) foreach (bk_dues($x) as $d) if ($f === 'all' || ($f === '' ? in_array($d[0], array('over', 'near', 'unknown'), true) : $d[0] === $f)) $rows[] = array($x, $d);
    usort($rows, fn($x, $y) => ($x[1][3] === '' ? '9' : $x[1][3]) <=> ($y[1][3] === '' ? '9' : $y[1][3]));
    bk_begin('期限と確かめること', 'due', bk_a('CSV', 'csv', array('t' => 'due')) . bk_a('年間の予定を印刷', 'print', array('f' => 'year'))); echo '<p class="bar noprint">'; foreach ($o as $k => $l) echo bk_a($l, 'due', array('f' => $k) + ($b ? array('b' => $b) : array()), 'btn sm' . ((string)$k === $f ? '' : ' gray')); echo '</p>' . bk_b_filter('due', $b, array('f' => $f)) . bk_card('', bk_due_table($rows, true)); bk_foot();
}

/* ----- 建物 ----- */
function bk_page_bs(): void
{
    $q = bk_get_s('q'); $all = isset($_GET['all']); $bs = array_values(array_filter(bk_bs($all), fn($b) => $q === '' || mb_stripos($b['name'] . $b['client'] . $b['address'], $q) !== false));
    bk_begin('建物', 'bs', bk_a('建物を足す', 'b_edit', array(), 'btn sm') . bk_a('CSV', 'csv', array('t' => 'bs')));
    echo '<form class="bar noprint"><input type="hidden" name="p" value="bs"><input type="search" name="q" value="' . h($q) . '" placeholder="建物・お客様の名前" aria-label="さがす"><button class="btn gray sm">さがす</button>' . bk_a($all ? '受け持ち中だけ' : '終わったものも', 'bs', $all ? array() : array('all' => 1), 'btn gray sm') . '</form>';
    echo bk_card('', bk_table(array('番号', '建物', 'お客様', '用途・収容人員', '防火管理者', '知らせ'), array_map(function ($b) { $m = bk_mgr_now((int)$b['id']); $c = array_count_values(array_column(bk_dues($b), 0)); $g = bk_guide($b)['mgr'];
        return array((string)$b['id'], bk_blink($b) . ($b['end_on'] !== '' ? ' ' . bk_tag('gray', '終わり ' . $b['end_on']) : ''), h($b['client']), bk_u_(bk_uses()[$b['use_code']][0] ?? '') . '<br>' . ($b['cap'] !== '' ? h($b['cap']) . '人' : bk_u_('')), ($m ? h($m['name']) : ($g[0] === 'yes' ? bk_tag('over', '記録なし') : ($g[0] === 'no' ? bk_tag('gray', '当たらない見込み') : bk_tag('unknown', '未確認')))), (($c['over'] ?? 0) ? bk_tag('over', '過ぎた・無い ' . $c['over']) . ' ' : '') . (($c['near'] ?? 0) ? bk_tag('near', '近い・まだ ' . $c['near']) . ' ' : '') . (($c['unknown'] ?? 0) ? bk_tag('unknown', '未確認 ' . $c['unknown']) : '')); }, $bs), '建物はまだありません。', true)); bk_foot();
}
function bk_guide_html(array $b): string
{
    return bk_table(array('こと', '目安', 'わけ', '出どころ'), array_map(fn($g) => array('<b>' . h($g[1]) . '</b>', bk_tag(array('yes' => 'near', 'no' => 'gray', 'unknown' => 'unknown')[$g[0]], ($g[4] === 'asked' ? array('yes' => '要る', 'no' => '要らない')[$g[0]] . '（所轄に確かめた）' : bk_guide_word($g[0]))), h($g[2]), '<span class="mut">' . h($g[3]) . '</span>'), array_values(bk_guide($b))), '', true)
        . '<p class="mut">入れてある用途・人数・面積・階数から出した目安です。用途の区分や人数の数え方、テナントの扱い、市町村の条例で変わることがあるので、所轄の消防署に確かめ、結果を建物の画面に入れてください。' . ($b['asked_on'] !== '' ? '<br>確かめた日 ' . h($b['asked_on'] . '　' . $b['asked_to'] . '　' . $b['asked_memo']) : '') . '</p>';
}
function bk_page_b(int $id): void
{
    $b = bk_b($id); if (!$b) { bk_404(); return; } $of = bk_office(); $e = fn(string $t, string $l) => bk_a($l, 'edit', array('t' => $t, 'b' => $id)); $ed = fn(string $t, array $r, string $l) => bk_link($l, 'edit', array('t' => $t, 'id' => $r['id']));
    bk_begin($b['name'], $of ? 'bs' : 'b', ($of ? bk_a('建物の情報を直す', 'b_edit', array('id' => $id)) . bk_a('建物の担当の合言葉', 'entry', array('id' => $id)) . bk_a('月の報告', 'report', array('b' => $id)) : '') . bk_a('記録の綴り', 'print', array('f' => 'binder', 'b' => $id)));
    if ($b['end_on'] !== '') echo '<div class="info">この建物の受け持ちは ' . h($b['end_on']) . ' に終わっています。</div>';
    $c = bk_changed($b); if ($c) { $o = '<ul>'; foreach ($c as $k => $v) $o .= '<li>' . h($k) . '：' . h($v[0]) . ' → ' . ($v[1] !== '' ? h($v[1]) : '（いまは空）') . '</li>'; echo '<div class="note"><b>消防計画を作ったあとで、変わったことがあります</b>' . $o . '</ul>計画の変更と届出が要るかを、所轄の消防署に確かめてください。変更したら、消防計画の記録を足すとこの知らせは消えます。</div>'; }
    $dues = array_values(array_filter(bk_dues($b), fn($d) => $d[0] !== 'ok')); echo bk_card('期限と確かめること', bk_due_table(array_map(fn($d) => array($b, $d), $dues), false));
    echo bk_card('建物', bk_dl(array('番号' => (string)$id, 'お客様' => bk_u_($b['client']), '管理権原者' => bk_u_($b['owner']), '所在地' => bk_u_($b['pref'] . $b['address']), '所轄の消防署' => bk_u_($b['station']), '用途の区分' => bk_u_(bk_uses()[$b['use_code']][0] ?? ''), '収容人員' => bk_u_($b['cap'] !== '' ? $b['cap'] . '人' : ''), '延べ面積・階数' => bk_u_($b['area'] !== '' ? $b['area'] . '平方メートル' : '') . '　' . bk_u_($b['floors'] !== '' ? '地上' . $b['floors'] . '階' : ''), '管理の権原' => bk_u_($b['split'] === '' ? '' : bk_yn('分かれている', '分かれていない')[$b['split']])) + ($of ? array('事務のメモ' => nl2br(h($b['memo']))) : array())));
    echo bk_card('当てはまる決まりの目安', bk_guide_html($b));
    echo bk_card('防火管理者の選任', bk_table(array('種類', '氏名・立場', '選任した日', '届出の日', '講習', '解任'), array_map(fn($m) => array(h(bk_mgr_kinds()[$m['kind']]), $ed('mgr', $m, $m['name']) . '<br><span class="mut">' . h($m['post']) . '</span>', h($m['appointed_on']), bk_u_($m['filed_on']), bk_u_(bk_courses()[$m['course']] ?? '') . '<br>' . h($m['course_on']), $m['end_on'] !== '' ? h($m['end_on']) . '<br>届出 ' . bk_u_($m['end_filed_on']) : ''), bk_mgrs($id)), '選任の記録はまだありません。', true) . '<p class="noprint">' . $e('mgr', '選任を記録') . '</p>');
    echo bk_card('消防計画', bk_table(array('種類', '作った日', '指示・確認', '届出の日', '書いてあること'), array_map(function ($p) use ($ed) { $n = array('yes' => 0, 'no' => 0, '' => 0); foreach (bk_plan_items() as $k => $l) $n[$p['i_' . $k]]++; return array(h(bk_plan_kinds()[$p['kind']]) . '<br><span class="mut">' . h(bk_plan_whys()[$p['why']]) . '</span>', $ed('plan', $p, $p['made_on']), bk_u_($p['boss_on']), bk_u_($p['filed_on']), $p['kind'] === 'bouka' ? h($n['yes'] . ' / 12') . ($n['no'] ? '<br>書いていない ' . $n['no'] : '') . ($n[''] ? '<br>' . bk_tag('unknown', '未確認 ' . $n['']) : '') : ''); }, bk_plans($id)), '消防計画の記録はまだありません。', true) . '<p class="noprint">' . $e('plan', '消防計画を記録') . '</p>');
    [$fa, $fz, $fl] = bk_fy(bk_today()); $n = bk_drill_count($id, $fa, $fz); $must = bk_must_call($b); echo bk_card('訓練・教育', '<p>' . h($fl) . '：消火訓練 <b>' . $n[0] . '</b> 回・避難訓練 <b>' . $n[1] . '</b> 回・通報訓練 <b>' . $n[2] . '</b> 回</p>' . bk_drill_table(array_slice(bk_drills($id), 0, 6), false, $must) . '<p class="noprint bar">' . $e('drill', '訓練・教育を記録') . bk_a('全部見る', 'drills', array('b' => $id), 'btn gray sm') . '</p>');
    $l = bk_one('SELECT on_date, person FROM checks WHERE b_id = ? ORDER BY on_date DESC, id DESC LIMIT 1', array($id)); echo bk_card('日常の確認', '<p>最後の記録：' . ($l ? h($l['on_date'] . '　' . $l['person']) : bk_tag('unknown', 'まだありません')) . '</p><p class="noprint bar">' . bk_a('確認を付ける', 'check', array('b' => $id)) . bk_a('月の表', 'month', array('b' => $id)) . ($of ? bk_a('項目を決める', 'items', array('b' => $id), 'btn gray sm') : '') . '</p>');
    echo bk_card('点検の報告の控え', bk_insp_table(array_slice(bk_insps($id), 0, 6), false) . '<p class="noprint bar">' . $e('insp', '点検を記録') . bk_a('全部見る', 'insps', array('b' => $id), 'btn gray sm') . '</p>');
    echo bk_card('指摘と直した記録', bk_find_table(array_slice(bk_finds($id, true), 0, 8), false, 'まだ直していない指摘はありません（入っている記録の範囲で）。') . '<p class="noprint bar">' . $e('find', '指摘を足す') . bk_a('直したものも見る', 'finds', array('b' => $id, 'all' => 1), 'btn gray sm') . '</p>');
    echo bk_card('そのほかの記録と書類', '<p class="bar">' . bk_a('工事・定員・消防との連絡など（' . bk_count('SELECT COUNT(*) FROM notes WHERE b_id = ?', array($id)) . '件）', 'notes', array('b' => $id)) . bk_a('設置届・図面などの書類（' . bk_count('SELECT COUNT(*) FROM docs WHERE b_id = ?', array($id)) . '件）', 'docs', array('b' => $id)) . '</p>');
    if ($of) { echo bk_card('直した・消した跡', bk_table(array('時刻', 'だれ', 'したこと'), array_map(fn($l) => array(h($l['at']), h($l['who']), h($l['act'])), bk_all('SELECT * FROM logs WHERE b_id = ? ORDER BY id DESC LIMIT 15', array($id))), 'まだありません。')); echo '<form method="post" action="' . h(bk_u('b_end', array('id' => $id))) . '" class="bar noprint">' . bk_csrf() . '<button class="btn gray sm" name="end" value="' . ($b['end_on'] === '' ? 1 : 0) . '" onclick="return confirm(\'' . ($b['end_on'] === '' ? '受け持ちを終わりにします。記録は残り、建物の担当は入れなくなります。' : '受け持ちを続けます。') . '\')">' . ($b['end_on'] === '' ? '受け持ちを終わりにする' : '受け持ちに戻す') . '</button></form>'; bk_part_leave($b); }
    bk_foot();
}
/** お客様に渡す分の書き出しと、受け持ちを終えた建物を消す欄（事務だけ）。 */
function bk_part_leave(array $b): void
{
    $id = (int)$b['id']; $o = '<p class="mut">この建物の分だけを書き出します。連絡先と事務のメモ、写真とファイルは入りません。</p><p class="bar">'; foreach (bk_csv_names() as $t => $l) if ($t !== 'sample') $o .= bk_a($l, 'csv', array('t' => $t, 'b' => $id), 'btn gray sm'); echo '<div class="noprint">' . bk_card('この建物の記録を渡す', $o . '</p>');
    if ($b['end_on'] !== '') echo bk_card('この建物を消す', '<p>建物の情報と、すべての記録・写真・ファイル・跡を消します。<b>元に戻せません。</b>毎日の控えに残っている分は、別に消してください。</p><form method="post" action="' . h(bk_u('b_end', array('id' => $id))) . '">' . bk_csrf() . '<label class="f" for="del_name">確かめのため、建物の名前「' . h($b['name']) . '」を入れてください</label><input type="text" id="del_name" name="del_name" autocomplete="off"><p style="margin-top:10px"><button class="btn gray" name="del" value="1">この建物を消す</button></p></form>'); echo '</div>';
}
/** 建物1つを、付いている記録・ファイルごと消す。消した中身がデータのファイルに残らないように詰め直す。 */
function bk_erase(int $id): void
{
    $fs = array_column(bk_all('SELECT path FROM files WHERE b_id = ?', array($id)), 'path'); bk_db()->exec('PRAGMA secure_delete=ON');
    bk_tx(function () use ($id): void { foreach (array_merge(array('files', 'reports', 'docs', 'checks', 'items', 'logs'), array_values(BK_CHILD)) as $t) bk_exec("DELETE FROM $t WHERE b_id = ?", array($id)); bk_exec('DELETE FROM bs WHERE id = ?', array($id)); });
    foreach ($fs as $f) @unlink(bk_dir() . '/files/' . basename((string)$f)); try { bk_db()->exec('VACUUM'); if (!BK_DEMO) bk_db()->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); } catch (PDOException $e) { /* ほかの人が使っている間は詰め直せない。記録はもう消えている */ }
}
function bk_page_b_end(int $id): void { $b = bk_b($id); if (!$b || !bk_post()) { bk_404(); return; }
    if (isset($_POST['del'])) { if ($b['end_on'] === '') { bk_flash('先に「受け持ちを終わりにする」を押してください。'); bk_go(bk_u('b', array('id' => $id))); return; } if (bk_post_s('del_name', 300) !== trim((string)$b['name'])) { bk_flash('建物の名前が違うので、消していません。'); bk_go(bk_u('b', array('id' => $id))); return; } bk_erase($id); bk_flash('「' . $b['name'] . '」を消しました。毎日の控えに残っている分は、別に消してください。'); bk_go(bk_u('bs')); return; }
    $e = ($_POST['end'] ?? '') === '1'; bk_update('bs', $id, array('end_on' => $e ? bk_today() : '')); bk_log($id, $e ? '受け持ちを終わりにした' : '受け持ちに戻した'); bk_go(bk_u('b', array('id' => $id))); }
function bk_page_b_edit(int $id): void
{
    $b = $id ? bk_b($id) : array(); if ($b === null) { bk_404(); return; } $sp = bk_spec('b'); $v = $b; $err = '';
    if (bk_post()) {
        [$v, $err] = bk_read($sp, $_POST); if ($err === '' && $v['asked_on'] > bk_today()) $err = '確かめた日が、今日より先になっています。';
        if ($err === '' && ($v['ov_mgr'] . $v['ov_tou'] . $v['ov_tai']) !== '' && ($v['asked_on'] === '' || $v['asked_to'] === '')) $err = '「所轄の消防署に確かめた結果」を入れるときは、確かめた日と確かめた先も入れてください。';
        if ($err === '' && ($id || !bk_once_id('bs')) && bk_one('SELECT id FROM bs WHERE name = ? AND client = ? AND id <> ?', array($v['name'], $v['client'], $id))) $err = '同じお客様の、同じ名前の建物がもうあります。';
        if ($err === '') { if ($id) { bk_update('bs', $id, $v); bk_log($id, '建物の情報を直した'); bk_flash('保存しました。'); } else $id = bk_tx(function () use ($v) { $o = bk_once_id('bs'); if ($o) return $o; $n = bk_insert('bs', $v + array('once' => bk_once())); bk_add_items($n); return $n; }); bk_go(bk_u('b', array('id' => $id))); return; }
    }
    bk_edit_form($id ? '建物の情報を直す' : '建物を足す', $sp, $v, $err, '', 'bs', '分からない所は空のままにしてください。空の所は「未確認」と出て、「要らない」とは出しません。');
}
/** 登録と直しの共通の形。$del は消すボタンの言葉（'' なら出さない）。 */
function bk_edit_form(string $title, array $spec, array $v, string $err, string $del, string $tab, string $lead = '', string $extra = '', string $after = '', string $save = '保存する'): void
{
    bk_head($title . '｜' . BK_NAME); bk_top($tab);
    echo bk_msgs(bk_flash(), '') . '<div class="card"><h1>' . h($title) . '</h1>' . ($lead !== '' ? '<p class="mut">' . h($lead) . '</p>' : '') . bk_msgs('', $err) . '<form method="post">' . bk_csrf() . '<input type="hidden" name="once" value="' . h(bk_once()) . '">' . $extra . bk_fields($spec, $v) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">' . h($save) . '</button></p></form>'
       . ($del !== '' ? '<form method="post" class="bar" style="margin-top:16px" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . bk_csrf() . '<button class="btn gray sm" name="del" value="1">' . h($del) . '</button></form>' : '') . '</div>' . $after . bk_shrink_js();
    bk_foot();
}
function bk_page_entry(int $id): void
{
    $b = bk_b($id); if (!$b) { bk_404(); return; } $err = '';
    if (bk_post()) {
        if (isset($_POST['off'])) { bk_update('bs', $id, array('pass_hash' => '')); bk_log($id, '建物の担当の合言葉を消した'); bk_flash('建物の担当は、入れなくなりました。'); bk_go(bk_u('entry', array('id' => $id))); return; }
        $p = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : ''; if (mb_strlen($p) < 10) $err = '合言葉は10文字以上にしてください。'; elseif (strlen($p) > 72) $err = '合言葉が長すぎます。'; elseif (BK_PASS !== '' && hash_equals((string)BK_PASS, $p)) $err = '事務の合言葉と同じものは使えません。';
        if ($err === '') { bk_update('bs', $id, array('pass_hash' => password_hash($p, PASSWORD_DEFAULT))); bk_log($id, '建物の担当の合言葉を決めた'); bk_flash('合言葉を決めました。前の合言葉で入っている人は、入り直しになります。'); bk_go(bk_u('entry', array('id' => $id))); return; }
    }
    bk_begin('建物の担当の合言葉：' . $b['name'], 'bs', bk_a('建物に戻る', 'b', array('id' => $id)), '', $err);
    echo '<div class="card"><p>建物の側の防火管理者や従業員が、この建物の記録だけを付けて見るための合言葉です。ほかの建物は見えません。記録を消すこと、建物の情報を直すことはできません。</p>' . bk_dl(array('建物の番号' => '<b>' . $id . '</b>', 'いまの状態' => $b['pass_hash'] !== '' ? bk_tag('ok', '入れる') : bk_tag('gray', '入れない（合言葉なし）'), '入る画面' => h(bk_self()))) . '<form method="post">' . bk_csrf() . '<label class="f" for="pass">新しい合言葉（10文字以上。保存したあとは、画面に出ません）</label><input type="password" id="pass" name="pass" autocomplete="new-password"><p style="margin-top:12px"><button class="btn">この合言葉にする</button></p></form>' . ($b['pass_hash'] !== '' ? '<form method="post">' . bk_csrf() . '<button class="btn gray sm" name="off" value="1">合言葉を消して、入れなくする</button></form>' : '') . '</div>'; bk_foot();
}

/* ----- 記録の登録と直し（選任・消防計画・訓練・点検・指摘・そのほか） ----- */
/** 日付のつじつまと、言い切りの言葉を確かめる。 */
function bk_check_child(string $t, array $v): string
{
    $td = bk_today(); $past = array('mgr' => array('filed_on' => '選任の届出の日', 'course_on' => '修了した日', 'end_filed_on' => '解任の届出の日'), 'plan' => array('made_on' => '作った日', 'boss_on' => '指示を受けた日', 'filed_on' => '届け出た日'), 'drill' => array('done_on' => '行った日', 'notify_on' => '通報した日'), 'insp' => array('done_on' => '点検した日', 'reported_on' => '報告した日'), 'find' => array('found_on' => '見つけた日', 'fixed_on' => '直した日', 'told_on' => '報告した日'), 'note' => array('on_date' => '日付'))[$t];
    foreach ($past as $k => $l) if ($v[$k] > $td) return $l . 'が、今日より先になっています。';
    $ord = fn(string $a, string $b, string $m) => $v[$a] !== '' && $v[$b] !== '' && $v[$b] < $v[$a] ? $m : ''; $e = '';
    if ($t === 'mgr') { $e = $ord('appointed_on', 'end_on', '解任した日が、選任した日より前になっています。'); if ($e === '' && $v['end_filed_on'] !== '' && $v['end_on'] === '') $e = '解任の届出の日だけが入っています。解任した日も入れてください。'; if ($e === '' && $v['course_on'] !== '' && $v['course'] === '') $e = '修了した日を入れるときは、講習の種類も選んでください。'; }
    if ($t === 'plan') $e = $ord('made_on', 'filed_on', '届け出た日が、作った日より前になっています。');
    if ($t === 'drill') { if ($v['plan_on'] === '' && $v['done_on'] === '') $e = '予定の日か、行った日を入れてください。'; elseif (!$v['k_fire'] && !$v['k_evac'] && !$v['k_call'] && $v['k_other'] === '') $e = '訓練の種類に印を付けるか、中身を書いてください。'; elseif ($v['kind'] === 'edu' && ($v['k_fire'] || $v['k_evac'] || $v['k_call'])) $e = '教育・研修には、訓練の印を付けられません。訓練は「訓練」で記録してください。'; }
    if ($t === 'insp') $e = $ord('done_on', 'reported_on', '報告した日が、点検した日より前になっています。');
    if ($t === 'find') $e = $ord('found_on', 'fixed_on', '直した日が、見つけた日より前になっています。');
    if ($e !== '') return $e;
    foreach (bk_spec($t) as $f) if (in_array($f['t'] ?? 'text', array('text', 'textarea'), true) && !($v['claim_ok'] ?? 1) && ($w = bk_claim((string)$v[$f['k']])) !== '') return '「' . $f['l'] . '」に、言い切りの言葉（' . $w . '）があります。この記録で、法令に合っていることや安全を示すことはできません。言い方を直すか、下の「読み直した」に印を付けて、もう一度保存してください。';
    return '';
}
function bk_page_edit(int $id): void
{
    $t = bk_get_s('t'); if (!isset(BK_CHILD[$t])) { bk_404(); return; } $tb = BK_CHILD[$t]; $r = $id ? bk_rec($tb, $id) : null; $bid = $r ? (int)$r['b_id'] : bk_get_i('b'); $b = bk_b($bid);
    if ($id && !$r) { bk_404(); return; } if (!$b) { if (!$id && bk_office()) { bk_pick_b('edit', array('t' => $t), bk_child_name($t)); return; } bk_404(); return; }
    $sp = bk_spec($t); $err = ''; $tab = array('drill' => 'drills', 'insp' => 'insps', 'find' => 'finds')[$t] ?? (bk_office() ? 'bs' : 'b'); $back = array('b', array('id' => $bid));
    if ($t === 'plan') $sp[0]['help'] = '「建物全体」は、統括防火管理者が作る計画です。12の項目は、防火管理の消防計画のものです';
    $td = bk_today(); $v = $r ?? (array('mgr' => array('kind' => bk_get_s('kind') === 'toukatsu' ? 'toukatsu' : 'bouka'), 'plan' => array('kind' => bk_get_s('kind') === 'zentai' ? 'zentai' : 'bouka', 'why' => bk_plans($bid) ? 'change' : 'new'), 'drill' => array('kind' => 'drill'), 'insp' => array('kind' => bk_get_s('kind')), 'find' => array('found_on' => $td), 'note' => array('on_date' => $td, 'kind' => bk_get_s('kind')))[$t]);
    if (!$r && $t === 'find' && ($d = bk_rec('drills', bk_get_i('drill')))) $v = array('src' => 'drill', 'found_on' => $d['done_on'] ?: $td, 'what' => $d['bad']);
    if (!$r && $t === 'find' && ($d = bk_rec('insps', bk_get_i('insp')))) $v = array('src' => 'insp', 'found_on' => $d['done_on'], 'who' => 'maker');
    $draft = $r && ($r['status'] ?? '') === 'draft';
    if (bk_post()) {
        if (isset($_POST['del'])) { if (!$r || (!bk_office())) { bk_404('消せるのは、事務の合言葉で入ったときだけです', 403); return; } bk_tx(function () use ($t, $tb, $id, $bid, $r) { bk_delete_files($t, $id); bk_exec("DELETE FROM $tb WHERE id = ?", array($id)); bk_log($bid, bk_child_name($t) . 'を消した：' . mb_strimwidth(bk_child_title($t, $r), 0, 80, '…')); }); bk_flash('消しました。'); bk_go(bk_u(...$back)); return; }
        [$v, $err] = bk_read($sp, $_POST); if ($err === '') $err = bk_check_child($t, $v);
        if ($err === '') {
            if ($t === 'plan') $v['snap'] = json_encode($r && $r['made_on'] === $v['made_on'] ? bk_json($r['snap']) : bk_snap($b), JSON_UNESCAPED_UNICODE);
            if ($draft) $v['status'] = '';
            if ($r) { $ch = array(); foreach ($sp as $f) if ((string)$r[$f['k']] !== (string)$v[$f['k']]) $ch[] = $f['l']; bk_update($tb, $id, $v); if ($ch || $draft) bk_log($bid, bk_child_name($t) . ($draft ? '：AI の下書きを確かめて記録にした' : 'を直した：' . mb_strimwidth(implode('・', $ch), 0, 90, '…'))); bk_flash($draft ? '確かめて、記録にしました。' : '保存しました。'); }
            else $id = bk_add($tb, $v + array('b_id' => $bid));
            bk_go(bk_u('edit', array('t' => $t, 'id' => $id))); return;
        }
    }
    $after = '';
    if ($r) {
        $lab = array('mgr' => '修了証の写し・届出の控え', 'plan' => '消防計画と届出の控え', 'drill' => '写真・通報の控え・名簿', 'insp' => '報告書の写し', 'find' => '直す前と直した後の写真', 'note' => '写真・書類')[$t];
        $after .= bk_card($lab, bk_files_block($t, $id) . bk_upload_form($t, $id, $t === 'find' ? '例：直した後' : '説明'));
        if ($t === 'drill' && $r['status'] === '') { $after .= bk_card('続けて', '<p class="bar">' . bk_a('訓練の記録を印刷', 'print', array('f' => 'drill', 'id' => $id)) . (trim($r['bad']) !== '' ? bk_a('「次に直すこと」を指摘に足す', 'edit', array('t' => 'find', 'b' => $bid, 'drill' => $id)) : '') . '</p>'); }
        if ($t === 'insp' && $r['result'] === 'ng') $after .= bk_card('続けて', '<p class="bar">' . bk_a('報告書の指摘を足す', 'edit', array('t' => 'find', 'b' => $bid, 'insp' => $id)) . '</p>');
        if ($t === 'mgr' && $r['course_on'] !== '' && in_array($r['course'], array('kou', 'sai'), true) && $r['kind'] === 'bouka') { $g = bk_guide($b)['sai']; $d = bk_sai_due($r['course_on'], $r['appointed_on'], $r['course'] === 'sai'); $after .= bk_card('再講習の目安', '<p>' . bk_tag($g[0] === 'yes' ? 'near' : ($g[0] === 'no' ? 'gray' : 'unknown'), bk_guide_word($g[0])) . ' ' . h($g[2]) . '</p>' . ($g[0] !== 'no' && $d !== '' ? '<p>対象のときの期限の目安：<b>' . h($d) . '</b></p>' : '') . '<p class="mut">選任の日の4年前までに講習を修了していたときは選任の日から1年以内、それ以外は最後に修了した日以後の最初の4月1日から5年以内（平成16年消防庁告示第2号）。</p>'); }
    }
    $lead = array('mgr' => '選任と解任は、遅滞なく所轄に届け出ます。届出書は、この台帳では作りません。', 'plan' => '消防計画は、防火管理者が管理権原者の指示を受けて作り、届け出ます。この台帳は、計画書と届出書を作りません。', 'drill' => bk_must_call($b) ? 'この建物は、消火訓練・避難訓練の前に、消防機関への通報が要る見込みです。' : '', 'insp' => '点検した人の報告書を写します。点検そのものと、結果の良し悪しは、点検した人が決めます。', 'find' => '見つけたことを書き、直した日・中身・確かめた人の3つを入れると「直した」になります。', 'note' => '工事中の立会い、定員、防火戸、消防機関との連絡などを残します。')[$t];
    bk_edit_form(($draft ? 'AI の下書きを確かめる：' : ($r ? '' : '')) . bk_child_name($t) . '：' . $b['name'], $sp, $v, $err, $r && bk_office() ? 'この記録を消す' : '', $tab, $lead, $draft ? '<div class="note">AI（' . h($r['draft_by']) . '）が作った下書きです。中身を確かめて保存すると、記録になります。違っていたら消してください。</div>' : '', $after, $draft ? '確かめて記録にする' : '保存する');
}
function bk_child_title(string $t, array $r): string { return array('mgr' => fn() => $r['name'] . ' ' . $r['appointed_on'], 'plan' => fn() => $r['made_on'], 'drill' => fn() => ($r['done_on'] ?: $r['plan_on']) . ' ' . bk_drill_what($r), 'insp' => fn() => $r['done_on'] . ' ' . (bk_insp_kinds()[$r['kind']] ?? ''), 'find' => fn() => $r['found_on'] . ' ' . $r['what'], 'note' => fn() => $r['on_date'] . ' ' . $r['body'])[$t](); }
/** 建物を選んでから進む。 */
function bk_pick_b(string $p, array $q, string $title): void { bk_begin($title . '：建物を選ぶ', array('check' => 'check', 'month' => 'check')[$p] ?? 'bs'); echo bk_card('', bk_table(array('建物', 'お客様'), array_map(fn($b) => array(bk_link($b['name'], $p, $q + array('b' => $b['id'])), h($b['client'])), bk_bs()), '建物はまだありません。', true)); bk_foot(); }

/* ----- 一覧 ----- */
function bk_drill_what(array $d): string { $a = array(); foreach (array('k_fire' => '消火', 'k_evac' => '避難', 'k_call' => '通報') as $k => $l) if ((int)$d[$k]) $a[] = $l; return implode('・', $a) . ($d['k_other'] !== '' ? ($a ? '　' : '') . $d['k_other'] : ''); }
function bk_drill_table(array $a, bool $who, ?bool $must = null): string
{
    static $mc = array(); return bk_table(array_merge(array('日'), $who ? array('建物') : array(), array('中身', '通報', '人数', '状態')), array_map(function ($d) use ($who, $must, &$mc) { $m = $must ?? ($mc[$d['b_id']] ??= bk_must_call(bk_get('bs', (int)$d['b_id']))); [$c, $w] = bk_drill_state($d, $m); return array_merge(array(bk_link($d['done_on'] ?: ($d['plan_on'] ?: '日が未定'), 'edit', array('t' => 'drill', 'id' => $d['id']))), $who ? array(h($d['bname'])) : array(), array(h(($d['kind'] === 'edu' ? '教育：' : '') . bk_drill_what($d)), $d['kind'] === 'edu' ? '' : bk_u_($d['notify_on']), $d['people'] !== '' ? h($d['people']) . '人' : '', bk_tag($c, $w))); }, $a), '記録はまだありません。', true);
}
function bk_page_drills(): void
{
    $b = bk_site_id() ?: bk_get_i('b'); if ($b && !bk_b($b)) { bk_404(); return; } [$fa, $fz, $fl] = bk_fy(bk_today()); bk_begin('訓練・教育', 'drills', bk_a('記録する', 'edit', array('t' => 'drill') + ($b ? array('b' => $b) : array()), 'btn sm') . (bk_office() ? bk_a('CSV', 'csv', array('t' => 'drills')) : '')); echo bk_b_filter('drills', $b);
    echo bk_card($fl . 'の回数', bk_table(array('建物', '消火', '避難', '通報', '目安'), array_map(function ($x) use ($fa, $fz) { $n = bk_drill_count((int)$x['id'], $fa, $fz); $g = bk_guide($x)['drill']; $p = bk_plans((int)$x['id'], 'bouka')[0] ?? null; return array(bk_blink($x), $n[0] . '回', $n[1] . '回', $n[2] . '回', $g[0] === 'yes' ? ($n[0] >= 2 && $n[1] >= 2 ? bk_tag('ok', '記録は2回以上') : bk_tag('near', 'あと 消火' . max(0, 2 - $n[0]) . '・避難' . max(0, 2 - $n[1]))) : ($g[0] === 'no' ? h('消防計画の回数' . ($p && $p['drills_n'] !== '' ? '：年' . $p['drills_n'] . '回' : '')) : bk_tag('unknown', '未確認'))); }, $b ? array(bk_b($b)) : bk_bs()), '建物はまだありません。', true) . '<p class="mut">1年の区切りは、設定で決めます。年2回の数え方は、所轄の消防署に確かめてください。</p>');
    echo bk_card('記録', bk_drill_table(array_slice(bk_drills($b), 0, 200), !$b)); bk_foot();
}
function bk_insp_table(array $a, bool $who): string { return bk_table(array_merge(array('点検した日'), $who ? array('建物') : array(), array('種類', '点検した会社・人', '結果', '報告した日', '写し')), array_map(fn($i) => array_merge(array(bk_link($i['done_on'], 'edit', array('t' => 'insp', 'id' => $i['id']))), $who ? array(h($i['bname'])) : array(), array(h(bk_insp_kinds()[$i['kind']] ?? ''), h(trim($i['vendor'] . '　' . $i['person'], '　')), $i['result'] === 'ng' ? bk_tag('near', '指摘あり') : ($i['result'] === 'none' ? '指摘なし' : bk_u_('')), bk_u_($i['reported_on']), bk_files('insp', (int)$i['id']) ? 'あり' : bk_tag('gray', 'なし'))), $a), '記録はまだありません。', true); }
function bk_page_insps(): void
{
    $b = bk_site_id() ?: bk_get_i('b'); if ($b && !bk_b($b)) { bk_404(); return; } bk_begin('点検の報告の控え', 'insps', bk_a('記録する', 'edit', array('t' => 'insp') + ($b ? array('b' => $b) : array()), 'btn sm') . (bk_office() ? bk_a('CSV', 'csv', array('t' => 'insps')) : '')); echo bk_b_filter('insps', $b) . bk_card('', '<p class="mut">消防設備士・点検資格者などが作った報告書の控えです。設備ごとの点検の予定と記録をくわしく持つときは、別の製品の法定点検台帳などを使います。</p>' . bk_insp_table(array_slice(bk_insps($b), 0, 200), !$b)); bk_foot();
}
function bk_find_table(array $a, bool $who, string $empty = '指摘はありません（入っている記録の範囲で）。'): string { return bk_table(array_merge(array('見つけた日'), $who ? array('建物') : array(), array('場所・中身', 'きっかけ', '直す人', '状態')), array_map(fn($f) => array_merge(array(bk_link($f['found_on'], 'edit', array('t' => 'find', 'id' => $f['id']))), $who ? array(h($f['bname'])) : array(), array('<b>' . h($f['place']) . '</b> ' . h(mb_strimwidth($f['what'], 0, 120, '…')), h(bk_find_srcs()[$f['src']] ?? ''), h(bk_find_whos()[$f['who']] ?? '未定'), bk_tag(...bk_find_state($f)))), $a), $empty, true); }
function bk_page_finds(): void
{
    $b = bk_site_id() ?: bk_get_i('b'); if ($b && !bk_b($b)) { bk_404(); return; } $all = isset($_GET['all']); $q = $b && bk_office() ? array('b' => $b) : array(); bk_begin('指摘と直した記録', 'finds', bk_a('指摘を足す', 'edit', array('t' => 'find') + ($b ? array('b' => $b) : array()), 'btn sm') . bk_a($all ? 'まだのものだけ' : '直したものも', 'finds', $q + ($all ? array() : array('all' => 1))) . (bk_office() ? bk_a('CSV', 'csv', array('t' => 'finds')) : '')); echo bk_b_filter('finds', $b, $all ? array('all' => '1') : array()) . bk_card('', bk_find_table(array_slice(bk_finds($b, !$all), 0, 300), !$b)); bk_foot();
}
function bk_page_notes(): void
{
    $b = bk_site_id() ?: bk_get_i('b'); $x = bk_b($b); if (!$x) { bk_404(); return; } bk_begin('そのほかの記録：' . $x['name'], bk_office() ? 'bs' : 'b', bk_a('記録する', 'edit', array('t' => 'note', 'b' => $b), 'btn sm') . bk_a('建物に戻る', 'b', array('id' => $b)));
    echo bk_card('', bk_table(array('日付', '種類', '場所・相手', '中身', '記録した人'), array_map(fn($n) => array(bk_link($n['on_date'], 'edit', array('t' => 'note', 'id' => $n['id'])), h(bk_note_kinds()[$n['kind']] ?? ''), h($n['place']), h(mb_strimwidth($n['body'], 0, 160, '…')), h($n['person'])), bk_all('SELECT * FROM notes WHERE b_id = ? ORDER BY on_date DESC, id DESC LIMIT 300', array($b))), '記録はまだありません。', true)); bk_foot();
}
function bk_page_docs(): void
{
    $b = bk_site_id() ?: bk_get_i('b'); $x = bk_b($b); if (!$x) { bk_404(); return; } $err = '';
    if (bk_post()) {
        if (isset($_POST['del'])) { $d = bk_rec('docs', (int)bk_post_s('del')); if (!$d || !bk_office()) { bk_404('消せるのは、事務の合言葉で入ったときだけです', 403); return; } bk_delete_files('doc', (int)$d['id']); bk_exec('DELETE FROM docs WHERE id = ?', array($d['id'])); bk_log((int)$d['b_id'], '書類を消した：' . $d['name']); bk_flash('消しました。'); bk_go(bk_u('docs', array('b' => $b))); return; }
        $k = bk_post_s('kind'); $on = bk_post_s('on_date', 30); $d = bk_date($on); if (!isset(bk_doc_kinds()[$k])) $err = '種類を選んでください。'; elseif ($on !== '' && $d === '') $err = '日付が読めません。2026-04-01 のように入れてください。'; elseif (empty($_FILES['photo']['name'][0])) $err = 'ファイルを選んでください。';
        if ($err === '') { $n = bk_insert('docs', array('b_id' => $b, 'kind' => $k, 'on_date' => $d, 'name' => bk_post_s('name', 120))); $err = bk_save_files('doc', $n, $_FILES['photo'], '', 0); if (!bk_files('doc', $n)) bk_exec('DELETE FROM docs WHERE id = ?', array($n)); else { bk_flash('書類を足しました。' . $err); bk_go(bk_u('docs', array('b' => $b))); return; } }
    }
    bk_begin('書類：' . $x['name'], bk_office() ? 'bs' : 'b', bk_a('建物に戻る', 'b', array('id' => $b)), '', $err); $o = ''; foreach (bk_doc_kinds() as $k => $l) foreach (bk_all('SELECT * FROM docs WHERE b_id = ? AND kind = ? ORDER BY on_date DESC, id DESC', array($b, $k)) as $d) $o .= bk_card($l . ($d['on_date'] !== '' ? '　' . $d['on_date'] : '') . ($d['name'] !== '' ? '　' . $d['name'] : ''), bk_files_block('doc', (int)$d['id']) . (bk_office() ? '<form method="post" class="bar" style="margin-top:8px">' . bk_csrf() . '<button class="btn gray sm" name="del" value="' . $d['id'] . '" onclick="return confirm(\'この書類を消します。元に戻せません。\')">この書類を消す</button></form>' : ''));
    echo $o ?: bk_card('', '<p class="mut">書類はまだありません。</p>'); echo bk_card('書類を足す', '<form method="post" enctype="multipart/form-data">' . bk_csrf() . '<div class="fg"><div class="w3"><label class="f">種類</label>' . bk_sel('kind', array('' => '（選ぶ）') + bk_doc_kinds(), bk_post_s('kind')) . '</div><div class="w3"><label class="f" for="on_date">日付</label><input type="text" id="on_date" name="on_date" value="' . h(bk_post_s('on_date', 30)) . '" placeholder="2026-04-01"></div><div class="w3"><label class="f" for="dname">名前・番号</label><input type="text" id="dname" name="name" value="' . h(bk_post_s('name', 120)) . '"></div></div><p style="margin-top:10px"><input type="file" name="photo[]" multiple data-shrink accept="application/pdf,image/jpeg,image/png" aria-label="ファイル"><span class="mut shr"></span></p><button class="btn">足す</button></form>') . bk_shrink_js(); bk_foot();
}

/* ----- 日常の確認 ----- */
function bk_check_form(array $b, array $items, array $v, array $marks, string $err, string $title, string $del = ''): void
{
    $of = bk_office(); $last = bk_item_last((int)$b['id']); $td = bk_today(); bk_begin($title . '：' . $b['name'], 'check', bk_a('月の表', 'month', array('b' => $b['id'])) . ($of ? bk_a('項目を決める', 'items', array('b' => $b['id']), 'btn gray sm') : ''), '', $err);
    if (!$items) { echo bk_card('', '<p>確認の項目がありません。' . ($of ? bk_a('項目を決める', 'items', array('b' => $b['id'])) : '事務の担当に知らせてください。') . '</p>'); bk_foot(); return; }
    echo '<form method="post">' . bk_csrf() . '<input type="hidden" name="once" value="' . h(bk_once()) . '"><div class="card">' . bk_fields(array(array('k' => 'on_date', 'l' => '確認した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'slot', 'l' => 'いつ', 't' => 'select', 'o' => bk_slots(), 'w' => 3), array('k' => 'person', 'l' => '確認した人', 'req' => 1, 'w' => 3)), $v) . '<p class="mut">見た項目だけ押してください。押さなかった項目は「未確認」のまま残ります。「気になる」は、書いたことが「指摘」にも載ります。</p>'; $f = '';
    foreach ($items as $i) {
        if ($i['freq'] !== $f) { $f = $i['freq']; echo '<h3>' . h(bk_freqs()[$f] ?? '') . '見る項目</h3>'; } $k = (int)$i['id']; $m = $marks[$k] ?? array('', ''); $l = $last[$k] ?? ''; $n = $l === '' ? null : bk_days($l, $td); $late = $f !== 'day' && ($n === null || $n > ($f === 'week' ? 7 : 31));
        echo '<div class="it"><b>' . h($i['name']) . '</b>' . ($f !== 'day' ? '<span class="mut">前に見た日 ' . ($l !== '' ? h($l) : 'なし') . '</span> ' . ($late ? bk_tag('near', 'そろそろ見る') : '') : '') . '<div class="seg" style="grid-template-columns:repeat(3,minmax(0,1fr))">'; foreach (bk_marks() as $mk => $ml) echo '<label><input type="radio" name="mk[' . $k . ']" value="' . $mk . '"' . ($m[0] === $mk ? ' checked' : '') . '><span>' . h($ml) . '</span></label>';
        echo '</div><textarea name="nt[' . $k . ']" aria-label="' . h($i['name']) . 'で見つけたこと" placeholder="見つけたこと（「気になる」のときは必ず）"' . ($m[0] === 'ng' || $m[1] !== '' ? '' : ' hidden') . '>' . h($m[1]) . '</textarea></div>';
    }
    echo '<label class="f" for="f_memo">ひとこと</label><input type="text" id="f_memo" name="memo" value="' . h($v['memo'] ?? '') . '"><div class="save" style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></div></div></form>' . ($del !== '' ? '<form method="post" onsubmit="return confirm(\'この確認を消します。元に戻せません。\')">' . bk_csrf() . '<button class="btn gray sm" name="del" value="1">' . h($del) . '</button></form>' : '')
       . '<script>document.querySelectorAll(".it input[type=radio]").forEach(function(r){r.addEventListener("change",function(){var t=r.closest(".it").querySelector("textarea");if(r.value==="ng"){t.hidden=false;t.focus()}else if(r.value==="na")t.hidden=false;else if(!t.value)t.hidden=true})})</script>'; bk_foot();
}
function bk_read_check(array $items): array
{
    $v = array('on_date' => bk_date(bk_post_s('on_date', 30)), 'slot' => isset(bk_slots()[bk_post_s('slot')]) ? bk_post_s('slot') : 'any', 'person' => bk_post_s('person', 60), 'memo' => bk_post_s('memo', 300)); [$m, $err] = bk_read_marks($items, $_POST['mk'] ?? null, $_POST['nt'] ?? null);
    if ($v['on_date'] === '') { $err = '確認した日が読めません。2026-04-01 のように入れてください。'; $v['on_date'] = bk_post_s('on_date', 30); } elseif ($v['on_date'] > bk_today()) $err = '確認した日が、今日より先になっています。'; elseif (!bk_office() && $v['on_date'] < bk_add_days(bk_today(), -BK_CHECK_EDIT_DAYS)) $err = BK_CHECK_EDIT_DAYS . '日より前の確認は、事務の担当に頼んでください。'; elseif ($v['person'] === '') $err = '確認した人を入れてください。'; elseif (!$m && $err === '') $err = '見た項目に、1つは印を付けてください。';
    return array($v, $m, $err);
}
function bk_page_check(): void
{
    $id = bk_site_id() ?: bk_get_i('b'); $b = bk_b($id); if (!$b) { bk_office() && !$id ? bk_pick_b('check', array(), '日常の確認') : bk_404(); return; } $items = bk_items($id); $v = array('on_date' => bk_today(), 'slot' => 'any', 'person' => (string)($_SESSION['bk_person'] ?? '')); $m = array(); $err = '';
    if (bk_post()) {
        [$v, $m, $err] = bk_read_check($items);
        if ($err === '') { $_SESSION['bk_person'] = $v['person']; $n = bk_tx(function () use ($id, $v, $m) { if (bk_once_id('checks')) return -1; $c = bk_insert('checks', $v + array('b_id' => $id, 'marks' => json_encode($m, JSON_UNESCAPED_UNICODE), 'once' => bk_once())); return bk_marks_to_finds($id, $c, $v['on_date'], $m); }); $un = count($items) - count($m); bk_flash($n < 0 ? 'この確認は、もう保存されています。' : '保存しました。' . ($un ? '印の無い項目が ' . $un . ' あります（未確認のまま残ります）。' : '') . ($n ? '「気になる」を ' . $n . ' 件、指摘に足しました。' : '')); bk_go(bk_u('month', array('b' => $id, 'ym' => substr($v['on_date'], 0, 7)))); return; }
    }
    bk_check_form($b, $items, $v, $m, $err, '日常の確認');
}
function bk_page_check_edit(int $id): void
{
    $c = bk_rec('checks', $id); if (!$c) { bk_404(); return; } $b = bk_b((int)$c['b_id']); $of = bk_office(); if (!$of && $c['on_date'] < bk_add_days(bk_today(), -BK_CHECK_EDIT_DAYS)) { bk_404(BK_CHECK_EDIT_DAYS . '日より前の確認を直せるのは、事務だけです', 403); return; }
    $old = bk_json($c['marks']); $items = array_values(array_filter(bk_items((int)$b['id'], true), fn($i) => $i['off_on'] === '' || isset($old[$i['id']]))); foreach ($items as &$i) if (isset($old[$i['id']])) $i['name'] = $old[$i['id']][2]; unset($i); $v = $c; $m = $old; $err = '';
    if (bk_post()) {
        if (isset($_POST['del'])) { if (!$of) { bk_404('消せるのは、事務の合言葉で入ったときだけです', 403); return; } bk_exec('DELETE FROM checks WHERE id = ?', array($id)); bk_log((int)$b['id'], '日常の確認を消した：' . $c['on_date'] . ' ' . $c['person']); bk_flash('消しました。「気になる」から作った指摘は残っています。'); bk_go(bk_u('month', array('b' => $b['id'], 'ym' => substr($c['on_date'], 0, 7)))); return; }
        [$v, $m, $err] = bk_read_check($items); if ($err === '') { bk_tx(function () use ($id, $b, $c, $v, $m) { bk_update('checks', $id, $v + array('marks' => json_encode($m, JSON_UNESCAPED_UNICODE))); bk_marks_to_finds((int)$b['id'], $id, $v['on_date'], $m); bk_log((int)$b['id'], '日常の確認を直した：' . $c['on_date'] . ' ' . $c['person']); }); bk_flash('保存しました。直したことは、跡に残ります。'); bk_go(bk_u('month', array('b' => $b['id'], 'ym' => substr($v['on_date'], 0, 7)))); return; }
    }
    bk_check_form($b, $items, $v, $m, $err, '日常の確認を直す', $of ? 'この確認を消す' : '');
}
function bk_page_month(): void
{
    $id = bk_site_id() ?: bk_get_i('b'); $b = bk_b($id); if (!$b) { bk_office() && !$id ? bk_pick_b('month', array(), '月の表') : bk_404(); return; } $ym = bk_ym(bk_get_s('ym')) ?: substr(bk_today(), 0, 7); [$it, $d, $who] = bk_month($id, $ym); $n = (int)date('t', strtotime($ym . '-01 12:00')); $go = fn(int $k) => array('b' => $id, 'ym' => substr(bk_add_months($ym . '-01', $k), 0, 7));
    bk_begin('日常の確認の表：' . $b['name'], 'check', bk_a('確認を付ける', 'check', array('b' => $id), 'btn sm') . bk_a('印刷', 'print', array('f' => 'month', 'b' => $id, 'ym' => $ym)) . bk_a('空の用紙', 'print', array('f' => 'blank', 'b' => $id, 'ym' => $ym), 'btn gray sm'));
    echo '<p class="bar">' . bk_a('← 前の月', 'month', $go(-1), 'btn gray sm') . '<b>' . h($ym) . '</b>' . bk_a('次の月 →', 'month', $go(1), 'btn gray sm') . '<span class="mut">記録のある日 ' . count($who) . ' 日 ／ ○ 異常なし　× 気になる　－ 見られない　空 記録なし</span></p><div class="card"><div class="scroll-x"><table class="mon"><tr><th>項目</th>'; for ($i = 1; $i <= $n; $i++) echo '<th class="n">' . $i . '</th>'; echo '</tr>';
    foreach ($it as $k => $x) { echo '<tr><td style="min-width:190px">' . h($x[0]) . ' <span class="mut">' . h(bk_freqs()[$x[1]] ?? '') . '</span></td>'; for ($i = 1; $i <= $n; $i++) { $m = $d[$i][$k] ?? ''; echo '<td class="n"' . ($m === 'ng' ? ' style="background:#fdeaea;color:#a11d1d;font-weight:900"' : '') . '>' . bk_sym($m) . '</td>'; } echo '</tr>'; }
    echo '</table></div></div>' . bk_card('1回ごとの記録', bk_table(array('日', 'いつ', '確認した人', '印', 'ひとこと'), array_map(function ($c) { $m = bk_json($c['marks']); $k = array_count_values(array_column($m, 0)); return array(bk_link($c['on_date'], 'check_edit', array('id' => $c['id'])), h(bk_slots()[$c['slot']] ?? ''), h($c['person']), '異常なし ' . ($k['ok'] ?? 0) . '・気になる ' . ($k['ng'] ?? 0) . '・見られない ' . ($k['na'] ?? 0), h($c['memo'])); }, bk_all('SELECT * FROM checks WHERE b_id = ? AND substr(on_date, 1, 7) = ? ORDER BY on_date DESC, id DESC', array($id, $ym))), 'この月の記録はありません。', true)); bk_foot();
}
function bk_page_items(): void
{
    $id = bk_get_i('b'); $b = bk_b($id); if (!$b) { bk_404(); return; } $err = '';
    if (bk_post()) {
        if (isset($_POST['off'])) { $i = bk_rec('items', (int)bk_post_s('off')); if ($i && (int)$i['b_id'] === $id) { bk_update('items', (int)$i['id'], array('off_on' => $i['off_on'] === '' ? bk_today() : '')); bk_log($id, '確認の項目を' . ($i['off_on'] === '' ? '止めた：' : '戻した：') . $i['name']); } bk_go(bk_u('items', array('b' => $id))); return; }
        $n = bk_post_s('name', 80); $f = bk_post_s('freq'); if ($n === '') $err = '項目の言葉を入れてください。'; elseif (!isset(bk_freqs()[$f])) $err = '見る回数を選んでください。'; elseif (bk_one("SELECT id FROM items WHERE b_id = ? AND name = ? AND off_on = ''", array($id, $n))) $err = '同じ項目がもうあります。'; else { bk_insert('items', array('b_id' => $id, 'name' => $n, 'freq' => $f)); bk_log($id, '確認の項目を足した：' . $n); bk_go(bk_u('items', array('b' => $id))); return; }
    }
    bk_begin('確認の項目：' . $b['name'], 'check', bk_a('確認を付ける', 'check', array('b' => $id)), '', $err); echo bk_card('', '<p class="mut">はじめの項目は、このシステムで選んだ例です。消防計画に書いた自主検査の項目に合わせて、足すか止めてください。記録を守るため、項目の言葉は直せません。変えたいときは、止めて新しく足します。</p>' . bk_table(array('項目', '見る回数', ''), array_map(fn($i) => array(h($i['name']) . ($i['off_on'] !== '' ? ' ' . bk_tag('gray', '止めた ' . $i['off_on']) : ''), h(bk_freqs()[$i['freq']] ?? ''), '<form method="post">' . bk_csrf() . '<button class="btn gray sm" name="off" value="' . $i['id'] . '">' . ($i['off_on'] === '' ? '止める' : '戻す') . '</button></form>'), bk_items($id, true)), '項目はまだありません。', true)) . bk_card('項目を足す', '<form method="post">' . bk_csrf() . '<label class="f" for="nm">言葉</label><input type="text" id="nm" name="name" value="' . h(bk_post_s('name', 80)) . '"><label class="f">見る回数</label>' . bk_sel('freq', bk_freqs(), bk_post_s('freq') ?: 'day') . '<p style="margin-top:12px"><button class="btn">足す</button></p></form>'); bk_foot();
}

/* ----- 月の報告（消防設備会社からお客様へ） ----- */
function bk_page_reports(): void { $ym = bk_ym(bk_get_s('ym')) ?: substr(bk_add_months(substr(bk_today(), 0, 7) . '-01', -1), 0, 7); $go = fn(int $k) => array('ym' => substr(bk_add_months($ym . '-01', $k), 0, 7)); bk_begin('月の報告', 'bs'); echo '<p class="bar">' . bk_a('← 前の月', 'reports', $go(-1), 'btn gray sm') . '<b>' . h($ym) . '</b>' . bk_a('次の月 →', 'reports', $go(1), 'btn gray sm') . '</p>' . bk_card('', bk_table(array('建物', 'お客様', '確認の記録', '渡した日'), array_map(function ($b) use ($ym) { $r = bk_one('SELECT * FROM reports WHERE b_id = ? AND ym = ?', array($b['id'], $ym)); return array(bk_link($b['name'], 'report', array('b' => $b['id'], 'ym' => $ym)), h($b['client']), bk_count('SELECT COUNT(DISTINCT on_date) FROM checks WHERE b_id = ? AND substr(on_date, 1, 7) = ?', array($b['id'], $ym)) . '日', $r && $r['sent_on'] !== '' ? h($r['sent_on']) : bk_tag('gray', 'まだ')); }, bk_bs()), '建物はまだありません。', true)); bk_foot(); }
function bk_page_report(): void
{
    $id = bk_get_i('b'); $b = bk_b($id); $ym = bk_ym(bk_get_s('ym')) ?: substr(bk_add_months(substr(bk_today(), 0, 7) . '-01', -1), 0, 7); if (!$b) { bk_404(); return; } $r = bk_one('SELECT * FROM reports WHERE b_id = ? AND ym = ?', array($id, $ym)) ?? array('comment' => '', 'sent_on' => '', 'draft' => '', 'draft_by' => ''); $err = ''; $v = $r;
    $sp = array(array('k' => 'comment', 'l' => 'ひとこと（報告に載ります）', 't' => 'textarea', 'w' => 1), array('k' => 'sent_on', 'l' => 'お客様に渡した日', 't' => 'date', 'w' => 3), bk_claim_field());
    if (bk_post()) {
        if (isset($_POST['drop'])) { bk_exec("UPDATE reports SET draft = '', draft_by = '' WHERE b_id = ? AND ym = ?", array($id, $ym)); bk_flash('下書きを消しました。'); bk_go(bk_u('report', array('b' => $id, 'ym' => $ym))); return; }
        [$v, $err] = bk_read($sp, $_POST); if ($err === '' && $v['sent_on'] > bk_today()) $err = '渡した日が、今日より先になっています。'; if ($err === '' && !$v['claim_ok'] && ($w = bk_claim($v['comment'])) !== '') $err = 'ひとことに、言い切りの言葉（' . $w . '）があります。言い方を直すか、「読み直した」に印を付けてください。';
        if ($err === '') { bk_exec("INSERT INTO reports (b_id, ym, comment, sent_on, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT(b_id, ym) DO UPDATE SET comment = excluded.comment, sent_on = excluded.sent_on, draft = '', draft_by = '', updated_at = excluded.updated_at", array($id, $ym, $v['comment'], $v['sent_on'], bk_now(), bk_now())); bk_flash('保存しました。'); bk_go(bk_u('report', array('b' => $id, 'ym' => $ym))); return; }
    } elseif ($r['draft'] !== '') $v['comment'] = $r['draft'];
    bk_begin($ym . ' の報告：' . $b['name'], 'bs', bk_a('印刷する', 'print', array('f' => 'report', 'b' => $id, 'ym' => $ym), 'btn sm') . bk_a('ほかの建物', 'reports', array('ym' => $ym)), '', $err);
    echo '<div class="card">' . ($r['draft'] !== '' ? '<div class="note">ひとことの欄に、AI（' . h($r['draft_by']) . '）の下書きを入れてあります。確かめて保存すると、報告に載ります。</div>' : '') . '<form method="post">' . bk_csrf() . bk_fields($sp, $v) . '<p style="margin-top:12px" class="bar"><button class="btn">保存する</button>' . ($r['draft'] !== '' ? '<button class="btn gray sm" name="drop" value="1">下書きを使わない</button>' : '') . '</p></form></div>' . bk_card('報告に載る中身', bk_report_body($b, $ym)); bk_foot();
}
function bk_claim_field(): array { return array('k' => 'claim_ok', 'l' => '「適合している」「違反はない」などの言い切りを読み直した', 't' => 'check', 'w' => 1); }

/* ----- 決まり・設定・CSV ----- */
function bk_page_rules(): void
{
    bk_begin('決まりと出どころ', ''); echo '<div class="info">確かめた日 ' . h(BK_CHECKED_ON) . '。下の決まりは、法令と消防庁の公表物で確かめたものです。改正と、市町村の火災予防条例で変わることがあるので、手続きの前に所轄の消防署に確かめてください。</div>' . bk_card('決まり', bk_table(array('こと', '中身', '出どころ'), array_map(fn($r) => array('<b>' . h($r[0]) . '</b>', h($r[1]), '<span class="mut">' . h($r[2]) . '</span>'), bk_rule_rows()), '', true)) . bk_card('確かめる先', bk_table(array('こと', '確かめる先'), array_map(fn($r) => array(h($r[0]), h($r[1])), bk_ask_rows()), '', true));
    $o = '<ul>'; foreach (bk_laws() as $l) $o .= '<li>' . h($l['name'] . '（' . $l['num'] . '）') . ' <a href="https://laws.e-gov.go.jp/law/' . h($l['id']) . '" target="_blank" rel="noopener">e-Gov 法令検索</a> <span class="mut">確かめた版 ' . h($l['ver']) . '</span></li>'; foreach (bk_sources() as $s) $o .= '<li><a href="' . h($s[1]) . '" target="_blank" rel="noopener">' . h($s[0]) . '</a></li>'; echo bk_card('出どころ', $o . '</ul>'); bk_foot();
}
function bk_page_settings(): void
{
    $err = ''; if (bk_post()) { $n = array(); foreach (bk_num_spec() as $k => [$d, $lo, $hi, $l]) { $x = bk_int(bk_post_s($k)); if ($x === null || $x < $lo || $x > $hi) { $err = $l . 'は ' . $lo . '〜' . $hi . ' の整数で入れてください。'; break; } $n[$k] = $x; } if ($err === '') { foreach ($n as $k => $x) bk_set('n_' . $k, (string)$x); bk_flash('保存しました。'); bk_go(bk_u('settings')); return; } }
    bk_begin('設定・CSV', '', '', '', $err); echo '<div class="card"><h2>会社が決める値</h2><p class="mut">法令の値ではありません。</p><form method="post">' . bk_csrf(); foreach (bk_num_spec() as $k => [$d, $lo, $hi, $l]) echo '<label class="f" for="s_' . $k . '">' . h($l) . '（' . $lo . '〜' . $hi . '）</label><input type="text" id="s_' . $k . '" name="' . $k . '" value="' . h(bk_post() ? bk_post_s($k) : (string)bk_num($k)) . '" inputmode="numeric" style="max-width:140px">'; echo '<p style="margin-top:14px"><button class="btn">保存する</button></p></form></div>';
    $o = '<p class="mut">全部の建物の分が出ます。お客様に渡すときは、建物の画面の下の「この建物の記録を渡す」から書き出してください。連絡先と事務のメモは、どの CSV にも出しません。</p><p class="bar">'; foreach (bk_csv_names() as $t => $l) if ($t !== 'sample') $o .= bk_a($l, 'csv', array('t' => $t)); echo bk_card('CSV で書き出す', $o . '</p>') . bk_card('建物を CSV で入れる', '<p class="bar">' . bk_a('取り込みの画面へ', 'import') . '</p>') . bk_card('AI（MCP）の窓口', '<p>' . (BK_API_TOKEN !== '' && !BK_DEMO ? bk_tag('ok', '開いている') : bk_tag('gray', '閉じている')) . '　読むことと、訓練の記録・指摘・月の報告のひとことの下書きだけができます。</p>'); bk_foot();
}
function bk_csv_out(string $name) { header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv')); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o; }
/** 表計算で式として動く頭の文字（前に空白や改行があっても、全角でも）には ' を付ける。数だけの値はそのまま。 */
function bk_csv_cell($x): string { $x = (string)$x; return preg_match('/^[\s\x{3000}\x00-\x1F]*[=+\-@＝＋－＠|%]/u', $x) && !preg_match('/^-?\d+(\.\d+)?$/D', $x) || preg_match('/^[\t\r\n]/', $x) ? "'" . $x : $x; }
function bk_put($o, array $row): void { fputcsv($o, array_map('bk_csv_cell', $row), ',', '"', ''); }
function bk_csv_names(): array { return array('bs' => '建物', 'mgrs' => '選任', 'plans' => '消防計画', 'drills' => '訓練・教育', 'checks' => '日常の確認', 'insps' => '点検の報告', 'finds' => '指摘', 'notes' => 'そのほかの記録', 'due' => '期限', 'sample' => '建物の取り込みの見本'); }
function bk_page_csv(): void { $t = bk_get_s('t'); if (!isset(bk_csv_names()[$t])) { bk_404(); return; } $b = bk_get_i('b'); if ($b && !bk_b($b)) { bk_404(); return; } $o = bk_csv_out(bk_csv_names()[$t] . ($b ? '_建物' . $b : '')); bk_csv_rows($t, function (array $r) use ($o): void { bk_put($o, $r); }, $b); }
/** 書き出す中身。$only を渡すと、その建物の分だけ（お客様に渡すとき）。選ぶ欄は言葉に直す。連絡先と事務のメモは出さない。 */
function bk_csv_rows(string $t, callable $put, int $only = 0): void
{
    if ($t === 'sample') { $put(array_values(bk_import_cols())); $put(array('見本ビル', '株式会社見本', '愛知県', '見本市見本町1-1', '見本消防署', '(16)項イ', '120', '1500', '5', '分かれている', '超えない', '違う', 'ある', 'ある')); return; }
    if ($t === 'due') { $put(array('建物', '状態', 'こと', '中身', '日')); foreach ($only ? array_filter(array(bk_get('bs', $only))) : bk_bs() as $b) foreach (bk_dues($b) as $d) $put(array($b['name'], bk_due_word($d[0]), $d[1], $d[2], $d[3])); return; }
    if ($t === 'checks') { $put(array('建物', '日', 'いつ', '確認した人', '項目', '印', '見つけたこと', 'ひとこと')); foreach (bk_all('SELECT c.*, b.name bname FROM checks c JOIN bs b ON b.id = c.b_id ' . ($only ? 'WHERE c.b_id = ' . $only . ' ' : '') . 'ORDER BY b.name, c.on_date, c.id') as $c) foreach (bk_json($c['marks']) as $m) $put(array($c['bname'], $c['on_date'], bk_slots()[$c['slot']] ?? '', $c['person'], $m[2], bk_marks()[$m[0]] ?? '', $m[1], $c['memo'])); return; }
    $k = $t === 'bs' ? 'b' : (string)array_search($t, BK_CHILD, true); $sp = array_values(array_filter(bk_spec($k), fn($f) => !in_array($f['k'], $k === 'b' ? array('contact', 'memo') : array('claim_ok'), true))); $put(array_merge(array($k === 'b' ? '番号' : '建物'), array_column($sp, 'l'), $k === 'b' ? array('受け持ちの終わり') : array()));
    $w = in_array($t, array('drills', 'finds'), true) ? " AND x.status = ''" : ''; foreach ($k === 'b' ? ($only ? array_filter(array(bk_get('bs', $only))) : bk_bs(true)) : bk_all("SELECT x.*, b.name bname FROM $t x JOIN bs b ON b.id = x.b_id WHERE " . ($only ? 'x.b_id = ' . $only : '1 = 1') . "$w ORDER BY b.name, x.id") as $r) $put(array_merge(array($k === 'b' ? $r['id'] : $r['bname']), array_map(fn($f) => ($f['t'] ?? '') === 'select' ? ($r[$f['k']] === '' ? '未確認' : ($f['o'][$r[$f['k']]] ?? '')) : (($f['t'] ?? '') === 'check' ? ((int)$r[$f['k']] ? 'はい' : '') : $r[$f['k']]), $sp), $k === 'b' ? array($r['end_on']) : array()));
}
function bk_import_cols(): array { return array('name' => '建物の名前', 'client' => 'お客様', 'pref' => '都道府県', 'address' => '市区町村・番地', 'station' => '所轄の消防署', 'use_code' => '用途の区分', 'cap' => '収容人員', 'area' => '延べ面積', 'floors' => '階数', 'split' => '管理の権原', 'tall' => '高さ31メートル', 'onestair' => '階段が1つだけ', 'eq' => '消防用設備等', 'eq_sougou' => '総合点検の対象'); }
/** 用途の区分は「(16)項イ」のように、項の番号だけで読む。(16)項イ・(16の2)項は、(6)項ロが入るかで2つあるので、書き分けを求める。 */
function bk_import_use_code(string $s): ?string
{
    $s = str_replace(array('（', '）', ' ', '　'), array('(', ')', '', ''), mb_convert_kana($s, 'asKV', 'UTF-8')); if ($s === '' || $s === '未確認') return ''; $hit = array();
    foreach (bk_uses() as $k => $u) { $f = str_replace(array('（', '）', ' ', '　'), array('(', ')', '', ''), mb_convert_kana($u[0], 'asKV', 'UTF-8')); if ($f === $s) return (string)$k; preg_match('/^\(.+?\)項[イロハニ]?/u', $f, $m); if ($m && $m[0] === $s) $hit[] = (string)$k; }
    if (in_array($s, array('(2)項イ', '(2)項ロ', '(2)項ハ', '(2)項ニ'), true)) return '2'; if (in_array($s, array('(12)項イ', '(12)項ロ'), true)) return '12'; if (in_array($s, array('(13)項イ', '(13)項ロ'), true)) return '13';
    return $hit && ($hit[0] === '16i' || $hit[0] === '162' || count($hit) === 1) ? $hit[0] : null;
}
/** 建物を CSV で入れる。1行でも読めなければ、何も入れない。戻り値 [足した数, エラー, 読まなかった列] */
function bk_import(string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) $csv = substr($csv, 3); if (!mb_check_encoding($csv, 'UTF-8')) { if (!mb_check_encoding($csv, 'SJIS-win')) return array(0, array('文字コードを読めません。UTF-8 か Shift_JIS で保存してください。'), array()); $csv = mb_convert_encoding($csv, 'UTF-8', 'SJIS-win'); }
    $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f); $cols = bk_import_cols(); $head = array_map(fn($x) => trim((string)$x), fgetcsv($f, 0, ',', '"', '') ?: array()); $at = array(); foreach ($cols as $k => $l) { $i = array_search($l, $head, true); if ($i !== false) $at[$k] = $i; } $skip = array_values(array_filter(array_diff($head, $cols), 'strlen')); if (!isset($at['name'])) return array(0, array('見出しの行に「建物の名前」がありません。'), $skip);
    $yn = array('split' => bk_yn('分かれている', '分かれていない'), 'tall' => bk_yn('超える', '超えない'), 'onestair' => bk_yn('そうである', '違う'), 'eq' => bk_yn('ある', '無い'), 'eq_sougou' => bk_yn('ある', '無い')); $err = array(); $rows = array(); $line = 1; $seen = array();
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
        $line++; if (count($r) === 1 && trim((string)$r[0]) === '') continue; if ($line > 2001) { $err[] = '1度に入れられるのは 2,000 行までです。'; break; } $v = array(); foreach ($at as $k => $i) { $x = trim((string)($r[$i] ?? '')); $v[$k] = mb_substr(preg_match("/^'[\s\x{3000}]*[=+\-@＝＋－＠|%]/u", $x) ? substr($x, 1) : $x, 0, 300); } $e = ''; if ($v['name'] === '') $e = '「建物の名前」が空です';
        if (!$e && isset($v['use_code'])) { $x = bk_import_use_code($v['use_code']); if ($x === null) $e = '用途の区分「' . $v['use_code'] . '」を読めません。「(3)項ロ」のように書いてください'; else $v['use_code'] = $x; }
        foreach (array('cap' => false, 'area' => true, 'floors' => false) as $k => $dc) if (!$e && isset($v[$k])) { $x = bk_cnt($v[$k] === '未確認' ? '' : $v[$k], $dc); if ($x === null) $e = $cols[$k] . '「' . $v[$k] . '」は、読めない数です'; else $v[$k] = $x; }
        foreach ($yn as $k => $o) if (!$e && isset($v[$k])) { if ($v[$k] === '' || $v[$k] === '未確認') $v[$k] = ''; else { $x = array_search($v[$k], $o, true); if ($x === false) $e = $cols[$k] . '「' . $v[$k] . '」は、' . $o['yes'] . '・' . $o['no'] . ' のどちらかにしてください'; else $v[$k] = (string)$x; } }
        if (!$e && ($v['pref'] ?? '') !== '' && !in_array($v['pref'], bk_prefs(), true)) $e = '都道府県「' . $v['pref'] . '」を読めません'; $key = $v['name'] . "\0" . ($v['client'] ?? ''); if (!$e && (isset($seen[$key]) || bk_one('SELECT id FROM bs WHERE name = ? AND client = ?', array($v['name'], $v['client'] ?? '')))) $e = '「' . $v['name'] . '」は、同じお客様の建物としてもうあります'; $seen[$key] = 1;
        if ($e) { $err[] = $line . ' 行目：' . $e; if (count($err) >= 20) break; } else $rows[] = $v;
    }
    if ($line === 1) $err[] = '中身の行がありません。'; if ($err) return array(0, $err, $skip); bk_tx(function () use ($rows): void { foreach ($rows as $v) bk_add_items(bk_insert('bs', $v)); }); return array(count($rows), array(), $skip);
}
function bk_page_import(): void
{
    $err = ''; if (bk_post()) { $f = $_FILES['csv'] ?? array(); if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576) $err = 'CSV ファイル（5MB まで）を選んでください。'; else { [$a, $e, $sk] = bk_import((string)file_get_contents($f['tmp_name'])); if ($e) $err = "読めない行があるので、何も入れていません。\n" . implode("\n", $e); else { bk_flash('建物を ' . $a . ' 件足しました。' . ($sk ? '読まなかった列：' . mb_strimwidth(implode('・', $sk), 0, 120, '…') . '。' : '')); bk_go(bk_u('bs')); return; } } }
    bk_begin('建物を CSV で入れる', 'bs', '', '', $err); echo '<div class="card"><p>見出しの行は、見本のとおりにしてください。1行でも読めなければ、何も入れません。UTF-8 と Shift_JIS を読めます。確かめていない所は空のままにします。</p><p class="bar">' . bk_a('見本の CSV', 'csv', array('t' => 'sample')) . '</p><form method="post" enctype="multipart/form-data">' . bk_csrf() . '<p><input type="file" name="csv" accept=".csv,text/csv" aria-label="CSV"></p><button class="btn">読み込む</button></form></div>'; bk_foot();
}

/* ----- ファイル ----- */
function bk_page_file(int $id): void
{
    $f = bk_rec('files', $id); $path = $f ? bk_dir() . '/files/' . basename((string)$f['path']) : ''; if (!$f || !is_file($path)) { bk_404('ファイルが見つかりません'); return; }
    header('Content-Type: ' . (in_array($f['mime'], array('image/jpeg', 'application/pdf'), true) ? $f['mime'] : 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['mime'] === 'application/pdf' ? 'document_' . $id . '.pdf' : 'photo_' . $id . '.jpg')); readfile($path);
}
function bk_page_upload(int $id): void
{
    $o = bk_get_s('owner'); $b = bk_owner_b($o, $id); if (!bk_post() || !isset(BK_CHILD[$o]) || !$b || !bk_b($b)) { bk_404(); return; } $f = $_FILES['photo'] ?? array(); $e = bk_save_files($o, $id, $f, bk_post_s('caption', 120), 0); bk_flash($e !== '' ? $e : (empty($f['name'][0]) ? 'ファイルを選んでください。' : 'ファイルを足しました。')); bk_go(bk_u('edit', array('t' => $o, 'id' => $id)));
}
function bk_page_file_edit(int $id): void
{
    $f = bk_rec('files', $id); if (!$f || !bk_post()) { bk_404(); return; } if (isset($_POST['del'])) { @unlink(bk_dir() . '/files/' . basename((string)$f['path'])); bk_exec('DELETE FROM files WHERE id = ?', array($id)); bk_log((int)$f['b_id'], 'ファイルを消した：' . ($f['caption'] ?: $f['name'])); } elseif ($f['mime'] === 'image/jpeg') bk_update('files', $id, array('pub' => ($_POST['pub'] ?? '') === '1' ? 1 : 0));
    bk_go(isset(BK_CHILD[$f['owner']]) ? bk_u('edit', array('t' => $f['owner'], 'id' => $f['owner_id'])) : bk_u('docs', array('b' => $f['b_id'])));
}

/* ================= AI（MCP）の窓口 ================= */
/** 読むことと、訓練の記録・指摘・月の報告のひとことの下書きだけ。人の名前・連絡先・メモ・写真は出さない。 */
function bk_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }; $tok = (string)BK_API_TOKEN;
    if ($tok === '' || BK_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（BK_API_TOKEN が空）')); return; }
    if (!bk_post()) { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    if (!bk_gate('mcp_fail.json')) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    if (!hash_equals($tok, (string)($_SERVER['HTTP_X_KBOUKA_TOKEN'] ?? ''))) { usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    bk_gate_ok('mcp_fail.json'); $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $_SESSION['bk_in'] = bk_fp('office', (string)BK_PASS);   // この1回だけ、全部の建物を読む（セッションは始めていないので、残らない）
    $res = bk_mcp_cmd(is_string($in['cmd'] ?? null) ? $in['cmd'] : '', is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; } $out(200, array('ok' => true, 'result' => $res));
}
/** 自由に書く欄を、窓口に出してよい形にする。電話番号・メールか、台帳にある防火管理者の名前があれば、中身を出さない。 */
function bk_mcp_text(string $s, int $b): string
{
    if ($s === '') return ''; $t = (string)preg_replace('/[\s　]/u', '', $s); $n = array_merge(array_column(bk_mgrs($b), 'name'), array_column(bk_all("SELECT person name FROM checks WHERE b_id = ? UNION SELECT leader FROM drills WHERE b_id = ? AND status = '' UNION SELECT checked_by FROM finds WHERE b_id = ? AND status = ''", array($b, $b, $b)), 'name'));
    foreach ($n as $x) { $x = (string)preg_replace('/[\s　]/u', '', $x); if (mb_strlen($x) >= 2 && mb_strpos($t, $x) !== false) return '（人の名前らしい言葉があるので、この欄は出しません。台帳の画面で見てください）'; }
    return bk_private($s) !== '' ? '（連絡先らしい言葉があるので、この欄は出しません。台帳の画面で見てください）' : $s;
}
function bk_mcp_due(array $d, array $b): array { $w = $d[2]; foreach (bk_mgrs((int)$b['id']) as $m) $w = str_replace(array('（' . $m['name'] . '）', $m['name']), array('', '（防火管理者）'), $w); return array('building_id' => (int)$b['id'], 'building' => $b['name'], 'level' => $d[0], 'level_text' => bk_due_word($d[0]), 'what' => $d[1], 'text' => $d[1] === '指摘' ? bk_mcp_text($w, (int)$b['id']) : $w, 'date' => $d[3]); }
function bk_mcp_cmd(string $cmd, array $a): array
{
    $ng = fn(string $m, int $c = 422) => array('_error' => $m, '_code' => $c); $s = fn(string $k, int $n = 300) => is_scalar($a[$k] ?? null) ? mb_substr(trim(mb_scrub((string)$a[$k], 'UTF-8')), 0, $n) : ''; $note = bk_disclaimer(); $bid = (int)$s('building_id'); $b = $bid ? bk_b($bid) : null;
    if ($bid && !$b) return $ng('その建物は見つかりません', 404); $bs = $b ? array($b) : bk_bs(); $need = in_array($cmd, array('building', 'checks', 'draft_drill', 'draft_find', 'draft_comment'), true); if ($need && !$b) return $ng('building_id を入れてください');
    switch ($cmd) {
        case 'summary': $c = array(); foreach ($bs as $x) foreach (bk_dues($x) as $d) $c[$d[0]] = ($c[$d[0]] ?? 0) + 1; return array('today' => bk_today(), 'buildings' => count($bs), 'over' => $c['over'] ?? 0, 'near' => $c['near'] ?? 0, 'unknown' => $c['unknown'] ?? 0, 'open_findings' => count(bk_finds(0, true)), 'drafts' => bk_count("SELECT (SELECT COUNT(*) FROM drills WHERE status = 'draft') + (SELECT COUNT(*) FROM finds WHERE status = 'draft') + (SELECT COUNT(*) FROM reports WHERE draft <> '')"), 'note' => $note);
        case 'buildings': return array('buildings' => array_map(fn($x) => array('building_id' => (int)$x['id'], 'name' => $x['name'], 'client' => $x['client'], 'use' => bk_uses()[$x['use_code']][0] ?? '未確認', 'capacity' => $x['cap'] !== '' ? (int)$x['cap'] : '未確認'), $bs), 'note' => $note);
        case 'building': [$fa, $fz, $fl] = bk_fy(bk_today()); $n = bk_drill_count($bid, $fa, $fz); return array('building_id' => $bid, 'name' => $b['name'], 'use' => bk_uses()[$b['use_code']][0] ?? '未確認', 'capacity' => $b['cap'] ?: '未確認', 'area' => $b['area'] ?: '未確認', 'floors' => $b['floors'] ?: '未確認', 'guide' => array_map(fn($g) => array('what' => $g[1], 'state' => $g[4] === 'asked' ? '所轄に確かめた結果：' . array('yes' => '要る', 'no' => '要らない')[$g[0]] : bk_guide_word($g[0]), 'why' => $g[2], 'basis' => $g[3]), array_values(bk_guide($b))), 'manager_recorded' => (bool)bk_mgr_now($bid), 'plan_filed_on' => bk_plans($bid, 'bouka')[0]['filed_on'] ?? '', 'drills_this_year' => array('period' => $fl, 'fire' => $n[0], 'evacuation' => $n[1], 'report' => $n[2]), 'due' => array_map(fn($d) => bk_mcp_due($d, $b), bk_dues($b)), 'note' => $note);
        case 'due': $o = array(); foreach ($bs as $x) foreach (bk_dues($x) as $d) if (in_array($d[0], array('over', 'near', 'unknown'), true)) $o[] = bk_mcp_due($d, $x); return array('due' => $o, 'note' => $note);
        case 'drills': return array('drills' => array_map(fn($d) => array('drill_id' => (int)$d['id'], 'building' => $d['bname'], 'type' => bk_drill_types()[$d['kind']], 'planned_on' => $d['plan_on'], 'done_on' => $d['done_on'], 'what' => bk_mcp_text(bk_drill_what($d), (int)$d['b_id']), 'notified_on' => $d['notify_on'], 'people' => $d['people'], 'evacuation_time' => bk_mcp_text($d['evac_time'], (int)$d['b_id']), 'scene' => bk_mcp_text($d['scene'], (int)$d['b_id']), 'to_improve' => bk_mcp_text($d['bad'], (int)$d['b_id'])), array_slice(bk_drills($bid, "d.status = ''"), 0, 100)), 'note' => $note);
        case 'findings': return array('findings' => array_map(fn($f) => array('finding_id' => (int)$f['id'], 'building' => $f['bname'], 'found_on' => $f['found_on'], 'source' => bk_find_srcs()[$f['src']] ?? '', 'place' => bk_mcp_text($f['place'], (int)$f['b_id']), 'what' => bk_mcp_text($f['what'], (int)$f['b_id']), 'state' => bk_find_state($f)[1]), array_slice(array_values(array_filter(bk_finds($bid, empty($a['include_fixed'])), fn($f) => $f['status'] === '')), 0, 200)), 'note' => $note);
        case 'checks': $ym = bk_ym($s('month')) ?: substr(bk_today(), 0, 7); [$it, $d, $w] = bk_month($bid, $ym); $o = array(); foreach ($it as $k => $x) { $c = array('ok' => 0, 'ng' => 0, 'na' => 0); foreach ($d as $y) if (isset($y[$k])) $c[$y[$k]]++; $o[] = array('item' => $x[0], 'every' => bk_freqs()[$x[1]] ?? '', 'days_ok' => $c['ok'], 'days_concern' => $c['ng'], 'days_not_visible' => $c['na']); } return array('building' => $b['name'], 'month' => $ym, 'days_recorded' => count($w), 'items' => $o, 'note' => '記録の無い日は、確かめたかどうかが分からない日です。' . $note);
        case 'draft_drill': $v = array(); foreach (bk_spec('drill') as $f) $v[$f['k']] = ($f['t'] ?? '') === 'check' ? (!empty($a[$f['k']]) ? '1' : '') : $s($f['k'], 2000); $v['kind'] = $v['kind'] ?: 'drill'; [$v, $e] = bk_read(bk_spec('drill'), $v); if ($e === '') $e = bk_check_child('drill', $v); if ($e !== '') return $ng($e); $id = bk_insert('drills', $v + array('b_id' => $bid, 'status' => 'draft', 'draft_by' => $s('by', 40) ?: 'AI')); return array('drill_id' => $id, 'status' => 'draft', 'message' => '下書きにしました。人が台帳の画面で確かめるまで、記録と回数には入りません。');
        case 'draft_find': [$v, $e] = bk_read(bk_spec('find'), array('src' => $s('src') ?: 'other', 'found_on' => $s('found_on'), 'place' => $s('place'), 'what' => $s('what', 2000), 'plan_on' => $s('plan_on'))); if ($e === '') $e = bk_check_child('find', $v); if ($e !== '') return $ng($e); $id = bk_insert('finds', $v + array('b_id' => $bid, 'status' => 'draft', 'draft_by' => $s('by', 40) ?: 'AI')); return array('finding_id' => $id, 'status' => 'draft', 'message' => '下書きにしました。人が台帳の画面で確かめるまで、指摘に入りません。');
        case 'draft_comment': $ym = bk_ym($s('month')); $t = $s('comment', 2000); if ($ym === '' || $t === '') return $ng('month（2026-04）と comment を入れてください'); if (($w = bk_claim($t)) !== '') return $ng('言い切りの言葉（' . $w . '）があります。記録に書いてあることだけを書いてください'); bk_exec('INSERT INTO reports (b_id, ym, draft, draft_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT(b_id, ym) DO UPDATE SET draft = excluded.draft, draft_by = excluded.draft_by, updated_at = excluded.updated_at', array($bid, $ym, $t, $s('by', 40) ?: 'AI', bk_now(), bk_now())); return array('building_id' => $bid, 'month' => $ym, 'status' => 'draft', 'message' => '下書きにしました。人が画面で保存するまで、報告に載りません。');
        case 'rules': return array('checked_on' => BK_CHECKED_ON, 'rules' => array_map(fn($r) => array('what' => $r[0], 'text' => $r[1], 'basis' => $r[2]), bk_rule_rows()), 'ask' => array_map(fn($r) => array('what' => $r[0], 'to' => $r[1]), bk_ask_rows()), 'laws' => bk_laws(), 'sources' => array_map(fn($x) => array('name' => $x[0], 'url' => $x[1]), bk_sources()), 'note' => $note);
    }
    return $ng('その命令はありません', 404);
}

/* ================= デモの見本 ================= */
function bk_demo_seed(PDO $db): void { $f = BK_HOME . '/demo_seed/seed.php'; if (is_file($f)) { require $f; bk_demo_seed_run($db); } }
