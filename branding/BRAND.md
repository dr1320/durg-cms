# DURG-CMS brand pack

Aligned with the **DURG-FW kit .46** web GUI (`durg-assets/theme/`), so the
console and the firewalls read as one product family.

*Durg* means fort. The mark is the DURG shield — fort battlements on top,
circuit traces below, an orange core and an orange orbit ring — the same
visual language as the DURG-FW boot art (`durgfw-brand.png`).

## Palette (identical to DURG-FW)

| Role | Light | Dark | Use |
|---|---|---|---|
| Primary | `#1A5FE0` | `#5B9BFF` | Links, primary buttons, "-CMS" in the wordmark |
| Navy | `#0B2D5B` | `#E6ECF5` (text) | Shield, wordmark, headings |
| Page | `#FFFFFF` | `#0B1626` | Backgrounds |
| Accent | `#FF8A00` | `#FF8A00` | Lines, ring and markers only — **never text** (2.4:1 on white) |

Contrast (WCAG): primary on white 5.6:1, white on primary 5.6:1, dark-theme
primary on gray-800 5.3:1, navy on white 13.6:1.

In the app the Tailwind `indigo` scale is replaced by the DURG blue scale and
the `gray` scale by a navy-tinted DURG slate (`tailwind.durg.js`), so every
upstream screen picks up the DURG-FW light and dark themes without view
changes. `durg-*` and `accent-*` scales are added for new work.

DURG slate keeps Tailwind's lightness steps; 100 `#F2F5FA` is the DURG-FW page,
800 `#112038` and 900 `#0B1626` are the DURG-FW dark theme. Contrast of the
pairs the views use, Tailwind gray → DURG slate: 500 on white 4.8 → 5.1,
500 on 100 4.4 → 4.7, 600 on 100 6.9 → 6.4, 400 on 800 5.8 → 6.6,
300 on 800 10.0 → 11.4, 400 on 700 4.1 → 4.8.

## DURG-FW GUI patterns in DURG-CMS

| DURG-FW (kit .46 theme) | DURG-CMS | Where |
|---|---|---|
| Navy expanded sidebar, light text, tinted hover/open entry, orange marker | Same; still changeable in Settings > Customization | `resources/views/layouts/navigation.blade.php`, `durg-theme.css` |
| Orange 3 px line under the header | At the top of every page | `durg-theme.css` |
| Inter; panels 6 px, controls 4 px, flat navy-tinted shadows | Same | `tailwind.durg.js` |
| Flat tabs, orange underline and navy text on the open tab | Same, also on a firewall's menu bar | `durg-theme.css` |
| Table header tinted `#E9EEF7`, navy small capitals, blue row hover | Same | `durg-theme.css` |
| Tinted status pills, notices with a coloured left band | Upstream already uses this form; recoloured by the palette | — |
| Menu names: Command Center, Appliance Management, Network Interfaces, Security Policies, Infrastructure Services, Secure Tunnels (VPN) | Same names on a DURG-FW's menu bar | firewall menu views |
| Breadcrumb with "›" | Firewall page breadcrumb uses "›" | firewall views |
| Outline icon set (Material Design Icons) | Sidebar uses the same glyphs | navigation view, licence in `public/licenses/` |
| Login brand board: navy panel, orange tagline, feature points, white card, orange button | Same (button text dark: 6.6:1 instead of white 2.4:1) | `views/guest.blade.php` |
| Visible keyboard focus ring | Same | `durg-theme.css` |

## Typeface

**Inter** (Regular, SemiBold, Bold — Latin subset, WOFF), the same files and
font stack as the DURG-FW GUI. Self-hosted in `public/fonts/inter/`, so no
font is fetched from the internet. Licence: SIL Open Font License 1.1
(`public/fonts/inter/LICENSE.Inter.txt`) — keep it with the files.

The wordmark in the SVG logos is converted to outlines, so it looks the same
everywhere, with or without Inter installed.

## Files

| File | Use |
|---|---|
| `logo.svg`, `logo-dark.svg` | Horizontal logo for light / dark backgrounds |
| `logo-full.svg`, `logo-full-dark.svg` | With the tagline "Central Management System" |
| `mark.svg`, `mark-light.svg` | Shield only, for small spaces |
| `public/favicon.ico`, `public/favicon.svg` | Browser tab (simplified mark) |
| `public/icons/*.png`, `public/apple-touch-icon.png`, `public/images/logo.png` | App / home-screen icons |
| `public/images/durg-fw.svg` | DURG-FW platform icon in firewall lists |
| `public/images/platform-generic.svg` | Neutral icon for non-DURG firewalls |
| `durg-theme.css` | Inter, accent line, sidebar, tabs, tables, focus and sign-in styles |
| `views/guest.blade.php` | Sign-in brand board (copied by `scripts/apply-branding.sh`) |
| `public/licenses/LICENSE.MaterialDesignIcons.txt` | Licence of the sidebar glyphs (Apache 2.0) |
| `tailwind.durg.js` | Colour scales and font stack for the build |

Upload `logo.svg` under **Settings > Customization** for the dashboard logo.

## Rules

- Clear space around the logo: at least the height of the battlements.
- Minimum size: shield 16 px; full logo 120 px wide.
- Don't recolour, stretch, outline or add effects to the mark.
- Product names: **DURG-CMS** (this console) and **DURG-FW** (the firewall).
  Where the origin must be stated, use "based on OPNsense®"; never show
  OPNsense or pfSense logos (the kit replaces the CDN icons upstream used).

## Applying

```bash
bash scripts/apply-branding.sh             # preview
bash scripts/apply-branding.sh --apply
```

`build.sh` checks that the applied branding matches `branding/`.
