<?php
/**
 * Kurage 防火管理台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kbouka.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むこと（概要・建物・期限・訓練・日常の確認・指摘・決まり）と、訓練の記録・指摘・月の報告のひとことの下書きを作ることだけ。
 * 下書きは人が台帳の画面で確かめるまで、記録にも報告にも入らない。登録・変更・削除はできない。
 * 防火管理者などの名前と連絡先、事務のメモ、写真は、サーバーの側で出さない。
 *
 * サーバー側の準備: kbouka_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('BK_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kbouka \
 *     -e KBOUKA_URL=https://example.co.jp/bouka/kbouka.php \
 *     -e KBOUKA_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kbouka_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KBOUKA_URL') ?: '';
$TOKEN = getenv('KBOUKA_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KBOUKA_URL と KBOUKA_TOKEN を環境変数で渡してください。\n例: claude mcp add kbouka -e KBOUKA_URL=https://example.co.jp/bouka/kbouka.php -e KBOUKA_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KBOUKA_URL は https:// で指定してください（合言葉と記録が平文で流れるため）。\n");
    exit(1);
}

function kb_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KBOUKA-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KBOUKA_URL が kbouka.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$en = fn(array $e, string $d) => ['type' => 'string', 'enum' => $e, 'description' => $d];
$bool = fn(string $d) => ['type' => 'boolean', 'description' => $d];
$TOOLS = [
    ['name' => 'kb_summary', 'description' => '概要：建物の数、過ぎた・近い・未確認の数、まだ直していない指摘の数、AI の下書きの数。', 'inputSchema' => $S([])],
    ['name' => 'kb_buildings', 'description' => '建物の一覧（番号・名前・お客様・用途の区分・収容人員）。', 'inputSchema' => $S([])],
    ['name' => 'kb_building', 'description' => '建物1つの、当てはまる決まりの目安（わけと条文つき）、選任・消防計画・訓練の記録、期限。目安は判定ではない。', 'inputSchema' => $S(['building_id' => $int('建物の番号')], ['building_id'])],
    ['name' => 'kb_due', 'description' => '過ぎた・近い・未確認のこと。', 'inputSchema' => $S(['building_id' => $int('建物の番号。省くと全部')])],
    ['name' => 'kb_drills', 'description' => '訓練・教育の記録と予定。', 'inputSchema' => $S(['building_id' => $int('建物の番号。省くと全部')])],
    ['name' => 'kb_checks', 'description' => '日常の確認の、1か月の項目ごとの日数。記録の無い日は、確かめたかどうかが分からない日。', 'inputSchema' => $S(['building_id' => $int('建物の番号'), 'month' => $str('月（2026-04）。省くと今月')], ['building_id'])],
    ['name' => 'kb_findings', 'description' => '指摘と直した記録。初めは、まだ直していないものだけ。', 'inputSchema' => $S(['building_id' => $int('建物の番号。省くと全部'), 'include_fixed' => ['type' => 'boolean', 'description' => '直したものも読む']])],
    ['name' => 'kb_draft_drill', 'description' => '訓練・教育の記録か予定の下書きを作る。人が画面で確かめるまで記録にならない。聞いていないことは書かず、空にする。通報した日を推し量って入れない。', 'inputSchema' => $S(['building_id' => $int('建物の番号'), 'kind' => $en(['drill', 'edu'], 'drill=訓練・edu=教育'), 'plan_on' => $str('予定の日'), 'done_on' => $str('行った日（今日まで）'), 'k_fire' => $bool('消火訓練をした'), 'k_evac' => $bool('避難訓練をした'), 'k_call' => $bool('通報訓練をした'), 'k_other' => $str('そのほかの中身・教育の題'), 'notify_on' => $str('消防機関に前もって通報した日'), 'people' => $str('参加した人数'), 'evac_time' => $str('避難にかかった時間'), 'scene' => $str('想定'), 'good' => $str('できたこと'), 'bad' => $str('次に直すこと'), 'by' => $str('下書きを作った者の名前')], ['building_id'])],
    ['name' => 'kb_draft_finding', 'description' => '指摘の下書きを作る。人が画面で確かめるまで指摘に入らない。', 'inputSchema' => $S(['building_id' => $int('建物の番号'), 'src' => $en(['check', 'drill', 'insp', 'tachiiri', 'other'], 'きっかけ：check=日常の確認・drill=訓練・insp=点検の報告・tachiiri=消防の立入検査'), 'found_on' => $str('見つけた日'), 'place' => $str('場所'), 'what' => $str('指摘の中身'), 'plan_on' => $str('直す予定の日'), 'by' => $str('下書きを作った者の名前')], ['building_id', 'found_on', 'what'])],
    ['name' => 'kb_draft_comment', 'description' => '月の報告のひとことの下書きを作る。人が画面で保存するまで報告に載らない。記録にあることだけを書き、「適合している」「違反はない」「安全」と言い切らない。', 'inputSchema' => $S(['building_id' => $int('建物の番号'), 'month' => $str('月（2026-04）'), 'comment' => $str('ひとこと'), 'by' => $str('下書きを作った者の名前')], ['building_id', 'month', 'comment'])],
    ['name' => 'kb_rules', 'description' => '防火管理の決まり、確かめる先、条文と公表物の出どころ。', 'inputSchema' => $S([])],
];
$MAP = ['kb_summary' => 'summary', 'kb_buildings' => 'buildings', 'kb_building' => 'building', 'kb_due' => 'due', 'kb_drills' => 'drills', 'kb_checks' => 'checks', 'kb_findings' => 'findings', 'kb_draft_drill' => 'draft_drill', 'kb_draft_finding' => 'draft_find', 'kb_draft_comment' => 'draft_comment', 'kb_rules' => 'rules'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'kbouka', 'version' => '0.1.0'],
                'instructions' => 'Kurage 防火管理台帳（店・ビル・福祉施設の、防火管理者の選任・消防計画・訓練・日常の確認・点検の報告・指摘を記録する台帳）の窓口です。人の名前と連絡先は出ません。目安は、入っている数字を決まりに当てはめただけのものです。法令に適合している、違反は無い、安全だ、とは言わないでください。「未確認」「記録なし」は、していないという意味でも、問題が無いという意味でもないので、そのまま伝えてください。要るかどうかの最後の確かめ先は、所轄の消防署です。kb_rules の確かめる先を示してください。届出書や消防計画は作りません。訓練の記録・指摘・月の報告のひとことは下書きだけ作れ、人が画面で確かめるまで記録になりません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kb_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
