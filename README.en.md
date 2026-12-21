<p align="center"><img src="public_html/assets/icons/icon-192.png" width="96" height="96" alt="BKmail icon"></p>
<h1 align="center"><strong>BK</strong>mail</h1>
<p align="center"><strong>Self-hosted webmail for your own domain</strong><br><em>by BKroboTech</em></p>
<p align="center"><a href="README.md">Türkçe</a> · <strong>English</strong> · <a href="README.de.md">Deutsch</a></p>

BKmail is a webmail app you install on your own hosting, for mailboxes on your own domain
(e.g. `info@example.com`). It replaces the webmail that comes with your hosting and can be added
to a phone's home screen.

<p align="center">
  <img src="docs/screenshots/inbox.png" width="230" alt="Inbox">
  <img src="docs/screenshots/message.png" width="230" alt="Reading a message">
  <img src="docs/screenshots/compose.png" width="230" alt="New message">
  <img src="docs/screenshots/settings-dark.png" width="230" alt="Settings, dark theme">
</p>
<p align="center"><img src="docs/screenshots/desktop.png" width="940" alt="Three-column desktop view"></p>

<p align="center"><em>People and messages in the screenshots are sample data.</em></p>

## Features

- Sign in with your mail address and password against your IMAP server; no separate accounts.
- Folders (create, rename, delete), unread counts, stars, select all, bulk actions, undo, empty Trash/Spam.
- Archive, block sender, filters (unread / starred / attachment), reply templates.
- Rules: move, mark read, star or trash incoming mail automatically.
- Labels, contacts, snooze, auto-reply, scheduled sending, conversation view, attachment ZIP, calendar invitation card.
- Notifications (Web Push), background check, undo sending up to 5 minutes (Outbox).
- Compose, reply, forward, attachments, signature, 5-second undo send.
- Auto-saved drafts and search.
- Three-column desktop layout and keyboard shortcuts.
- PWA with light / dark theme, in Turkish, English and German.
- See remembered devices, sign out everywhere, review recent sign-ins.

## Install

1. Download `bkmail-x.y.z.zip` from the [latest release](https://github.com/BKroboTech/BKmail/releases/latest).
2. On your hosting create a subdomain (e.g. `mail.example.com`), an SSL certificate and an empty MySQL database.
3. Upload and unpack the ZIP and point the subdomain's document root at `public_html/`.
4. Open `https://mail.example.com/setup` and follow the wizard.

**Requirements:** PHP ≥ 8.2, MySQL 8 / MariaDB, HTTPS, IMAP + SMTP access.
No SSH, Composer, Node.js or cron job needed.

## Documentation

- [Installation guide](docs/INSTALL.en.md): DirectAdmin, cPanel, Plesk, updating, troubleshooting
- [User guide](docs/USER_GUIDE.en.md)
- [Changelog](CHANGELOG.md) (Turkish) · [Specification](docs/SPEC.md) (Turkish) · [Git and versioning workflow](docs/GIT_WORKFLOW.en.md)
- [Reporting a vulnerability](SECURITY.md)

## FAQ

**Where is my mail stored?** On your mail server. BKmail reads it over IMAP and keeps no copy.

**Can I add a Gmail or Outlook account?** No. BKmail works with the one mail server and the domains set during installation.

**Can several people use it?** Yes. Every mailbox on an allowed domain signs in with its own address and password.

**Are there push notifications?** Not yet; planned for v1.1.

## Privacy

- Mail content is not stored by BKmail or in the browser cache.
- Remote images (tracking pixels) stay blocked until you allow them.
- No CDN, analytics or tracking; fonts and libraries are local.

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
