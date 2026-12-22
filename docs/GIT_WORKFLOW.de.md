# Git- und Versionsablauf

**Der BKroboTech-Standard.** Alle BKroboTech-Projekte (BKmail, BKtiroid, BKhealth, BKstok) folgen demselben Ablauf.
Türkçe: [GIT_WORKFLOW.md](GIT_WORKFLOW.md) · English: [GIT_WORKFLOW.en.md](GIT_WORKFLOW.en.md)

## Begriffe

| Begriff | Bedeutung |
|---|---|
| **Commit** | Ein einzelner Eintrag, der dem Verlauf hinzugefügt wird. |
| **Branch (Zweig)** | Eine parallele Arbeitslinie, die den Hauptcode nicht stört. |
| **`main`** | Nur **veröffentlichter, stabiler** Code. Jede Spitze davon ist ein Release. |
| **`develop`** | Hier entsteht das nächste Release. Getestet, noch nicht veröffentlicht. |
| **`feature/…`** | Arbeitszweig für ein Release. Wird in `develop` gemergt und dann gelöscht. |
| **Tag** | Feste Versionsmarke an einem Commit (`v1.2.0`). |
| **Release** | Die Seite des Tags auf GitHub: Versionshinweise und ladbares Paket. |

## Ablauf

```
feature/vX.Y.Z-name → develop → main → Tag vX.Y.Z → Release
   (hier arbeiten)   (--no-ff) (--no-ff) (annotiert)  (baut die CI)
```

1. Von `develop` einen Zweig abzweigen: `feature/vX.Y.Z-kurzer-name`.
2. Kleine, sinnvolle Commits (Format unten).
3. Sind Tests grün und `CHANGELOG.md` sowie `VERSION` aktuell, mit `--no-ff` nach `develop` mergen.
4. Nach Freigabe durch den Entwickler `develop` nach `main` mergen, wieder mit `--no-ff`.
5. Auf `main` einen annotierten Tag setzen und pushen. Die CI baut das Release.
6. Den gemergten `feature/*`-Zweig löschen (lokal und auf GitHub). Verlauf und Tags bleiben.

## Zweignamen

| Art | Format | Beispiel |
|---|---|---|
| Release / Funktion | `feature/vX.Y.Z-kurzer-name` | `feature/v1.1.0-push` |
| Doku, Wartung | `feature/docs-name`, `feature/chore-name` | `feature/docs-git-workflow` |
| Fehlerbehebung | `fix/kurzer-name` | `fix/login-redirect` |
| Dringender Patch | `hotfix/vX.Y.Z-name` | `hotfix/v1.0.1-session` |

`hotfix/…` zweigt von `main` ab und wird in `main` und `develop` gemergt.
Zweignamen sind kleingeschrieben, mit Bindestrichen, auf Englisch.

## Commit-Format

[Conventional Commits](https://www.conventionalcommits.org/): `typ(bereich): zusammenfassung`

- Typen: `feat`, `fix`, `docs`, `test`, `refactor`, `perf`, `ci`, `build`, `chore`.
- Imperativ, kleingeschrieben, ohne Schlusspunkt; Commit-Nachrichten sind auf Englisch.
- Release-Commit: `chore(release): vX.Y.Z` (nur `VERSION` + `CHANGELOG.md`).
- Merge-Nachricht: `Merge feature/vX.Y.Z-name: vX.Y.Z kurze Zusammenfassung`.
- Als Autor-E-Mail dient immer die GitHub-`noreply`-Adresse.

## Versionsnummern

[Semantische Versionierung](https://semver.org/lang/de/): `MAJOR.MINOR.PATCH`

- Fehlerbehebung → PATCH (`1.0.1`)
- Abwärtskompatible neue Funktion → MINOR (`1.1.0`)
- Inkompatible Änderung → MAJOR (`2.0.0`)

Die Version steht an **einer Stelle**: in der Datei `VERSION` im Stammverzeichnis. Das Projektgerüst beginnt bei `v0.0.0`.
Tags sind immer **annotiert**: `git tag -a vX.Y.Z -m "vX.Y.Z - Zusammenfassung"`.

## Release-Checkliste

- [ ] Tests und statische Analyse grün, CI grün.
- [ ] `CHANGELOG.md` und `VERSION` aktuell.
- [ ] Prüfung auf persönliche Daten sauber (siehe unten).
- [ ] Zusammenfassung und manuelle Testschritte dem Entwickler vorgelegt, **Freigabe erhalten**.
- [ ] `develop` → `main` (`--no-ff`), annotierter Tag, Push.
- [ ] Die CI hat das Release gebaut: Paket (`.zip`) und `.sha256` angehängt.
- [ ] Auf GitHub Releases ist nur noch dieses Release (ältere gelöscht, Tags bleiben).
- [ ] Gemergter `feature/*`-Zweig gelöscht.

## Vorlage für Versionshinweise

Der Release-Text wird aus dem passenden Abschnitt von `CHANGELOG.md` erzeugt. Titel: `<Projekt> vX.Y.Z`.

```markdown
## Highlights
- 2–4 Zeilen für Anwender.

## Hinzugefügt / Geändert / Behoben / Sicherheit
(Überschriften nach Keep a Changelog; nur die zutreffenden)

## Installation
- Neuinstallation: `bkmail-X.Y.Z.zip` laden, `docs/INSTALL.de.md` folgen.
- Aktualisierung: Dateien hochladen; die Datenbank aktualisiert sich selbst.
- Prüfen: `sha256sum -c bkmail-X.Y.Z.zip.sha256`

## Bekannte Einschränkungen
- Nur falls vorhanden; sonst diese Überschrift weglassen.
```

## Jedes Repository enthält

`README.md` (eine Datei, TR/EN/DE-Abschnitte), `LICENSE`, `SECURITY.md`, `CHANGELOG.md` (Keep a Changelog),
`VERSION`, `docs/INSTALL*.md`, `docs/USER_GUIDE*.md` (jeweils TR/EN/DE), `.gitignore`, `.gitleaks.toml`,
`.github/workflows/ci.yml` und `release.yml`.

## Sprachen

Jedes Projekt erscheint auf **Türkisch (Standard), Englisch und Deutsch**: Benutzeroberfläche
(`lang/tr.json`, `lang/en.json`, `lang/de.json`) und Dokumentation (`*.md`, `*.en.md`, `*.de.md`).
Ein Test stellt sicher, dass alle Sprachdateien dieselben Schlüssel haben.

## GitHub-Schaufenster (About)

Jedes Repo sieht auf der GitHub-Startseite gleich aus.

- **Beschreibung:** ein Satz, Englisch, höchstens 140 Zeichen. Format: `Self-hosted PWA <was es ist>: <3–5 Funktionen>. TR · EN · DE.` Beispiel: `Self-hosted PWA webmail for your own domain: IMAP sign-in, compose, search, drafts. TR · EN · DE.`
- In der Beschreibung stehen kein Projektname, keine Domain, E-Mail, URL, Emojis oder persönliche Daten. Sie endet mit `TR · EN · DE.`
- **Themen (Topics):** 5–8, kleingeschrieben, mit Bindestrich. Jedes Projekt hat `self-hosted`, `pwa` und `php`, dazu 2–5 fachliche Themen (z. B. `webmail`, `imap`, `inventory`, `health`).
- **Das Website-Feld bleibt leer** (keine private Domain).
- Lizenz (MIT) und Sichtbarkeit kommen aus GitHubs eigenen Feldern und müssen zu den README-Abzeichen passen.
- Beschreibung und Themen bei jedem MAJOR-Release und bei Funktionsänderungen prüfen; mit `gh repo edit` aktualisieren.

## Nur das neueste Release

Auf der GitHub-Seite **Releases** steht **nur die neueste Version**. Wird eine neue Version veröffentlicht, werden ältere Releases gelöscht
(`gh release delete vX.Y.Z --yes`). **Tags und Git-Verlauf bleiben**; `--cleanup-tag` wird nie verwendet.
Das ist der letzte Schritt der Release-Checkliste.

## README-Vorlage (in jedem Projekt gleich)

Eine Datei: `README.md`. Der türkische, englische und deutsche Text stehen in derselben Datei in drei Abschnitten (`## Türkçe`, `## English`, `## Deutsch`); es gibt keine getrennten `README.en.md` / `README.de.md`.
Beispiel: die READMEs von BKtiroid und BKmail.

**Kopfblock (zentriert):** App-Symbol (`icon-512.png`, Breite 160) · Projektname (`h1`) · dreisprachiger Untertitel · `by BKroboTech` ·
Ein-Satz-Versprechen (TR fett, EN klein) · Badges (Release, Lizenz, PHP, Sprache) · Sprachlinks (`#türkçe · #english · #deutsch`) ·
**4 Screenshots** (2 helles, 2 dunkles Design; Breite 200; Dateien in `docs/screenshots/`) · Hinweis auf erfundene Beispieldaten.

**Reihenfolge in jedem Sprachabschnitt (gleiche Überschriften):**
1. Einleitung: Problem und Lösung, 2–3 Absätze; endet mit einem fetten „<Projekt> löst das.“
2. `### Für wen?`
3. `### Was bringt es Ihnen?` (Emoji-Punkte, Schluss mit Hinweis „aus echtem Bedarf entstanden“)
4. `### Funktionen`
5. `### Installation` (mit Zeitschätzung; Voraussetzungen und Dokument-Links)
6. `### Datenschutz`
7. `### Haftungshinweis`
8. `### Häufige Fragen`

Nach den Sprachabschnitten der Reihe nach: `İletişim / Contact / Kontakt`, `Geliştirme / Development`, `Geliştirici / Developer`, `Lisans / License`.
Screenshots entstehen nur mit erfundenen Beispieldaten. Türkische Überschriften: „Kimler için? / Size ne kazandırır? / Özellikler / Kurulum / Gizlilik / Sorumluluk notu / Sık sorulanlar“.

## Abschluss der README (in jedem Projekt gleich)

Jede README endet mit diesen drei Abschnitten. Die Überschriften sind dreisprachig:

1. `## İletişim / Contact / Kontakt`: zweispaltige Tabelle ohne Kopfzeile; Zeilen: 🐞 Fehler und Ideen → GitHub Issues,
   🔐 Sicherheit → `SECURITY.md`, ✉️ Alles andere → offizielle E-Mail-Adresse. Darunter ein dreisprachiger Einzeiler,
   der zum Projekt passt (z. B. „keine Passwörter, Mail-Inhalte oder privaten Links senden“).
2. `## Geliştirici / Developer`: `Bahadır KONDUR · <offizielle E-Mail>`, darunter das BKroboTech-Logo (`<docroot>/assets/brand/bkrobotech-logo.png`,
   `width="64"`) und `by BKroboTech`.
3. `## Lisans / License`: `[MIT](LICENSE) © <Jahr> Bahadır KONDUR / BKroboTech.` (Drittlizenzen in derselben Zeile).

## App-Symbol (in jedem Projekt gleich)

Vorlage: das BKtiroid-Symbol. Der Schriftzug wird **als Pfade** gezeichnet, eine Schriftart, eine Stärke: **Poppins ExtraBold**.

- Fläche 512×512, abgerundetes Quadrat (`rx=112`), Hintergrund `#0B72B9`. Symbol oben, Schriftzug unten.
- Schriftzug: `BK` orange `#F7821B`, der Rest weiß `#FFFFFF`. Größe **87** (Versalhöhe ≈ 61 px), Grundlinie **y = 478**, horizontal **zentriert** (x = 256).
- Maskable: dieselbe Gruppe mit `translate(256 256) scale(0.8) translate(-256 -256)` verkleinert, Hintergrund ein vollflächiges Quadrat ohne Ecken.
- Die Symbole 192 und 180 (apple-touch) sind skalierte Fassungen derselben Zeichnung; der Text wird nicht gesondert angepasst.
- Das Favicon (`favicon.svg`) hat keinen Text, nur das Symbol.
- Pfaderzeugung: `path_for(Text, ttf, x, Grundlinie, Größe)` in `scripts/dev-icons/glyphs.py`.
- Ändert sich das Symbol, wird das `?v=N` an den Manifest-Symbol-URLs erhöht; auf dem iPhone das Home-Bildschirm-Symbol entfernen und neu hinzufügen.

## Datenschutz

Ob das Repository öffentlich ist oder nicht: Arbeiten Sie, **als wäre es öffentlich**.

- Nie im Repository: echte Domainnamen, Server-/Hostingnamen, private E-Mail-Adressen, Passwörter, Schlüssel,
  `config/config.php`, `.env`, FTP-Daten, echte Nutzerdaten, lokale Pfade des Entwicklers.
- Beispiele verwenden nur `example.com`, `ornek.com` und erfundene Personen.
- Einzige Ausnahme: eine **offizielle Kontaktadresse**, veröffentlicht in README und `SECURITY.md`.
- Der Ordner `local/` wird nie committet; sein Inhalt gehört nie in Code, Doku, Changelog oder Commit-Nachrichten.
- Vor der Veröffentlichung wird der gesamte Verlauf geprüft (Dateinamen, Commit-Nachrichten, Autor-E-Mails).
