#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと kbouka が使う法令を全部）"""
import concurrent.futures as cf
import pathlib
import sys
import urllib.request

OUT = pathlib.Path(__file__).resolve().parent.parent / "outputs" / "egov"
LAWS = {
    "323AC1000000186": "消防法",
    "336CO0000000037": "消防法施行令",
    "336M50000008006": "消防法施行規則",
    "326AC1000000004": "行政書士法",
}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers={"User-Agent": "law-verify/0.1"})
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=120).read())


def fetch_all(ids):
    with cf.ThreadPoolExecutor(3) as ex:
        list(ex.map(fetch, ids))


if __name__ == "__main__":
    fetch_all(sys.argv[1:] or LAWS); print("ok")
