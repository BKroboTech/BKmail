# BKmail installation guide

[Türkçe](INSTALL.md) · [Deutsch](INSTALL.de.md)

Examples use the domain `example.com` and `mail.example.com` for BKmail. Replace them with your own.

## 1. Requirements

- PHP 8.2 or later with openssl, sodium, mbstring, pdo_mysql, fileinfo, iconv, zip
- MySQL 8 or MariaDB
- Apache (`.htaccess` and mod_rewrite) or LiteSpeed
- HTTPS
- IMAP (993 SSL or 143 STARTTLS) and SMTP (465 SSL or 587 STARTTLS)
- [bkmail-x.y.z.zip](https://github.com/BKroboTech/BKmail/releases/latest). Download this file, not GitHub's "Source code" archive: only this one contains the libraries.

## 2. Prepare the hosting

Every panel needs the same four things: a subdomain, PHP 8.2+, SSL and an empty database.

### DirectAdmin
1. **Subdomain Management** → create `mail`. (If the panel already uses `mail.`, pick another name.)
2. **Select PHP Version** → 8.2 or later.
3. **SSL Certificates** → Let's Encrypt for the subdomain.
4. **MySQL Management** → create a database and user; note name, user and password.
5. **File Manager** → upload the ZIP into the subdomain's folder and **Extract**.

### cPanel
1. **Domains** → add `mail.example.com` with Document Root `bkmail/public_html`. (If cPanel reserves `mail.`, pick another name.)
2. **MultiPHP Manager** → 8.2+.
3. **SSL/TLS Status** → **Run AutoSSL**.
4. **MySQL Databases** → database, user, grant **All Privileges**.
5. **File Manager** → upload the ZIP into `bkmail` and **Extract**.

### Plesk
1. **Add Subdomain** → `mail`; Document root: `bkmail/public_html`.
2. **PHP Settings** → 8.2+.
3. **SSL/TLS Certificates** → Let's Encrypt.
4. **Databases** → **Add Database**.
5. **Files** → upload the ZIP into `bkmail` and **Extract Files**.

## 3. Document root

The ZIP contains `app/`, `config/`, `public_html/`, `vendor/` …

- **Recommended:** point the subdomain's document root at the `public_html/` folder inside the unpacked files, so nothing else is reachable from the web.
- **If you cannot change the document root:** unpack the ZIP directly into the subdomain's root folder. The root `.htaccess` forwards requests into `public_html/` and blocks the other folders. After installing, check that `https://mail.example.com/config/config.php` does **not** open.

Make sure the `.htaccess` files were unpacked too ("show hidden files" in the file manager).

## 4. Setup wizard

Open `https://mail.example.com/setup`.

1. **Requirements.** Fix any red line first (usually the PHP version or write access to `storage/` or `config/`).
2. **Database.** The host is usually `localhost`. Enter the name, user and password from the panel.
3. **Mail server.** IMAP and SMTP hosts are in your panel's "mail client settings". Enter `example.com` as the allowed domain. The connection is tested with a real mailbox; that password is not saved.
4. **Application.** Name, default language, time zone.
5. **Keys.** Writes `config/config.php`. Back this file up and never share it.
6. **Lock.** The wizard closes. Sign in with your mail address and password.

## 5. SSL

Do not use BKmail without HTTPS; `public_html/.htaccess` redirects HTTP to HTTPS. The mail server's certificate is verified too: enter the host name that the certificate is issued for. The "self-signed certificate" option turns verification off; use it only if the server is yours and you accept the risk.

## 6. Updating

1. Back up the database and `config/config.php`.
2. Unpack the new ZIP into the same folder, overwriting files. The ZIP has no `config.php`; your settings and `storage/` stay.
3. Open BKmail. Pending database changes apply themselves. Check the version under **Settings → About**.

## 7. Scheduled tasks

Notifications and delayed sending (the Outbox) need one cron job. DirectAdmin: **Advanced Features → Cron Jobs**, every 15 minutes:

```
*/15 * * * * php /domains/YOURDOMAIN/mail/cron/check-mail.php
```

Adjust the path to your installation (the `cron/` folder sits next to `public_html/`). If your hosting runs cron at most every 15 minutes, a notification can be that late. Optionally give an external timer that calls it every minute the `/cron/tick?key=…` address shown in **Settings → Notifications**; the delay then drops to about a minute. Keep that address secret. Without cron, new mail and the Outbox still work while the app is open; you just get no notification while it is closed.

## 8. Troubleshooting

| Symptom | Check |
|---|---|
| Error 500 | PHP 8.2+? What does `storage/logs/app-*.log` say? |
| Every page is 404 | Were the `.htaccess` files uploaded? Is mod_rewrite on? |
| `vendor/autoload.php` not found | You downloaded the "Source code" archive; use `bkmail-x.y.z.zip` from the release. |
| Wizard cannot reach IMAP/SMTP | Host and port; does the hosting allow outgoing 993/465; does the certificate name match? |
| "Wrong e-mail or password" | Try the password in your hosting's own webmail; is the domain in `config.php` → `mail.allowed_domains`? |
| Back at the sign-in page right after signing in | Are you on HTTPS? Is `storage/sessions` writable? |
| Large attachments fail | Raise `upload_max_filesize` and `post_max_size` in the panel. |
| I want to run the wizard again | Delete `storage/install.lock`. |

## 9. Optional: deploy over FTPS

In a fork, add the secrets `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_DIR` and run **Actions → Deploy (FTPS)** by hand. It never uploads `config.php` or `storage/`. Do the first installation from the ZIP.
