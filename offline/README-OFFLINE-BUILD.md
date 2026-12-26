# DURG-CMS offline source store: building without internet

This folder contains everything needed to build DURG-CMS on an air-gapped host. Nothing is
downloaded during the build: the base images use `durg.local/...` names that no registry
can serve, and every build step runs with `--network none`. If something were missing, the
build would stop instead of reaching out.

| Folder | Content |
|---|---|
| `source/` | AdmixCentral (pinned commit) as a git repository, branch `durg-cms`, with the DURG-CMS kit and all its patches committed. Edit and rebuild here. |
| `deps/` | `vendor.tar.gz` (PHP packages, composer, no dev), `node_modules.tar.gz` (npm, Alpine), `browser/` (SweetAlert2; the Leaflet tarballs of older stores are not used), `AUDIT-php.txt` / `AUDIT-npm.txt` (the security audits made when the store was created) |
| `images/` | `build-images.tar.gz` (PHP 8.5 with extensions and composer, Node 22, nginx 1.27) and `runtime-images.tar.gz` (MySQL 8.4, Redis 7, Caddy 2) |
| `docker-engine/` | Static Docker Engine and Compose for target hosts without Docker |
| `MANIFEST.txt`, `SHA256SUMS` | What is in the store; checksums of everything except `source/` |

## Build

Requirements on the build host: Linux x86-64, Docker Engine (BuildKit), bash, python3,
openssl, tar, gzip, about 10 GB free.

```bash
sha256sum -c durg-cms-offline-src-<kit>.tar.sha256     # if you received the .tar
tar -xf durg-cms-offline-src-<kit>.tar && cd durg-cms-offline-src-<kit>
bash build.sh 3.0.0                       # images + deployable bundle in dist/
bash build.sh 3.0.0 --images-only         # only durg-cms:3.0.0 and durg-cms-web:3.0.0
DURG_BUNDLE_SIGN_KEY=/secure/bundle.key bash build.sh 3.0.0   # signed bundle
```

The result `dist/durg-cms-offline-<version>-amd64.tar` installs on the DURG-CMS host exactly
as before (`install.sh`, see `README-OFFLINE.md` inside the bundle).

## Changing the code

Work in `source/` with git (`git -C source log`, `git diff`). `build.sh` builds whatever is in
`source/`, committed or not. The kit patch scripts run again on every build; they change
nothing that is already applied.

What an offline build cannot do: add or update PHP or npm packages (there is no package
registry). Changes to `composer.json`/`composer.lock` or `package.json`/`package-lock.json`
need a new store, made on a connected machine:

```bash
bash scripts/make-offline-source.sh /path/new-store      # from the DURG-CMS kit
```

Make a new store for each release anyway, so the PHP and npm packages, PHP itself and the
base images carry the latest security fixes (the store records its audits in `deps/`).
