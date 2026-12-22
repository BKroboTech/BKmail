# Git and versioning workflow

**The BKroboTech standard.** All BKroboTech projects (BKmail, BKtiroid, BKhealth, BKstok) follow the same workflow.
Türkçe: [GIT_WORKFLOW.md](GIT_WORKFLOW.md) · Deutsch: [GIT_WORKFLOW.de.md](GIT_WORKFLOW.de.md)

## Concepts

| Term | Meaning |
|---|---|
| **Commit** | A single record added to the history. |
| **Branch** | A parallel line of work that does not disturb the main code. |
| **`main`** | **Released, stable** code only. Every tip of it is a release. |
| **`develop`** | Where the next release is assembled. Tested, not yet released. |
| **`feature/…`** | Working branch for one release. Merged into `develop`, then deleted. |
| **Tag** | A fixed version marker on one commit (`v1.2.0`). |
| **Release** | The tag's page on GitHub: release notes and a downloadable package. |

## Flow

```
feature/vX.Y.Z-name → develop → main → tag vX.Y.Z → release
     (work here)     (--no-ff) (--no-ff) (annotated)  (built by CI)
```

1. Branch off `develop`: `feature/vX.Y.Z-short-name`.
2. Make small, meaningful commits (format below).
3. When tests are green and `CHANGELOG.md` and `VERSION` are current, merge into `develop` with `--no-ff`.
4. After the maintainer approves, merge `develop` into `main`, again with `--no-ff`.
5. Create an annotated tag on `main` and push it. CI builds the release.
6. Delete the merged `feature/*` branch (locally and on GitHub). History and tags stay.

## Branch names

| Kind | Format | Example |
|---|---|---|
| Release / feature | `feature/vX.Y.Z-short-name` | `feature/v1.1.0-push` |
| Docs, maintenance | `feature/docs-name`, `feature/chore-name` | `feature/docs-git-workflow` |
| Bug fix | `fix/short-name` | `fix/login-redirect` |
| Urgent patch | `hotfix/vX.Y.Z-name` | `hotfix/v1.0.1-session` |

`hotfix/…` branches off `main` and merges into both `main` and `develop`.
Branch names are lowercase, hyphenated, in English.

## Commit format

[Conventional Commits](https://www.conventionalcommits.org/): `type(scope): summary`

- Types: `feat`, `fix`, `docs`, `test`, `refactor`, `perf`, `ci`, `build`, `chore`.
- Imperative, lowercase, no trailing period; commit messages are in English.
- Release commit: `chore(release): vX.Y.Z` (only `VERSION` + `CHANGELOG.md`).
- Merge message: `Merge feature/vX.Y.Z-name: vX.Y.Z short summary`.
- The author e-mail is always the GitHub `noreply` address.

## Version numbers

[Semantic Versioning](https://semver.org/): `MAJOR.MINOR.PATCH`

- Bug fix → PATCH (`1.0.1`)
- Backwards-compatible feature → MINOR (`1.1.0`)
- Breaking change → MAJOR (`2.0.0`)

The version lives in **one place**: the `VERSION` file at the root. The skeleton starts at `v0.0.0`.
Tags are always **annotated**: `git tag -a vX.Y.Z -m "vX.Y.Z - summary"`.

## Release checklist

- [ ] Tests and static analysis green, CI green.
- [ ] `CHANGELOG.md` and `VERSION` up to date.
- [ ] Personal-data scan clean (see below).
- [ ] Summary and manual test steps shared with the maintainer, **approval received**.
- [ ] `develop` → `main` (`--no-ff`), annotated tag, push.
- [ ] CI built the release: package (`.zip`) and `.sha256` attached.
- [ ] Only this release is left on GitHub Releases (older ones deleted, tags kept).
- [ ] Merged `feature/*` branch deleted.

## Release notes template

The release text is generated from the matching `CHANGELOG.md` section. Title: `<Project> vX.Y.Z`.

```markdown
## Highlights
- 2–4 user-facing one-liners.

## Added / Changed / Fixed / Security
(Keep a Changelog headings; only the ones that apply)

## Installation
- New install: download `bkmail-X.Y.Z.zip`, follow `docs/INSTALL.en.md`.
- Upgrade: upload the files; the database updates itself.
- Verify: `sha256sum -c bkmail-X.Y.Z.zip.sha256`

## Known limitations
- Only if there are any; otherwise omit this heading.
```

## Every repository must contain

`README.md` (single file, TR/EN/DE sections), `LICENSE`, `SECURITY.md`, `CHANGELOG.md` (Keep a Changelog),
`VERSION`, `docs/INSTALL*.md`, `docs/USER_GUIDE*.md` (each in TR/EN/DE), `.gitignore`, `.gitleaks.toml`,
`.github/workflows/ci.yml` and `release.yml`.

## Languages

Every project ships in **Turkish (default), English and German**: the interface (`lang/tr.json`,
`lang/en.json`, `lang/de.json`) and the documentation (`*.md`, `*.en.md`, `*.de.md`). A test checks that
all language files have the same keys.

## GitHub showcase (About)

Every repo looks the same on its GitHub home page.

- **Description:** one sentence, English, at most 140 characters. Format: `Self-hosted PWA <what it is>: <3–5 features>. TR · EN · DE.` Example: `Self-hosted PWA webmail for your own domain: IMAP sign-in, compose, search, drafts. TR · EN · DE.`
- No project name, domain, e-mail, URL, emoji or personal data in the description. It ends with `TR · EN · DE.`
- **Topics:** 5–8, lowercase, hyphenated. Every project has `self-hosted`, `pwa` and `php`, then 2–5 topics specific to its field (e.g. `webmail`, `imap`, `inventory`, `health`).
- **The website field stays empty** (no personal domain).
- License (MIT) and visibility come from GitHub's own fields; they must agree with the README badges.
- Review description and topics on every MAJOR release and when features change; update with `gh repo edit`.

## Only the latest release

The GitHub **Releases** page shows **only the latest version**. When a new version is published, older releases are deleted
(`gh release delete vX.Y.Z --yes`). **Tags and git history stay**; never use `--cleanup-tag`.
This is the last step of the release checklist.

## README template (identical in every project)

One file: `README.md`. The TR, EN and DE text live in the same file as three sections (`## Türkçe`, `## English`, `## Deutsch`); there is no separate `README.en.md` / `README.de.md`.
Example: the BKtiroid and BKmail READMEs.

**Header block (centered):** app icon (`icon-512.png`, width 160) · project name (`h1`) · trilingual subtitle · `by BKroboTech` ·
one-sentence promise (TR bold, EN small) · badges (release, license, PHP, language) · language links (`#türkçe · #english · #deutsch`) ·
**4 screenshots** (2 light, 2 dark theme; width 200; files in `docs/screenshots/`) · a "made-up sample data" note.

**Order inside each language section (same headings):**
1. Intro: the problem and the solution, 2–3 paragraphs; ends with a bold "<Project> fixes that."
2. `### Who is it for?`
3. `### What do you get?` (emoji bullets, ends with a "born from a real need" note)
4. `### Features`
5. `### Installation` (with a time estimate; requirements and document links)
6. `### Privacy`
7. `### Disclaimer`
8. `### FAQ`

After the language sections, in order: `İletişim / Contact / Kontakt`, `Geliştirme / Development`, `Geliştirici / Developer`, `Lisans / License`.
Screenshots use made-up sample data only. Turkish heading names: "Kimler için? / Size ne kazandırır? / Özellikler / Kurulum / Gizlilik / Sorumluluk notu / Sık sorulanlar".

## README closing sections (identical in every project)

Every README ends with these three sections. Headings are trilingual:

1. `## İletişim / Contact / Kontakt`: a 2-column table without a header; rows: 🐞 Bugs and ideas → GitHub Issues,
   🔐 Security → `SECURITY.md`, ✉️ Everything else → the official e-mail address. Below it a one-line trilingual notice
   that fits the project (e.g. "never share passwords, mail content or private links").
2. `## Geliştirici / Developer`: `Bahadır KONDUR · <official e-mail>`, then the BKroboTech logo (`<docroot>/assets/brand/bkrobotech-logo.png`,
   `width="64"`) and `by BKroboTech`.
3. `## Lisans / License`: `[MIT](LICENSE) © <year> Bahadır KONDUR / BKroboTech.` (third-party licenses on the same line).

## App icon (identical in every project)

Source: the BKtiroid icon. The wordmark is drawn **as paths**, one typeface and one weight: **Poppins ExtraBold**.

- 512×512 canvas, rounded square (`rx=112`), background `#0B72B9`. Symbol on top, wordmark below.
- Wordmark: `BK` orange `#F7821B`, the rest white `#FFFFFF`. Size **87** (cap height ≈ 61 px), baseline **y = 478**, **centered** horizontally (x = 256).
- Maskable: the same group scaled with `translate(256 256) scale(0.8) translate(-256 -256)`, background a full square without corners.
- The 192 and 180 (apple-touch) icons are scaled versions of the same drawing; the text is not resized separately.
- The favicon (`favicon.svg`) has no text, only the symbol.
- Path generation: `path_for(text, ttf, x, baseline, size)` in `scripts/dev-icons/glyphs.py`.
- When the icon changes, bump the `?v=N` on the manifest icon URLs; on iPhone remove the home-screen icon and add it again.

## Privacy

Whether or not the repository is public, work **as if it were public**.

- Never committed: real domain names, server/hosting names, personal e-mail, passwords, keys,
  `config/config.php`, `.env`, FTP details, real user data, the developer's local paths.
- Examples use only `example.com`, `ornek.com` and made-up people.
- One exception: a single **official contact address** published in the README and `SECURITY.md`.
- The `local/` folder is never committed; its contents never go into code, docs, the changelog or commit messages.
- Before going public, the whole history is scanned (file names, commit messages, author e-mails).
