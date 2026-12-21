<p align="center"><img src="public_html/assets/icons/icon-192.png" width="96" height="96" alt="BKmail-Symbol"></p>
<h1 align="center"><strong>BK</strong>mail</h1>
<p align="center"><strong>Selbst gehostetes Webmail für Ihre eigene Domain</strong><br><em>von BKroboTech</em></p>
<p align="center"><a href="README.md">Türkçe</a> · <a href="README.en.md">English</a> · <strong>Deutsch</strong></p>

BKmail ist eine Webmail-Anwendung, die Sie auf Ihrem eigenen Hosting installieren, für Postfächer
Ihrer eigenen Domain (z. B. `info@example.com`). Sie ersetzt das Webmail Ihres Hosting-Anbieters und
lässt sich zum Startbildschirm des Smartphones hinzufügen.

<p align="center">
  <img src="docs/screenshots/inbox.png" width="230" alt="Posteingang">
  <img src="docs/screenshots/message.png" width="230" alt="Nachricht lesen">
  <img src="docs/screenshots/compose.png" width="230" alt="Neue Nachricht">
  <img src="docs/screenshots/settings-dark.png" width="230" alt="Einstellungen, dunkles Design">
</p>
<p align="center"><img src="docs/screenshots/desktop.png" width="940" alt="Dreispaltige Desktop-Ansicht"></p>

<p align="center"><em>Personen und Nachrichten in den Screenshots sind Beispieldaten.</em></p>

## Funktionen

- Anmeldung mit E-Mail-Adresse und Passwort direkt gegen Ihren IMAP-Server; keine separaten Konten.
- Ordner (anlegen, umbenennen, löschen), Zähler für Ungelesenes, Markierungen, Alle auswählen, Massenaktionen, Rückgängig, Papierkorb/Spam leeren.
- Archivieren, Absender blockieren, Filter (ungelesen / mit Stern / Anhang), Antwortvorlagen.
- Regeln: eingehende Post automatisch verschieben, als gelesen markieren, mit Stern versehen oder löschen.
- Etiketten, Kontakte, Zurückstellen, automatische Antwort, geplantes Senden, Konversationsansicht, Anhang-ZIP, Terminkarte.
- Benachrichtigungen (Web Push), Prüfung im Hintergrund, Senden bis 5 Minuten rückgängig (Postausgang).
- Schreiben, Antworten, Weiterleiten, Anhänge, Signatur, Senden mit 5 Sekunden Rückgängig-Frist.
- Automatisch gespeicherte Entwürfe und Suche.
- Dreispaltiges Desktop-Layout und Tastenkürzel.
- PWA mit hellem und dunklem Design, auf Türkisch, Englisch und Deutsch.
- Gespeicherte Geräte ansehen, überall abmelden, letzte Anmeldungen prüfen.

## Installation

1. Laden Sie `bkmail-x.y.z.zip` aus dem [neuesten Release](https://github.com/BKroboTech/BKmail/releases/latest) herunter.
2. Legen Sie bei Ihrem Hosting eine Subdomain (z. B. `mail.example.com`), ein SSL-Zertifikat und eine leere MySQL-Datenbank an.
3. Laden Sie die ZIP-Datei hoch, entpacken Sie sie und richten Sie das Dokumentenstammverzeichnis der Subdomain auf `public_html/` aus.
4. Öffnen Sie `https://mail.example.com/setup` und folgen Sie dem Assistenten.

**Voraussetzungen:** PHP ≥ 8.2, MySQL 8 / MariaDB, HTTPS, IMAP- und SMTP-Zugang.
Kein SSH, Composer, Node.js oder Cronjob nötig.

## Dokumentation

- [Installationsanleitung](docs/INSTALL.de.md): DirectAdmin, cPanel, Plesk, Aktualisierung, Fehlersuche
- [Benutzerhandbuch](docs/USER_GUIDE.de.md)
- [Änderungsprotokoll](CHANGELOG.md) (Türkisch) · [Spezifikation](docs/SPEC.md) (Türkisch) · [Git- und Versionsablauf](docs/GIT_WORKFLOW.de.md)
- [Sicherheit melden](SECURITY.md)

## Häufige Fragen

**Wo liegen meine Mails?** Auf Ihrem Mailserver. BKmail liest sie per IMAP und speichert keine Kopie.

**Kann ich ein Gmail- oder Outlook-Konto hinzufügen?** Nein. BKmail arbeitet mit dem einen Mailserver und den Domains, die bei der Installation festgelegt wurden.

**Können mehrere Personen es nutzen?** Ja. Jedes Postfach einer erlaubten Domain meldet sich mit eigener Adresse und eigenem Passwort an.

**Gibt es Push-Benachrichtigungen?** Noch nicht; für v1.1 geplant.

## Datenschutz

- Der Inhalt von Mails wird weder von BKmail noch im Browser-Cache gespeichert.
- Externe Bilder (Tracking-Pixel) bleiben blockiert, bis Sie sie erlauben.
- Kein CDN, keine Analyse, kein Tracking; Schriften und Bibliotheken liegen lokal.

## İletişim / Contact / Kontakt

| | |
|---|---|
| 🐞 Hata ve öneri · Bugs and ideas · Fehler und Ideen | [GitHub Issues](https://github.com/BKroboTech/BKmail/issues) |
| 🔐 Güvenlik açığı · Security · Sicherheit | [SECURITY.md](SECURITY.md) |
| ✉️ Diğer her şey · Everything else · Alles andere | [info@bahadirkondur.com](mailto:info@bahadirkondur.com) |

Lütfen hiçbir mesajda parola, mail içeriği veya özel bağlantı paylaşmayın.
Please never share passwords, mail content or private links. · Bitte keine Passwörter, Mail-Inhalte oder privaten Links senden.

## Geliştirici / Developer

Bahadır KONDUR · [info@bahadirkondur.com](mailto:info@bahadirkondur.com)

<p>
  <img src="public_html/assets/brand/bkrobotech-logo.png" alt="BKroboTech" width="64">
  <br><em>by BKroboTech</em>
</p>

## Lisans / License

[MIT](LICENSE) © 2026 Bahadır KONDUR / BKroboTech. Poppins: [OFL](public_html/assets/fonts/poppins/OFL.txt).
