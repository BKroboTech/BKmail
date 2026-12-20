# BKmail-Installationsanleitung

[Türkçe](INSTALL.md) · [English](INSTALL.en.md)

In den Beispielen heißt die Domain `example.com` und BKmail liegt unter `mail.example.com`. Ersetzen Sie beides durch Ihre eigenen Werte.

## 1. Voraussetzungen

- PHP 8.2 oder neuer mit openssl, sodium, mbstring, pdo_mysql, fileinfo, iconv, zip
- MySQL 8 oder MariaDB
- Apache (`.htaccess` und mod_rewrite) oder LiteSpeed
- HTTPS
- IMAP (993 SSL oder 143 STARTTLS) und SMTP (465 SSL oder 587 STARTTLS)
- [bkmail-x.y.z.zip](https://github.com/BKroboTech/BKmail/releases/latest). Laden Sie diese Datei herunter, nicht das „Source code“-Archiv von GitHub: Nur sie enthält die Bibliotheken.

## 2. Hosting vorbereiten

Jedes Panel braucht dieselben vier Dinge: eine Subdomain, PHP 8.2+, SSL und eine leere Datenbank.

### DirectAdmin
1. **Subdomain-Verwaltung** → `mail` anlegen. (Belegt das Panel `mail.` bereits, wählen Sie einen anderen Namen.)
2. **PHP-Version wählen** → 8.2 oder neuer.
3. **SSL-Zertifikate** → Let's Encrypt für die Subdomain.
4. **MySQL-Verwaltung** → Datenbank und Benutzer anlegen; Name, Benutzer und Passwort notieren.
5. **Dateimanager** → ZIP in den Ordner der Subdomain hochladen und **Extrahieren**.

### cPanel
1. **Domains** → `mail.example.com` mit Dokumentenstamm `bkmail/public_html` hinzufügen. (Reserviert cPanel `mail.`, wählen Sie einen anderen Namen.)
2. **MultiPHP-Manager** → 8.2+.
3. **SSL/TLS-Status** → **AutoSSL ausführen**.
4. **MySQL-Datenbanken** → Datenbank, Benutzer, **Alle Rechte** zuweisen.
5. **Dateimanager** → ZIP in `bkmail` hochladen und **Extrahieren**.

### Plesk
1. **Subdomain hinzufügen** → `mail`; Dokumentenstamm: `bkmail/public_html`.
2. **PHP-Einstellungen** → 8.2+.
3. **SSL/TLS-Zertifikate** → Let's Encrypt.
4. **Datenbanken** → **Datenbank hinzufügen**.
5. **Dateien** → ZIP in `bkmail` hochladen und **Dateien extrahieren**.

## 3. Dokumentenstamm

Die ZIP-Datei enthält `app/`, `config/`, `public_html/`, `vendor/` …

- **Empfohlen:** Richten Sie den Dokumentenstamm der Subdomain auf den Ordner `public_html/` innerhalb der entpackten Dateien aus. So ist aus dem Web nichts anderes erreichbar.
- **Wenn Sie den Dokumentenstamm nicht ändern können:** Entpacken Sie die ZIP-Datei direkt in den Stammordner der Subdomain. Die `.htaccess` im Stamm leitet Anfragen nach `public_html/` weiter und sperrt die übrigen Ordner. Prüfen Sie nach der Installation, dass `https://mail.example.com/config/config.php` **nicht** öffnet.

Achten Sie darauf, dass auch die `.htaccess`-Dateien entpackt wurden („versteckte Dateien anzeigen“ im Dateimanager).

## 4. Einrichtungsassistent

Öffnen Sie `https://mail.example.com/setup`.

1. **Voraussetzungen.** Beheben Sie zuerst jede rote Zeile (meist PHP-Version oder Schreibrechte für `storage/` oder `config/`).
2. **Datenbank.** Der Server ist meist `localhost`. Tragen Sie Name, Benutzer und Passwort aus dem Panel ein.
3. **Mailserver.** IMAP- und SMTP-Server stehen in den „E-Mail-Client-Einstellungen“ Ihres Panels. Tragen Sie `example.com` als erlaubte Domain ein. Die Verbindung wird mit einem echten Postfach getestet; dieses Passwort wird nicht gespeichert.
4. **Anwendung.** Name, Standardsprache, Zeitzone.
5. **Schlüssel.** Schreibt `config/config.php`. Sichern Sie diese Datei und geben Sie sie nie weiter.
6. **Sperre.** Der Assistent schließt sich. Melden Sie sich mit Ihrer Mailadresse und Ihrem Passwort an.

## 5. SSL

Betreiben Sie BKmail nicht ohne HTTPS; `public_html/.htaccess` leitet HTTP auf HTTPS um. Auch das Zertifikat des Mailservers wird geprüft: Tragen Sie den Hostnamen ein, für den das Zertifikat ausgestellt ist. Die Option „selbstsigniertes Zertifikat“ schaltet die Prüfung ab; nutzen Sie sie nur, wenn der Server Ihnen gehört und Sie das Risiko akzeptieren.

## 6. Aktualisieren

1. Sichern Sie die Datenbank und `config/config.php`.
2. Entpacken Sie die neue ZIP-Datei in denselben Ordner und überschreiben Sie die Dateien. Die ZIP-Datei enthält keine `config.php`; Ihre Einstellungen und `storage/` bleiben erhalten.
3. Öffnen Sie BKmail. Ausstehende Datenbankänderungen werden selbstständig angewendet. Die Version sehen Sie unter **Einstellungen → Über**.

## 7. Geplante Aufgaben

Benachrichtigungen und verzögertes Senden (Postausgang) brauchen einen Cronjob. DirectAdmin: **Erweiterte Funktionen → Cron-Jobs**, alle 15 Minuten:

```
*/15 * * * * php /domains/IHREDOMAIN/mail/cron/check-mail.php
```

Passen Sie den Pfad an Ihre Installation an (der Ordner `cron/` liegt neben `public_html/`). Läuft der Hosting-Cron höchstens alle 15 Minuten, kann eine Benachrichtigung so spät kommen. Optional geben Sie einem externen Zeitgeber, der jede Minute aufruft, die Adresse `/cron/tick?key=…` aus **Einstellungen → Benachrichtigungen**; die Verzögerung sinkt dann auf etwa eine Minute. Halten Sie die Adresse geheim. Ohne Cron funktionieren neue Nachrichten und der Postausgang bei geöffneter App weiter; nur bei geschlossener App kommt keine Benachrichtigung.

## 8. Fehlersuche

| Symptom | Prüfen |
|---|---|
| Fehler 500 | PHP 8.2+? Was steht in `storage/logs/app-*.log`? |
| Jede Seite ergibt 404 | Wurden die `.htaccess`-Dateien hochgeladen? Ist mod_rewrite aktiv? |
| `vendor/autoload.php` nicht gefunden | Sie haben das „Source code“-Archiv geladen; nehmen Sie `bkmail-x.y.z.zip` aus dem Release. |
| Assistent erreicht IMAP/SMTP nicht | Server und Port; erlaubt das Hosting ausgehende Verbindungen auf 993/465; passt der Zertifikatsname? |
| „E-Mail oder Passwort falsch“ | Probieren Sie das Passwort im Webmail Ihres Hostings; steht die Domain in `config.php` → `mail.allowed_domains`? |
| Nach der Anmeldung wieder auf der Anmeldeseite | Sind Sie auf HTTPS? Ist `storage/sessions` beschreibbar? |
| Große Anhänge scheitern | Erhöhen Sie `upload_max_filesize` und `post_max_size` im Panel. |
| Ich möchte den Assistenten erneut starten | Löschen Sie `storage/install.lock`. |

## 9. Optional: Bereitstellung per FTPS

Legen Sie in einem Fork die Secrets `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_DIR` an und starten Sie **Actions → Deploy (FTPS)** von Hand. Es lädt nie `config.php` oder `storage/` hoch. Führen Sie die Erstinstallation mit der ZIP-Datei durch.
