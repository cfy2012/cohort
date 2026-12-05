# -*- coding: utf-8 -*-
"""一次性发布一个版本：四个产物全带上，重名资产先删再传。

用法：
  python tools/release.py --tag v1.1.4 --name "Cohort 1.1.4" --notes pack/notes-1.1.4.md \
      --asset dist/Cohort-Setup-1.1.4.exe \
      --asset dist/CohortStudent-1.1.4.exe \
      --asset dist/apk/Cohort-teacher-1.1.3.apk=teacher.apk ...

产物清单默认就是四个：Setup.exe / CohortStudent.exe / 教师端 apk / 学生端 apk。
规则：同名资产已存在时先 DELETE 再上传，不会 422。
"""
import argparse
import json
import os
import sys
import urllib.parse
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import push_api as P

API = "https://api.github.com/repos/cfy2012/cohort"


def call(method, url, data=None, raw=None):
    body = raw if raw is not None else (json.dumps(data).encode() if data is not None else None)
    req = urllib.request.Request(url, method=method, data=body, headers={
        "Authorization": "token " + P.TOKEN,
        "Accept": "application/vnd.github+json",
        "User-Agent": "cohort-release",
        "Content-Type": "application/octet-stream" if raw is not None else "application/json",
    })
    resp = urllib.request.urlopen(req)
    payload = resp.read()
    return json.loads(payload) if payload else resp.status


def get_release(tag):
    try:
        return call("GET", API + "/releases/tags/" + tag)
    except Exception:
        return None


def ensure_release(tag, name, notes):
    rel = get_release(tag)
    if rel:
        return rel
    return call("POST", API + "/releases", {"tag_name": tag, "name": name, "body": notes})


def upload(rel, path, asset_name):
    for a in rel.get("assets", []):
        if a["name"] == asset_name:
            print("  覆盖旧资产：" + asset_name)
            call("DELETE", a["url"])
    size = os.path.getsize(path)
    print("  上传 %s（%.1f MB）…" % (asset_name, size / 1048576.0))
    url = rel["upload_url"].split("{")[0] + "?name=" + urllib.parse.quote(asset_name)
    with open(path, "rb") as f:
        data = f.read()
    out = call("POST", url, raw=data)
    print("    完成：" + out["browser_download_url"])


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--tag", required=True)
    ap.add_argument("--name", required=True)
    ap.add_argument("--notes")
    ap.add_argument("--asset", action="append", default=[],
                    help="本地路径，或 本地路径=发布文件名")
    args = ap.parse_args()

    notes = ""
    if args.notes and os.path.exists(args.notes):
        notes = open(args.notes, encoding="utf-8").read()

    rel = ensure_release(args.tag, args.name, notes)
    if not rel.get("assets") and notes:
        call("PATCH", API + "/releases/" + str(rel["id"]), {"body": notes})

    for item in args.asset:
        if "=" in item:
            path, name = item.split("=", 1)
        else:
            path, name = item, os.path.basename(item)
        if not os.path.exists(path):
            print("  跳过（文件不存在）：" + path)
            continue
        upload(rel, path, name)
    print("发布完成：" + rel["html_url"])


if __name__ == "__main__":
    main()

