<?php
// 決まりの試験: php tests/logic_cli.php（サーバーも通信も要らない。今日を 2026-12-26 に固定する）
declare(strict_types=1);
$dir = sys_get_temp_dir() . '/kbouka_test_' . getmypid();
define('BK_TODAY', '2026-12-26'); define('BK_DATA_DIR', $dir); define('BK_ORG_NAME', '試験防災'); define('BK_PASS', 'office-pass');
$_SERVER['REQUEST_URI'] = '/f/kbouka.php'; $_SESSION = array();
require __DIR__ . '/../public/kbouka.php';
register_shutdown_function(fn() => bk_rmtree($dir));
$office = fn() => $_SESSION = array('bk_in' => bk_fp('office', 'office-pass')); $office();
ob_start();   // 印刷の header() の知らせを出さない
$n = 0; $bad = array();
function t(string $w, $got, $want): void { global $n, $bad; $n++; if ($got !== $want) { $bad[] = $w; echo '  NG  ' . $w . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "）\n"; } }
function has(string $w, string $s, string $x, bool $in = true): void { t($w, str_contains($s, $x), $in); }
function raw(callable $f): string { ob_start(); $f(); return (string)ob_get_clean(); }
function cap(callable $f): string { return html_entity_decode(strip_tags((string)preg_replace('/<(style|script)>.*?<\/\1>/s', '', raw($f)))); }
function B(array $v = array()): array { static $i = 0; $i++; return bk_get('bs', bk_insert('bs', $v + array('name' => '建物' . $i, 'use_code' => '3ro', 'cap' => '60', 'area' => '400', 'floors' => '1', 'split' => 'no', 'tall' => 'no', 'onestair' => 'no', 'eq' => 'no', 'contact' => '090-SECRET', 'memo' => 'メモSECRET'))); }
$g = fn(string $k, array $v) => bk_guide($v + array('use_code' => '3ro', 'cap' => '60', 'area' => '400', 'floors' => '1', 'split' => 'no', 'tall' => 'no', 'onestair' => 'no', 'eq' => 'yes', 'eq_sougou' => 'yes', 'ov_mgr' => '', 'ov_tou' => '', 'ov_tai' => ''))[$k][0];
$due = function (array $b, string $h) { foreach (bk_dues(bk_get('bs', (int)$b['id'])) as $d) if ($d[1] === $h) return array($d[0], $d[3]); return null; };

echo "■ 日付・数\n";
foreach (array('2026-04-01' => '2026-04-01', '２０２６年４月１日' => '2026-04-01', '令和8年4月1日' => '2026-04-01', '平成元年1月8日' => '1989-01-08', '昭和64年1月8日' => '', '2026-02-29' => '', '20260401' => '2026-04-01', 'きのう' => '') as $k => $w) t('日付 ' . $k, bk_date((string)$k), $w);
foreach (array('６０人' => '60', '1,850' => '1850', '' => '', '-1' => null, '10.5' => null) as $k => $w) t('人数 ' . $k, bk_cnt((string)$k), $w); t('面積は小数も', bk_cnt('299.99㎡', true), '299.99');
t('月末をまたぐ', array(bk_add_months('2025-08-31', 6), bk_add_months('2024-02-29', 12)), array('2026-02-28', '2025-02-28')); t('1年の区切りは4月', array(bk_fy('2026-03-31')[0], bk_fy('2026-04-01')[1]), array('2025-04-01', '2027-03-31'));

echo "■ 目安：防火管理者（10人・30人・50人の境）\n";
foreach (array(array('6ro', '9', 'no'), array('6ro', '10', 'yes'), array('16iA', '10', 'yes'), array('162A', '10', 'yes'), array('3ro', '29', 'no'), array('3ro', '30', 'yes'), array('6ha', '30', 'yes'), array('9i', '30', 'yes'), array('9ro', '49', 'no'), array('9ro', '50', 'yes'), array('12', '49', 'no'), array('15', '50', 'yes'), array('16ro', '50', 'yes'), array('5ro', '49', 'no'), array('3ro', '', 'unknown'), array('', '500', 'unknown'), array('163', '500', 'unknown')) as [$u, $c, $w]) t("防火管理者 $u $c 人", $g('mgr', array('use_code' => $u, 'cap' => $c)), $w);
t('所轄に確かめた結果を先に使う', array($g('mgr', array('cap' => '10', 'ov_mgr' => 'yes')), $g('mgr', array('ov_mgr' => 'no')), $g('kou', array('ov_mgr' => 'no'))), array('yes', 'no', 'no'));
echo "■ 目安：甲種・訓練・再講習・統括・防火対象物点検・点検する人\n";
foreach (array(array('3ro', '299.99', 'no'), array('3ro', '300', 'yes'), array('12', '499', 'no'), array('12', '500', 'yes'), array('6ro', '50', 'yes'), array('3ro', '', 'unknown')) as [$u, $a, $w]) t("甲種 $u $a", $g('kou', array('use_code' => $u, 'area' => $a)), $w);
t('訓練の年2回', array($g('drill', array()), $g('drill', array('use_code' => '15')), $g('drill', array('use_code' => '16i')), $g('drill', array('use_code' => '16ro')), $g('drill', array('cap' => ''))), array('yes', 'no', 'yes', 'no', 'unknown'));
t('再講習は300人から', array($g('sai', array('cap' => '299')), $g('sai', array('cap' => '300')), $g('sai', array('use_code' => '7', 'cap' => '900'))), array('no', 'yes', 'no'));
$T = fn(array $v) => $g('tou', $v + array('split' => 'yes')); t('統括', array($T(array('floors' => '2', 'cap' => '500')), $T(array('floors' => '3', 'cap' => '29')), $T(array('floors' => '3', 'cap' => '30')), $T(array('use_code' => '6ro', 'floors' => '3', 'cap' => '10')), $T(array('use_code' => '16ro', 'floors' => '4', 'cap' => '99')), $T(array('use_code' => '16ro', 'floors' => '5', 'cap' => '50')), $T(array('tall' => 'yes')), $T(array('floors' => '')), $T(array('floors' => '2', 'tall' => '')), $g('tou', array('split' => ''))), array('no', 'no', 'yes', 'yes', 'no', 'yes', 'yes', 'unknown', 'unknown', 'unknown'));
t('防火対象物点検', array($g('tai', array('cap' => '300')), $g('tai', array('cap' => '299')), $g('tai', array('cap' => '30', 'onestair' => 'yes')), $g('tai', array('cap' => '29', 'onestair' => 'yes')), $g('tai', array('onestair' => '')), $g('tai', array('use_code' => '7', 'cap' => '900'))), array('yes', 'no', 'yes', 'no', 'unknown', 'no'));
t('点検する人', array($g('who', array('area' => '999')), $g('who', array('area' => '1000')), $g('who', array('use_code' => '15', 'area' => '1000')), $g('who', array('onestair' => 'yes')), $g('who', array('onestair' => ''))), array('no', 'yes', 'unknown', 'yes', 'unknown'));
t('報告は1年と3年', array(bk_report_months('3ro'), bk_report_months('9ro'), bk_report_months('15'), bk_report_months('')), array(12, 36, 36, 0));

echo "■ 再講習の期限\n";
t('4年前より近い修了：最初の4月1日から5年', bk_sai_due('2024-06-10', '2024-07-01', false), '2030-03-31'); t('4月1日に修了', bk_sai_due('2024-04-01', '2024-05-01', false), '2029-03-31'); t('4年前までに修了：選任から1年', bk_sai_due('2020-07-01', '2024-07-01', false), '2025-06-30'); t('4年に1日足りない', bk_sai_due('2020-07-02', '2024-07-01', false), '2026-03-31');
t('日が無ければ出さない', array(bk_sai_due('', '2024-07-01', false), bk_sai_due('2025-01-01', '2024-07-01', false)), array('', '')); t('選任の後の再講習', bk_sai_due('2025-01-01', '2020-07-01', true), '2030-03-31');

echo "■ 期限：記録が無いことを、していないと書かない\n";
$b = B(array('eq' => 'yes', 'eq_sougou' => 'yes')); $id = (int)$b['id']; t('選任の記録なし', $due($b, '防火管理者の選任')[0], 'over'); t('点検の記録なしは未確認', $due($b, '機器点検')[0], 'unknown'); has('言葉も', json_encode(bk_dues($b), JSON_UNESCAPED_UNICODE), 'まだ記録がありません');
$m = bk_insert('mgrs', array('b_id' => $id, 'kind' => 'bouka', 'name' => '防火 太郎', 'appointed_on' => '2026-05-01', 'course' => 'otsu', 'course_on' => '2026-04-01')); t('届出の日が無い', $due($b, '防火管理者の届出')[0], 'unknown'); t('甲種が要る建物に乙種', $due($b, '防火管理者の資格')[0], 'over'); bk_update('mgrs', $m, array('course' => 'kou', 'filed_on' => '2026-05-02')); t('そろえば消える', array($due($b, '防火管理者の届出'), $due($b, '防火管理者の資格')), array(null, null));
bk_insert('insps', array('b_id' => $id, 'kind' => 'kiki', 'done_on' => '2026-08-31', 'reported_on' => '')); t('機器点検の6か月後', $due($b, '機器点検'), array('ok', '2027-02-28')); t('報告した日が無い', $due($b, '設備の点検の報告')[0], 'unknown'); bk_insert('insps', array('b_id' => $id, 'kind' => 'sougou', 'done_on' => '2025-12-01', 'reported_on' => '2025-12-20')); t('総合点検は過ぎた・報告も過ぎた', array($due($b, '総合点検'), $due($b, '設備の点検の報告')), array(array('over', '2026-12-01'), array('over', '2026-12-20')));
bk_update('bs', $id, array('use_code' => '15')); t('3年に1回の区分', $due($b, '設備の点検の報告'), array('ok', '2028-12-20')); bk_update('bs', $id, array('use_code' => '3ro'));

echo "■ 消防計画：あとで変わったこと\n";
$p = bk_insert('plans', array('b_id' => $id, 'kind' => 'bouka', 'why' => 'new', 'made_on' => '2026-05-03', 'filed_on' => '2026-05-10', 'snap' => json_encode(bk_snap(bk_get('bs', $id))))); t('変わっていない', bk_changed(bk_get('bs', $id)), array()); bk_update('bs', $id, array('cap' => '80')); t('人数が変わった', bk_changed(bk_get('bs', $id)), array('収容人員' => array('60', '80'))); t('知らせる', $due($b, '消防計画の見直し')[0], 'near'); bk_update('bs', $id, array('cap' => '60'));

echo "■ 訓練\n";
$R = fn(array $v) => bk_insert('drills', $v + array('b_id' => $id, 'kind' => 'drill', 'k_fire' => 1, 'k_evac' => 1)); $st = fn(int $i, bool $must = true) => bk_drill_state(bk_get('drills', $i), $must)[0];
t('通報の日が無い訓練は未確認', array($st($x = $R(array('done_on' => '2026-10-01'))), $st($x, false)), array('unknown', 'ok')); t('通報が訓練より後', $st($R(array('done_on' => '2026-10-02', 'notify_on' => '2026-10-03'))), 'over'); t('予定：14日前から知らせる', array($st($R(array('plan_on' => '2027-01-09'))), $st($R(array('plan_on' => '2027-01-10'))), $st($R(array('plan_on' => '2027-01-09', 'notify_on' => '2026-12-20'))), $st($R(array('plan_on' => '2026-12-25')))), array('near', 'gray', 'gray', 'over'));
$R(array('done_on' => '2026-11-01', 'status' => 'draft')); $R(array('done_on' => '2026-03-31')); $R(array('done_on' => '2026-11-02', 'kind' => 'edu', 'k_fire' => 0, 'k_evac' => 0, 'k_other' => '教育')); t('回数に、下書き・前の年・教育・予定を入れない', bk_drill_count($id, '2026-04-01', '2027-03-31'), array(2, 2, 0, 2));
$c = fn(string $t, array $v) => bk_check_child($t, bk_read(bk_spec($t), $v)[0]); has('予定も行った日も無い', $c('drill', array('kind' => 'drill', 'k_fire' => '1')), '予定の日か、行った日'); has('先の日に行った', $c('drill', array('kind' => 'drill', 'k_fire' => '1', 'done_on' => '2026-12-27')), '今日より先'); has('教育に訓練の印', $c('drill', array('kind' => 'edu', 'k_fire' => '1', 'done_on' => '2026-12-01')), '教育・研修には'); has('中身が無い', $c('drill', array('kind' => 'drill', 'done_on' => '2026-12-01')), '訓練の種類に印');
has('解任が選任より前', $c('mgr', array('kind' => 'bouka', 'name' => 'x', 'appointed_on' => '2026-05-01', 'end_on' => '2026-04-01')), 'より前'); has('報告が点検より前', $c('insp', array('kind' => 'kiki', 'done_on' => '2026-05-01', 'reported_on' => '2026-04-01')), 'より前');

echo "■ 言い切りの言葉\n";
foreach (array('消防法に適合しています', '法令上の問題はありません', '違反なし', '違反はない', '防火は万全です', '安全を証明する') as $s) t('止める：' . $s, bk_claim($s) !== '', true); foreach (array('指摘はありませんでした', '修了証明書の写し', '避難口の前に物があった', '所轄に確かめる') as $s) t('止めない：' . $s, bk_claim($s), '');
$v = array('src' => 'insp', 'found_on' => '2026-12-01', 'what' => '直したので違反はありません'); has('印が無ければ止める', $c('find', $v), '言い切りの言葉'); t('読み直せば通す', $c('find', $v + array('claim_ok' => '1')), '');

echo "■ 指摘：3つそろうまで、まだ\n";
$F = fn(array $v) => bk_find_state(bk_get('finds', bk_insert('finds', $v + array('b_id' => $id, 'src' => 'other', 'found_on' => '2026-12-01', 'what' => '試験の指摘'))))[0]; t('状態', array($F(array()), $F(array('plan_on' => '2026-12-25')), $F(array('fixed_on' => '2026-12-02')), $F(array('fixed_on' => '2026-12-02', 'fixed_how' => 'x')), $F(array('fixed_on' => '2026-12-02', 'fixed_how' => 'x', 'checked_by' => 'y')), $F(array('status' => 'draft'))), array('notfixed', 'over', 'near', 'near', 'fixed', 'draft'));

echo "■ 日常の確認\n";
bk_add_items($id); $it = bk_items($id); t('はじめの項目は12', count($it), 12); [$mk, $e] = bk_read_marks($it, array($it[0]['id'] => 'ok', $it[1]['id'] => 'ng'), array()); has('気になるに中身が要る', $e, '見つけたことを書いて'); [$mk, $e] = bk_read_marks($it, array($it[0]['id'] => 'ok', $it[1]['id'] => 'ng', $it[2]['id'] => 'zz'), array($it[1]['id'] => '吸い殻が残っていた')); t('押していない項目は入れない', array(count($mk), $e), array(2, ''));
$k = bk_insert('checks', array('b_id' => $id, 'on_date' => '2026-12-20', 'person' => '見回 次郎', 'marks' => json_encode($mk))); t('指摘に1件・2回目は足さない', array(bk_marks_to_finds($id, $k, '2026-12-20', $mk), bk_marks_to_finds($id, $k, '2026-12-20', $mk)), array(1, 0)); $k2 = bk_insert('checks', array('b_id' => $id, 'on_date' => '2026-12-20', 'person' => '見回 三郎', 'marks' => json_encode(array($it[1]['id'] => array('ok', '', 'x'))))); [, $d, $who] = bk_month($id, '2026-12'); t('同じ日は「気になる」を残す・2人', array($d[20][$it[1]['id']], count($who[20]), $d[20][$it[2]['id']] ?? ''), array('ng', 2, ''));
bk_update('bs', $id, array('check_alert' => '6')); t('6日記録が無いと知らせる', $due($b, '日常の確認')[0], 'near'); bk_update('bs', $id, array('check_alert' => '7')); t('7日ならまだ', $due($b, '日常の確認'), null); bk_update('items', (int)$it[5]['id'], array('off_on' => '2026-12-01')); t('止めた項目で記録の無いものは表に出さない', isset(bk_month($id, '2026-12')[0][$it[5]['id']]), false);

echo "■ 記録の綴り\n";
$n0 = array_column(bk_binder(bk_get('bs', $id), '2026-04-01', '2027-03-31'), 2, 0); t('数', array($n0['8イ'], $n0['8ト'], $n0['8ヘ'], $n0['1の2'], $n0['8ロ']), array(1, 2, 1, 0, 1));

echo "■ 出してはいけないもの\n";
$out = ''; foreach (array_keys(bk_csv_names()) as $x) bk_csv_rows($x, function (array $r) use (&$out): void { $out .= implode(',', array_map('strval', $r)) . "\n"; }); has('CSV に連絡先を出さない', $out, '090-SECRET', false); has('CSV に事務のメモを出さない', $out, 'メモSECRET', false);
foreach (array('month', 'blank', 'binder', 'report', 'year') as $f) { $_GET = array('f' => $f, 'b' => (string)$id, 'ym' => '2026-12'); $x = raw(fn() => bk_page_print(0)); t("印刷 $f に連絡先とメモが無い・最後まで出る", array(str_contains($x, 'SECRET'), str_contains($x, '</html>')), array(false, true)); has("印刷 $f に、証明ではないと書く", $x, '判定や証明ではありません'); } $_GET = array();
$js = ''; foreach (array('summary', 'buildings', 'building', 'due', 'drills', 'findings', 'checks', 'rules') as $x) $js .= json_encode(bk_mcp_cmd($x, array('building_id' => $id, 'include_fixed' => true)), JSON_UNESCAPED_UNICODE); foreach (array('SECRET', '防火 太郎', '見回 次郎') as $x) has("AI に $x を出さない", $js, $x, false);
bk_insert('finds', array('b_id' => $id, 'src' => 'other', 'found_on' => '2026-12-03', 'what' => '防火太郎さんに伝えた', 'place' => '電話 090-1234-5678')); $x = json_encode(bk_mcp_cmd('findings', array('building_id' => $id)), JSON_UNESCAPED_UNICODE); has('書いた文の中の名前を出さない', $x, '太郎', false); has('電話番号を出さない', $x, '1234', false);

echo "■ AI の下書き\n";
$r = bk_mcp_cmd('draft_drill', array('building_id' => $id, 'done_on' => '2026-12-10', 'k_fire' => true)); t('訓練の下書き', bk_get('drills', (int)$r['drill_id'])['status'], 'draft'); t('回数に入らない', bk_drill_count($id, '2026-04-01', '2027-03-31')[0], 2); t('先の日を断る', bk_mcp_cmd('draft_drill', array('building_id' => $id, 'done_on' => '2027-01-01', 'k_fire' => true))['_code'], 422); t('言い切りを断る', bk_mcp_cmd('draft_comment', array('building_id' => $id, 'month' => '2026-12', 'comment' => '法令に適合しています'))['_code'], 422); t('無い建物', bk_mcp_cmd('building', array('building_id' => 9999))['_code'], 404); t('無い命令', bk_mcp_cmd('delete', array())['_code'], 404);
bk_mcp_cmd('draft_comment', array('building_id' => $id, 'month' => '2026-12', 'comment' => '記録が続いています')); has('ひとことの下書きは、報告の印刷に出ない', raw(fn() => bk_print_report(bk_get('bs', $id), '2026-12')), '記録が続いています', false);

echo "■ 役割：建物の担当は、自分の建物だけ\n";
$o = B(); $oid = (int)$o['id']; $fo = bk_insert('finds', array('b_id' => $oid, 'src' => 'other', 'found_on' => '2026-12-01', 'what' => 'ほかの建物の指摘')); $hs = password_hash('site-pass-long', PASSWORD_DEFAULT); bk_update('bs', $id, array('pass_hash' => $hs)); $_SESSION = array('bk_in' => bk_fp('site' . $id, $hs), 'bk_site' => $id);
t('役割', array(bk_role(), bk_office(), bk_site_id()), array('site', false, $id)); t('ほかの建物・ほかの記録は開けない', array(bk_b($oid), bk_rec('finds', $fo), bk_b($id) !== null), array(null, null, true)); t('番号を変えても自分の建物だけ', array(array_unique(array_column(bk_finds($oid), 'b_id')), count(bk_bs(true))), array(array($id), 1)); $_SESSION['bk_site'] = $oid; t('建物の番号だけ書きかえても入れない', bk_role(), ''); $_SESSION['bk_site'] = $id; bk_update('bs', $id, array('end_on' => '2026-12-26')); t('受け持ちを終えると入れない', bk_role(), ''); bk_update('bs', $id, array('end_on' => '', 'pass_hash' => password_hash('new-pass-longer', PASSWORD_DEFAULT))); t('合言葉を変えると入り直し', bk_role(), ''); $office();

echo "■ CSV\n";
foreach (array('=1+1' => "'=1+1", '　＝1' => "'　＝1", '-5' => '-5', '@x' => "'@x", '東館' => '東館') as $k0 => $w) t('CSV ' . $k0, bk_csv_cell((string)$k0), $w);
foreach (array('(3)項ロ' => '3ro', '（６）項ハ' => '6ha', '(16)項イ' => '16i', '(2)項ニ' => '2', '(12)項イ' => '12', '(9)項ロ' => '9ro', '' => '', '飲食店' => null) as $k0 => $w) t('区分 ' . $k0, bk_import_use_code((string)$k0), $w);
$h = implode(',', bk_import_cols()) . "\n"; [$a, $e] = bk_import($h . "取込ビル,株式会社取込,愛知県,見本市1,見本署,(16)項イ,120,1500,5,分かれている,超えない,違う,ある,ある\n取込店,,,,,,,,,,,,,\n"); t('入る', array($a, $e), array(2, array())); $x = bk_one("SELECT * FROM bs WHERE name = '取込店'"); t('空は未確認のまま・項目も入る', array($x['use_code'], $x['cap'], count(bk_items((int)$x['id']))), array('', '', 12));
$c0 = bk_count('SELECT COUNT(*) FROM bs'); [$a, $e] = bk_import($h . "良い店,,,,,(4)項,40,,,,,,,\n悪い店,,,,,飲食店,40,,,,,,,\n"); t('1行でも読めなければ何も入れない', array($a, count($e), bk_count('SELECT COUNT(*) FROM bs')), array(0, 1, $c0)); has('行の番号を出す', $e[0], '3 行目'); t('Shift_JIS', bk_import(mb_convert_encoding("建物の名前\n別の店\n", 'SJIS-win', 'UTF-8'))[0], 1); t('同じ名前を断る', bk_import("建物の名前\n別の店\n")[0], 0);

echo "■ 建物1つの書き出しと、消すこと\n";
$d = B(array('name' => '消す建物')); $e2 = B(array('name' => '残す建物')); foreach (array($d, $e2) as $x) { $i = (int)$x['id']; bk_add_items($i); foreach (array('mgrs' => array('kind' => 'bouka', 'name' => 'ERASE' . $i), 'plans' => array('kind' => 'bouka'), 'drills' => array('kind' => 'drill', 'done_on' => '2026-12-01'), 'insps' => array('kind' => 'kiki', 'done_on' => '2026-12-01'), 'finds' => array('src' => 'other', 'found_on' => '2026-12-01', 'what' => 'ERASE' . $i), 'notes' => array('kind' => 'kouji', 'body' => 'ERASE' . $i), 'checks' => array('on_date' => '2026-12-01', 'person' => 'ERASE' . $i, 'marks' => '{"1":["ok","","火の元"]}'), 'reports' => array('ym' => '2026-12'), 'docs' => array('kind' => 'zumen')) as $t => $v) bk_insert($t, $v + array('b_id' => $i)); @mkdir(bk_dir() . '/files', 0777, true); file_put_contents(bk_dir() . "/files/e$i.jpg", 'x'); bk_insert('files', array('b_id' => $i, 'owner' => 'doc', 'owner_id' => 1, 'name' => 'x', 'path' => "e$i.jpg")); bk_log($i, 'ERASE' . $i); }
$di = (int)$d['id']; $ei = (int)$e2['id']; foreach (array_keys(bk_csv_names()) as $x) if ($x !== 'sample') { $o = array(); bk_csv_rows($x, function (array $r) use (&$o): void { $o[] = $r; }, $di); $c = $x === 'bs' ? 1 : 0; t("1棟だけ：$x", array(count($o) > 1, array_values(array_unique(array_map(fn($r) => $x === 'bs' ? $r[1] : $r[0], array_slice($o, 1))))), array(true, array('消す建物'))); }
$tb = array('files', 'reports', 'docs', 'checks', 'items', 'logs', 'mgrs', 'plans', 'drills', 'insps', 'finds', 'notes'); $cn = fn(int $i) => array_map(fn($t) => bk_count("SELECT COUNT(*) FROM $t WHERE b_id = ?", array($i)), $tb); $be = $cn($ei); bk_erase($di);
t('記録がどの表にも残らない', array(array_sum($cn($di)), bk_get('bs', $di), is_file(bk_dir() . "/files/e$di.jpg")), array(0, null, false)); t('ほかの建物はそのまま', array($cn($ei), min($be) > 0, is_file(bk_dir() . "/files/e$ei.jpg")), array($be, true, true));
$raw = ''; foreach (glob(bk_dir() . '/kbouka.sqlite*') as $f) $raw .= (string)file_get_contents($f); t('データのファイルにも、消した名前が残らない', array(str_contains($raw, "ERASE$di"), str_contains($raw, "ERASE$ei")), array(false, true));

echo "■ 画面が最後まで出る\n";
foreach (array('home', 'due', 'bs', 'drills', 'insps', 'finds', 'reports', 'rules', 'settings', 'import', 'check', 'month') as $x) { $s = raw('bk_page_' . $x); t("画面 $x", array(str_contains($s, '</html>'), str_contains($s, 'Warning')), array(true, false)); }
$doc = is_file(__DIR__ . '/../docs/03_sources.md') ? (string)file_get_contents(__DIR__ . '/../docs/03_sources.md') : ''; t('出どころの書き出しが画面と同じ', array_values(array_filter(array_merge(array_column(bk_rule_rows(), 1), array_column(bk_ask_rows(), 1), array_column(bk_laws(), 'ver'), array_column(bk_sources(), 1)), fn($w) => !str_contains($doc, $w))), array());
$log = (string)ob_get_clean(); echo $log; echo $bad ? "\nNG " . count($bad) . "（$n 件）\n" : "\nOK（$n 件）\n"; exit($bad ? 1 : 0);
