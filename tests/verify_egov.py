#!/usr/bin/env python3
"""一次情報との突き合わせ：kbouka_seido.php の決まりの文を、e-Gov 法令API v2 の条文と版、総務省消防庁の公表物で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （取り直して outputs/ に置く。pdftotext が要る）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が kbouka_seido.php と違えば NG にする（条文を読み直して、seido と data/NOTICE.md を直す）。"""
import html
import json
import pathlib
import re
import subprocess
import sys
import unicodedata
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch_all  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"; GOV = ROOT / "outputs" / "gov"; GOV.mkdir(parents=True, exist_ok=True)
php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "kbouka_seido.php") + "'; echo json_encode(array('laws' => bk_laws(), 'src' => bk_sources(), 'rules' => bk_rule_rows(), 'ask' => bk_ask_rows()), JSON_UNESCAPED_UNICODE);"], capture_output=True, text=True, check=True)
S = json.loads(php.stdout); bad, n = [], [0]
FILES = {"kokuji9.pdf": S["src"][0][1], "saikoshu.html": S["src"][1][1], "tutatsu68.html": S["src"][2][1], "hakusho3.html": S["src"][3][1]}
if "--cache" not in sys.argv:
    fetch_all(LAWS)
    for f, u in FILES.items():
        req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0 (law verify)"})
        (GOV / f).write_bytes(urllib.request.urlopen(req, timeout=90).read())


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def has(what, text, *words):
    miss = [w for w in words if unicodedata.normalize("NFKC", w) not in text]
    check(what + (f"（無い: {miss}）" if miss else ""), not miss)


def flat(f):
    if f.endswith(".pdf"):
        s = subprocess.run(["pdftotext", str(GOV / f), "-"], capture_output=True, check=True).stdout.decode("utf-8", "replace")
    else:
        b = (GOV / f).read_bytes(); m = re.search(rb"charset=[\"']?([\w-]+)", b[:3000]); enc = m[1].decode().lower() if m else "utf-8"
        s = b.decode("cp932" if "jis" in enc else enc, "replace"); s = html.unescape(re.sub(r"<[^>]+>", "", re.sub(r"<(script|style)\b.*?</\1>", "", s, flags=re.S | re.I)))
    return re.sub(r"\s+", "", unicodedata.normalize("NFKC", s))


print("■ 法令の版（e-Gov）")
R = {}
for x in S["laws"]:
    d, r = load(EG / f"{x['id']}.json"); R[x["id"]] = r; i = d["revision_info"]
    check(f"{x['name']} の版が {x['ver']}・いま施行されている", i["law_revision_id"] == x["ver"] and i.get("current_revision_status") == "CurrentEnforced")


def art(law, num):
    a = article(R[law], num); return unicodedata.normalize("NFKC", re.sub(r"\s+", "", txt(a))) if a is not None else ""


print("■ 条文")
HO, RE, KI, GY = (x["id"] for x in S["laws"])
has("法 第8条 防火管理者・業務・届出", art(HO, "8"), "防火管理者を定め", "消防計画の作成", "消火、通報及び避難の訓練の実施", "遅滞なくその旨を所轄消防長又は消防署長に届け出なければならない", "これを解任したときも、同様とする")
has("法 第8条の2 統括防火管理者", art(HO, "8_2"), "高さ三十一メートルを超える建築物", "協議して定め", "消防長若しくは消防署長が指定するもの")
has("法 第8条の2の2 防火対象物点検", art(HO, "8_2_2"), "防火対象物点検資格者", "その結果を消防長又は消防署長に報告しなければならない")
has("法 第8条の2の3 特例認定", art(HO, "8_2_3"), "管理を開始した時から三年が経過していること", "三年が経過したとき", "変更があつたとき")
has("法 第8条の2の4 避難施設と防火戸", art(HO, "8_2_4"), "避難の支障になる物件が放置され", "防火戸についてその閉鎖の支障になる物件")
has("法 第17条の3の3 設備の点検と報告", art(HO, "17_3_3"), "その他のものにあつては自ら点検し、その結果を消防長又は消防署長に報告しなければならない")
has("法 第17条の5 工事と整備", art(HO, "17_5"), "消防設備士免状の交付を受けていない者は", "政令で定めるものを行つてはならない")
a = art(RE, "1_2"); has("令 第1条の2第3項第1号 10人・30人・50人", a, "(以下「収容人員」という。)が十人以上のもの", "収容人員が三十人以上のもの", "収容人員が五十人以上のもの", "同表(十六の三)項及び(十八)項から(二十)項までに掲げるものを除く")
check("10人の区分は(6)項ロ と、その用途が入る(16)項イ・(16の2)項", "イ別表第一(六)項ロ、(十六)項イ及び(十六の二)項に掲げる防火対象物" in a); check("30人の区分の並び", "ロ別表第一(一)項から(四)項まで、(五)項イ、(六)項イ、ハ及びニ、(九)項イ、(十六)項イ並びに(十六の二)項" in a); check("50人の区分の並び", "ハ別表第一(五)項ロ、(七)項、(八)項、(九)項ロ、(十)項から(十五)項まで、(十六)項ロ及び(十七)項" in a)
has("令 第2条 同じ敷地", art(RE, "2"), "同一敷地内に管理について権原を有する者が同一の者", "一の防火対象物とみなす")
a = art(RE, "3"); has("令 第3条 甲種と乙種・立場・外部", a, "管理的又は監督的な地位にあるもの", "延べ面積が、", "三百平方メートル未満", "五百平方メートル未満", "総務省令で定める要件を満たすもの")
has("令 第3条の2 消防計画の届出", art(RE, "3_2"), "消防計画を作成し、所轄消防長又は消防署長に届け出なければならない")
has("令 第3条の3 統括の階数と人数", art(RE, "3_3"), "地階を除く階数が三以上で、かつ、収容人員が十人以上", "地階を除く階数が三以上で、かつ、収容人員が三十人以上", "地階を除く階数が五以上で、かつ、収容人員が五十人以上", "(十六の三)項")
has("令 第4条の2の2 防火対象物点検の対象", art(RE, "4_2_2"), "収容人員が三百人以上のもの", "一階及び二階を除く", "直通する階段")
has("令 第36条第2項 点検する人", art(RE, "36"), "延べ面積が千平方メートル以上のもの", "消防長又は消防署長が火災予防上必要があると認めて指定するもの", "避難階以外の階に存する")
has("規則 第1条の3 収容人員", art(KI, "1_3"), "次に掲げる数を合算して算定する", "従業者の数")
has("規則 第2条の2 外部に任せるときの要件", art(KI, "2_2"), "必要な権限が付与され", "内容を明らかにした文書")
has("規則 第2条の3 講習の時間", art(KI, "2_3"), "おおむね十時間", "おおむね二時間", "おおむね五時間")
a = art(KI, "3"); has("規則 第3条第1項 消防計画の事", a, "権原を有する者の指示を受けて", "イ自衛消防の組織", "ロ防火対象物についての火災予防上の自主検査", "ヘ定員の遵守", "ト防火管理上必要な教育", "ル増築、改築", "防火管理に係る消防計画を変更するときも、同様とする"); has("規則 第3条第2項 委託", a, "受託者の氏名及び住所", "受託者の行う防火管理上必要な業務の範囲及び方法"); has("規則 第3条第10項・第11項 年2回と通報", a, "消火訓練及び避難訓練を年二回以上実施しなければならない", "あらかじめ、その旨を消防機関に通報しなければならない")
has("規則 第3条の2 資格を証する書面", art(KI, "3_2"), "防火管理者の資格を証する書面を添えなければならない")
has("規則 第4条の2の4 年1回と維持台帳", art(KI, "4_2_4"), "一年に一回行うものとする", "防火管理維持台帳", "甲種防火管理再講習の修了証の写し", "これを保存しなければならない"); check("維持台帳の保存の年数は、条文に無い", not re.search(r"[一二三四五六七八九十]+年間", art(KI, "4_2_4")))
has("規則 第31条の6 報告の間隔", art(KI, "31_6"), "(十六の二)項及び(十六の三)項に掲げる防火対象物一年に一回", "三年に一回", "維持台帳")
has("行政書士法 第1条の3・第19条", art(GY, "1_3") + art(GY, "19"), "官公署に提出する書類", "行政書士又は行政書士法人でない者は", "報酬を得て")
print("■ 告示と白書"); k = flat("kokuji9.pdf"); has("告示第9号 第3 点検の期間", k, "機器点検6月", "総合点検1年", "消火器具、消防機関へ通報する火災報知設備、誘導灯、誘導標識")
has("告示第2号 再講習の期限", flat("saikoshu.html"), "定められた日の四年前までに講習", "防火管理者に定められた日から一年以内に", "最後に講習の課程を修了した日以後における最初の四月一日から五年以内に"); has("消防安第68号", flat("tutatsu68.html"), "消防安第68号", "平成16年4月27日")
has("白書 防火管理制度", flat("hakusho3.html"), "防火管理者", "消防計画")
print("■ 書き出し"); doc = (ROOT / "docs" / "03_sources.md").read_text(encoding="utf-8")
check("docs/03_sources.md が画面の決まり・確かめる先・版・出どころと同じ", all(w in doc for w in [r[1] for r in S["rules"]] + [r[1] for r in S["ask"]] + [x["ver"] for x in S["laws"]] + [x[1] for x in S["src"]]))
print(f"\n{'NG ' + str(len(bad)) if bad else 'OK'}（{n[0]} 件）")
for b in bad:
    print("  NG:", b)
sys.exit(1 if bad else 0)
