#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・Pillow・/usr/bin/python3）。どちらか片方だけでもよい。関係しない部分は並べて流す（合わせて1分ほど）。
  tests/serve_local.sh 18440          （普通の置き場。同じホストに a/・b/・c/ の3つ。事務 localtest-a、AI の窓口 testtoken-a）
  tests/serve_local.sh 18441 demo     （デモの置き場。見本が入る。リポジトリだけ）
  /usr/bin/python3 tests/e2e.py --plain http://127.0.0.1:18440 --demo http://127.0.0.1:18441
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。もう一度流すときは serve_local.sh からやり直す（10分10回の数えと、入れたデータが残るため）。"""
import argparse
import concurrent.futures as cf
import datetime
import io
import json
import os
import pathlib
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

from PIL import Image
from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
ap = argparse.ArgumentParser(); ap.add_argument("--plain"); ap.add_argument("--demo"); ap.add_argument("--part"); A = ap.parse_args()
SHOTS = ROOT / "outputs" / "shots"; PRINT = ROOT / "outputs" / "print"; TMP = ROOT / "outputs" / "e2e_tmp"
for d in (SHOTS, PRINT, TMP):
    d.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]
UA = "Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser"
TODAY = datetime.date.today(); D = lambda k: (TODAY + datetime.timedelta(days=k)).isoformat()


def check(what, got, want=True):
    n[0] += 1; ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}" + ("" if ok else f": {got!r}（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("""() => { const w = window.innerWidth; if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x,.scroll') && e.getBoundingClientRect().right > w + 2); }""")


def whole(page):
    b = page.content(); return "</html>" in b and not re.search(r"(Warning|Notice|Deprecated|Fatal error)</b>|Uncaught", b)


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), headers={"Content-Type": "application/json", **({"X-KBOUKA-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())["result"]
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def raw(url, data=None, headers=None):
    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        r = urllib.request.build_opener(NoRedir).open(urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None, headers=headers or {}), timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.headers, r.read().decode("utf-8", "replace")


def at_once(png, jobs):
    """同時に送る。"""
    go = threading.Event(); poke = threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: go.wait(0.2), True)], daemon=True); poke.start()
    with cf.ThreadPoolExecutor(12) as ex:
        res = list(ex.map(lambda f: f(), jobs))
    go.set(); poke.join(); return res


def photo(name, size=(2000, 1000)):
    """場所の情報（GPS）入りの JPEG を作る。"""
    im = Image.new("RGB", size, "#9fc4d6"); ex = Image.Exif(); ex[0x010E] = "GPS-SECRET-PLACE"; ex.get_ifd(0x8825).update({1: "N", 2: (35.0, 10.0, 30.0), 3: "E", 4: (136.0, 54.0, 20.0)}); f = TMP / name; im.save(f, exif=ex, quality=85); return f


class Run:
    def __init__(self, p):
        self.br = p.chromium.launch()

    def ctx(self, w=1280, h=900, **k):
        c = self.br.new_context(viewport={"width": w, "height": h}, locale="ja-JP", accept_downloads=True, user_agent=UA, **k); g = c.new_page()
        g.on("pageerror", lambda e: errors.append(f"JS: {e}")); g.on("dialog", lambda d: d.accept()); return c, g


def press(loc):
    """押して、次の画面が開くまで待つ（前の画面を読んでしまわないように）。"""
    with loc.page.expect_navigation():
        loc.click()


def login(page, u, pw):
    page.goto(u); page.fill("#pass", pw); press(page.locator("button.btn").first)


def csv(page, url):
    with page.expect_download() as d:
        page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
    return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")


def save(page):
    press(page.locator("button[name=save]").first)


def token(page, u, sel="form input[type=hidden]"):
    """その画面の印（csrf・once）と Cookie。"""
    page.goto(u); f = {x.get_attribute("name"): x.get_attribute("value") for x in page.locator(sel).all()}; base = "/" + u.split("/")[3] + "/"
    return f, {"Cookie": "; ".join(f"{c['name']}={c['value']}" for c in page.context.cookies() if c["path"] == base)}


def add_b(page, u, name, **v):
    page.goto(u + "?p=b_edit"); page.fill("#f_name", name)
    for k, x in v.items():
        (page.select_option if k in ("use_code", "split", "tall", "onestair", "eq", "eq_sougou") else page.fill)(f"#f_{k}", x)
    save(page)


def mark(page, i, m):
    page.locator(".it").nth(i).locator(f"input[value='{m}']").check(force=True)


def site_login(page, u, no, pw):
    page.goto(u); page.fill("#no", str(no)); page.fill("#pass", pw); press(page.locator("button.btn").first)


# ---------------------------------------------------------------- a：入れて、直して、出す
def part_work(r, P):
    U = P + "/a/kbouka.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); login(page, U, "localtest-a"); check("事務の合言葉で入れる", "きょうの確認" in T())
    print("■ 建物と目安"); add_b(page, U, '<b>試験</b>"\'ビル', use_code="16i", cap="１２０人", area="1,500", floors="5"); check("建物を入れると、目安が出る", "当たる見込み" in T() and "収容人員 120 人" in T() and '<b>試験</b>"\'ビル' in T())
    check("確かめていない所は未確認", "管理の権原が分かれているか" in T() and "未確認" in T()); add_b(page, U, "区分なしの店"); check("何も分からない建物を、要らないと出さない", "用途の区分が入っていません" in T() and "当たらない見込み" not in T())
    page.goto(U + "?p=b_edit&id=1"); page.select_option("#f_ov_tou", "yes"); save(page); check("確かめた日と相手が無ければ断る", "確かめた日と確かめた先も" in T()); page.fill("#f_asked_on", D(0)); page.fill("#f_asked_to", "試験の消防署"); save(page); check("所轄に確かめた結果が先に出る", "要る（所轄に確かめた）" in T())
    f, ck = token(page, U + "?p=b_edit", "form input[name=csrf], form input[name=once]"); res = at_once(P + "/a/kbouka-mascot.png", [lambda: raw(U + "?p=b_edit", {**f, "name": "同時の建物"}, ck)[0]] * 6); page.goto(U + "?p=bs&q=" + urllib.parse.quote("同時")); check("同じ画面から6回同時に送っても、建物は1つ", (set(res), page.locator("table a[href*='p=b&id=']").count()), ({302}, 1))

    print("■ 選任・消防計画"); page.goto(U + "?p=edit&t=mgr&b=1"); page.fill("#f_name", "防火 太郎"); page.fill("#f_appointed_on", "2026-02-30"); save(page); check("無い日付を断る・入れた名前は残る", "暦に無いか読めない日付" in T() and page.input_value("#f_name") == "防火 太郎"); page.fill("#f_appointed_on", "令和8年4月1日"); page.select_option("#f_course", "otsu"); save(page); page.goto(U + "?p=b&id=1"); check("届出の日が無い・甲種が要る建物に乙種", "選任の届出の日が入っていません" in T() and "甲種の資格が要る見込みです" in T())
    page.goto(U + "?p=edit&t=mgr&id=1"); page.select_option("#f_course", "kou"); page.fill("#f_course_on", "2026-03-10"); page.fill("#f_filed_on", "2026-04-03"); save(page); page.goto(U + "?p=edit&t=plan&b=1"); page.fill("#f_made_on", "2026-04-05"); page.fill("#f_filed_on", "2026-04-04"); save(page); check("作る前に届け出た日を断る", "より前になっています" in T()); page.fill("#f_filed_on", "2026-04-08"); save(page)
    page.goto(U + "?p=b_edit&id=1"); page.fill("#f_cap", "160"); save(page); check("計画のあとで人数が変わると知らせる", "消防計画を作ったあとで" in T() and "120 → 160" in T()); page.goto(U + "?p=edit&t=plan&b=1"); page.fill("#f_made_on", D(0)); save(page); page.goto(U + "?p=b&id=1"); check("計画を足すと消える", "消防計画を作ったあとで" not in T())

    print("■ 訓練"); page.goto(U + "?p=edit&t=drill&b=1"); page.fill("#f_plan_on", D(10)); page.check("#f_k_fire"); page.check("#f_k_evac"); save(page); page.goto(U + "?p=drills"); check("予定は回数に入らない・通報がまだ", "通報がまだ" in T() and "あと 消火2・避難2" in T())
    page.goto(U + "?p=edit&t=drill&id=1"); page.fill("#f_done_on", D(0)); page.fill("#f_notify_on", D(-5)); page.fill("#f_people", "31人"); page.fill("#f_bad", "段差に時間がかかった"); save(page); page.goto(U + "?p=drills"); check("行うと1回", "あと 消火1・避難1" in T()); page.goto(U + "?p=edit&t=drill&id=1"); press(page.get_by_role("link", name="「次に直すこと」を指摘に足す")); check("次に直すことが指摘に写る", page.input_value("#f_what"), "段差に時間がかかった"); save(page)
    page.goto(U + "?p=edit&t=find&id=1"); page.fill("#f_fixed_on", D(0)); page.fill("#f_fixed_how", "これで違反はありません"); save(page); check("言い切りの言葉を止める", "言い切りの言葉" in T()); page.fill("#f_fixed_how", "板を渡した"); save(page); page.goto(U + "?p=finds"); check("確かめた人が無ければ、まだに残る", "確かめた人がまだ" in T()); page.goto(U + "?p=edit&t=find&id=1"); page.fill("#f_checked_by", "防火 太郎"); save(page); page.goto(U + "?p=finds"); check("3つそろうと消える", "段差に" not in T()); page.goto(U + "?p=finds&all=1"); check("直したものに残る", "直した " + D(0) in T())

    print("■ 日常の確認"); page.goto(U + "?p=check&b=1"); page.fill("#f_person", "見回 次郎"); save(page); check("印が1つも無ければ断る", "1つは印を" in T()); mark(page, 0, "ok"); mark(page, 1, "ng"); save(page); check("気になるに中身が要る", "見つけたことを書いて" in T()); page.locator(".it").nth(1).locator("textarea").fill("吸い殻が残っていた"); save(page); check("保存・未確認の数・指摘に1件", "印の無い項目が 10" in T() and "1 件、指摘に足しました" in T() and "×" in T())
    f, ck = token(page, U + "?p=check&b=1", "form input[name=csrf], form input[name=once]"); k = page.locator(".it input").first.get_attribute("name"); res = at_once(P + "/a/kbouka-mascot.png", [lambda: raw(U + "?p=check&b=1", {**f, "on_date": D(0), "slot": "any", "person": "同時", k: "ok"}, ck)[0]] * 6); page.goto(U + "?p=month&b=1"); check("6回同時に送っても、確認は1件", (set(res), T().count("同時")), ({302}, 1))
    page.goto(U + "?p=items&b=1"); page.fill("#nm", "厨房のダクトの火の粉よけ"); press(page.get_by_role("button", name="足す")); press(page.locator("button[name=off]").first); check("項目を足す・止める", "厨房のダクト" in T() and "止めた " + D(0) in T())

    print("■ 点検・書類・写真"); page.goto(U + "?p=edit&t=insp&b=1&kind=kiki"); page.fill("#f_done_on", D(-200)); page.select_option("#f_result", "ng"); save(page); page.goto(U + "?p=b_edit&id=1"); page.select_option("#f_eq", "yes"); page.select_option("#f_eq_sougou", "no"); save(page); check("6か月を過ぎた機器点検", "機器点検" in T() and "過ぎた・無い" in T() and "報告した日の記録がありません" in T())
    page.goto(U + "?p=edit&t=find&id=1"); page.set_input_files("input[type=file]", str(photo("gps.jpg"))); page.wait_for_function("!document.querySelector('input[type=file]').dataset.busy"); page.fill("input[name=caption]", "電話 090-1234-5678"); press(page.get_by_role("button", name="足す")); check("写真の説明に電話番号を書かせない", "見せないほうがよい言葉" in T()); page.set_input_files("input[type=file]", str(photo("gps.jpg"))); page.wait_for_function("!document.querySelector('input[type=file]').dataset.busy"); page.fill("input[name=caption]", "直した後"); press(page.get_by_role("button", name="足す")); check("写真が付く", page.locator(".photos img").count(), 1)
    src = page.locator(".photos img").first.get_attribute("src"); b = page.request.get(urllib.parse.urljoin(U, src)).body(); im = Image.open(io.BytesIO(b)); check("写真から場所の情報が落ち、1600px まで", (b"GPS-SECRET" in b, bool(dict(im.getexif())), max(im.size)), (False, False, 1600)); (TMP / "x.pdf").write_bytes(b"<?php echo 1; ?>"); page.goto(U + "?p=docs&b=1"); page.select_option("select[name=kind]", "secchi"); page.set_input_files("input[type=file]", str(TMP / "x.pdf")); page.wait_for_function("!document.querySelector('input[type=file]').dataset.busy"); press(page.get_by_role("button", name="足す")); check("中身が PDF でないものを断る・空の書類を残さない", "PDF・JPEG・PNG を選んで" in T() and "書類はまだありません" in T()); (TMP / "y.pdf").write_bytes(b"%PDF-1.4 test"); page.select_option("select[name=kind]", "secchi"); page.set_input_files("input[type=file]", str(TMP / "y.pdf")); page.wait_for_function("!document.querySelector('input[type=file]').dataset.busy"); press(page.get_by_role("button", name="足す")); check("PDF の書類が付く", "書類を足しました" in T())

    print("■ 報告・印刷・CSV"); page.goto(U + f"?p=report&b=1&ym={D(0)[:7]}"); page.fill("#f_comment", "消防法に適合しています"); press(page.get_by_role("button", name="保存する")); check("ひとことの言い切りを止める", "言い切りの言葉" in T()); page.fill("#f_comment", "段差に板を渡しました。"); press(page.get_by_role("button", name="保存する"))
    for f in ("report", "month", "blank", "binder", "year"):
        page.goto(U + f"?p=print&f={f}&b=1&ym={D(0)[:7]}"); check(f"印刷 {f}：最後まで・証明ではないと書く・横にはみ出さない", (whole(page), "判定や証明ではありません" in T(), no_overflow(page)), (True, True, True)); page.pdf(path=str(PRINT / f"{f}.pdf"), prefer_css_page_size=True); page.screenshot(path=str(PRINT / f"{f}.png"), full_page=True)
    page.goto(U + f"?p=print&f=report&b=1&ym={D(0)[:7]}"); check("報告にひとことと指摘", "板を渡しました" in T() and "吸い殻が残っていた" in T())
    for t in ("bs", "mgrs", "plans", "drills", "insps", "finds", "notes", "checks", "due"):
        c = csv(page, U + f"?p=csv&t={t}"); check(f"CSV {t}", c.count("\n") >= 1 and "Warning" not in c)
    (TMP / "in.csv").write_bytes("建物の名前,用途の区分,収容人員\n取込の店,(3)項ロ,40\n悪い店,飲食店,40\n".encode("cp932")); page.goto(U + "?p=import"); page.set_input_files("input[name=csv]", str(TMP / "in.csv")); press(page.get_by_role("button", name="読み込む")); check("1行でも読めなければ入れない", "3 行目" in T() and "何も入れていません" in T()); (TMP / "in.csv").write_bytes("建物の名前,用途の区分,収容人員\n取込の店,(3)項ロ,40\n".encode("cp932")); page.set_input_files("input[name=csv]", str(TMP / "in.csv")); press(page.get_by_role("button", name="読み込む")); check("Shift_JIS で入る", "1 件足しました" in T())
    page.goto(U + "?p=finds"); page.goto(U + "?p=edit&t=note&b=1"); page.select_option("#f_kind", "kouji"); page.fill("#f_body", "立ち会った"); save(page); press(page.locator("button[name=del]")); check("消すと跡が残る", "そのほかの記録を消した" in T()); page.goto(U + "?p=b&id=3"); press(page.locator("button[name=end]")); page.goto(U + "?p=bs"); check("受け持ちを終わりにすると一覧から外れる", "同時の建物" not in T())
    page.goto(U + "?p=b&id=1"); check("続いている建物に、消す欄は出ない", page.locator("#del_name").count(), 0); page.goto(U + "?p=b&id=3"); page.fill("#del_name", "違う名前"); press(page.locator("button[name=del]")); check("名前が違えば消さない", "消していません" in T()); page.fill("#del_name", "同時の建物"); press(page.locator("button[name=del]")); check("名前を入れると消える", ("を消しました" in T(), page.goto(U + "?p=b&id=3").status), (True, 404))
    c = csv(page, U + "?p=csv&t=bs&b=1"); check("CSV を1棟に絞る", (c.count("\n"), "取込の店" in c), (2, False))

    print("■ AI の窓口"); check("合言葉なし・違う・b の合言葉", [mcp(U, x, "summary")[0] for x in (None, "x", "testtoken-b")], [401] * 3); s, j = mcp(U, "testtoken-a", "building", {"building_id": 1}); check("読める・目安にわけ", (s, any("160" in g["why"] for g in j["guide"])), (200, True)); every = json.dumps([mcp(U, "testtoken-a", c, {"building_id": 1, "include_fixed": True})[1] for c in ("summary", "buildings", "building", "due", "drills", "findings", "checks", "rules")], ensure_ascii=False); check("名前を出さない", [x in every for x in ("防火 太郎", "見回 次郎")], [False, False])
    s, j = mcp(U, "testtoken-a", "draft_drill", {"building_id": 1, "done_on": D(-1), "k_fire": True, "k_evac": True, "by": "試験"}); page.goto(U + "?p=drills"); check("下書きは回数に入らない", (s, "あと 消火1・避難1" in T()), (200, True)); page.goto(U); check("ホームに下書き", "AI の下書き（まだ記録になっていません）" in T()); page.goto(U + f"?p=edit&t=drill&id={j['drill_id']}"); save(page); page.goto(U + "?p=drills"); check("人が保存すると回数に入る", "記録は2回以上" in T())
    env = {**os.environ, "KBOUKA_URL": U, "KBOUKA_TOKEN": "testtoken-a"}; q = [{"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {}}, {"jsonrpc": "2.0", "id": 2, "method": "tools/list"}, {"jsonrpc": "2.0", "id": 3, "method": "tools/call", "params": {"name": "kb_summary", "arguments": {}}}, {"jsonrpc": "2.0", "id": 4, "method": "tools/call", "params": {"name": "kb_draft_finding", "arguments": {"building_id": 1, "found_on": D(0), "what": "窓口の試験"}}}]
    o = subprocess.run(["php", str(ROOT / "public" / "kbouka_mcp.php")], input="\n".join(map(json.dumps, q)) + "\n", capture_output=True, text=True, env=env, timeout=60).stdout.strip().splitlines(); a = {json.loads(x)["id"]: json.loads(x) for x in o}; check("MCP のブリッジ：道具11・概要・下書き", (len(a[2]["result"]["tools"]), "buildings" in json.dumps(a[3]), a[4]["result"].get("isError", False), "下書き" in json.dumps(a[4], ensure_ascii=False)), (11, True, False, True)); ctx.close()


# ---------------------------------------------------------------- b：建物の担当は、自分の建物だけ
def part_site(r, P):
    print("■ 建物の担当"); U = P + "/b/kbouka.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); login(page, U, "localtest-b"); add_b(page, U, "担当の店", use_code="3ro", cap="40"); add_b(page, U, "ほかの店", use_code="3ro", cap="40", client="ほかのお客様")
    page.goto(U + "?p=edit&t=find&b=2"); page.select_option("#f_src", "other"); page.fill("#f_what", "ほかの店の秘密"); save(page); page.set_input_files("input[type=file]", str(photo("o.jpg", (300, 200)))); page.wait_for_function("!document.querySelector('input[type=file]').dataset.busy"); press(page.get_by_role("button", name="足す"))
    page.goto(U + "?p=entry&id=1"); page.fill("#pass", "short"); press(page.locator("button.btn").first); check("短い合言葉を断る", "10文字以上" in T()); page.fill("#pass", "localtest-b-site"); press(page.locator("button.btn").first); check("合言葉を決める", "入れる" in T())
    c2, s = r.ctx(390, 844); S = lambda: s.inner_text("body"); site_login(s, U, 2, "localtest-b-site"); check("ほかの建物の番号では入れない", "番号か、合言葉が違います" in S()); site_login(s, U, 1, "localtest-b-site"); check("自分の建物に入れる", "担当の店" in S() and "きょうの記録はまだ" in S())
    for q in ("p=b&id=2", "p=edit&t=find&id=1", "p=edit&t=drill&b=2", "p=file&id=1", "p=print&f=binder&b=2x", "p=check_edit&id=99"):
        x = s.goto(U + "?" + q); check(f"開けない：{q}", ("ほかの店" in S(), x.status == 404 or "担当の店" in S()), (False, True))
    for q in ("p=bs", "p=b_edit&id=1", "p=csv&t=bs", "p=settings", "p=report&b=1", "p=entry&id=1", "p=items&b=1", "p=import", "p=due", "p=print&f=report&b=1"):
        check(f"事務だけ：{q}", s.goto(U + "?" + q).status, 403)
    s.goto(U + "?p=print&f=year"); check("年間の予定は自分の建物だけ", "担当の店" in S() and "ほかの店" not in S())
    for q in ("p=finds&b=2", "p=drills&b=2", "p=insps&b=2", "p=notes&b=2", "p=docs&b=2", "p=month&b=2", "p=check&b=2"):
        s.goto(U + "?" + q); check(f"番号を変えても自分の建物：{q}", "ほかの店" not in S() and whole(s))
    s.goto(U + "?p=check"); s.fill("#f_person", "店の人"); s.fill("#f_on_date", D(-8)); mark(s, 0, "ok"); save(s); check("8日前の確認は事務に頼む", "事務の担当に頼んで" in S()); s.fill("#f_on_date", D(0)); save(s); check("きょうの確認を付ける", "保存しました" in S()); s.screenshot(path=str(SHOTS / "site_month_390.png"), full_page=True)
    s.goto(U + "?p=edit&t=find&b=1"); s.select_option("#f_src", "other"); s.fill("#f_what", "店の指摘"); save(s); fid = s.url.split("id=")[-1]; f, ck = token(s, U + f"?p=edit&t=find&id={fid}", "form input[name=csrf]"); check("消すボタンが無い・送っても消えない", (s.locator("button[name=del]").count(), raw(U + f"?p=edit&t=find&id={fid}", {**f, "del": "1"}, ck)[0]), (0, 403)); check("ほかの建物の記録に書けない", (raw(U + "?p=edit&t=find&id=1", {**f, "what": "書きかえ", "src": "other", "found_on": D(0)}, ck)[0], raw(U + "?p=upload&owner=find&id=1", {**f}, ck)[0]), (404, 404))
    page.goto(U + "?p=entry&id=1"); page.fill("#pass", "localtest-b-new1"); press(page.locator("button.btn").first); s.goto(U); check("合言葉を変えると、担当は入り直し", s.locator("#pass").count(), 1); site_login(s, U, 1, "localtest-b-new1"); page.goto(U + "?p=b&id=1"); press(page.locator("button[name=end]")); s.goto(U); check("受け持ちを終えると、担当は入れない", s.locator("#pass").count(), 1); c2.close(); ctx.close()


# ---------------------------------------------------------------- c：置き場所ごとのログイン・送信の印・試す回数
def part_guard(r, P):
    print("■ ログイン"); ctx, page = r.ctx(); T = lambda: page.inner_text("body"); C = P + "/c/kbouka.php"; s, hd, b = raw(C, headers={"User-Agent": UA}); ck = " ".join(hd.get_all("Set-Cookie") or []); check("Cookie は HttpOnly・SameSite・自分のフォルダだけ", all(x in ck for x in ("HttpOnly", "SameSite=Lax", "path=/c/"))); check("外に出さない", (hd.get("X-Robots-Tag"), "担当" in b and "きょうの確認" not in b), ("noindex", True))
    login(page, P + "/c/kbouka.php", "localtest-a"); check("a の合言葉では c に入れない", page.locator("#pass").count(), 1); login(page, C, "localtest-c"); check("c に入る", "きょうの確認" in T()); page.goto(P + "/a/kbouka.php"); check("c に入っても a には入っていない", page.locator("#pass").count(), 1)
    cc = {c["name"]: c["value"] for c in ctx.cookies() if c["path"] == "/c/"}; an = [c["name"] for c in ctx.cookies() if c["path"] == "/a/"]; check("Cookie の名前も置き場ごとに違う", bool(cc) and bool(an) and not set(cc) & set(an)); sid = next(iter(cc.values())); s, _, b = raw(P + "/a/kbouka.php", headers={"Cookie": f"{an[0]}={sid}"}); check("c の印を a の名前で送っても入れない", 'id="pass"' in b)
    check("送信の印が無ければ断る", page.request.post(C + "?p=b_edit", form={"name": "x"}).status, 400); check("データと設定の名前で開いても画面が出ない", "SQLite" not in raw(P + "/c/kbouka_print.php")[2])
    page.goto(C + "?p=logout"); res = at_once(P + "/c/kbouka-mascot.png", [lambda i=i: raw(C + "?p=login", {"pass": f"wrong{i}"}, {"User-Agent": UA})[0] for i in range(14)]); check("同時に14回まちがえても、前の1回と合わせて10回で止まる", (res.count(200), res.count(429)), (9, 5)); login(page, C, "localtest-c"); check("止まっている間は、合っていても入れない", "しばらく止めています" in T()); check("AI の窓口の数えは別", mcp(C, "testtoken-c", "summary")[0], 200); ctx.close()


# ---------------------------------------------------------------- デモ：見本・切り替え・スマホの幅
def part_demo(r, P):
    print("■ デモ"); U = P + "/kbouka.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); page.goto(U); check("見本が入っている・過ぎた／近い／未確認の例", all(x in T() for x in ("見本ビル", "洋食 みほん亭", "過ぎた・無い", "近い・まだ", "AI の下書き")))
    x, other = r.ctx(); other.goto(U); other.goto(U + "?p=b_edit"); other.fill("#f_name", "別の人の建物"); save(other); page.goto(U + "?p=bs"); check("訪問者ごとに別のデータ", "別の人の建物" not in T()); x.close()
    press(page.get_by_role("button", name="建物の担当の画面にする")); check("建物の担当に切り替わる", "デイサービス くらげの家" in T() and "見本ビル" not in T()); check("担当の画面からほかの建物は開けない", page.goto(U + "?p=b&id=2").status, 404); page.goto(U); press(page.get_by_role("button", name="消防設備会社の画面に戻す")); check("事務に戻る", "見本ビル" in T()); check("AI の窓口は閉じている", mcp(U, "x", "summary")[0], 404)
    c2, m = r.ctx(390, 844); wide = []
    for k, q in dict(home="", due="p=due", bs="p=bs", b1="p=b&id=1", b2="p=b&id=2", b_edit="p=b_edit&id=2", check="p=check&b=1", month="p=month&b=1", drills="p=drills", drill="p=edit&t=drill&id=1", plan="p=edit&t=plan&id=2", mgr="p=edit&t=mgr&id=1", insps="p=insps", finds="p=finds&all=1", find="p=edit&t=find&id=1", docs="p=docs&b=1", notes="p=notes&b=1", report="p=report&b=1", reports="p=reports", items="p=items&b=1", entry="p=entry&id=1", rules="p=rules", settings="p=settings", imp="p=import", binder="p=print&f=binder&b=1", pmonth="p=print&f=month&b=1", preport="p=print&f=report&b=1", year="p=print&f=year", pdrill="p=print&f=drill&id=1").items():
        m.goto(U + ("?" + q if q else "")); m.screenshot(path=str(SHOTS / f"m_{k}.png"), full_page=True)
        if not (no_overflow(m) and whole(m)):
            wide.append(k)
    check("390px ではみ出さない・途中で切れない（29画面）", wide, []); m.goto(P + "/"); check("製品の説明のページ", (no_overflow(m), whole(m), "__APP__" in m.content(), m.locator("script[type='application/ld+json']").count()), (True, True, False, 1)); m.screenshot(path=str(SHOTS / "m_top.png"), full_page=True); page.goto(P + "/"); page.screenshot(path=str(SHOTS / "top.png"), full_page=True); check("検索に出さない印が無い", "noindex" not in page.content()); c2.close(); ctx.close()


def run(name, f, *a):
    with sync_playwright() as p:
        r = Run(p)
        try:
            f(r, *a)
        except Exception as e:  # noqa: BLE001
            errors.append(f"{name}: {type(e).__name__} {str(e)[:600]}"); print("  NG ", errors[-1])
        r.br.close()


if __name__ == "__main__":
    stop = threading.Event()

    def poke():   # php -S は、同時に来た要求を次の要求が来るまで抱えることがあるので、つつく
        while not stop.wait(0.2):
            for b in (A.plain and A.plain + "/a", A.demo):
                if b:
                    try:
                        raw(b + "/kbouka-mascot.png")
                    except Exception:  # noqa: BLE001
                        pass
    threading.Thread(target=poke, daemon=True).start()
    jobs = ([("work", part_work, A.plain), ("site", part_site, A.plain), ("guard", part_guard, A.plain)] if A.plain else []) + ([("demo", part_demo, A.demo)] if A.demo else [])
    jobs = [j for j in jobs if not A.part or j[0] == A.part]
    with cf.ThreadPoolExecutor(4) as ex:
        list(ex.map(lambda j: run(*j), jobs))
    stop.set(); print(f"\n{'NG ' + str(len(errors)) if errors else 'OK'}（{n[0]} 件）"); [print("  NG:", e) for e in errors]; sys.exit(1 if errors else 0)
