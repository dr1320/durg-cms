#!/bin/sh
# DURG-CMS 3.3: make a signed vulnerability pack for an air-gapped DURG-CMS.
#
#   sh durg-intelpack.sh fetch DIR                 on a computer with Internet access: download the three public lists
#   sh durg-intelpack.sh sign  DIR KEY PACK.tgz    where the signing key is (needs no Internet): check, sign, pack
#
# Sources: FreeBSD VuXML (vuln.xml), CISA Known Exploited Vulnerabilities (kev.json), FIRST EPSS (epss.csv).
# The key (RSA, 4096 bits, with a passphrase) is made once and stays on the signing computer:
#   openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -aes256 -out intel-sign.key
#   openssl pkey -in intel-sign.key -pubout -out intel-sign.pub
# On the DURG-CMS host: durgctl intel-key intel-sign.pub (once), then durgctl intel-import PACK.tgz
set -eu
die() { echo "durg-intelpack: $*" >&2; exit 1; }
sha() { if command -v sha256sum >/dev/null 2>&1; then sha256sum "$@"; else shasum -a 256 "$@"; fi; }
check() {
	grep -qs '<vuln vid=' "$1/vuln.xml" || die "$1/vuln.xml is missing or not the FreeBSD database"
	grep -qs '"cveID"' "$1/kev.json" || die "$1/kev.json is missing or not the CISA catalogue"
	grep -qs '^CVE-' "$1/epss.csv" || die "$1/epss.csv is missing or holds no scores"
}
case "${1:-}" in
fetch)
	[ $# -eq 2 ] || die "usage: durg-intelpack.sh fetch DIR"
	mkdir -p "$2"
	curl -fsSL -o "$2/vuln.xml.xz" https://vuxml.freebsd.org/freebsd/vuln.xml.xz
	xz -dc "$2/vuln.xml.xz" > "$2/vuln.xml"
	curl -fsSL -o "$2/kev.json" https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json
	curl -fsSL -o "$2/epss.csv.gz" https://epss.empiricalsecurity.com/epss_scores-current.csv.gz
	gzip -dc "$2/epss.csv.gz" > "$2/epss.csv"
	rm -f "$2/vuln.xml.xz" "$2/epss.csv.gz"
	date -u +created=%Y-%m-%dT%H:%M:%SZ > "$2/INTEL-INFO"
	check "$2"
	echo "downloaded to $2; carry it to the signing computer" ;;
sign)
	[ $# -eq 4 ] || die "usage: durg-intelpack.sh sign DIR KEY PACK.tgz"
	[ -r "$3" ] || die "cannot read the key $3"
	check "$2"
	grep -qE '^created=[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9:]{8}Z$' "$2/INTEL-INFO" || die "$2/INTEL-INFO has no date"
	out="$4"; case "${out}" in /*) ;; *) out="$(pwd)/${out}" ;; esac
	key="$3"; case "${key}" in /*) ;; *) key="$(pwd)/${key}" ;; esac
	cd "$2"
	sha INTEL-INFO vuln.xml kev.json epss.csv > SHA256SUMS
	openssl dgst -sha256 -sign "${key}" -out SHA256SUMS.sig SHA256SUMS
	tar -czf "${out}" INTEL-INFO SHA256SUMS SHA256SUMS.sig vuln.xml kev.json epss.csv
	echo "signed: ${out}" ;;
*)	sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'; exit 2 ;;
esac
