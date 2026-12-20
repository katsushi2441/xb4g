#!/usr/bin/env python3
"""全国トラッカー: ひとつのことがらについて、**愛知の45人に限らず**国会の全発言を会議録から集める。

**なぜ要るか。** この道具は「愛知の有権者の一票が当落に効く議員」の発言だけを持っている。
議員立法で法整備が進んでいることがら（内密出産など）は、どこの議員が質問し、政府が何と
答えてきたかを全国で追わないと「法整備はどこまで来たか」が分からない。
そこで data/trackers.json に書いたことがらだけ、語で会議録 API を引き、
表 tracker_speech に別に持つ（speech 表には混ぜない。あちらは45人の発言の数え方が
崩れるため）。

  /usr/bin/python3 scripts/fetch_tracker.py            # 全部のトラッカー
  /usr/bin/python3 scripts/fetch_tracker.py --key naimitsu-shussan

- 語ごとに any=語 で引き、speechID で重ねる（同じ発言に複数の語があっても1行）。語に空白があれば全部含む発言だけ（AND）。
- 立場（q/gov/chair）は classify.py と同じ規則で本文の冒頭から機械的に決める。
  参考人・公述人・証人は議員ではないので kind=ref に分け、「取り上げた議員」に数えない。
- 愛知の45人の発言は giin.id を持たせ、画面からその議員のページへ渡せるようにする。
- 要約はしない。本文はそのまま持ち、画面が語のまわりを抜粋する。
"""
import argparse
import datetime, json, os, re, sqlite3, sys, time

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(ROOT, "scripts"))
import ndl                      # noqa: E402
from classify import kind_of    # noqa: E402

DB = os.path.join(ROOT, "data", "giin.sqlite")
CONF = os.path.join(ROOT, "data", "trackers.json")

SCHEMA = """
CREATE TABLE IF NOT EXISTS tracker_speech(
  tracker TEXT, speech_id TEXT, giin_id INTEGER, date TEXT, session INTEGER,
  house TEXT, meeting TEXT, issue TEXT, speech_order INTEGER,
  speaker TEXT, kaiha_at TEXT, position TEXT, role TEXT,
  body TEXT, speech_url TEXT, meeting_url TEXT, kind TEXT, words TEXT,
  PRIMARY KEY(tracker, speech_id));
CREATE INDEX IF NOT EXISTS ix_ts_date ON tracker_speech(tracker, kind, date DESC);
-- 国会トラッカー単体（Kurage 国会トラッカー）で使うとき、議員発言ログの表は無い。
-- meta は取得日時と増分の目印、giin は画面の LEFT JOIN のための空の表（名簿を入れれば議員ページへ渡せる）
CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE IF NOT EXISTS giin(id INTEGER PRIMARY KEY, name TEXT, plain TEXT, slug TEXT, house TEXT);
"""


def fetch_word(word, frm):
    """語を含む発言を全部返す（100件ずつ）。"""
    start = 1
    while True:
        d = ndl.call("speech", any=word, maximumRecords=100, startRecord=start, **{"from": frm})
        recs = d.get("speechRecord") or []
        if not recs:
            return
        for r in recs:
            yield r
        nxt = d.get("nextRecordPosition")
        if not nxt:
            return
        start = nxt


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--key", default="")
    ap.add_argument("--full", action="store_true", help="増分ではなく from から全部取り直す")
    a = ap.parse_args()
    trackers = json.load(open(CONF, encoding="utf-8"))
    if a.key:
        trackers = [t for t in trackers if t["key"] == a.key]
    # ほかの定期ジョブ（X監視など）も同じDBに書くので、待ちを長めにとる（5秒で database is locked になった・2026-10-14）
    con = sqlite3.connect(DB, timeout=120)
    con.execute("PRAGMA busy_timeout=120000")
    con.executescript(SCHEMA)
    # 名簿の議員: 会議録の話者表記（姓名つづき）→ giin.id。全国化（2026-10-15）からは全国711人（giin_all）。
    # 同姓同名（鬼木誠が衆参に1人ずつ）は、どちらか決められないので付けない
    GI = "giin_all" if con.execute("SELECT COUNT(*) FROM sqlite_master WHERE name='giin_all'").fetchone()[0] else "giin"
    names, dup = {}, set()
    for gid, name, plain in con.execute(f"SELECT id, name, plain FROM {GI}"):
        for n in {name, plain}:
            if n:
                k = n.replace("　", "").replace(" ", "")
                if k in names and names[k] != gid:
                    dup.add(k)
                names[k] = gid
    for k in dup:
        names.pop(k, None)
    # すでに入っている発言にも付け直す（全国化の前に入った行は愛知の人にしか付いていない）
    con.executemany("UPDATE tracker_speech SET giin_id=? WHERE speaker=? AND COALESCE(giin_id,0)<>?",
                    [(g, n, g) for n, g in names.items()])
    con.commit()
    for t in trackers:
        t0 = time.time()
        # **増分で取る（2026-10-14）。** 毎晩すべてのトラッカーを from（2010年など）から取り直していたため、
        # トラッカーが89に増えて1本30〜70秒×89で30分の制限を超え、毎晩の更新が止まった。
        # 語と from が前回と同じで、すでに行があるなら、最後の日付の45日前から取り直す
        # （会議録は開会から1〜2週間おくれて公開され、あとから足されることもあるので、少し戻って重ねる）。
        # 語や from を変えたとき、--full のとき、初めてのときは全部取り直す。
        sig = json.dumps({"words": t["words"], "from": t["from"]}, ensure_ascii=False, sort_keys=True)
        prev_sig = (con.execute("SELECT v FROM meta WHERE k=?", ("tracker_" + t["key"] + "_sig",)).fetchone() or [None])[0]
        last = con.execute("SELECT MAX(date) FROM tracker_speech WHERE tracker=?", (t["key"],)).fetchone()[0]
        incremental = (not a.full) and prev_sig == sig and bool(last)
        frm = t["from"]
        if incremental:
            back = (datetime.date.fromisoformat(last) - datetime.timedelta(days=45)).isoformat()
            frm = max(t["from"], back)
        seen = {}
        for w in t["words"]:
            n = 0
            for r in fetch_word(w, frm):
                sid = r["speechID"]
                if sid in seen:
                    seen[sid]["words"].add(w)
                else:
                    r["words"] = {w}
                    seen[sid] = r
                n += 1
            print(f"  {t['key']}: 「{w}」 {n}件")
        # 語が本文に実在するものだけ（any= はカナ・表記ゆれを拾うことがある）。
        # 語に空白があれば「全部含む」（API 側も any= の空白区切りは AND）。「後期高齢者 二割」のような組み合わせ用
        def _has(body, w):
            return all(part in body for part in w.split())
        rows = []
        for sid, r in seen.items():
            body = r.get("speech") or ""
            # 「会議録情報」は出席者名簿などの見出しレコードで人の発言ではない（話者として数えると壊れる）
            if (r.get("speaker") or "") == "会議録情報" or int(r.get("speechOrder") or 0) == 0:
                continue
            hit = [w for w in t["words"] if _has(body, w)]
            if not hit:
                continue
            sp = (r.get("speaker") or "").replace("　", "").replace(" ", "")
            # 参考人・公述人・証人は議員ではないので、質疑（q）と分けて持つ（kind=ref）
            kind = kind_of(body)
            # 話者の名乗り（「○山田太郎参考人」「○山田太郎君」）。本文の冒頭の30字で探すと、
            # 議員が「両参考人、ありがとうございます」と呼びかけた質疑まで参考人になる（12/20 に218件）
            head = re.split(r"[\s　]", body.lstrip("○"), 1)[0]
            # 「政府参考人」は classify の規則で先に gov になる。q と判定された「参考人」だけを ref にする
            if kind == "q" and ((r.get("speakerRole") or "") in ("参考人", "公述人", "証人") or
                                head.endswith(("参考人", "公述人", "証人"))):
                kind = "ref"
            rows.append((t["key"], sid, names.get(sp, 0), r.get("date"), r.get("session"),
                         r.get("nameOfHouse"), r.get("nameOfMeeting"), r.get("issue"),
                         r.get("speechOrder"), r.get("speaker"), r.get("speakerGroup"),
                         r.get("speakerPosition"), r.get("speakerRole"), body,
                         r.get("speechURL"), r.get("meetingURL"), kind, "、".join(hit)))
        if incremental:
            con.execute("DELETE FROM tracker_speech WHERE tracker=? AND date>=?", (t["key"], frm))
        else:
            con.execute("DELETE FROM tracker_speech WHERE tracker=?", (t["key"],))
        con.executemany("INSERT OR REPLACE INTO tracker_speech VALUES (" + ",".join("?" * 18) + ")", rows)
        con.execute("INSERT OR REPLACE INTO meta(k,v) VALUES(?, datetime('now','localtime'))",
                    ("tracker_" + t["key"] + "_at",))
        con.execute("INSERT OR REPLACE INTO meta(k,v) VALUES(?, ?)", ("tracker_" + t["key"] + "_sig", sig))
        con.commit()
        kinds = dict(con.execute("SELECT kind, COUNT(*) FROM tracker_speech WHERE tracker=? GROUP BY kind",
                                 (t["key"],)).fetchall())
        aichi = con.execute("SELECT COUNT(*) FROM tracker_speech WHERE tracker=? AND giin_id>0", (t["key"],)).fetchone()[0]
        mode = f"増分 {frm}〜" if incremental else "全部"
        print(f"  {t['key']}: {mode} {len(rows)}件取得 → 合計{sum(kinds.values())}件 {kinds}" + (f" 名簿の議員 {aichi}件" if names else "") + f" ({time.time()-t0:.0f}秒)")


if __name__ == "__main__":
    main()
