#!/usr/bin/env python3
"""End-to-end tests of DURG-CMS against the simulated units of scripts/test-lab.sh: real HTTP, queue, TLS pin and timers.
Every line is PASS or FAIL; the exit code is 1 when something failed. Only the Python standard library."""
import html, http.cookiejar, json, re, ssl, sys, time, urllib.error, urllib.parse, urllib.request

BASE, LAB = sys.argv[1], sys.argv[2]
PASSWORD = re.search(r"every account: (\S+)", open(LAB + "/ACCESS.txt").read())[1]
TLS = ssl.create_default_context()
TLS.check_hostname, TLS.verify_mode = False, ssl.CERT_NONE        # simulated units on this computer
failed = 0


def check(name, ok, info=""):
    global failed
    failed += 0 if ok else 1
    print(("PASS  " if ok else "FAIL  ") + name + ("" if ok or info == "" else f"   [{str(info)[:300]}]"), flush=True)
    return ok


def unit(port, action="state"):
    r = urllib.request.Request(f"https://127.0.0.1:{port}/lab/{action}", method="POST" if action == "reset" else "GET")
    return json.load(urllib.request.urlopen(r, context=TLS, timeout=10))


class User:
    def __init__(self, name):
        self.name = name
        self.o = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token = self.url = self.text = ""
        self.get("/login")
        self.post("/login", {"email": f"{name}@lab.example", "password": PASSWORD})
        assert "/login" not in self.url, f"{name} cannot log in: {self.url}"

    def open(self, path, data=None):
        url = path if path.startswith("http") else BASE + path
        try:
            r = self.o.open(urllib.request.Request(url, data=data, headers={"Accept": "text/html", "Referer": self.url or BASE}), timeout=120)
            self.code = r.status
        except urllib.error.HTTPError as e:
            r, self.code = e, e.code
        self.url, self.text = r.geturl(), r.read().decode(errors="replace")
        m = re.search(r'name="csrf-token" content="([^"]+)"', self.text) or re.search(r'name="_token" value="([^"]+)"', self.text)
        self.token = m[1] if m else self.token
        return self.code

    def get(self, path):
        return self.open(path)

    def post(self, path, data, token=True):
        pairs = list(data.items()) + ([("_token", self.token)] if token else [])
        return self.open(path, urllib.parse.urlencode(pairs, doseq=True).encode())

    def field(self, name):
        m = re.search(rf'name="{name}" value="([^"]*)"', self.text)
        return html.unescape(m[1]) if m else ""

    def has(self, *texts):
        t = html.unescape(re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", self.text)))
        return all(x in t for x in texts)


RULE = {"type": "pass", "interface": "lan", "ipprotocol": "inet", "protocol": "tcp", "source_type": "any", "destination_type": "address", "destination_address": "203.0.113.5", "destination_port_from": "443"}


def plan(u, fw, descr, **more):
    """makes a plan for one rule; the browser ends on the page of the plan"""
    u.post(f"/firewall/{fw}/firewall/rules", {**RULE, "descr": descr, **more})
    return re.search(r"/changes/(\d+)", u.url) is not None


def push(u, page, phrase=""):
    u.get(page)
    u.post(page + "/push", {"hash": u.field("hash"), "phrase": phrase})


def wait(u, page, *texts, seconds=60):
    end = time.time() + seconds
    while time.time() < end:
        u.get(page)
        if u.has(*texts):
            return True
        time.sleep(2)
    return False


one, two, group, op, ro, other = (User(n) for n in ("admin1", "admin2", "groupadmin", "operator", "readonly", "stranger"))
A, B, OLD = 1, 2, 3
for p in (9441, 9442, 9443):
    unit(p, "reset")
# the status summary of the units is collected every five minutes; a plan before that has no automatic return
end = time.time() + 400
while time.time() < end and not (plan(one, A, "probe") and one.has("takes the change back by itself")):
    one.post(one.url + "/cancel", {})
    time.sleep(15)
check("DURG-CMS knows that build 144 has safe apply", one.has("takes the change back by itself"))
one.post(one.url + "/cancel", {})

print("-- plans")
check("a rule makes a plan", plan(one, A, "E2E portal") and one.has("E2E portal", "203.0.113.5"), one.url)
page = one.url
check("nothing is sent before the push", unit(9441)["writes"] == [])
push(one, page)
check("the push is applied, read back and confirmed", wait(one, page, "Applied and read back"), one.url)
s = unit(9441)
check("the unit has the rule, one reload, nothing waiting", "E2E portal" in s["rules"] and s["writes"].count("filter/apply") == 1 and not s["waiting"], s)
push(one, page)
check("the same plan cannot be pushed twice", len(unit(9441)["writes"]) == len(s["writes"]))
plan(one, OLD, "E2E old build")
page = one.url
check("build 143: the page says that there is no automatic rollback", one.has("No automatic rollback"))
push(one, page)
check("build 143: works without safe apply", wait(one, page, "Applied and read back") and "E2E old build" in unit(9443)["rules"])

one.post(f"/firewall/{A}/firewall/nat/one-to-one", {"interface": "wan", "external": "203.0.113.200", "src": "198.51.100.20", "source": "198.51.100.20", "src_type": "address", "dst": "any", "destination": "any", "dst_type": "any", "descr": "E2E one"})
page = one.url
push(one, page)
if check("a 1:1 NAT rule is added", "/changes/" in page and wait(one, page, "Applied and read back"), page):
    nat = next(r for r in unit(9441)["one_to_one"] if r.get("description") == "E2E one")
    one.post(f"/firewall/{A}/firewall/nat/one-to-one/{nat['uuid']}/toggle", {"_method": "PATCH"})
    page = one.url
    push(one, page)
    wait(one, page, "Applied and read back")
    now = next(r for r in unit(9441)["one_to_one"] if r["uuid"] == nat["uuid"])
    check("switching it changes only the switch", now == {**nat, "enabled": "0"}, now)
rid = unit(9441)["ids"]["E2E portal"]
one.post(f"/firewall/{A}/firewall/rules/{rid}/move", {"direction": "up", "interface": "lan"})
page = one.url
push(one, page)
check("a new rule can be moved up", "/changes/" in page and wait(one, page, "Applied and read back") and unit(9441)["rules"][0] == "E2E portal", (page, unit(9441)["rules"]))

print("-- somebody else changes the unit")
plan(one, A, "E2E first")
first = one.url
plan(one, A, "E2E second")
push(one, one.url)
wait(one, one.url, "Applied and read back")
push(one, first)
check("a plan is stale after another change", wait(one, first, "stale") and "E2E first" not in unit(9441)["rules"])

print("-- management connection")
plan(one, A, "E2E block all", type="block", protocol="any", destination_type="any", destination_port_from="")
check("a rule that blocks DURG-CMS is refused or needs a second person", one.has("cannot be pushed") or one.has("another administrator has to approve"), one.url)

print("-- several firewalls")
one.post("/firewalls/bulk/store/rule", {"firewall_ids": f"{A},{B}", "type": "pass", "interface": "lan", "ipprotocol": "inet", "protocol": "tcp", "dst": "203.0.113.5", "dstport": "443", "descr": "E2E bulk"})
page = one.url
check("a bulk rule is one plan for two firewalls", "/changes/" in page and wait(one, page, "ready", "several firewalls"), page)
h = one.field("hash")
one.post(page + "/push", {"hash": h, "phrase": "PUSH TO 2 FIREWALLS"})
check("not without approval", one.has("Another administrator has to approve"), one.url)
one.post(page + "/decide", {"hash": h, "decision": "approved"})
check("nobody approves the own plan", one.has("cannot approve your own"))
two.get(page)
two.post(page + "/decide", {"hash": h, "decision": "approved"})
check("the second administrator approves", two.has("Approved."))
push(one, page, "PUSH TO 3 FIREWALLS")
check("a wrong number is refused", one.has("Type exactly"))
push(one, page, "PUSH TO 2 FIREWALLS")
check("both firewalls get the rule", wait(one, page, "done") and all("E2E bulk" in unit(p)["rules"] for p in (9441, 9442)))

print("-- who may do what")
plan(op, A, "E2E operator")
check("an operator of the group can plan", "/changes/" in op.url, op.url)
page = op.url
check("another group does not see it", other.get(page) == 404 and other.get(f"/firewall/{A}/firewall/rules") in (403, 404), other.code)
check("a read-only user cannot push", ro.get(page) == 200 and ro.post(page + "/push", {"hash": "0" * 64}) == 403, ro.code)
check("a read-only user cannot plan", ro.post(f"/firewall/{A}/firewall/rules", {**RULE, "descr": "x"}) == 403, ro.code)
check("a request without the CSRF token is refused", one.post(page + "/cancel", {"_token": "wrong"}, token=False) == 419, one.code)
check("campaigns are for global administrators", group.get("/update-campaigns") == 403, group.code)

print("-- emergency block")
one.get("/exposure/blocks")
one.post("/exposure/blocks", {"ip": "203.0.113.66", "target": "fleet", "hours": 24, "reason": "E2E attack", "phrase": "BLOCK ON 3 FIREWALLS"})
end = time.time() + 60
while time.time() < end and not all("203.0.113.66" in unit(p)["blocks"] for p in (9441, 9442)):
    time.sleep(2)
check("the address is blocked on the units of build 144", all("203.0.113.66" in unit(p)["blocks"] for p in (9441, 9442)))
check("build 143 gets the alias", "durg_cms_block" in unit(9443)["aliases"], unit(9443))
check("it is listed for review", one.get("/changes") == 200 and one.has("E2E attack"))
one.get("/exposure/blocks")
n = re.search(r"/exposure/blocks/(\d+)/remove", one.text)
one.post(f"/exposure/blocks/{n[1]}/remove" if n else "/exposure/blocks", {})
check("released", all("203.0.113.66" not in unit(p)["blocks"] for p in (9441, 9442)))

print("-- a change that cuts the unit off (about 3 minutes)")
plan(one, B, "E2E CUT-OFF")
page = one.url
push(one, page)
end = time.time() + 40
while time.time() < end and not unit(9442)["cut_off"]:
    time.sleep(1)
check("the unit is cut off after the push", unit(9442)["cut_off"])
check("DURG-CMS says that the unit takes it back", wait(one, page, "does not answer", seconds=60))
check("the unit is back with the old rules, and the plan says so", wait(one, page, "took the change back", seconds=300) and "E2E CUT-OFF" not in unit(9442)["rules"], unit(9442))
check("the unit can be changed again", plan(one, B, "E2E after") and (push(one, one.url) or wait(one, one.url, "Applied and read back")))

print("-- every page opens")
for path in ("/changes", "/update-campaigns", "/exposure", f"/exposure/{A}", "/exposure/blocks", "/maintenance", "/capabilities", f"/firewall/{A}/configuration", f"/firewall/{A}/firewall/aliases", f"/firewall/{A}/firewall/rules", f"/firewall/{A}/firewall/nat/port-forward"):
    check(path, one.get(path) == 200, one.code)
check("the dialog library is there", one.get("/vendor/sweetalert2/sweetalert2.all.min.js") == 200, one.code)

print(f"\n{failed} failed" if failed else "\nall passed")
sys.exit(1 if failed else 0)
