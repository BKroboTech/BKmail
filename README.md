<p align="center">
  <img src="public_html/assets/icons/icon-512.png" alt="BKmail" width="160">
</p>

<h1 align="center">BKmail</h1>
<p align="center"><strong>Kendi Alan Adın İçin Webmail</strong> · Webmail for Your Own Domain · Webmail für die eigene Domain</p>
<p align="center"><em>by BKroboTech</em></p>

<p align="center">
  <strong>Kendi sunucun, kendi postan. Telefonda uygulama gibi.</strong><br>
  <sub>Your server, your mail. Works like an app on your phone.</sub>
</p>

<p align="center">
  <a href="https://github.com/BKroboTech/BKmail/releases/latest"><img alt="Release" src="https://img.shields.io/github/v/release/BKroboTech/BKmail?label=s%C3%BCr%C3%BCm"></a>
  <a href="LICENSE"><img alt="MIT" src="https://img.shields.io/badge/lisans-MIT-blue"></a>
  <img alt="PHP 8.2+" src="https://img.shields.io/badge/PHP-8.2%2B-777bb4">
  <img alt="TR EN DE" src="https://img.shields.io/badge/dil-TR%20%C2%B7%20EN%20%C2%B7%20DE-orange">
</p>

<p align="center">
  <a href="#türkçe">Türkçe</a> · <a href="#english">English</a> · <a href="#deutsch">Deutsch</a>
</p>

<p align="center">
  <img src="docs/screenshots/inbox.png" alt="Gelen kutusu, açık tema" width="200">
  <img src="docs/screenshots/calendar.png" alt="Takvim, açık tema" width="200">
  <img src="docs/screenshots/inbox-dark.png" alt="Gelen kutusu, koyu tema" width="200">
  <img src="docs/screenshots/calendar-dark.png" alt="Takvim, koyu tema" width="200">
</p>
<p align="center"><sub>Ekran görüntülerindeki kişiler, mailler ve etkinlikler tamamen uydurma örnek veridir.</sub></p>

---

## Türkçe

Kendi alan adınızda posta kutularınız var (`info@ornek.com` gibi) ama onlara hostingin sunduğu hazır webmail'den ya da
Gmail'e yönlendirerek bakıyorsunuz. Hazır webmail eski görünür, telefonda kullanışsızdır; yönlendirme ise postanızın
bir kopyasını başkasının bulutuna taşır.

**BKmail bunu çözer.** Kendi hostinginize kurduğunuz, telefonunuzun ana ekranında uygulama gibi çalışan bir webmail'dir.
Reklam yok, abonelik yok, üyelik yok: **mailleriniz kendi posta sunucunuzda kalır, BKmail onları yalnızca IMAP ile okur.**

### Kimler için?
- **Kendi alan adında** (`info@`, `destek@` …) posta kutusu kullanan küçük işletmeler, dernekler, eğitmenler ve bireyler.
- Hostingin hazır webmail'ini **telefonda rahat kullanamayanlar**.
- Postasının bir şirketin bulutuna değil, **kendi sunucusuna** bağlı kalmasını isteyenler.
- Birden fazla posta kutusunu tek yerden yönetmek isteyenler.

### Size ne kazandırır?
- 📱 **Telefonda gerçek uygulama hissi.** Ana ekrana eklenir, tam ekran açılır, çevrimdışı sayfası vardır.
- 📅 **Takvim cebinizde.** iPhone (iCloud) ve Google takviminizle iki yönlü eşitlenir; maildeki daveti tek dokunuşla ekleyin.
- 🔔 **Yeni mail bildirimi.** İsterseniz uygulama kapalıyken de haber verir (iPhone'da ana ekrana eklenmesi gerekir).
- ↩️ **Gönderdiğiniz maili geri çekebilirsiniz.** Gönderme 5 saniye içinde geri alınır; zamanlanmış mailler Giden kutusunda 5 dakikaya kadar bekler.
- 🔎 **Hızlı arama, otomatik taslak.** Yazdığınız kaybolmaz.
- 🗂️ **Düzen sizde.** Klasörler, etiketler, kurallar, erteleme, hazır cevaplar, otomatik yanıt.
- 🔒 **Gizlilik ilk sırada.** Mail içeriği sunucuda saklanmaz; dış resimler siz izin verene kadar yüklenmez; harici CDN, analitik ve izleme yok.
- 🖥️ **Masaüstünde üç sütunlu görünüm** ve klavye kısayolları.
- 💸 **Ücretsiz ve açık kaynak** (MIT). Paylaşımlı bir hosting paketi yeterli; SSH veya Composer gerekmez.

> BKmail gerçek, günlük bir ihtiyaçtan doğdu ve her gün gerçek kullanımda.

### Özellikler
- **Giriş:** mail adresin ve şifrenle doğrudan IMAP sunucusuna; ayrı kullanıcı hesabı yok. Güvenilir cihaz, birden fazla hesap, açık cihazları görme ve uzaktan kapatma.
- **Gelen kutusu:** klasörler, okunmamış sayıları, yıldız, süzgeçler (okunmamış / yıldızlı / ekli), toplu işlemler, geri al, Çöp/Spam boşalt, arşivle, göndericiyi engelle.
- **Düzen:** kurallar (otomatik taşı, okundu yap, yıldızla, çöpe at), etiketler, kişi defteri, erteleme, hazır cevap şablonları.
- **Yazma:** cevapla, iletme, ekler, imza, otomatik kaydedilen taslaklar, zamanlı gönderim, 5 saniyelik geri alma, otomatik yanıt.
- **Okuma:** konuşma görünümü, ek ZIP, takvim daveti özeti; mail HTML'i her zaman temizlenir ve sandbox'ta gösterilir.
- **Bildirim:** Web Push, arka planda kontrol, gizlilik için yalnızca "Yeni mail" gösterme seçeneği.
- **Arama** ve masaüstünde üç sütunlu görünüm, klavye kısayolları.
- **Takvim:** iCloud (iPhone) ve Google Takvim ile iki yönlü eşitleme; ay görünümü, ekleme/düzenleme/silme, maildeki daveti takvime ekleme. Kurulum: [iCloud](docs/ICLOUD_CALENDAR.md) · [Google](docs/GOOGLE_CALENDAR.md).
- PWA · Türkçe, English, Deutsch · açık / koyu tema · çevrimdışı sayfası.

### Kurulum (yaklaşık 20 dakika)
1. [Son sürümden](https://github.com/BKroboTech/BKmail/releases/latest) `bkmail-x.y.z.zip` dosyasını indirin.
2. Hostinginizde bir alt alan (ör. `mail.ornek.com`), SSL sertifikası ve boş bir MySQL veritabanı açın.
3. ZIP'i yükleyip açın, alt alanın kök klasörünü `public_html/` yapın.
4. `https://mail.ornek.com/setup` adresini açın ve sihirbazı izleyin.

**Gereksinimler:** PHP ≥ 8.2, MySQL 8 / MariaDB, HTTPS, IMAP + SMTP erişimi. SSH, Composer ve Node.js gerekmez.
Ayrıntılar: **[Kurulum rehberi](docs/INSTALL.md)** · **[Kullanım kılavuzu](docs/USER_GUIDE.md)** · [Teknik şartname](docs/SPEC.md) · [Git düzeni](docs/GIT_WORKFLOW.md) · [Değişiklikler](CHANGELOG.md)

### Gizlilik
- Mail içeriği sunucuda veya tarayıcı önbelleğinde saklanmaz; BKmail yalnızca IMAP ile okur.
- Mail şifresi yalnızca "arka planda kontrol" ya da "güvenilir cihaz" açıksa, şifreli olarak saklanır ve istediğiniz an silinir.
- Dış resimler (takip pikselleri) siz izin verene kadar yüklenmez.
- Takvim bağlarsanız etkinliklerin bir kopyası sunucunuzun veritabanında tutulur; erişim şifreleri ve anahtarları şifrelidir. "Bağlantıyı kes" kopyayı siler.
- **Harici CDN, analitik veya izleme yok**; yazı tipleri ve kütüphaneler yerel.
- Depoda kişisel veri, şifre veya gerçek mail içeriği yoktur.

### Sorumluluk notu
BKmail açık kaynaklı bir yazılımdır ve olduğu gibi sunulur (MIT). Posta sunucunuzun güvenliği, yedeklenmesi ve mevzuata uygunluğu sizin sorumluluğunuzdadır.
Önemli yazışmaları yedeklemeyi ihmal etmeyin. BKmail hosting ve posta sunucusu hizmetinin yerine geçmez; geliştirici, kullanımdan doğan kayıplardan sorumlu tutulamaz.

### Sık sorulanlar
**Maillerim nerede durur?** Kendi posta sunucunuzda. BKmail onları IMAP ile okur, kopyasını tutmaz.

**Gmail / Outlook hesabımı ekleyebilir miyim?** Posta için hayır (yalnızca takvim için Google ve iCloud bağlanabilir). BKmail, kurulumda tanımladığınız tek posta sunucusu ve alan adları içindir.

**Birden fazla kişi kullanabilir mi?** Evet. İzin verilen alan adındaki her posta kutusu kendi adresi ve şifresiyle girer.

**iPhone'a bildirim gelir mi?** Evet. Uygulamayı ana ekrana ekleyin (iOS 16.4+), Ayarlar → Bildirimler'den açın. Hostingte sürekli açık bağlantı olmadığı için bildirim, zamanlanmış görev aralığına göre birkaç dakika gecikmeli gelebilir.

**Şifremi unutursam?** Şifre posta sunucunuzdadır; BKmail'de sıfırlanmaz. Hosting panelinizden posta kutusunun şifresini değiştirin.

**Güncelleme nasıl yapılır?** Yeni sürümün ZIP'ini aynı klasöre açıp üzerine yazın; `config` ve `storage` klasörlerine dokunmayın. Veritabanı kendiliğinden güncellenir.

---

## English

You have mailboxes on your own domain (like `info@example.com`), but you read them in the webmail that comes with your
hosting, or forward them to Gmail. Hosting webmail looks dated and is awkward on a phone; forwarding moves a copy of your
mail into someone else's cloud.

**BKmail fixes that.** It is a webmail you install on your own hosting, and it works like an app on your phone's home screen.
No ads, no subscription, no sign-up: **your mail stays on your own mail server, BKmail only reads it over IMAP.**

### Who is it for?
- Small businesses, associations, teachers and individuals with mailboxes **on their own domain** (`info@`, `support@` …).
- Anyone who finds the hosting's built-in webmail **hard to use on a phone**.
- Anyone who wants their mail tied to **their own server**, not a company's cloud.
- Anyone who wants to manage several mailboxes in one place.

### What do you get?
- 📱 **A real app feel on your phone.** Add it to the home screen, it opens full screen and has an offline page.
- 📅 **Your calendar with you.** Two-way sync with your iPhone (iCloud) and Google calendars; add an invitation from a mail with one tap.
- 🔔 **New-mail notifications.** Even when the app is closed, if you allow it (on iPhone it must be on the home screen).
- ↩️ **Take back what you sent.** 5-second undo; scheduled mail waits in the Outbox for up to 5 minutes.
- 🔎 **Fast search, auto-saved drafts.** What you type is never lost.
- 🗂️ **You stay organized.** Folders, labels, rules, snooze, reply templates, auto-reply.
- 🔒 **Privacy first.** Mail content is not stored on the server; remote images stay blocked until you allow them; no CDN, analytics or tracking.
- 🖥️ **Three-column desktop layout** and keyboard shortcuts.
- 💸 **Free and open source** (MIT). A shared hosting plan is enough; no SSH or Composer needed.

> BKmail was born from a real daily need and is in real daily use.

### Features
- **Sign-in:** with your mail address and password straight against your IMAP server; no separate accounts. Trusted devices, several accounts, see open devices and sign them out remotely.
- **Inbox:** folders, unread counts, stars, filters (unread / starred / attachment), bulk actions, undo, empty Trash/Spam, archive, block sender.
- **Organizing:** rules (move, mark read, star, trash automatically), labels, contacts, snooze, reply templates.
- **Writing:** reply, forward, attachments, signature, auto-saved drafts, scheduled sending, 5-second undo, auto-reply.
- **Reading:** conversation view, attachment ZIP, calendar invitation card; mail HTML is always sanitized and shown in a sandbox.
- **Notifications:** Web Push, background check, an option to show only "New mail" for privacy.
- **Search** and a three-column desktop layout, keyboard shortcuts.
- **Calendar:** two-way sync with iCloud (iPhone) and Google Calendar; month view, add/edit/delete, add an invitation from a mail. Setup: [iCloud](docs/ICLOUD_CALENDAR.en.md) · [Google](docs/GOOGLE_CALENDAR.en.md).
- PWA · Türkçe, English, Deutsch · light / dark theme · offline page.

### Installation (about 20 minutes)
1. Download `bkmail-x.y.z.zip` from the [latest release](https://github.com/BKroboTech/BKmail/releases/latest).
2. On your hosting create a subdomain (e.g. `mail.example.com`), an SSL certificate and an empty MySQL database.
3. Upload and unzip the file, and point the subdomain's document root at `public_html/`.
4. Open `https://mail.example.com/setup` and follow the wizard.

**Requirements:** PHP ≥ 8.2, MySQL 8 / MariaDB, HTTPS, IMAP + SMTP access. No SSH, Composer or Node.js.
Details: **[Installation guide](docs/INSTALL.en.md)** · **[User guide](docs/USER_GUIDE.en.md)** · [Specification](docs/SPEC.md) · [Git workflow](docs/GIT_WORKFLOW.en.md) · [Changelog](CHANGELOG.md)

### Privacy
- Mail content is not stored on the server or in the browser cache; BKmail only reads it over IMAP.
- The mail password is stored (encrypted) only if you turn on "background check" or "trusted device", and you can delete it any time.
- Remote images (tracking pixels) stay blocked until you allow them.
- If you connect a calendar, a copy of its events is kept in your server's database; access passwords and keys are encrypted. "Disconnect" removes the copy.
- **No CDN, analytics or tracking**; fonts and libraries are local.
- The repository contains no personal data, passwords or real mail content.

### Disclaimer
BKmail is open-source software provided as is (MIT). The security, backup and legal compliance of your mail server are your own responsibility.
Do not neglect to back up important correspondence. BKmail does not replace a hosting or mail service; the developer cannot be held liable for losses arising from its use.

### FAQ
**Where does my mail live?** On your own mail server. BKmail reads it over IMAP and keeps no copy.

**Can I add my Gmail / Outlook account?** Not for mail (only Google and iCloud calendars can be connected). BKmail works with the one mail server and the domains you set during installation.

**Can several people use it?** Yes. Every mailbox on an allowed domain signs in with its own address and password.

**Do notifications reach an iPhone?** Yes. Add the app to the home screen (iOS 16.4+) and turn them on under Settings → Notifications. Shared hosting cannot keep a connection open, so a notification can arrive a few minutes late, depending on the scheduled-task interval.

**What if I forget my password?** The password lives on your mail server; BKmail cannot reset it. Change the mailbox password in your hosting panel.

**How do I update?** Unzip the new version's ZIP over the same folder; do not touch `config` and `storage`. The database updates itself.

---

## Deutsch

Sie haben Postfächer auf Ihrer eigenen Domain (wie `info@example.com`), lesen sie aber im Webmail Ihres Hostings oder leiten sie an
Gmail weiter. Hosting-Webmail wirkt veraltet und ist am Handy umständlich; Weiterleitung legt eine Kopie Ihrer Post in
eine fremde Cloud.

**BKmail löst das.** Es ist ein Webmail, das Sie auf Ihrem eigenen Hosting installieren und das auf dem Home-Bildschirm
Ihres Handys wie eine App läuft. Keine Werbung, kein Abo, keine Registrierung: **Ihre Mails bleiben auf Ihrem eigenen Mailserver, BKmail liest sie nur per IMAP.**

### Für wen?
- Kleine Firmen, Vereine, Lehrkräfte und Privatpersonen mit Postfächern **auf der eigenen Domain** (`info@`, `support@` …).
- Alle, denen das Webmail des Hostings **am Handy zu umständlich** ist.
- Alle, die ihre Post an **den eigenen Server** und nicht an die Cloud einer Firma binden wollen.
- Alle, die mehrere Postfächer an einem Ort verwalten möchten.

### Was bringt es Ihnen?
- 📱 **Echtes App-Gefühl am Handy.** Zum Home-Bildschirm hinzufügen, startet im Vollbild, mit Offline-Seite.
- 📅 **Ihr Kalender dabei.** Synchronisiert in beide Richtungen mit iPhone (iCloud) und Google; Einladungen aus Mails mit einem Tipp übernehmen.
- 🔔 **Benachrichtigung bei neuer Mail.** Auf Wunsch auch bei geschlossener App (auf dem iPhone muss sie auf dem Home-Bildschirm liegen).
- ↩️ **Gesendetes zurückholen.** 5 Sekunden Rückgängig-Frist; geplante Mails warten im Postausgang bis zu 5 Minuten.
- 🔎 **Schnelle Suche, automatisch gespeicherte Entwürfe.** Nichts geht verloren.
- 🗂️ **Ordnung nach Ihrem Geschmack.** Ordner, Labels, Regeln, Zurückstellen, Textbausteine, automatische Antwort.
- 🔒 **Datenschutz zuerst.** Mail-Inhalte werden nicht auf dem Server gespeichert; externe Bilder bleiben gesperrt, bis Sie sie erlauben; kein CDN, keine Analyse, kein Tracking.
- 🖥️ **Dreispaltige Desktop-Ansicht** und Tastenkürzel.
- 💸 **Kostenlos und Open Source** (MIT). Ein Shared-Hosting-Paket genügt; kein SSH und kein Composer nötig.

> BKmail entstand aus einem echten, alltäglichen Bedarf und wird täglich im echten Einsatz genutzt.

### Funktionen
- **Anmeldung:** mit Mail-Adresse und Passwort direkt am IMAP-Server; keine eigenen Konten. Vertrauenswürdige Geräte, mehrere Konten, offene Geräte ansehen und aus der Ferne abmelden.
- **Posteingang:** Ordner, Ungelesen-Zähler, Sterne, Filter (ungelesen / markiert / Anhang), Sammelaktionen, Rückgängig, Papierkorb/Spam leeren, archivieren, Absender blockieren.
- **Ordnung:** Regeln (automatisch verschieben, als gelesen markieren, markieren, löschen), Labels, Kontakte, Zurückstellen, Textbausteine.
- **Schreiben:** antworten, weiterleiten, Anhänge, Signatur, automatisch gespeicherte Entwürfe, geplantes Senden, 5 Sekunden Rückgängig, automatische Antwort.
- **Lesen:** Konversationsansicht, Anhang-ZIP, Terminkarte; Mail-HTML wird immer bereinigt und in einer Sandbox angezeigt.
- **Benachrichtigung:** Web Push, Prüfung im Hintergrund, auf Wunsch nur „Neue Mail“ anzeigen.
- **Suche** und dreispaltiges Desktop-Layout, Tastenkürzel.
- **Kalender:** Synchronisierung in beide Richtungen mit iCloud (iPhone) und Google Kalender; Monatsansicht, hinzufügen/bearbeiten/löschen, Einladung aus einer Mail übernehmen. Einrichtung: [iCloud](docs/ICLOUD_CALENDAR.de.md) · [Google](docs/GOOGLE_CALENDAR.de.md).
- PWA · Türkçe, English, Deutsch · helles / dunkles Design · Offline-Seite.

### Installation (etwa 20 Minuten)
1. Laden Sie `bkmail-x.y.z.zip` aus dem [neuesten Release](https://github.com/BKroboTech/BKmail/releases/latest) herunter.
2. Legen Sie bei Ihrem Hosting eine Subdomain (z. B. `mail.example.com`), ein SSL-Zertifikat und eine leere MySQL-Datenbank an.
3. Laden Sie die ZIP-Datei hoch, entpacken Sie sie und richten Sie das Dokumentenstammverzeichnis der Subdomain auf `public_html/` aus.
4. Öffnen Sie `https://mail.example.com/setup` und folgen Sie dem Assistenten.

**Voraussetzungen:** PHP ≥ 8.2, MySQL 8 / MariaDB, HTTPS, IMAP- und SMTP-Zugang. Kein SSH, Composer oder Node.js.
Details: **[Installationsanleitung](docs/INSTALL.de.md)** · **[Bedienungsanleitung](docs/USER_GUIDE.de.md)** · [Spezifikation](docs/SPEC.md) · [Git-Ablauf](docs/GIT_WORKFLOW.de.md) · [Änderungen](CHANGELOG.md)

### Datenschutz
- Mail-Inhalte werden weder auf dem Server noch im Browser-Cache gespeichert; BKmail liest sie nur per IMAP.
- Das Mail-Passwort wird nur verschlüsselt gespeichert, wenn „Prüfung im Hintergrund“ oder „vertrauenswürdiges Gerät“ aktiv ist, und kann jederzeit gelöscht werden.
- Externe Bilder (Tracking-Pixel) bleiben gesperrt, bis Sie sie erlauben.
- Wenn Sie einen Kalender verbinden, liegt eine Kopie der Termine in der Datenbank Ihres Servers; Passwörter und Schlüssel sind verschlüsselt. „Verbindung trennen“ entfernt die Kopie.
- **Kein CDN, keine Analyse, kein Tracking**; Schriften und Bibliotheken sind lokal.
- Das Repository enthält keine persönlichen Daten, Passwörter oder echten Mail-Inhalte.

### Haftungshinweis
BKmail ist Open-Source-Software und wird so bereitgestellt, wie sie ist (MIT). Sicherheit, Datensicherung und rechtskonforme Nutzung Ihres Mailservers liegen in Ihrer Verantwortung.
Sichern Sie wichtige Korrespondenz regelmäßig. BKmail ersetzt keinen Hosting- oder Mail-Dienst; der Entwickler haftet nicht für Verluste aus der Nutzung.

### Häufige Fragen
**Wo liegen meine Mails?** Auf Ihrem eigenen Mailserver. BKmail liest sie per IMAP und behält keine Kopie.

**Kann ich mein Gmail- / Outlook-Konto hinzufügen?** Nicht für Mail (nur Google- und iCloud-Kalender lassen sich verbinden). BKmail arbeitet mit dem einen Mailserver und den Domains, die Sie bei der Installation festlegen.

**Können mehrere Personen es nutzen?** Ja. Jedes Postfach einer erlaubten Domain meldet sich mit eigener Adresse und eigenem Passwort an.

**Kommen Benachrichtigungen auf dem iPhone an?** Ja. Legen Sie die App auf den Home-Bildschirm (iOS 16.4+) und aktivieren Sie sie unter Einstellungen → Benachrichtigungen. Shared Hosting kann keine dauerhafte Verbindung halten, daher kann eine Benachrichtigung je nach Intervall der geplanten Aufgabe einige Minuten später eintreffen.

**Was, wenn ich das Passwort vergesse?** Das Passwort liegt auf Ihrem Mailserver; BKmail kann es nicht zurücksetzen. Ändern Sie das Postfach-Passwort im Hosting-Panel.

**Wie aktualisiere ich?** Entpacken Sie die ZIP-Datei der neuen Version über denselben Ordner; `config` und `storage` nicht anfassen. Die Datenbank aktualisiert sich selbst.

---

## İletişim / Contact / Kontakt

| | |
|---|---|
| 🐞 Hata ve öneri · Bugs and ideas · Fehler und Ideen | [GitHub Issues](https://github.com/BKroboTech/BKmail/issues) |
| 🔐 Güvenlik açığı · Security · Sicherheit | [SECURITY.md](SECURITY.md) |
| ✉️ Diğer her şey · Everything else · Alles andere | [info@bahadirkondur.com](mailto:info@bahadirkondur.com) |

Lütfen hiçbir mesajda parola, mail içeriği veya özel bağlantı paylaşmayın.
Please never share passwords, mail content or private links. · Bitte keine Passwörter, Mail-Inhalte oder privaten Links senden.

## Geliştirme / Development

```
composer install
vendor/bin/phpunit
```

Teknik şartname / specification: [docs/SPEC.md](docs/SPEC.md).
Entegrasyon testleri için boş bir test veritabanı gerekir (`BKM_TEST_DB_NAME` …); ayrıntılar `CLAUDE.md` içinde.
Katkılar memnuniyetle karşılanır: önce bir issue açıp fikri konuşalım. · Contributions welcome: please open an issue first.

## Geliştirici / Developer

Bahadır KONDUR · [info@bahadirkondur.com](mailto:info@bahadirkondur.com)

<p>
  <img src="public_html/assets/brand/bkrobotech-logo.png" alt="BKroboTech" width="64">
  <br><em>by BKroboTech</em>
</p>

## Lisans / License

[MIT](LICENSE) © 2026 Bahadır KONDUR / BKroboTech. Poppins: [OFL](public_html/assets/fonts/poppins/OFL.txt).
