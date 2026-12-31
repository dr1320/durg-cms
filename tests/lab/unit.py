#!/usr/bin/env python3
"""A simulated DURG-FW unit for the DURG-CMS test lab (scripts/test-lab.sh). Test data only; it filters nothing.

  unit.py PORT CONFIG.xml CERT.pem KEY.pem APIKEY SECRET [143]

It keeps a configuration in memory and answers the alias, rule, NAT, backup, package, status, safe apply and block
API over HTTPS on 127.0.0.1. "143" leaves out what came with build 144.

A rule whose description contains CUT-OFF cuts the unit off after "apply", like a rule that blocks DURG-CMS. A unit of
build 144 takes the change back when the time is over; a unit of build 143 stays cut off until POST /lab/reset.
GET /lab/state shows rules, blocks and the writes received (no login; it works while the unit is cut off).
"""
import base64, copy, json, re, ssl, sys, threading, time, uuid
import xml.etree.ElementTree as ET
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

PORT, CONFIG, CERT, KEY, APIKEY, SECRET = int(sys.argv[1]), *sys.argv[2:7]
OLD = "143" in sys.argv[7:]
LISTS = {"alias": ("DurgFW/Firewall/Alias/aliases", "alias"), "filter": ("DurgFW/Firewall/Filter/rules", "rule"),
         "source_nat": ("DurgFW/Firewall/Filter/snatrules", "rule"), "one_to_one": ("DurgFW/Firewall/Filter/onetoone", "rule"), "d_nat": ("nat", "rule")}
LOCK = threading.RLock()
root = ET.parse(CONFIG).getroot()
start = copy.deepcopy(root)
S = {"cut": False, "pending": None, "results": {}, "blocks": {}, "writes": []}


def ensure(path):
    n = root
    for p in path.split("/"):
        c = n.find(p)
        n = c if c is not None else ET.SubElement(n, p)
    return n


def entries(kind):
    path, tag = LISTS[kind]
    return ensure(path), [e for e in ensure(path).findall(tag) if e.get("uuid")]


def put(e, values):
    for k, v in values.items():
        c = e.find(k)
        c = c if c is not None else ET.SubElement(e, k)
        if isinstance(v, dict):
            put(c, v)
        else:
            c.text = str(v)


def row(e):
    """like the unit: nested settings keep their level; the list shows them as "source.network" """
    r = {"uuid": e.get("uuid"), "prio_group": "400"}
    for c in e:
        if len(c):
            r[c.tag] = {x.tag: x.text or "" for x in c}
            r.update({f"{c.tag}.{x.tag}": x.text or "" for x in c})
        else:
            r[c.tag] = c.text or ""
    return r


def cut_rule():
    return any("CUT-OFF" in (e.findtext("description") or "") and (e.findtext("enabled") or "1") == "1" for e in entries("filter")[1])


def rollback(why):
    global root
    p = S["pending"]
    keep = copy.deepcopy(p["before"])
    root = keep
    S["pending"], S["cut"] = None, False
    S["results"][p["id"]] = ("rolled_back", why)


def tick():
    while True:
        time.sleep(1)
        with LOCK:
            if S["pending"] and time.time() >= S["pending"]["deadline"]:
                rollback("not confirmed in time")
            S["blocks"] = {a: t for a, t in S["blocks"].items() if t > time.time()}


def answer(method, path, body, query):
    """returns (status, object or bytes)"""
    if path == "/api/core/backup/download/this":
        return 200, ET.tostring(root)
    if path == "/api/core/firmware/info":
        return 200, {"product": {"CORE_PKGVERSION": "26.7.4_143" if OLD else "26.7.4_144", "product_version": "4.0.43" if OLD else "4.0.44"},
                     "package": [{"name": n, "version": v, "installed": "1"} for n, v in (("php85", "8.5.0"), ("openssl", "3.0.14,1"), ("curl", "8.10.0"))], "plugin": []}
    status = {
        "/api/diagnostics/system/system_information": {"name": "simulated-unit", "versions": ["DURG-FW 26.7.4_143" if OLD else "DURG-FW 26.7.4_144", "FreeBSD 15.1"]},
        "/api/diagnostics/system/system_time": {"uptime": "1 days, 00:00:00", "loadavg": "0.10, 0.10, 0.10"},
        "/api/diagnostics/system/system_resources": {"memory": {"total": "4000000000", "used": "1000000000"}},
        "/api/diagnostics/system/system_disk": {"devices": [{"mountpoint": "/", "used_pct": 20, "used": "2G", "blocks": "10G"}]},
        "/api/routes/gateway/status": {"items": [], "status": "ok"},
        "/api/interfaces/overview/interfacesInfo": {"rows": [{"device": "vtnet0", "description": "WAN", "identifier": "wan", "status": "up", "enabled": True}, {"device": "vtnet1", "description": "LAN", "identifier": "lan", "status": "up", "enabled": True}]},
        "/api/diagnostics/interface/get_interface_statistics": {"statistics": {}},
    }
    if path in status:
        return 200, status[path]
    if path == "/api/durgcms/status/summary":
        s = {"schema": 1, "generated": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()), "product_version": "4.0.43" if OLD else "4.0.44", "uptime_s": 86400}
        if not OLD:
            s["features"] = ["vpn_peer_key", "safeapply", "block"]
        return 200, s
    m = re.fullmatch(r"/api/durgcms/(safeapply|block)/(\w+)", path)
    if m and OLD:
        return 404, {"message": "not found"}
    if m and m[1] == "block":
        a = body.get("address", "")
        if m[2] == "add":
            S["blocks"][a] = time.time() + int(body["seconds"])
        elif m[2] == "remove":
            S["blocks"].pop(a, None)
        return 200, {"status": "ok", "address": a, "blocks": [{"address": k, "expires": int(v)} for k, v in S["blocks"].items()]}
    if m:
        p = S["pending"]
        if m[2] == "begin":
            if p:
                return 200, {"status": "failed", "message": "another change waits for its confirmation"}
            S["pending"] = {"id": uuid.uuid4().hex, "deadline": time.time() + int(body["seconds"]), "before": copy.deepcopy(root)}
            return 200, {"status": "ok", "id": S["pending"]["id"], "deadline": int(S["pending"]["deadline"])}
        if m[2] == "status":
            if p:
                return 200, {"status": "ok", "state": "pending", "id": p["id"]}
            st, why = S["results"].get(query.get("id", [""])[0], ("none", ""))
            return 200, {"status": "ok", "state": st, "message": why}
        if not p or p["id"] != body.get("id"):
            return 200, {"status": "failed", "message": "no pending change with this id"}
        if m[2] == "confirm":
            S["pending"], S["results"][p["id"]] = None, ("confirmed", "")
            return 200, {"status": "ok", "state": "confirmed"}
        rollback("cancelled")
        return 200, {"status": "ok", "state": "rolled_back"}
    m = re.fullmatch(r"/api/firewall/(\w+)/([a-zA-Z]+)(?:/([\w-]+))?(?:/([01]))?", path)
    if m and m[1] in LISTS:
        kind, op, uid, to = m[1], m[2], m[3], m[4]
        lst, all_ = entries(kind)
        key = "alias" if kind == "alias" else "rule"
        if op.startswith("search"):
            all_.sort(key=lambda e: int(e.findtext("sequence") or 0))
            return 200, {"rows": [row(e) for e in all_], "total": len(all_), "rowCount": len(all_), "current": 1}
        node = next((e for e in all_ if e.get("uuid") == uid), None)
        if op.startswith("get"):
            return 200, {key: row(node) if node is not None else {}}
        if method != "POST":
            return 405, {"message": "POST required"}
        S["writes"].append(path[len("/api/firewall/"):])
        if op in ("apply", "reconfigure"):
            S["cut"] = cut_rule()
            return 200, {"status": "ok"}
        if kind == "source_nat" and op == "set":
            ensure("nat/outbound/mode").text = body["filter"]["general"]["snat_mode"]
            return 200, {"result": "saved"}
        if op.startswith("del"):
            if node is None:
                return 200, {"result": "not found"}
            lst.remove(node)
            return 200, {"result": "deleted"}
        if op.startswith("toggle") and node is not None:
            f = "disabled" if kind == "d_nat" else "enabled"
            put(node, {f: to if to is not None else ("0" if node.findtext(f) == "1" else "1")})
            return 200, {"result": "saved"}
        if op.startswith(("add", "set")):
            if node is None:
                top = max([int(e.findtext("sequence") or 0) for e in all_] + [1])
                node = ET.SubElement(lst, LISTS[kind][1], uuid=uid or str(uuid.uuid4()))
                if kind != "alias":
                    put(node, {"enabled": "1", "sequence": top + 100})       # FilterSequenceField of the real unit
            put(node, body.get(key, {}))
            return 200, {"result": "saved", "uuid": node.get("uuid")}
    return 404, {"message": "the simulated unit does not have " + path}


class H(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, *a):
        pass

    def send(self, code, obj):
        data = obj if isinstance(obj, bytes) else json.dumps(obj).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/octet-stream" if isinstance(obj, bytes) else "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def go(self, method):
        global root
        raw = self.rfile.read(int(self.headers.get("Content-Length") or 0))
        u = urlparse(self.path)
        with LOCK:
            if u.path == "/lab/state":
                return self.send(200, {"build": 143 if OLD else 144, "cut_off": S["cut"], "waiting": bool(S["pending"]), "blocks": sorted(S["blocks"]), "writes": S["writes"],
                                       "rules": [e.findtext("description") or "" for e in sorted(entries("filter")[1], key=lambda e: int(e.findtext("sequence") or 0))],
                                       "ids": {e.findtext("description") or "": e.get("uuid") for e in entries("filter")[1]}, "one_to_one": [row(e) for e in root.findall(LISTS["one_to_one"][0] + "/rule")], "aliases": [row(e).get("name", "") for e in entries("alias")[1]]})
            if u.path == "/lab/reset":
                root = copy.deepcopy(start)
                S.update(cut=False, pending=None, blocks={}, writes=[])
                return self.send(200, {"status": "ok"})
            if S["cut"]:
                self.close_connection = True
                return self.connection.close()
            if self.headers.get("Authorization") != "Basic " + base64.b64encode(f"{APIKEY}:{SECRET}".encode()).decode():
                return self.send(401, {"message": "Authentication Failed"})
            try:
                body = json.loads(raw or b"{}")
            except ValueError:
                body = {}
            self.send(*answer(method, u.path, body if isinstance(body, dict) else {}, parse_qs(u.query)))

    def do_GET(self):
        self.go("GET")

    def do_POST(self):
        self.go("POST")


threading.Thread(target=tick, daemon=True).start()
srv = ThreadingHTTPServer(("127.0.0.1", PORT), H)
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
ctx.load_cert_chain(CERT, KEY)
srv.socket = ctx.wrap_socket(srv.socket, server_side=True)
srv.serve_forever()
