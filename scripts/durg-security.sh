#!/usr/bin/env bash
# DURG-CMS security layer: installs the DURG-CMS counterparts of the DURG-FW kit .46
# hardening into the DURG-CMS (AdmixCentral v0.5.x) source. What each part mirrors on
# DURG-FW is listed in SECURITY-DURG.md.
#   - copies security/app and security/config into the source (provider, middleware,
#     CAPTCHA, lockout, audit trail, password policy, image sanitiser, commands);
#   - registers the provider and makes the few view/controller edits it needs.
# Written against AdmixCentral main @ c934fb3 (VERSION v0.5.3). Run by build.sh (check) and the offline bundle build.
#
#   bash scripts/durg-security.sh           # dry run
#   bash scripts/durg-security.sh --apply   # make the changes (idempotent)
set -euo pipefail
cd "$(dirname "$0")/.."
command -v python3 >/dev/null || { echo "python3 is required"; exit 1; }
exec python3 -I - "$PWD" "${1:-}" <<'PY'
import os, re, sys, shutil, filecmp, subprocess

ROOT, APPLY = sys.argv[1], sys.argv[2] == "--apply"
results, changed = [], set()

def p(rel): return os.path.join(ROOT, rel)
def rd(rel): return open(p(rel), encoding="utf-8").read()

def edit(path, old, new, desc, critical=True, count=1, done_marker=None):
    if not os.path.exists(p(path)):
        results.append(("FAIL" if critical else "SKIP", path, desc + " (file missing)")); return
    s = rd(path)
    marker = done_marker if done_marker is not None else (new if old in new else None)
    if marker is not None and marker in s:        # insertion already present
        results.append(("done", path, desc)); return
    n = s.count(old)
    if n == 0:
        marker = done_marker if done_marker is not None else new
        results.append(("done", path, desc) if marker in s else ("FAIL" if critical else "WARN", path, desc + " (anchor not found)"))
        return
    if count and n != count:
        results.append(("FAIL" if critical else "WARN", path, f"{desc} (anchor found {n}x, expected {count})")); return
    if APPLY: open(p(path), "w", encoding="utf-8").write(s.replace(old, new))
    changed.add(path); results.append(("edit", path, desc))

# ============================================================ 1. kit files
SRC = "security"
for base in ("app", "config"):
    for dp, _, fs in os.walk(p(f"{SRC}/{base}")):
        for f in fs:
            src = os.path.join(dp, f); rel = os.path.relpath(src, p(SRC))
            dst = p(rel)
            if os.path.exists(dst) and filecmp.cmp(src, dst, shallow=False):
                results.append(("done", rel, "DURG security file")); continue
            if APPLY:
                os.makedirs(os.path.dirname(dst), exist_ok=True); shutil.copyfile(src, dst)
            changed.add(rel); results.append(("edit", rel, "DURG security file"))

# ============================================================ 2. registration
edit("bootstrap/providers.php", "    App\\Providers\\AppServiceProvider::class,\n",
     "    App\\Providers\\AppServiceProvider::class,\n    App\\Providers\\DurgSecurityServiceProvider::class,\n",
     "register DurgSecurityServiceProvider")

# ============================================================ 3. session (GUI_SESSION_TIMEOUT=20)
edit("config/session.php", "'lifetime' => (int) env('SESSION_LIFETIME', 120),",
     "'lifetime' => (int) env('SESSION_LIFETIME', 20), // DURG: idle sign-out after 20 min (DURG-FW GUI_SESSION_TIMEOUT)",
     "session: 20 min idle timeout by default")
edit("config/session.php", "'same_site' => env('SESSION_SAME_SITE', 'lax'),",
     "'same_site' => env('SESSION_SAME_SITE', 'strict'), // DURG: cookie never sent with cross-site requests",
     "session: SameSite=strict by default")

# ============================================================ 4. sign-in page
LOGIN = "resources/views/auth/login.blade.php"
CAPTCHA = '''            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        @if (\\App\\Support\\DurgCaptcha::enabled())
        <!-- DURG: sign-in security check (DURG-FW GUI_LOGIN_CAPTCHA) -->
        <div class="mt-4" x-data>
            <x-input-label for="durg_captcha" :value="__('Security check')" />
            <div class="mt-1 flex items-center gap-3">
                <img x-ref="img" src="{{ route('durg.captcha') }}" width="244" height="64"
                    alt="{{ __('Security check: type the characters shown in the image') }}"
                    class="h-16 w-auto rounded-md border border-gray-300 dark:border-gray-700">
                <button type="button" @click="$refs.img.src = '{{ route('durg.captcha') }}?n=' + Date.now()"
                    class="text-sm underline text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">{{ __('New image') }}</button>
            </div>
            <x-text-input id="durg_captcha" class="block mt-2 w-full uppercase tracking-widest" type="text" name="durg_captcha"
                required autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="10" />
            <x-input-error :messages="$errors->get('durg_captcha')" class="mt-2" />
        </div>
        @endif
'''
edit(LOGIN, "            <x-input-error :messages=\"$errors->get('password')\" class=\"mt-2\" />\n        </div>\n",
     CAPTCHA, "sign-in: CAPTCHA field", done_marker="DURG: sign-in security check")
# 2.8.0: the e-mailed sign-in link is removed from the code (nothing to switch off on the sign-in page)

# ============================================================ 5. first-administrator setup token
SETUP = "resources/views/setup/welcome.blade.php"
edit(SETUP, '''        <div class="flex items-center justify-end mt-4">
            <button type="submit"''', '''        @if (config('durg-security.setup_token') !== '')
        <!-- DURG: setup token printed by the installer (durgctl setup-token) -->
        <div class="mt-4">
            <label for="durg_setup_token" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Setup token</label>
            <input id="durg_setup_token" name="durg_setup_token" type="password" required autocomplete="off"
                class="block mt-1 w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500" />
            <p class="text-xs text-gray-500 mt-1">Printed by the installer. On the DURG-CMS host: <code>durgctl setup-token</code></p>
            @error('durg_setup_token')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
        </div>
        @endif

        <div class="flex items-center justify-end mt-4">
            <button type="submit"''', "setup: token field", done_marker="DURG: setup token")

# ============================================================ 6. toast messages are text, not HTML
# (same class of bug as DURG-FW's GUI_HARDEN_LIVELOG_XSS: server/firewall text rendered as HTML)
edit("resources/views/layouts/app.blade.php", "            const c = C[type] || C.info;\n",
     "            const c = C[type] || C.info;\n"
     "            // DURG: title and message are text (they can carry firewall or server text)\n"
     "            const _esc = s => String(s ?? '').replace(/[&<>\"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;',\"'\":'&#39;'}[ch]));\n"
     "            title = _esc(title); msg = _esc(msg);\n",
     "toasts: title and message escaped", done_marker="title = _esc(title)")

# ============================================================ 7. logo / favicon uploads
CC = "app/Http/Controllers/SystemCustomizationController.php"
edit(CC, "'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',",
     "'logo' => 'nullable|file|max:' . (int) config('durg-security.uploads.logo_max_kb', 512), // DURG: checked and rebuilt by DurgImage",
     "logo: no SVG, size limit (DURG-FW GUI_LOGO_MAX_KB)")
edit(CC, "'favicon' => 'nullable|mimes:ico,png|max:1024',",
     "'favicon' => 'nullable|file|max:' . (int) config('durg-security.uploads.logo_max_kb', 512), // DURG: checked by DurgImage",
     "favicon: size limit")
edit(CC, "$path = $request->file('logo')->store('customization', 'public');\n            SystemSetting::updateOrCreate(['key' => 'logo_path'], ['value' => Storage::url($path)]);",
     "SystemSetting::updateOrCreate(['key' => 'logo_path'], ['value' => \\App\\Support\\DurgImage::store($request->file('logo'), 'logo')]);",
     "logo: magic bytes, pixel limit, rebuilt as PNG (DURG-FW GUI_HARDEN_PICTURE)")
edit(CC, "$path = $request->file('favicon')->store('customization', 'public');\n            SystemSetting::updateOrCreate(['key' => 'favicon_path'], ['value' => Storage::url($path)]);",
     "SystemSetting::updateOrCreate(['key' => 'favicon_path'], ['value' => \\App\\Support\\DurgImage::store($request->file('favicon'), 'favicon', true)]);",
     "favicon: PNG rebuilt, or a checked .ico")

# ============================================================ 8. DURG-CMS backups
BC = "app/Http/Controllers/SystemBackupController.php"
edit(BC, "'password' => 'required|confirmed|min:8',",
     "'password' => 'required|confirmed|min:12', // DURG: backup encryption password, 12+ characters",
     "backup: encryption password at least 12 characters")
edit(BC, "'backup_file' => 'required_without:local_filename|file',",
     "'backup_file' => 'required_without:local_filename|file|max:' . 1024 * (int) config('durg-security.uploads.restore_max_mb', 16), // DURG: size limit",
     "restore: upload size limit (DURG-FW GUI_HARDEN_CONFIG_RESTORE)")

# ============================================================ report
order = {"FAIL": 0, "WARN": 1, "SKIP": 2, "edit": 3, "done": 4}
for st, path, d in sorted(results, key=lambda r: (order[r[0]], r[1])):
    if not (st == "done" and d == "DURG security file"):
        print(f"  {st:4s}  {path}: {d}")
fails = [r for r in results if r[0] == "FAIL"]
print(f"\n{sum(r[0] == 'edit' for r in results)} {'applied' if APPLY else 'to apply'}, "
      f"{sum(r[0] == 'done' for r in results)} already applied, {sum(r[0] == 'WARN' for r in results)} warnings, "
      f"{len(fails)} critical failures")
if APPLY and changed and subprocess.call(["sh", "-c", "command -v php >/dev/null"]) == 0:
    bad = [f for f in sorted(changed) if f.endswith(".php") and not f.endswith(".blade.php")
           and subprocess.call(["php", "-l", p(f)], stdout=subprocess.DEVNULL) != 0]
    if bad: print("PHP syntax errors:", *bad); sys.exit(1)
if fails:
    print("\nCritical anchors are missing: this source differs from AdmixCentral v0.5.3."); sys.exit(1)
if not APPLY: print("(dry run - re-run with --apply)")
PY
