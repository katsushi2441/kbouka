<?php
/**
 * Kurage 防火管理台帳 — 印刷（独自の書式。法令の様式や届出書の写しではない）。
 * 日常の確認の表・空の用紙・訓練の記録・記録の綴りの目次・年間の予定・月の報告。
 * 記録の無い所は空か「記録なし」と印刷し、異常が無いようには書かない。連絡先と事務のメモは、どの紙にも出さない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function bk_print_head(string $title, bool $land = false): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    if (!BK_DEMO) header('X-Robots-Tag: noindex');
    $w = $land ? '277mm' : '190mm';
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!BK_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:A4 ' . ($land ? 'landscape' : 'portrait') . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Noto Sans CJK JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#f0ebe8}'
       . '.sheet{background:#fff;max-width:' . $w . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}.sheet+.sheet{break-before:page}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid #a84a2a;padding-left:2mm;break-after:avoid}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}tr{break-inside:avoid}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#f6ece7;font-weight:700;font-size:8.5pt}thead{display:table-header-group}.nw{white-space:nowrap}.num{text-align:right;white-space:nowrap}'
       . '.un{font-weight:700;text-decoration:underline}.foot{font-size:8pt;color:#333;margin-top:3mm;border-top:1px solid #999;padding-top:2mm}.bar{max-width:' . $w . ';margin:10px auto 0;display:flex;gap:8px;flex-wrap:wrap;padding:0 6px}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #a84a2a;background:#fff;color:#6d2c16;text-decoration:none;cursor:pointer}'
       . '.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}.box{border:1px solid #000;padding:2mm 3mm;margin:0 0 3mm;white-space:pre-wrap}.ph{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3mm;margin:0 0 3mm}.ph figure{margin:0;break-inside:avoid}.ph img{width:100%;height:42mm;object-fit:contain;background:#f2f4f3;border:1px solid #999}.ph figcaption{font-size:8pt}'
       . '.mut{font-size:8.5pt}table.mon td.n,table.mon th.n{text-align:center;padding:1mm .3mm;font-size:8pt}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}.scroll-x{overflow-x:auto}.ph{grid-template-columns:repeat(2,minmax(0,1fr))}}'
       . '</style></head><body>';
}
function bk_print_bar(string $more = '', bool $open = true): void { echo '<div class="bar"><button onclick="print()">印刷する</button>' . $more . '<a href="' . h(bk_u()) . '">台帳に戻る</a></div>' . ($open ? '<div class="sheet">' : ''); }
function bk_print_foot(string $more = '', bool $end = true): void { echo '<p class="foot">' . ($more !== '' ? h($more) . '<br>' : '') . h(bk_disclaimer()) . '</p></div>' . ($end ? '</body></html>' : ''); }
function bk_un(string $s, string $w = '未確認'): string { return $s !== '' ? nl2br(h($s)) : '<span class="un">' . h($w) . '</span>'; }
function bk_ptable(array $head, array $rows, string $empty): string
{
    if (!$rows) return '<p>' . h($empty) . '</p>';
    $o = '<div class="scroll"><table><thead><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td' . (preg_match('/^\d{4}-\d\d-\d\d$/', (string)$c) ? ' class="nw"' : '') . '>' . $c . '</td>'; $o .= '</tr>'; } return $o . '</tbody></table></div>';
}
function bk_prows(array $a): string { $o = '<table>'; foreach ($a as $k => $v) $o .= '<tr><th style="width:42mm">' . h($k) . '</th><td>' . $v . '</td></tr>'; return $o . '</table>'; }
function bk_print_from(): string { return '<p class="from">' . h(BK_ORG_NAME) . (BK_ORG_ADDR !== '' ? '<br>' . h(BK_ORG_ADDR) : '') . (BK_ORG_TEL !== '' ? '<br>電話 ' . h(BK_ORG_TEL) : '') . '<br>作成日 ' . h(bk_today()) . '</p>'; }
function bk_ptitle(string $t, string $sub = ''): string { return '<h1>' . h($t) . '</h1><p>' . h(BK_ORG_NAME . '　作成日 ' . bk_today() . ($sub !== '' ? '　' . $sub : '')) . '</p>'; }

function bk_page_print(int $id): void
{
    $f = bk_get_s('f'); $bid = bk_site_id() ?: bk_get_i('b'); $b = $bid ? bk_b($bid) : null; $ym = bk_ym(bk_get_s('ym')) ?: substr(bk_today(), 0, 7);
    if ($f === 'drill') { $d = bk_rec('drills', $id); if ($d && $d['status'] === '') { bk_print_drill($d, bk_b((int)$d['b_id'])); return; } }
    if ($f === 'year' && ($b || (bk_office() && !$bid))) { bk_print_year($b ? array($b) : bk_bs()); return; }
    if ($b && ($f === 'month' || $f === 'blank')) { bk_print_month($b, $ym, $f === 'blank'); return; }
    if ($b && $f === 'binder') { bk_print_binder($b); return; }
    if ($f === 'report') { if (!bk_office()) { bk_404('この印刷は、事務の合言葉で入ったときだけ開けます', 403); return; } if ($b) { bk_print_report($b, $ym); return; } }
    bk_404('印刷するものが見つかりません');
}
/** 日常の確認の、1か月の表（$blank なら手で書く空の用紙）。 */
function bk_print_month(array $b, string $ym, bool $blank): void
{
    [$it, $d, $who] = bk_month((int)$b['id'], $ym); if ($blank) { $it = array(); foreach (bk_items((int)$b['id']) as $i) $it[(int)$i['id']] = array($i['name'], $i['freq'], ''); } $n = (int)date('t', strtotime($ym . '-01 12:00')); $w = array('日', '月', '火', '水', '木', '金', '土');
    bk_print_head('日常の確認 ' . $b['name'] . ' ' . $ym, true); bk_print_bar('<a href="' . h(bk_u('month', array('b' => $b['id'], 'ym' => $ym))) . '">月の表に戻る</a>'); echo bk_ptitle('日常の火元・避難経路などの確認　' . (int)substr($ym, 0, 4) . '年' . (int)substr($ym, 5) . '月', $b['name']);
    echo '<div class="scroll"><table class="mon"><thead><tr><th style="width:62mm">項目</th><th style="width:10mm">回数</th>'; for ($i = 1; $i <= $n; $i++) echo '<th class="n">' . $i . '<br>' . $w[(int)date('w', strtotime($ym . '-' . sprintf('%02d', $i) . ' 12:00'))] . '</th>'; echo '</tr></thead><tbody>';
    foreach ($it as $k => $x) { echo '<tr><td>' . h($x[0]) . '</td><td class="nw">' . h(bk_freqs()[$x[1]] ?? '') . '</td>'; for ($i = 1; $i <= $n; $i++) echo '<td class="n">' . ($blank ? '' : bk_sym($d[$i][$k] ?? '')) . '</td>'; echo '</tr>'; }
    echo '<tr><td colspan="2">確認した人' . ($blank ? '（印か名字）' : '（人数。名前は下の表）') . '</td>'; for ($i = 1; $i <= $n; $i++) echo '<td class="n"' . ($blank ? ' style="height:9mm"' : '') . '>' . ($blank ? '' : (isset($who[$i]) ? count($who[$i]) : '')) . '</td>'; echo '</tr></tbody></table></div><p>○ 異常なし　× 気になる　－ 見られない　空 記録なし</p>';
    if ($blank) echo '<h2>気になったこと</h2><table><tr><th style="width:20mm">日</th><th>場所・中身</th><th style="width:70mm">直した日・したこと</th></tr>' . str_repeat('<tr><td style="height:9mm"></td><td></td><td></td></tr>', 5) . '</table>';
    else {
        $r = array(); foreach ($who as $i => $p) $r[] = $i . '日 ' . implode('・', $p); echo '<h2>確認した人</h2><p>' . ($r ? h(implode('　', $r)) : '記録なし') . '</p><h2>気になったこと</h2>' . bk_ptable(array('日', '項目', '中身', 'いま'), array_map(fn($f) => array(h($f['found_on']), h($f['place']), nl2br(h($f['what'])), h(bk_find_state($f)[1])), array_values(array_filter(bk_finds((int)$b['id']), fn($f) => $f['src'] === 'check' && substr($f['found_on'], 0, 7) === $ym))), '「気になる」の記録はありません。');
    }
    bk_print_foot('空の日は、確認したかどうかの記録が無い日です。項目は、建物で決めたものです。');
}
function bk_print_drill(array $d, array $b): void
{
    $m = bk_must_call($b); bk_print_head('訓練の記録 ' . $b['name']); bk_print_bar('<a href="' . h(bk_u('edit', array('t' => 'drill', 'id' => $d['id']))) . '">記録に戻る</a>'); echo bk_ptitle($d['kind'] === 'edu' ? '防火の教育・研修の記録' : '自衛消防訓練の記録', $b['name']);
    echo bk_prows(array('建物' => h($b['name']) . '<br>' . h($b['pref'] . $b['address']), '防火管理者' => bk_un(bk_mgr_now((int)$b['id'])['name'] ?? ''), '予定の日' => h($d['plan_on'] ?: '－'), '行った日' => bk_un($d['done_on'], 'まだ行っていない'), '中身' => h(bk_drill_what($d)), '想定' => bk_un($d['scene'])) + ($d['kind'] === 'drill' ? array('消防機関への通報' => $d['notify_on'] !== '' ? h($d['notify_on'] . '　' . (bk_notify_ways()[$d['notify_how']] ?? '方法は未確認') . '　' . $d['notify_to']) : ($m ? bk_un('') : '記録なし')) : array()) + array('参加した人数' => bk_un($d['people'] !== '' ? $d['people'] . '人' : ''), '指揮した人' => bk_un($d['leader']), '避難にかかった時間' => bk_un($d['evac_time'], '記録なし'), 'できたこと' => bk_un($d['good'], '記録なし'), '次に直すこと' => bk_un($d['bad'], '記録なし')));
    $p = array_filter(bk_files('drill', (int)$d['id']), fn($f) => $f['mime'] === 'image/jpeg'); if ($p) { echo '<h2>写真</h2><div class="ph">'; foreach (array_slice($p, 0, 6) as $f) echo '<figure><img src="' . h(bk_u('file', array('id' => $f['id']))) . '" alt=""><figcaption>' . h($f['caption']) . '</figcaption></figure>'; echo '</div>'; }
    echo '<table><tr><th style="width:42mm">防火管理者の確認</th><td style="height:14mm"></td><th style="width:42mm">管理権原者の確認</th><td></td></tr></table>'; bk_print_foot('消防署へ出す通報書・届出書の様式ではありません。');
}
/** 規則 第4条の2の4第2項の並びの目次。 */
function bk_print_binder(array $b): void
{
    [$fa, $fz, $fl] = bk_fy(bk_date(bk_get_s('on')) ?: bk_today()); $id = (int)$b['id']; $g = bk_guide($b)['tai']; $q = fn(int $k) => array('f' => 'binder', 'b' => $id, 'on' => bk_add_months($fa, $k)); bk_print_head('防火管理の記録の綴り ' . $b['name']); bk_print_bar('<a href="' . h(bk_u('print', $q(-12))) . '">前の年</a><a href="' . h(bk_u('print', $q(12))) . '">次の年</a>'); echo bk_ptitle('防火管理の記録の綴り（目次）', $b['name'] . '　' . $fl);
    echo '<p>防火管理維持台帳に綴るものの並び（消防法施行規則 第4条の2の4第2項）に合わせて、この台帳にある記録の数を並べたものです。防火対象物点検の対象の建物に、この綴りの決まりがあります（この建物は「' . h($g[4] === 'asked' ? array('yes' => '要る', 'no' => '要らない')[$g[0]] . '（所轄に確かめた）' : bk_guide_word($g[0])) . '」）。</p>';
    echo bk_ptable(array('号', '綴るもの', 'この台帳にある数', '数え方'), array_map(fn($r) => array(h($r[0]), h($r[1]), $r[2] ? '<b>' . $r[2] . '</b>' : '<span class="un">記録なし</span>', h($r[3])), bk_binder($b, $fa, $fz)), '');
    echo '<h2>選任</h2>' . bk_ptable(array('種類', '氏名', '選任した日', '届出の日', '講習・修了した日', '解任'), array_map(fn($m) => array(h(bk_mgr_kinds()[$m['kind']]), h($m['name']), h($m['appointed_on']), bk_un($m['filed_on']), bk_un(bk_courses()[$m['course']] ?? '') . '<br>' . h($m['course_on']), h($m['end_on'])), bk_mgrs($id)), '記録なし');
    echo '<h2>消防計画</h2>' . bk_ptable(array('種類', '作った日', '届出の日', '受付の番号'), array_map(fn($p) => array(h(bk_plan_kinds()[$p['kind']] . '（' . bk_plan_whys()[$p['why']] . '）'), h($p['made_on']), bk_un($p['filed_on']), h($p['filed_no'])), bk_plans($id)), '記録なし');
    echo '<h2>訓練・教育（' . h($fl) . '）</h2>' . bk_ptable(array('行った日', '中身', '通報した日', '人数'), array_map(fn($d) => array(h($d['done_on']), h(($d['kind'] === 'edu' ? '教育：' : '') . bk_drill_what($d)), $d['kind'] === 'edu' ? '' : bk_un($d['notify_on'], '記録なし'), h($d['people'])), bk_drills($id, "d.status = '' AND d.done_on BETWEEN ? AND ?", array($fa, $fz))), '記録なし');
    echo '<h2>設備と建物の点検（' . h($fl) . '）</h2>' . bk_ptable(array('点検した日', '種類', '会社・人', '結果', '報告した日'), array_map(fn($i) => array(h($i['done_on']), h(bk_insp_kinds()[$i['kind']] ?? ''), h($i['vendor'] . ' ' . $i['person']), bk_un(bk_insp_results()[$i['result']] ?? ''), bk_un($i['reported_on'])), array_values(array_filter(bk_insps($id), fn($i) => $i['done_on'] >= $fa && $i['done_on'] <= $fz))), '記録なし');
    echo '<h2>まだ直していない指摘</h2>' . bk_ptable(array('見つけた日', '場所', '中身', 'いま'), array_map(fn($f) => array(h($f['found_on']), h($f['place']), nl2br(h($f['what'])), h(bk_find_state($f)[1])), array_values(array_filter(bk_finds($id, true), fn($f) => $f['status'] === ''))), 'この台帳には、まだの指摘の記録はありません。'); bk_print_foot('数は、この台帳に入っている記録の数です。綴るものがそろっているかは、所轄の消防署か防火対象物点検資格者に確かめてください。');
}
/** 1年の予定（建物ごと）。期限の目安と、訓練の予定。 */
function bk_print_year(array $bs): void
{
    $t = substr(bk_today(), 0, 7) . '-01'; $ms = array(); for ($i = 0; $i < 12; $i++) $ms[] = substr(bk_add_months($t, $i), 0, 7); bk_print_head('防火管理の年間の予定', true); bk_print_bar(); echo bk_ptitle('防火管理の年間の予定', $ms[0] . ' から 12か月'); $rows = array();
    foreach ($bs as $b) {
        $c = array_fill_keys($ms, array()); $late = array();
        foreach (bk_dues($b) as $d) { if ($d[3] === '' || $d[1] === '指摘') continue; $m = substr($d[3], 0, 7); $w = h($d[1]) . '<br>' . h(substr($d[3], 5)); if ($d[0] === 'over' && $m < $ms[0]) $late[] = $w; elseif (isset($c[$m])) $c[$m][] = $w; }
        foreach (bk_drills((int)$b['id'], "d.done_on = '' AND d.status = ''") as $d) { $m = substr($d['plan_on'], 0, 7); if (isset($c[$m]) && !in_array(bk_drill_state($d, bk_must_call($b))[0], array('over', 'near'), true)) $c[$m][] = h(bk_drill_types()[$d['kind']]) . '<br>' . h(substr($d['plan_on'], 5)); }
        $rows[] = array_merge(array('<b>' . h($b['name']) . '</b>', implode('<br>', $late)), array_map(fn($x) => implode('<br>', $x), array_values($c)));
    }
    echo '<style>table{table-layout:fixed}th:first-child{width:36mm}</style>' . bk_ptable(array_merge(array('建物', '過ぎた'), array_map(fn($m) => (int)substr($m, 5) . '月', $ms)), $rows, '建物はまだありません。'); bk_print_foot('日付は、入っている記録から数えた目安です。記録の無いものと、区分が未確認のものは出ません。');
}
/** 月の報告の中身（画面と印刷で同じ）。 */
function bk_report_body(array $b, string $ym): string
{
    $id = (int)$b['id']; [$it, $d, $who] = bk_month($id, $ym); $a = $ym . '-01'; $z = date('Y-m-t', strtotime($a . ' 12:00')); $o = '<h2>日常の確認</h2><p>記録のある日：' . count($who) . ' 日（' . (int)date('t', strtotime($a . ' 12:00')) . ' 日のうち）</p>';
    $r = array(); foreach ($it as $k => $x) { $c = array('ok' => 0, 'ng' => 0, 'na' => 0); foreach ($d as $y) if (isset($y[$k])) $c[$y[$k]]++; $r[] = array(h($x[0]), h(bk_freqs()[$x[1]] ?? ''), $c['ok'] . '日', $c['ng'] ? '<b>' . $c['ng'] . '日</b>' : '0日', $c['na'] . '日'); } $o .= bk_ptable(array('項目', '回数', '異常なし', '気になる', '見られない'), $r, '項目はありません。');
    $o .= '<h2>訓練・教育</h2>' . bk_ptable(array('行った日', '中身', '人数', '次に直すこと'), array_map(fn($x) => array(h($x['done_on']), h(bk_drill_what($x)), h($x['people']), nl2br(h($x['bad']))), bk_drills($id, "d.status = '' AND d.done_on BETWEEN ? AND ?", array($a, $z))), 'この月の記録はありません。');
    $o .= '<h2>点検</h2>' . bk_ptable(array('点検した日', '種類', '結果', '報告した日'), array_map(fn($i) => array(h($i['done_on']), h(bk_insp_kinds()[$i['kind']] ?? ''), bk_un(bk_insp_results()[$i['result']] ?? ''), bk_un($i['reported_on'], 'まだ')), array_values(array_filter(bk_insps($id), fn($i) => $i['done_on'] >= $a && $i['done_on'] <= $z))), 'この月の記録はありません。');
    $f = array_values(array_filter(bk_finds($id), fn($x) => $x['status'] === '' && $x['found_on'] <= $z && (bk_find_open($x) || ($x['fixed_on'] >= $a && $x['fixed_on'] <= $z) || $x['found_on'] >= $a))); $o .= '<h2>指摘と直した記録</h2>' . bk_ptable(array('見つけた日', '場所', '中身', '直した中身', 'いま'), array_map(fn($x) => array(h($x['found_on']), h($x['place']), nl2br(h($x['what'])), nl2br(h($x['fixed_how'])), h(bk_find_state($x)[1])), $f), 'この月の記録はありません。');
    $p = array(); foreach (array_merge(array_map(fn($x) => array('find', $x['id']), $f), array_map(fn($x) => array('drill', $x['id']), bk_drills($id, "d.status = '' AND d.done_on BETWEEN ? AND ?", array($a, $z)))) as [$ow, $oi]) foreach (bk_files($ow, (int)$oi, true) as $x) if ($x['mime'] === 'image/jpeg') $p[] = $x; if ($p) { $o .= '<h2>写真</h2><div class="ph">'; foreach (array_slice($p, 0, 9) as $x) $o .= '<figure><img src="' . h(bk_u('file', array('id' => $x['id']))) . '" alt="" style="max-width:100%"><figcaption>' . h($x['caption']) . '</figcaption></figure>'; $o .= '</div>'; }
    return $o . '<h2>期限と確かめること（作成日の時点）</h2>' . bk_ptable(array('状態', 'こと', '中身', '日'), array_map(fn($x) => array(h(bk_due_word($x[0])), h($x[1]), h($x[2]), h($x[3])), array_values(array_filter(bk_dues($b), fn($x) => $x[0] !== 'ok' && $x[1] !== '指摘'))), '知らせることはありません（入っている記録の範囲で）。');
}
function bk_print_report(array $b, string $ym): void
{
    $r = bk_one('SELECT * FROM reports WHERE b_id = ? AND ym = ?', array($b['id'], $ym)); bk_print_head($ym . ' 防火管理の記録の報告 ' . $b['name']); bk_print_bar('<a href="' . h(bk_u('report', array('b' => $b['id'], 'ym' => $ym))) . '">報告の画面に戻る</a>');
    echo '<p class="to">' . h($b['client'] !== '' ? $b['client'] : $b['name']) . '　御中</p>' . bk_print_from() . '<h1>防火管理の記録の報告　' . (int)substr($ym, 0, 4) . '年' . (int)substr($ym, 5) . '月</h1><p>建物：<b>' . h($b['name']) . '</b></p>' . ($r && $r['comment'] !== '' ? '<div class="box">' . h($r['comment']) . '</div>' : '') . bk_report_body($b, $ym); bk_print_foot('届出や点検の報告書の代わりにはなりません。');
}
