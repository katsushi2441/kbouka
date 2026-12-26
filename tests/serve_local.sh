#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる。常駐させない。試験が終わったら止める。
# outputs/local/（demo は outputs/local_demo/）に public の写し（リンク）と試験用の設定を置いて php -S で開く。
# 普通のほうは a/・b/・c/ の3つを同じホストに置き、合言葉が混ざらないこと、試す回数の上限、建物の担当の範囲を並べて試せるようにする。
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; base=outputs/local${2:+_$2}; rm -rf "$base"
put() { mkdir -p "$1"; for f in kbouka.php kbouka_seido.php kbouka_print.php kbouka-mascot.png; do ln -sf "$PWD/public/$f" "$1/$f"; done; }
if [ "${2:-}" = demo ] && [ -d demo ]; then   # 配布の zip には demo/ が無い
  put "$base"; ln -sfn "$PWD/demo/demo_seed" "$base/demo_seed"; ln -sf "$PWD/demo/index.php" "$base/index.php"; ln -sf "$PWD/demo/kbouka_config.php" "$base/kbouka_config.php"
  [ -f outputs/kbouka-ogp.png ] && ln -sf "$PWD/outputs/kbouka-ogp.png" "$base/kbouka-ogp.png"
else
  for x in a b c; do put "$base/$x"; printf "<?php\ndefine('BK_API_TOKEN', 'testtoken-$x');\ndefine('BK_PASS', 'localtest-$x');\ndefine('BK_ORG_NAME', '試験防災');\n" > "$base/$x/kbouka_config.php"; done
fi
PHP_CLI_SERVER_WORKERS=8 exec php -d upload_max_filesize=16M -d post_max_size=40M -S 127.0.0.1:$port -t "$base"
