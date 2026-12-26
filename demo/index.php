<?php
// デモのトップ：Kurage 防火管理台帳 の説明。台帳の画面は kbouka.php
$base = is_file(__DIR__ . '/kbouka_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);
require $base . '/kbouka_seido.php';
$url = 'https://proto.exbridge.jp/kbouka/';
$title = '防火管理の記録システム｜消防計画・自衛消防訓練・日常の火元の確認・点検の報告・指摘（Kurage 防火管理台帳）';
$desc = '店・ビル・福祉施設の防火管理者の仕事を記録するシステムのデモです。防火管理者の選任と講習、消防計画と届出の控え、自衛消防訓練と前もっての通報、日常の火元と避難経路の確認、消防用設備等の点検の報告、指摘と直した記録を、建物ごとに1つにまとめます。';
$share = '【Kurage 防火管理台帳】防火管理者の仕事の記録を、建物ごとに1つにまとめるシステムのデモ。消防計画、自衛消防訓練と通報、日常の火元と避難経路の確認、点検の報告の控え、指摘と直した記録まで。';
$faq = array(
    array('この台帳を付ければ、消防の決まりに合っていると言えますか？', '言えません。入れた人の書いたとおりに残す記録です。目安は、入れた用途・人数・面積から、決まりの数字に当てはめただけのものです。要るかどうかは所轄の消防署に確かめ、その結果を建物の画面に入れると、目安より先に使います。'),
    array('防火管理者が要る建物かどうか、分かりますか？', '用途の区分と収容人員を入れると、当たる見込みかどうかと、そのわけ、条文を出します。入っていなければ「未確認」と出し、「要らない」とは出しません。収容人員の数え方やテナントの扱いは、所轄の消防署に確かめてください。'),
    array('届出書や消防計画を作れますか？', '作りません。作った日・届け出た日・受付の番号と、控えのファイルを残します。届出書の作成を外に頼むときは、行政書士に相談してください。'),
    array('消防用設備等の点検も、この台帳でできますか？', '点検そのものは、消防設備士や消防設備点検資格者のいる会社の仕事です。この台帳は、点検した日・報告した日・指摘と、報告書の写しを残し、次の時期の目安を出します。'),
    array('消防設備会社が、お客様の建物をまとめて持てますか？', '持てます。事務の合言葉では全部の建物を、建物の担当の合言葉では自分の建物だけを開けます。建物の担当は、記録を消すことと、建物の情報を直すことはできません。'),
    array('日常の確認の項目は変えられますか？', '建物ごとに、足すことと止めることができます。はじめの12項目は、このシステムで選んだ例です。消防計画に書いた自主検査の項目に合わせてください。印の無い項目は「未確認」のまま残ります。'),
    array('入れた情報は暗号化されますか？', 'されません。サーバーのファイルを読める人は中身も読めます。https で開けるサーバーに置き、データの置き場と控えを見られる人を決めて使ってください。'),
    array('AI から使えますか？', 'Claude などから読む MCP の窓口があります。建物ごとの期限、訓練、日常の確認、指摘を読めます。防火管理者の名前と連絡先は出しません。訓練の記録・指摘・月の報告のひとことの下書きを作れますが、人が画面で確かめるまで記録になりません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 防火管理台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）', 'url' => $url, 'image' => $url . 'kbouka-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'), array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 防火管理台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kbouka-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kbouka-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#a84a2a;--bd:#6d2c16;--ink:#1b2329;--mut:#55626c;--line:#e6dcd7;--paper:#faf8f7}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#f8ece6;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #d8c4bb}
.pshare .btn.xb{background:#1b2329;color:#fff;border-color:#1b2329}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(20,40,25,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c373f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#f8ece6;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#f6ece7}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c373f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:820px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:150px}}</style><?php if (($_SERVER['HTTP_HOST'] ?? '') === 'proto.exbridge.jp'): ?><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script><?php endif; ?></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 防火管理台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">店・ビル・福祉施設と、それを支える消防設備会社の方へ</span>
    <h1>防火管理者の仕事の記録を、建物ごとに1つの台帳で。</h1>
    <p class="lead">選任と講習、消防計画の届出、訓練と前もっての通報、毎日の火元と避難経路の確認、点検の報告の控え、指摘を直した記録。ばらばらになりやすい防火管理の記録を、1つの画面にまとめます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kbouka'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kbouka') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kbouka.php">デモを開く</a> <a class="btn xb" href="https://kappstore.exbridge.jp/app.php?id=57f4b5573213f1c9#ref=kbouka-demo">導入版を見る</a></div>
    <p class="hint">架空の5つの建物の見本が入っています。あなた専用で、2日で消えます。建物の担当の画面にも切り替えられます。</p>
  </div>
  <img class="mascot" src="kbouka-mascot.png" width="240" height="240" alt="Kurage のマスコット">
</div>
<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">選任</span><h3>防火管理者と講習</h3><p>選任・解任の日と届出、講習の種類と修了した日を残します。再講習の対象になる見込みの建物では、期限の目安を出します。</p></div>
  <div class="card"><span class="tag">計画</span><h3>消防計画と、その後の変化</h3><p>計画に書いてある12の事と届出の控えを残します。あとで人数や防火管理者が変わると、見直しを知らせます。</p></div>
  <div class="card"><span class="tag">訓練</span><h3>訓練と前もっての通報</h3><p>消火・避難の回数を1年ごとに数え、訓練の前に通報がまだなら知らせます。気づいたことは、そのまま指摘に足せます。</p></div>
  <div class="card"><span class="tag">毎日</span><h3>スマホで日常の確認</h3><p>火元、避難口の前、防火戸のまわりなどを、大きなボタンで記録します。「気になる」は、指摘にも載ります。</p></div>
  <div class="card"><span class="tag">点検</span><h3>点検の報告の控え</h3><p>機器点検・総合点検・防火対象物点検の日と、消防署へ報告した日、報告書の写しを残します。</p></div>
  <div class="card"><span class="tag">指摘</span><h3>直したところまで残す</h3><p>直した日・中身・確かめた人の3つがそろうまで「まだ」に残ります。写真を、月の報告に載せられます。</p></div>
</div></section>
<section><h2>決まりと出どころ</h2><div class="scroll-x"><table><tr><th>決まり</th><th>中身</th><th>出どころ</th></tr><?php foreach (bk_rule_rows() as $r): ?><tr><td><b><?= e($r[0]) ?></b></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td></tr><?php endforeach; ?></table></div>
<p class="hint">確かめた日 <?= e(BK_CHECKED_ON) ?>。市町村の火災予防条例や、所轄の消防署ごとに違うことがあります。この台帳は、法令に適合しているかを判定・証明しません。</p></section>
<section><h2>よくある質問</h2><?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details><?php endforeach; ?></section>
</main>
<footer>株式会社エクスブリッジ　<a href="https://exbridge.jp/">exbridge.jp</a></footer>
<script>document.querySelectorAll('.cp').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var o=b.parentNode.querySelector('.ok');o.hidden=false;setTimeout(function(){o.hidden=true},2000)})})})</script>
</body></html>
