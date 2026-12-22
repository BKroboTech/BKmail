# BKmail — Teknik Şartname (SPEC)

> **BKmail · by BKroboTech** · Geliştirici: Bahadır KONDUR
> **Repo:** `github.com/BKroboTech/BKmail` (v1.0.0'a kadar private, sonra public) · **Lisans:** MIT
> **SPEC sürümü:** 1.11 · 2026-12-16
>
> Bu belge herkese açık depoda durur: **içinde hiçbir kişisel bilgi yoktur** (alan adı, e-posta, sunucu, hosting firması). Geliştiricinin kendi kurulumuna ait bilgiler yalnızca git'e girmeyen `local/` klasöründe tutulur (Bölüm 17).

---

## 0. Claude Code için çalışma kuralları

1. Bu dosya (`docs/SPEC.md`) projenin **tek doğruluk kaynağıdır**; kısa çalışma kuralları `CLAUDE.md`'de. Plan dışına çıkman gerekirse önce sor, onay al, sonra bu dosyayı güncelle.
2. İşleri **Bölüm 14'teki sürüm sırasıyla** yap (v0.0.0 → v1.0.0 → v1.1.0). Her sürümün sonunda: çalışan kod, testler, CHANGELOG + `VERSION`, git etiketi, geliştiriciye özet ve elle test adımları. **Onay alınmadan sonraki sürüme geçilmez.**
3. Beklenen kalite: **hatasız, eksiksiz, uçtan uca çalışan iş.** "Sonra düzeltiriz" diye yarım bırakılan güvenlik veya hata yönetimi kabul edilmez.
4. Arayüz metinleri **Türkçe, İngilizce ve Almanca** (v1.0.1'den itibaren) (i18n dosyalarından); kod, değişken ve commit mesajları **İngilizce**; yorumlar kısa ve İngilizce.
5. Her anlamlı değişiklik bir git commit'idir (Conventional Commits: `feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`). Sürümler **SemVer** (`v1.0.0`, `v1.1.0`…), `CHANGELOG.md` her sürümde güncellenir.
6. **Kişisel ve gizli bilgi asla repoya girmez:** gerçek şifreler, anahtarlar, `config.php`, `.env`, FTP bilgisi, geliştiricinin alan adı, gerçek e-posta adresleri, hosting firması, gerçek mail içerikleri. Örneklerde yalnızca `ornek.com` / `example.com` ve uydurma kişiler kullanılır. `.gitignore` ve depo hijyeni taraması en baştan kurulur (Bölüm 17).
7. "Herkese açıkmış gibi" çalış: depo şu an private olsa da her commit public olacakmış gibi yazılır.
8. Sunucuda **Node, Composer veya SSH olduğunu varsayma.** Sunucu sadece PHP çalıştırır; bağımlılıklar yerelde kurulur ve `vendor/` ile birlikte yüklenir.

---

## 1. Proje özeti

BKmail, kendi alan adındaki posta kutuları (ör. `info@ornek.com`) için **sıfırdan yazılmış, BK markalı, kendi sunucuna kurulan (self-hosted) bir webmail** uygulamasıdır. Hostinglerin hazır webmail'inin (Roundcube vb.) yerine kullanılır.

- Giriş, kullanıcının mail şifresiyle **doğrudan IMAP sunucusuna** yapılır. Ayrı kullanıcı tablosu yoktur.
- iPhone'da **ana ekrana eklenen web uygulaması (PWA)** olarak çalışır.
- Hosting tarafındaki yönlendirme (forwarder) gibi ayarlara dokunmaz; sadece IMAP/SMTP ile çalışır.
- BKtiroid gibi **herkesin kendi hostingine kurabileceği açık kaynak** bir projedir; merkezi hizmet yoktur. Sunucu adı, port ve veritabanı bilgileri koda gömülmez; **kurulum sihirbazından** gelir.
- Amaç: hem günlük kullanılan güvenli bir araç hem de **CV/portfolyo** projesi.

### Sürüm kapsamı

| Faz | Sürümler | İçerik |
|---|---|---|
| **Faz 1** | v0.0.0 → **v1.0.0** | Güvenli giriş, klasörler, liste, okuma, yazma/cevap/iletme, ekler, arama, taslak, imza, açık/koyu tema, TR/EN, PWA, kurulum sihirbazı, belgeler. **Güvenlik önlemlerinin tamamı.** v1.0.0 ile depo herkese açılır. |
| **Faz 2** | **v1.1.0** | iPhone anlık bildirimi (Web Push + zamanlanmış görev). |
| **Sonra değerlendirilecek** | Etiketler + kart görünümü, hazır cevap şablonları, kişi rehberi, iki adımlı doğrulama (TOTP), resim proxy'si. Kod bunlar eklenebilecek şekilde modüler kurulur ama **şimdi yapılmaz.** |

---

## 2. Hedef ortam

| Konu | Değer |
|---|---|
| Hosting | Paylaşımlı hosting: **DirectAdmin** (birincil test ortamı), cPanel, Plesk. SSH, Composer, Node yok. |
| PHP | **≥ 8.2** (8.3 ve 8.4+ ile test edilir) |
| Veritabanı | MySQL / MariaDB (PDO) |
| Etkin eklentiler | `openssl`, `sodium`, `mbstring`, `pdo_mysql`, `fileinfo`, `iconv`, `json`, `gmp` (push için), `intl` (varsa) |
| Adres | Ayrı bir alt alan önerilir (ör. `mail.ornek.com`), web kökü `public_html` |
| SSL | HTTPS zorunlu (ör. Let's Encrypt, alt alan dahil) |
| Zamanlanmış görev | Hosting panelinden cron (v1.1 için). Paylaşımlı hostinglerde en sık aralık genelde **5–15 dk**. |
| IMAP / SMTP | Kurulumda girilir. Varsayılan öneri: IMAP `993` SSL/TLS, SMTP `465` SSL/TLS (veya `587` STARTTLS). Gerçek sunucu adı DirectAdmin → E-posta hesapları → bağlantı bilgilerinden doğrulanır. |

**Önemli:** PHP'nin `ext-imap` eklentisi PHP 8.4'te çekirdekten çıkarıldı. **Kullanılmayacak.** IMAP için saf PHP kütüphanesi kullanılacak.

---

## 3. Teknoloji yığını

### Sunucu (PHP)
- **Framework yok**, küçük ve anlaşılır bir yapı: kendi router'ı, controller'lar, servis sınıfları. (Paylaşımlı hostingte hafif ve kolay taşınır.)
- PSR-4 autoload (Composer), PSR-12 kod stili, `declare(strict_types=1);`
- Composer bağımlılıkları:
  - `webklex/php-imap` — IMAP (kendi socket protokolüyle, `ext-imap` gerektirmeyen modda kullanılacak)
  - `phpmailer/phpmailer` — SMTP gönderimi
  - `ezyang/htmlpurifier` — gelen mail HTML'ini temizleme
  - `minishlink/web-push` — v1.1 push bildirimleri
  - Geliştirme: `phpunit/phpunit`, `phpstan/phpstan` (seviye 6+)
- Bağımlılık eklemeden önce lisansı ve PHP 8.2 uyumu kontrol edilir; gereksiz paket eklenmez.

### İstemci
- **Build adımı olmayan** vanilla JavaScript (ES modules), sade CSS (CSS değişkenleri ile tema).
- İkonlar: BKtiroid ile aynı çizgi (stroke) ikon stili, yerel SVG.
- Yazı tipi: Poppins (yerel barındırılır, BKtiroid ile aynı dosyalar).
- Dış kaynaktan **hiçbir şey yüklenmez** (CSP sıkı tutulabilsin diye).

---

## 4. Klasör yapısı

Uygulama kodu **web kökünün dışında** tutulur; `public_html` içinde sadece giriş dosyası ve statik dosyalar olur.

```
BKmail/                          (repo kökü = sunucuda alt alanın klasörü, web kökü public_html/)
├─ app/
│  ├─ Controllers/               AuthController, MailboxController, MessageController,
│  │                             ComposeController, SettingsController, PushController
│  ├─ Services/                  ImapService, SmtpService, Sanitizer, Crypto, Authenticator,
│  │                             SessionManager, RateLimiter, AuditLog, PushService,
│  │                             MailStore (arayüz) + ImapMailStore, MailHeader, MessagePreview,
│  │                             FolderRoles
│  ├─ Core/                      Paths, Config, Database, Migrator, SchemaUpdater, Logger,
│  │                             I18n, View, Version, Clock, Kernel (istek yaşam döngüsü)
│  ├─ Http/                      Router, Request, Response, Session, Cookies, Csrf, SecurityHeaders
│  ├─ Setup/                     kurulum sihirbazı: SetupController, Requirements, ConfigWriter,
│  │                             MailServerTester (sayfaları app/Views/setup/)
│  ├─ Models/                    küçük repository sınıfları (PDO) ve veri nesneleri
│  │                             (UserPrefs, Folder, MessageSummary, MessagePage)
│  ├─ Views/                     PHP şablonları (escape yardımcıları ile)
│  └─ bootstrap.php
├─ config/
│  ├─ config.example.php         repoda
│  └─ config.php                 kurulumda oluşur, .gitignore'da
├─ database/migrations/          001_init.sql, 002_remember_secret.sql, 003_session_settings.sql, 004_push.sql … (tablo adlarında `{prefix}` yer tutucusu)
├─ lang/                         tr.json, en.json
├─ cron/check-mail.php           v1.1
├─ storage/                      logs/, cache/, tmp/ (yazılabilir, web'den erişilemez)
├─ public_html/
│  ├─ index.php                  tek giriş noktası
│  ├─ .htaccess                  yönlendirme + güvenlik başlıkları + dizin listeleme kapalı
│  ├─ assets/css, js, fonts, icons, img
│  ├─ manifest.webmanifest
│  ├─ sw.js                      service worker
│  (kurulum sihirbazı /setup/{n} adresinde; /install/ bazı hosting güvenlik duvarlarında 403 verir)
├─ docs/design/                 onaylı ekran taslakları (referans, örnek veriyle)
├─ tests/
├─ vendor/                       repoda değil; dağıtım paketinde var
├─ composer.json
├─ docs/SPEC.md                  bu belge
├─ docs/INSTALL*.md, USER_GUIDE*.md, screenshots/   (v1.0.0)
├─ .github/workflows/            ci.yml, release.yml, deploy.yml
├─ local/                        git'e girmez: geliştiricinin kendi kurulum notları (Bölüm 17)
├─ CLAUDE.md  README.md  CHANGELOG.md  VERSION  LICENSE (MIT)
├─ .gitignore  .gitattributes  .gitleaks.toml
```

`app/`, `config/`, `storage/`, `vendor/`, `cron/` klasörlerinin her birine ek güvence olarak `Deny from all` içeren `.htaccess` konur (yanlışlıkla web köküne taşınırsa diye).

---

## 5. Mimari ve oturum yönetimi

### Giriş akışı
1. Kullanıcı e-posta + şifre girer (CSRF korumalı form).
2. RateLimiter kontrol edilir (Bölüm 6).
3. `ImapService` sunucuya TLS ile bağlanıp `LOGIN` dener. Başarısızsa genel bir hata mesajı gösterilir ("E-posta veya şifre hatalı"), ayrıntı verilmez.
4. Başarılıysa:
   - `session_regenerate_id(true)`
   - Rastgele 32 baytlık bir **oturum anahtarı** üretilir. Mail şifresi bu anahtarla `sodium_crypto_secretbox` ile şifrelenip **sunucu tarafı oturumda** saklanır. Anahtarın kendisi **ayrı bir HttpOnly çerezde** durur. Böylece sadece sunucudaki oturum dosyası ya da sadece çerez ele geçirilirse şifre çözülemez.
   - Oturum çerezleri: `Secure`, `HttpOnly`, `SameSite=Strict`, `__Host-` öneki.
5. Her istekte şifre çözülür, IMAP bağlantısı kurulur, iş bitince kapatılır. Bağlantı istek boyunca tek kez açılır.

### Oturum kuralları
- Hareketsizlik zaman aşımı: **30 dakika** (ayarlardan 15/30/60; ayar v0.8.0 ile gelir). Zaman aşımı `audit_log`'a `session_timeout` olarak yazılır.
- "Güvenilir cihaz: bu cihazda oturumu açık tut" seçeneği (varsayılan kapalı): son kullanımdan itibaren **30 gün**, cihaz başına ayrı token (veritabanında hash'li), ayarlardan "tüm oturumları kapat".
  - Çerez (`__Host-bkm_remember`) yalnızca rastgele 32 baytlık token'ı taşır. Veritabanında token'ın SHA-256 özeti ve mail şifresinin, token + uygulama ana anahtarından türetilen anahtarla şifrelenmiş hâli (`secret`) durur. Şifre ancak çerez, veritabanı ve `config.php` birlikte ele geçirilirse çözülebilir; cihazda şifre saklanmaz.
  - Her kullanımda token yenilenir (eskisi geçersiz olur); süre her kullanımda yeniden 30 gün olur (kayan süre); 30 gün hiç kullanılmayan cihaz düşer. Oturum geri yüklenirken şifre mail sunucusunda yeniden doğrulanır; şifre değişmişse cihaz unutulur.
  - Varsayılan: kutu işaretsiz (ortak cihazlar için güvenli seçim).
- Çıkışta oturum ve anahtar çerezi silinir.
- Kullanıcı ayarları (imza, tema, dil, sayfa boyutu…) veritabanında **e-posta adresine bağlı** tutulur.

### Hata yönetimi
- Kullanıcıya her zaman anlaşılır, çevrili bir mesaj; teknik ayrıntı yalnızca `storage/logs/` altına.
- IMAP/SMTP bağlantı hataları, zaman aşımları, kota dolması, büyük ek, bozuk MIME ayrı ayrı ele alınır.
- `display_errors` üretimde kapalı.

---

## 6. Güvenlik (v1.0'ın ayrılmaz parçası)

| Tehdit | Önlem |
|---|---|
| Kaba kuvvet giriş | IP + e-posta bazında sayaç: 15 dakikada 5 hatalı deneme → artan bekleme (1, 5, 15 dk). Pencere son hatalı denemeden geriye sayılır, başarılı giriş sayacı sıfırlar; kilitliyken mail sunucusuna hiç gidilmez. Sunucuya ulaşılamaması hatalı deneme sayılmaz. İzin verilmeyen alan adları sunucuya gitmeden reddedilir. Kayıtlar `login_attempts` tablosunda. |
| CSRF | Her form ve her durum değiştiren AJAX isteği için oturuma bağlı token; `SameSite=Strict` çerezler. |
| Zararlı mail HTML'i (XSS) | Mail HTML'i **HTMLPurifier** ile temizlenir (script, form, iframe, olay öznitelikleri, `javascript:` bağlantıları silinir), sonra **sandbox'lı iframe** (`sandbox` özniteliği, script izni yok) içinde `srcdoc` ile gösterilir. |
| Takip pikselleri / IP sızması | Dış resimler **varsayılan olarak engelli**. "Resimleri göster" düğmesi; "bu göndericiden her zaman göster" listesi. |
| Bağlantılar | `target="_blank" rel="noopener noreferrer"`. |
| Ekler | İndirme `Content-Disposition: attachment` + `X-Content-Type-Options: nosniff`. Dosya adları temizlenir. Önizleme yalnızca güvenli türlerde (resim, PDF) ve ayrı bir uç noktadan. |
| Yüklemeler | Boyut sınırı (sunucunun `upload_max_filesize` değerine göre, ayarda gösterilir), geçici dosyalar `storage/tmp`'de ve gönderimden sonra silinir. |
| Başlık enjeksiyonu | Alıcı, konu ve isim alanları doğrulanır; gönderim PHPMailer ile. |
| SQL enjeksiyonu | Yalnızca PDO hazır ifadeler. |
| Güvenlik başlıkları | Sıkı `Content-Security-Policy` (inline script yok, yalnızca `self`), `Strict-Transport-Security`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`. |
| TLS | IMAP/SMTP sertifika doğrulaması **açık**. Kendinden imzalı sertifika ancak kurulumda açıkça seçilirse kabul edilir (uyarıyla). |
| Gizli bilgiler | `config.php` web kökü dışında; uygulama ana anahtarı kurulumda üretilir. |
| Denetim | Başarılı/başarısız girişler, oturum kapatmalar, ayar değişiklikleri `audit_log` tablosuna (IP, tarayıcı, zaman). Ayarlarda "son girişler" listesi. |

Her güvenlik önlemi için en az bir otomatik test (Bölüm 13).

**v0.9.0 denetimi:** yönlendirme hedefleri kontrol karakteri (CR, LF, sekme vb.) içeremez, böyle bir hedef `/` olur; PHP sürüm başlığı (`X-Powered-By`) gönderilmez.

---

## 7. Veritabanı

Tablo öneki kurulumda seçilir (varsayılan `bkm_`). Tüm tablolar `utf8mb4`.

- `bkm_settings` — uygulama geneli ayarlar (anahtar/değer)
- `bkm_user_prefs` — `email`, `lang`, `theme` (auto/light/dark), `signature_html`, `page_size`, `show_images_senders` (JSON), `session_timeout`, `session_epoch` (003), `created_at`, `updated_at`
- `bkm_login_attempts` — `ip`, `email`, `attempted_at`, `success`
- `bkm_remember_tokens` — `email`, `token_hash`, `secret` (002), `device_label`, `name` (008), `expires_at`, `last_used_at`
- `bkm_audit_log` — `email`, `event`, `ip`, `user_agent`, `created_at`
- `bkm_schema_migrations` — uygulanmış migration'lar
- **v1.1:** `bkm_push_subscriptions` — `email`, `endpoint`, `p256dh`, `auth`, `device_label`, `created_at`, `last_ok_at`
- **v1.1:** `bkm_push_accounts` — `email`, `enc_password` (uygulama ana anahtarıyla şifreli), `enabled`, `last_uid`, `uidvalidity`, `show_preview`, `last_check_at`

Migration'lar sırayla ve idempotent çalışır; güncellemede yeni migration'lar otomatik uygulanır.

- Dosya adı `NNN_ad.sql` (ör. `001_init.sql`); tablo adları `{prefix}` yer tutucusuyla yazılır (`{prefix}settings`), Migrator kurulumda seçilen önekle değiştirir.
- `001_init.sql` yukarıdaki v1.0 tablolarının tamamını oluşturur; `002_remember_secret.sql` (v0.2.0) `remember_tokens.secret` sütununu ekler; `003_session_settings.sql` (v0.8.0) `user_prefs.session_timeout` ve `user_prefs.session_epoch` sütunlarını ekler; v1.1 tabloları `004_push.sql` ile gelir; `008_device_name.sql` (v1.7.0) `remember_tokens.name` sütununu ekler. Sonraki şema değişiklikleri her zaman yeni bir dosyadır, eski dosya değiştirilmez.
- Güncellemede bekleyen migration'lar ilk istekte uygulanır; `storage/cache/schema.version` işaretçisi sayesinde normal istekte yalnızca klasör listelenir.

---

## 8. Ekranlar ve özellikler (v1.0)

### 8.1 Giriş ekranı
- Taslaktaki gibi: üstte TR/EN seçici ve tema düğmesi, ortada BKmail ikonu ve "Tekrar hoş geldin" başlığı, altında beyaz giriş kartı. Masaüstünde kart ortalanır.
- Alanlar: e-posta, şifre (göster/gizle), "oturumu açık tut", Giriş yap. Dil seçici (TR/EN/DE).
- Bekleme durumu, hata mesajları, kilitlenme süresi geri sayımı.

### 8.2 Ana ekran
- **Masaüstü:** 3 bölme (klasörler | mail listesi | okuma alanı), bölme genişlikleri ayarlanabilir.
- **Telefon:** tek bölme, kaydırmalı geçiş; alt gezinme çubuğu (Gelen, Ara, Yeni, Ayarlar).
- Klasörler: IMAP'tan otomatik (Gelen, Giden, Taslak, Spam, Çöp + kullanıcı klasörleri), okunmamış sayıları. Özel klasörler IMAP `SPECIAL-USE` ile tanınır, yoksa ada göre eşleştirilir.
- Liste: gönderen, konu, önizleme satırı, tarih (bugün saat / bu hafta gün / daha eski tarih), ek ikonu, yıldız, okunmamış vurgusu. Sayfa başına 50 (ayarlanabilir), sonsuz kaydırma.
- Toplu seçim: okundu/okunmadı, yıldız, taşı, spam, sil.
- Telefonda kaydırma hareketleri: sola kaydır = sil, sağa = okundu.
- Yenile düğmesi + açıkken her 60 saniyede yeni mail kontrolü.
- **v0.4.0 ayrıntıları:**
  - Liste geliş sırasına göre (IMAP UID, yeniden eskiye) sıralanır; gruplar: Bugün, Dün, Bu hafta, Daha eski. Her grup başlığında "okunmamış / toplam".
  - Gelen kutusunda okunmamış mail varsa turuncu özet kartı: sayı, son kontrol saati, en son okunmamış mailin göndereni ve konusu, "Okunmamışlar" (filtre) ve "Tümü okundu" düğmeleri.
  - Önizleme satırı için mailin yalnızca başlıkları ve gövdenin ilk 2 KB'ı okunur (`BODY.PEEK`, okundu işareti değişmez). Ek ikonu `multipart/mixed` yapısına göre gösterilir.
  - **Sil** mailleri Çöp klasörüne taşır; Çöp'teyken (veya Çöp klasörü yoksa) onay sorulur ve kalıcı silinir. **Spam** Spam klasörüne taşır; Spam'deyken düğme "Spam değil" olur ve Gelen'e taşır.
  - **Yıldızlı** sekmesi Gelen kutusundaki yıldızlı mailleri gösterir.
  - Klasör adları (içerik değil) oturumda 5 dakika saklanır; mail içeriği hiçbir yerde saklanmaz.
  - Toplu seçim JavaScript'siz de çalışır ("Seç" bağlantısı onay kutularını gösterir). Kaydırma hareketleri ve sonsuz kaydırma JavaScript ile; JavaScript yoksa "Daha fazla" bağlantısı.
  - Mail satırına dokunmak okuma ekranını açar (v0.5.0'a kadar "yakında" sayfası). Arama alanı v0.7.0 ile gelir.
  - IMAP bağlantı hatasında liste yerine "posta sunucusuna ulaşılamadı" ekranı; şifre artık geçersizse oturum kapatılıp giriş ekranına dönülür.
- **v0.8.0 ayrıntıları (masaüstü):**
  - 1024 px ve üstünde alt menünün yerini sol sütun alır: logo + adres, "Yeni mail", klasörler (okunmamış sayılarıyla, Yıldızlı dahil), altta hesap kartı (adres, sunucu `QUOTA` bildiriyorsa kota, Ayarlar düğmesi). Sayılar ve kota yalnızca geniş ekranda `GET /mail/sidebar` ile alınır; telefonda ek IMAP isteği yapılmaz.
  - Liste ekranlarında (klasör, Yıldızlı, arama) üçüncü sütun okuma alanıdır. Satıra tıklamak maili `/message?…&partial=pane` ile bu alana getirir, sayfa değişmez; açık mail adresin `#open=…` parçasında tutulur (yenilemede kalır). Taslaklar yazma ekranında açılır.
  - Sütun genişlikleri aralarındaki ayraçlarla (fare ya da ← →) ayarlanır ve tarayıcıda (`localStorage`) saklanır.
  - JavaScript yoksa satırlar okuma sayfasına gider; sol sütunda Gelen, Yıldızlı ve Klasörler bağlantıları kalır.

### 8.3 Mail okuma
- Başlık: gönderen (adı + adresi), alıcılar, CC, tarih, konu.
- HTML / düz metin geçişi; `cid:` gömülü resimler gösterilir; dış resimler engelli (Bölüm 6).
- Ekler listesi: ad, boyut, tür ikonu, indir, (güvenliyse) önizle.
- İşlemler: Cevapla, Tümünü cevapla, İlet, Yıldız, Taşı, Spam, Sil, "Kaynağı göster", Yazdır.
- Açılan mail otomatik okundu işaretlenir.
- **v0.5.0 ayrıntıları:**
  - Adres `/message?folder=…&uid=…`. Mail sunucudan bir kez bütün olarak okunur (`BODY.PEEK[]`), MIME yapısı uygulamada çözülür; sayfa açılınca okundu işaretlenir. Mail içeriği hiçbir yerde saklanmaz.
  - Gövde seçimi: `multipart/alternative` içinde HTML varsa HTML, yoksa düz metin; ikisi de varsa "Düz metin" / "HTML" geçişi. Düz metin sayfada (temaya uygun) gösterilir, bağlantılar tıklanabilir.
  - HTML gövde **ayrı bir adresten** (`/message/body`) **sandbox'lı iframe** içinde gösterilir; bu yanıtın kendi sıkı CSP'si vardır: script yok (`default-src 'none'`), yalnızca satır içi stil, resimler `data:` (izin verilirse `https:`), `frame-ancestors 'self'`. iframe özniteliği `sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"`: script izni olmadığı için `allow-same-origin` güvenlidir ve sayfanın iframe yüksekliğini içeriğe göre ayarlamasını sağlar. (`srcdoc` yerine bu yol seçildi: `srcdoc` ana sayfanın sıkı CSP'sini miras alır ve mailin satır içi stilleri çalışmazdı.) Mail gövdesi her zaman açık zeminde gösterilir.
  - HTMLPurifier: script, form, iframe, object, olay öznitelikleri, `javascript:` / `data:` bağlantıları ve `<style>` blokları silinir; bağlantılara `target="_blank" rel="noopener noreferrer"` eklenir.
  - `cid:` gömülü resimler mailin içinden `data:` olarak yerleştirilir (ek listesinde görünmez). Dış resimler engellenir; varsa uyarı çubuğu çıkar: "Göster" (yalnızca bu mail) ve "Bu göndericiden hep göster" (`user_prefs.show_images_senders`, gönderici adresi).
  - Ekler: ad (RFC 2231/2047 çözülür, indirmede temizlenir), boyut, tür. İndirme `/message/attachment` (`Content-Disposition: attachment`, `nosniff`). Önizleme yalnızca PNG, JPEG, GIF, WebP ve PDF için, yeni sekmede, `default-src 'none'` CSP'siyle. Ekli mail (`message/rfc822`) `.eml` olarak indirilir.
  - "Kaynağı göster" ham maili düz metin olarak açar (`text/plain`, `nosniff`). "Yazdır" tarayıcının yazdırma penceresini açar; yazdırmada menüler gizlenir.
  - İşlemler: Yıldız, Sil, Taşı, Spam / Spam değil, Okunmadı işaretle — liste işlemleriyle aynı uç nokta (`POST /mail/action`); Sil / Taşı / Spam sonrası klasör listesine dönülür.
  - Cevapla, Tümünü cevapla, İlet v0.6.0'a kadar yazma ekranının "yakında" sayfasına gider.

### 8.4 Yeni mail / cevap / iletme
- Alanlar: Kime, CC, BCC (gizlenebilir), Konu, gövde.
- Alıcı alanında son yazışılan adreslerden otomatik tamamlama (gönderilmiş klasörden türetilir, ayrı rehber yok).
- Basit zengin metin düzenleyici: kalın, italik, altı çizili, liste, bağlantı, alıntı. Gönderimde HTML + düz metin alternatifi birlikte gider.
- Cevap/iletmede orijinal mail alıntılanır; iletmede ekler korunur.
- İmza otomatik eklenir.
- Ekler: sürükle-bırak + seçici, ilerleme çubuğu, boyut sınırı uyarısı.
- **Gönderilen mail IMAP `APPEND` ile "Giden" klasörüne kaydedilir** (SMTP bunu kendisi yapmaz).
- **Taslaklar:** 30 saniyede bir ve sayfadan çıkarken otomatik kayıt (Taslak klasörüne `APPEND`, eskisi silinir).
- Gönder düğmesinden sonra 5 saniyelik "Geri al" penceresi.
- **v0.6.0 ayrıntıları:**
  - Adres `/compose`; cevap / tümünü cevapla / iletme için `?reply=1` / `?reply_all=1` / `?forward=1` ile `folder` ve `uid`. Kimden: oturumdaki adres.
  - Alıcı alanlarında adresler virgülle ayrılır; her adres doğrulanır, toplam en fazla 100 alıcı. Konu ve adlardaki satır sonları silinir (başlık enjeksiyonu). BCC alanı "CC / BCC" ile açılır.
  - Otomatik tamamlama: Giden klasöründeki son 200 mailin alıcıları yazma ekranı açıldığında okunur (`/compose/contacts`); hiçbir yerde saklanmaz.
  - Düzenleyici `contenteditable` + araç çubuğu (kalın, italik, altı çizili, liste, bağlantı, alıntı); JavaScript yoksa düz metin kutusu. Sunucu gelen HTML'i HTMLPurifier ile yalnızca bu etiketlere izin vererek temizler; düz metin alternatifi HTML'den üretilir.
  - Cevap konusu "Ynt: …" / "Re: …", iletme "İlt: …" / "Fwd: …" (dile göre; önek zaten varsa eklenmez). Cevap: Reply-To varsa ona, yoksa gönderene; Tümünü cevapla: ayrıca diğer alıcılar CC'ye (kendi adresin hariç).
  - Alıntı: orijinal mail gönderim anında sunucudan yeniden okunur ve gövdenin sonuna eklenir ("… tarihinde … yazdı:" + `blockquote`); yazma ekranında düz metin önizlemesi ve "Alıntıyı ekle" kutusu vardır. Cevapta `In-Reply-To` / `References` başlıkları eklenir ve orijinal `\Answered` işaretlenir. İletmede orijinal ekler seçili gelir, kaldırılabilir.
  - İmza: `user_prefs.signature_html`; yeni mail / cevap açılırken düzenleyicinin sonuna "-- " ayıracıyla eklenir (silinebilir). İmza Ayarlar'da düz metin olarak girilir (bu sürümde Ayarlar'a "İmza" bölümü eklenir).
  - Ekler: dosya seçici + sürükle-bırak; dosyalar gönderimle birlikte yüklenir (ilerleme çubuğu). Sınır sunucunun `upload_max_filesize` / `post_max_size` değerlerinden küçüğüdür, yazma ekranında gösterilir; aşılırsa gönderilmeden uyarı verilir. Yüklenen dosyalar `storage/tmp`'ye alınır ve istek sonunda silinir.
  - Gönderim PHPMailer + SMTP (oturumdaki şifreyle). Gönderilen ham mail Giden klasörüne `\Seen` ile `APPEND` edilir; Giden klasörü yoksa kaydedilmez ve bildirilir.
  - "Geri al": JavaScript ile Gönder'e basınca 5 saniye geri sayım; süre dolmadan "Geri al" denirse hiçbir şey gönderilmez. JavaScript yoksa hemen gönderilir.
  - Hata olursa (geçersiz adres, SMTP hatası) form yazılanlarla yeniden gösterilir; seçilen ekler yeniden seçilmelidir.
  - Başarıdan sonra cevaplanan maile ya da Gelen kutusuna "Mail gönderildi" bildirimiyle dönülür.
- **v0.7.0 ayrıntıları (taslaklar):**
  - Kayıt `POST /compose/draft`: JavaScript ile form değiştiyse ve boş değilse 30 saniyede bir, sekme gizlenince ve sayfadan çıkarken; JavaScript yoksa "Taslak kaydet" düğmesiyle. Son kayıt saati yazma ekranında gösterilir.
  - Taslak, Taslak klasörüne `\Seen \Draft` ile `APPEND` edilen normal bir maildir. Aynı taslağın sürümleri `X-BKmail-Draft` başlığındaki rastgele anahtarla tanınır; yeni sürüm yazıldıktan **sonra** eskileri kalıcı silinir (Çöp'e gitmez). Yazıldığı gibi alıcı alanları, mod (cevap / iletme), orijinal mailin adresi ve alıntı seçimi `X-BKmail-Compose` başlığında tutulur; bu başlıklar gönderilen maile girmez. Veritabanına ya da diske taslak yazılmaz.
  - Taslak klasöründeki bir maili açmak yazma ekranını açar (`/compose?draft=UID`): alanlar, gövde, ekler ve cevap / iletme bağlamı kaldığı yerden gelir. Başka bir programda yazılmış taslaklar da açılır; kaydedilince o taslağın yerine geçer.
  - Ekler taslağa kaydedilir: yeni seçilen dosya bir kez yüklenir, sonraki kayıtlarda sunucu onu önceki taslak sürümünden alır. Sayfadan çıkarken yapılan kayıt dosya yüklemez.
  - Mail gönderilince taslağın bütün sürümleri silinir. Yazma ekranındaki "Taslağı sil" düğmesi onay sorup taslağı kalıcı siler.
  - Taslak klasörü yoksa kayıt yapılmaz ve yazma ekranında bildirilir; gönderim etkilenmez.

### 8.5 Arama
- Etkin klasörde ya da tüm klasörlerde; gönderen, konu, gövde, tarih aralığı, ekli olanlar filtresi (IMAP `SEARCH`).
- **v0.7.0 ayrıntıları:**
  - Liste ekranlarının üstünde arama alanı; sonuçlar `GET /search`. Ana kutu gönderen, konu ya da gövdede arar; "Filtreler" altında gönderen, konu, gövde, başlangıç / bitiş tarihi (geliş tarihine göre, iki uç dahil), "yalnızca ekli olanlar" ve kapsam (bu klasör / tüm klasörler). Koşullar birlikte uygulanır. JavaScript gerektirmez.
  - Aranan metinler IMAP'a `CHARSET UTF-8` ve literal olarak gönderilir (Türkçe karakterler; komut enjeksiyonu yok), her biri en fazla 200 karakter. Büyük-küçük harf eşleşmesi posta sunucusuna bağlıdır. "Ekli" filtresi listedeki ek ikonuyla aynı kurala (`multipart/mixed`) bakar.
  - Tek klasörde sonuçlar listedeki gibi sayfalanır. Tüm klasörlerde sonuçlar klasörlere göre gruplanır, her klasörden en yeni 10 sonuç ve fazlası varsa "Tümünü gör" bağlantısı gösterilir.
  - Sonuçlar hiçbir yerde saklanmaz; arama mailleri okundu işaretlemez.

### 8.6 Ayarlar
- Dil (TR/EN/DE), tema (otomatik/açık/koyu), sayfa boyutu, oturum zaman aşımı.
  - Görünüm bölümü (tema + dil) v0.3.0 ile gelir; diğer bölümler v0.8.0'da. Tercihler `user_prefs` tablosuna e-posta adresine bağlı yazılır; misafirde (giriş ekranı) `bkm_theme` / `bkm_lang` çerezleri kullanılır. Tema düğmesi ve seçimi JavaScript olmadan da çalışır (`POST /theme`).
- İmza düzenleyici.
- "Resimlerini her zaman göster" gönderen listesi.
- Güvenlik: son girişler, açık cihaz oturumları, tüm oturumları kapat.
- Hakkında: sürüm numarası, GitHub bağlantısı (yayın sonrası).
- v1.1: Bildirimler bölümü (Bölüm 9).
- **v0.8.0 ayrıntıları:**
  - `/settings` taslaktaki düzendedir: Görünüm kartı (tema, dil), Posta kutusu kartı (sayfa boyutu 25 / 50 / 100, oturum zaman aşımı 15 / 30 / 60 dk; `POST /settings/mailbox`, JavaScript'siz de çalışır), ardından satırlar: İmza, Resimleri gösterilen gönderenler, Açık oturumlar, Hakkında, Çıkış yap. Bildirimler kartı v1.1'e kadar gösterilmez.
  - Alt sayfalar: `/settings/signature` (imza), `/settings/images` (gönderen listesi, tek tek kaldırılır), `/settings/security` (açık cihaz oturumları, tüm oturumları kapat, son 10 giriş olayı: zaman, sonuç, cihaz, IP), `/settings/about` (sürüm, geliştirici; GitHub bağlantısı v1.0.0 ile).
  - Açık cihaz oturumları "oturumu açık tut" ile hatırlanan cihazlardır (tarayıcı, son kullanım, "Bu cihaz"). Bir cihazı kaldırmak token'ını siler; o cihazdaki açık oturum da bir sonraki isteğinde kapanır.
  - **Tüm oturumları kapat** (onaylı) `user_prefs.session_epoch` değerini artırır ve bütün cihaz token'larını siler: bu cihaz dahil her oturum bir sonraki isteğinde kapanır.
  - Zaman aşımı `user_prefs.session_timeout` (dakika) değeridir; değişiklik açık oturumlara da uygulanır.
  - Ayar değişiklikleri, cihaz kaldırma ve tüm oturumları kapatma `audit_log`'a yazılır (`settings_changed`, `device_removed`, `sessions_closed`); değerler yazılmaz.

### 8.7 PWA
- `manifest.webmanifest`: ad "BKmail", ikonlar (180, 192, 512, maskable), `display: standalone`, tema renkleri.
- iOS için `apple-touch-icon` ve durum çubuğu meta etiketleri.
- Service worker: uygulama kabuğunu (CSS, JS, ikon, font) önbellekler; **mail içeriğini önbelleğe almaz** (gizlilik). Çevrimdışıyken "Bağlantı yok" ekranı.

- **v0.9.0 ayrıntıları:**
  - İkonlar `public_html/assets/icons/` altında, logodan üretilir: `favicon.svg`, `apple-touch-icon.png` (180), `icon-192.png`, `icon-512.png`, `icon-maskable-512.png`; yazı BKtiroid ile aynı (Poppins ExtraBold, boyut 87, taban 478, ortalı; ayrıntı `docs/GIT_WORKFLOW.md`). Manifest: `start_url` ve `scope` `/`, `theme_color` ve `background_color` açık temanın zemini.
  - `sw.js` sürüm numarasıyla kaydedilir (`/sw.js?v=<VERSION>`); yeni sürümde eski önbellek silinir. Önbelleğe yalnızca `/assets/` altındaki dosyalar ve giriş gerektirmeyen `/offline` sayfası girer. Diğer her istek (sayfalar, mail gövdesi, ekler, JSON) doğrudan ağa gider ve saklanmaz; sayfa isteği ağa ulaşamazsa `/offline` gösterilir.

### 8.8 Klavye kısayolları (masaüstü)
`c` yeni mail, `r` cevapla, `a` tümünü cevapla, `f` ilet, `e`/`Del` sil, `j`/`k` sonraki/önceki, `/` ara, `?` kısayol listesi.
- **v0.8.0 ayrıntıları:** Kısayollar yazı alanlarında, açık bir pencere varken ve Ctrl / Alt / ⌘ ile birlikte çalışmaz. `r` `a` `f` `e` `Del` açık maile uygulanır (okuma alanı ya da okuma sayfası); silme, düğmeyle aynı onaydan geçer. `j` / `k` listede sonraki / önceki satıra gider, okuma alanı açıksa o maili açar. `?` listesi `Esc` ile kapanır. Odak mail gövdesindeyken de çalışırlar.
- **v0.9.0 ayrıntıları:** Tek tuşlu kısayollar kapatılabilir (WCAG 2.1.4): kısayol penceresinde "Kısayollar açık" seçeneği, pencere masaüstünde Ayarlar'dan da açılır. Tercih o tarayıcıda saklanır (`localStorage`); kapalıyken `?` dahil hiçbiri çalışmaz.

---

## 9. v1.1 — iPhone anlık bildirimi

### Nasıl çalışır
1. Kullanıcı BKmail'i iPhone'da **ana ekrana ekler** (iOS 16.4+ ana ekran uygulamalarına Web Push izni verir). Uygulama bunu anlatan küçük bir rehber gösterir.
2. Ayarlar → Bildirimler → "Bildirimleri aç" (izin isteği mutlaka kullanıcının dokunuşuyla tetiklenir).
3. Kullanıcı bildirim için **şifresinin sunucuda saklanmasını açıkça onaylar.** Şifre, `config.php`'deki uygulama ana anahtarıyla şifrelenip `bkm_push_accounts` tablosuna yazılır (anahtar veritabanında değil).
4. Abonelik (`endpoint`, `p256dh`, `auth`) `bkm_push_subscriptions` tablosuna kaydedilir. Birden fazla cihaz desteklenir.
5. Hostingin zamanlanmış görevi `php <kurulum klasörü>/cron/check-mail.php` komutunu **izin verilen en kısa aralıkta** çalıştırır (hedef 5 dk; çoğu paylaşımlı hostingte en sık 15 dk).
6. Betik:
   - Kilit dosyasıyla aynı anda iki kez çalışmayı önler.
   - Her etkin hesap için INBOX'ta `UIDVALIDITY` ve `last_uid`'den büyük okunmamış mailleri kontrol eder.
   - Yeni mail varsa her aboneliğe push gönderir (VAPID; `minishlink/web-push`, `gmp` gerekir).
   - `404/410` dönen abonelikleri siler; başarısız denemeleri loglar.
7. Bildirim içeriği: varsayılan **gönderen + konu**; ayarlardan "sadece 'Yeni mail' yaz" (gizlilik modu). Bildirime dokununca BKmail o mail açık şekilde açılır.

### Ayarlar
- Bildirimleri aç/kapat, gizlilik modu, test bildirimi gönder, kayıtlı cihazlar listesi (tek tek sil).
- "Bildirimleri kapat ve şifremi sunucudan sil" — tek dokunuşla siler ve doğrulama mesajı gösterir.
- Mail şifresi değişirse betik giriş hatası alır → hesabı devre dışı bırakır ve kullanıcıya bir sonraki girişte "Bildirimler için şifreni yeniden onayla" uyarısı çıkar.

### Bilinen sınır
Paylaşımlı hostingte sürekli açık IMAP bağlantısı (IDLE) tutulamaz; bildirim, cron aralığına göre **birkaç dakika ile 15 dakika gecikmeli** gelir. Bu, README'de ve ayarlar ekranında yazılır.

VAPID anahtarları kurulumda (veya v1.1 güncellemesinde) üretilip `config.php`'ye yazılır.

---

## 9A. Düzenleme paketi (v1.1.0)

- **Çöp / Spam'i boşalt:** Çöp ve Spam klasörlerinin liste başlığında "Boşalt" düğmesi; onay ister, klasördeki tüm iletileri kalıcı siler (`empty` eylemi, yalnızca `trash`/`junk` rolü).
- **Tümünü seç:** seçim çubuğunda "Tümünü seç" (yüklü satırlar). Daha fazla sayfa varsa "Klasördeki tüm N iletiyi seç" ile `scope=all` gönderilir; sunucu o klasörün (süzgeçli) UID listesini en çok 5000'e kadar alır. Her liste (klasör, yıldızlı, arama) aynı çubuğu kullanır.
- **Klasör yönetimi** (`/folders?edit=1`): yeni klasör (isteğe bağlı üst klasör), yeniden adlandırma, silme (onaylı; içindeki ileti sayısı gösterilir). Sistem klasörleri (gelen, taslak, giden, arşiv, spam, çöp) korunur. Ad kuralları: 1–60 karakter, ayırıcı ve `% * & # \ /` yok, kontrol karakteri yok, aynı üst klasörde tekrar yok. Yol, sunucunun ad alanı ön ekine ve ayırıcısına göre kurulur.
- **Geri al:** listede silme, taşıma, spam işaretleme kısa süre (6 sn) ertelenir ve "Geri al" gösterilir; süre dolunca ya da sayfadan çıkılırken uygulanır. Kalıcı silme (onaylı) geri alınamaz.

## 9B. Arka plan altyapısı (v1.2.0)

- **Arka plan erişimi:** bildirim, gecikmeli gönderim, kurallar ve otomatik yanıt için kullanıcı Ayarlar → Bildirimler'de, şifresinin sunucuda **şifreli** saklanmasını açıkça onaylar (`bkm_push_accounts`, uygulama ana anahtarı). Kapatınca şifre silinir. Şifre değişirse hesap devre dışı kalır ve bir sonraki girişte yeniden onay istenir.
- **Tetikleyiciler:** (1) hosting cron'u `php cron/check-mail.php`, (2) isteğe bağlı dış ping: gizli anahtarlı `/cron/tick?key=…` (anahtar `bkm_settings.cron_key`, ilk kullanımda üretilir, sabit zamanlı karşılaştırma, kilit dosyası ve süre sınırı), (3) açık uygulamanın 60 sn'lik denetimi o kullanıcının işlerini de yürütür.
- **Web Push:** `minishlink/web-push` yerine, bağımlılıksız ve yalnızca `openssl` isteyen kendi gerçeklememiz (`App\Services\WebPush`: RFC 8291 aes128gcm şifreleme, RFC 8292 VAPID ES256). VAPID anahtarları ilk kullanımda üretilip `bkm_settings` içinde saklanır (özel anahtar uygulama anahtarıyla şifreli). Bu, `gmp` gereksinimini kaldırır.
- **Gönderimi geri alma:** Ayarlarda süre: kapalı / 10 sn / 30 sn / 1 dk / 5 dk (varsayılan 5 sn, mevcut davranış). 5 sn üstünde ileti `bkm_outbox` tablosuna (içerik şifreli) `send_at` ile yazılır; yazma ekranında geri sayım ve "Geri al" (taslağa döner). `send_at` gelince gönderim: açık uygulama, uygulamaya gelen herhangi bir istek (`status` denetimi) ya da cron/ping — hangisi önce gelirse; arka plan erişimi yoksa yalnızca oturum açıkken gönderilebilir. Giden kutusu ekranı (`/outbox`): bekleyenleri iptal et / şimdi gönder. Gönderince Giden klasörüne kopya yazılır.
- **Bilinen sınır:** cron en sık 15 dk; dış ping ile ~1 dk. Bildirim ve gecikmeli gönderim bu aralığa bağlıdır.

## 9C. Kurallar (v1.3.0)

- `bkm_rules`: `email`, `name`, `enabled`, `position`, `match` (`all`/`any`), `conditions` (JSON: alan `from|to|cc|subject|attachment`, işleç `contains|not_contains|equals|starts|ends|exists`, değer), `actions` (JSON: `move` + klasör, `read`, `star`, `delete`), `stop`.
- Kurallar sırayla çalışır; `stop` işaretliyse sonrakilere geçilmez. Ekran: `/settings/rules` (liste, ekle, düzenle, sırala, aç/kapa, sil, "Mevcut iletilere uygula").
- Çalıştırma: gelen kutusunda `bkm_rule_state.next_uid`'den yeni olan iletiler için başlıklara (Gönderen/Alıcı/Cc/Konu/ek) bakılır; cron/ping (arka plan erişimi varsa) ve açık oturumun denetimi çalıştırır. İlk kural kaydedildiği anda `next_uid` mevcut `uidnext` olur: eski iletilere dokunulmaz, onlara yalnızca "Mevcut iletilere uygula" ile (en yeni 2000 ileti) kural uygulanır. Posta kutusu başına en çok 50 kural. Bir iletiye en çok bir taşıma/silme uygulanır; okundu/yıldız ayrıca uygulanır. Hedef klasör yoksa ileti yerinde kalır, diğer kurallar çalışır.

## 9D. Arşiv, spam, süzgeç, şablon (v1.4.0)

- **Arşivle:** `archive` eylemi arşiv klasörüne taşır (yoksa "Archive" oluşturulur). Seçim çubuğunda ve okuma ekranında düğme.
- **Spam bildir / göndericiyi engelle:** okuma ekranında "Göndericiyi engelle" → kural (`from equals` → spam klasörüne taşı, `stop`) en başa eklenir ve ileti Spam'e taşınır; aynı gönderici için ikinci kural eklenmez; Ayarlar → Kurallar'da görünür ve kaldırılabilir.
- **Süzgeçler:** tümü / okunmamış / yıldızlı / **ekli** (liste başlığında).
- **Hazır cevap şablonları** (`bkm_templates`: ad en çok 80, metin en çok 5000 karakter, posta kutusu başına 30): Ayarlar → Şablonlar; yazma ekranında "Şablon ekle" (düz metin, kurcalanmadan kaçışlanarak eklenir).

## 9E. Üst düzey özellikler (v1.5.0)

- **Konuşma görünümü:** okuma ekranında aynı (normalize) konulu iletiler Gelen+Giden'de aranıp zaman sırasıyla listelenir; listede aynı konulu iletilerin sayısı rozetle gösterilir.
- **Zamanlanmış gönderim:** yazma ekranında "Zamanla" (tarih-saat); `bkm_outbox` aynı altyapı.
- **Otomatik yanıt:** Ayarlar → Otomatik yanıt (aç/kapa, tarih aralığı, konu, metin). Arka plan erişimiyle her gönderene en çok 7 günde bir yanıt; liste/toplu/`noreply`/`Auto-Submitted` iletilere yanıt verilmez. Kayıt `bkm_autoreply`, `bkm_autoreply_log`.
- **Etiketler:** `bkm_labels` (ad, renk); iletiye IMAP anahtar sözcüğü (`BKL<id>`) olarak işlenir; satırda renkli nokta, etikete göre süzme.
- **Kişi defteri:** `bkm_contacts` (ad, e-posta, not); Ayarlar → Kişiler; yazma ekranı öneri listesi bunları da kullanır.
- **Ekler:** resim/PDF önizlemesi (mevcut) + "Tüm ekleri indir (ZIP)" (`ZipArchive` varsa).
- **Sonra hatırlat:** ileti "Ertelenen" klasörüne taşınır, `bkm_snooze` kaydı Message-ID ile tutulur; zamanı gelince Gelen kutusuna okunmamış olarak döner.
- **Takvim daveti:** `.ics` eki varsa etkinliğin başlık, zaman ve yerini gösteren özet kartı (yalnızca görüntüleme).
- **Diğer:** okuma ekranında "Bu göndericiden ara", `.eml` indir, yazdır.

## 9F. Çoklu hesap (v1.6.0)

- Aynı tarayıcı oturumunda en çok 5 posta kutusu açık tutulur: Ayarlar → *Hesap ekle* (adres + şifre IMAP'le doğrulanır; hız sınırı ve denetim kaydı giriş ile aynıdır) ve Ayarlar'da *{adres} hesabına geç*.
- Oturumda etkin hesap `auth`, diğerleri `accounts` yuvasında tutulur; her şifre aynı oturum anahtarıyla (ayrı HttpOnly çerez) şifrelenir. Düz şifre hiçbir yerde saklanmaz.
- Veriler (tercihler, etiketler, kişiler, kurallar, şablonlar, otomatik yanıt, bildirim) zaten adrese bağlı olduğundan hesap değişince kendiliğinden ayrışır.
- Eklenen hesap yalnızca oturum boyunca açık kalır ("Beni hatırla" yalnızca ilk girişte). Boşta kalma süresi etkin hesabın ayarına uyar ve süre dolunca tüm hesaplar kapanır.
- *Çıkış yap* yalnızca etkin hesabı kapatır; başka hesap varsa o devralır. Tümünü kapatma da etkin hesap içindir.

---

## 9G. Güvenilir cihazlar (v1.7.0)

- Giriş kutusu "Güvenilir cihaz: bu cihazda oturumu açık tut"; altında "yalnızca sana ait cihazlarda aç" notu. Varsayılan kapalı.
- İşaretlenmemiş girişte boşta kalma süresi dolunca şifre yeniden istenir. İşaretli (güvenilir) cihazda şifre sorulmaz; süre son kullanımdan itibaren 30 gündür ve her kullanımda yenilenir.
- Ayarlar → Açık oturumlar → **Güvenilir cihazlar**: ad (kullanıcının verdiği ad ya da tarayıcı/sistem), eklenme, son kullanım, kullanılmazsa düşme zamanı; *Adı değiştir* (en çok 60 karakter) ve *Kaldır*. Kaldırılan cihazın açık oturumu sonraki isteğinde kapanır; *Tüm oturumları kapat* hepsini düşürür.
- Yeni güvenilir cihaz eklenince `device_added` olayı "Son girişler"e yazılır. Mail uyarısı yoktur.

---

## 9H. Üst çubuk ve sayfa hizası (v1.8.0 — geliştirici talebi, Aralık 2026)

Örnek BKtiroid'dir. Veritabanı, yeni rota ve alt menü değişmez.

**Ortak üst çubuk** (768 px altı; Gelen kutusu, Yıldızlı, Klasörler):
- 1. satır: solda uygulama simgesi (44 px) ve başlık (18 px; sığmazsa alt satıra iner, kelime ortadan bölünmez); sağda dil seçici ve tema grubu.
- 2. satır: solda tarih ve varsa yeni mail sayısı (Klasörler'de mail adresi); sağda yenile ve yazılı "Ayarlar" düğmesi (`/settings`). Klasörler'de yenile yerine "Düzenle" durur.
- Dil seçici: TR / EN / DE açılır listesi; 40 px, 2 px `--line` çerçeve, 12 px köşe, `--surface` zemin, 13 px kalın. Seçilince `?lang=` ile kaydedilir (`user_prefs.lang`), aynı sayfada kalınır.
- Tema grubu: Otomatik (monitör), Açık (güneş), Koyu (ay); `--line` zemin, 12 px köşe, 3 px iç boşluk; düğmeler 34×34 px, 9 px köşe, 18 px simge; seçili `--primary` / `--on-primary`. Sayfa yenilenmeden değişir, `POST /theme` ile arka planda kaydedilir.
- Ayarlar düğmesi: hap biçimi, en az 36 px, `--surface`, gölgeli, 13 px.
- JavaScript kapalıyken formlar normal gönderilir; `aria-label`, `title`, `aria-pressed`, klavye odağı zorunlu.
- Ayarlar sayfasındaki dil ve tema seçenekleri kalır. Alt ayar sayfaları, klasör içi liste, mail okuma, yazma ve arama kendi başlığını ve geri düğmesini korur.

**Sayfa başlangıcı** (768 px altı): `calc(var(--space-5) + var(--space-2) + env(safe-area-inset-top))`; `.shell` (56 → 28 px) ve `.container` (20 → 28 px). `.auth` ve 768 px üstü değişmez.

## 9I. Takvim (v1.9.0 Google; v1.10.0 iCloud — geliştirici talebi, Aralık 2026)

GitHub yayını ve canlı güncelleme tüm sürümler bitince yapılır.

**Gezinme:** alt menü Gelen · Klasörler · (+) · Yıldızlı · Takvim; boyutu, yeri ve biçimi değişmez. Ayarlar üst çubuktan açılır (768–1023 px'te sayfa başlığındaki Ayarlar düğmesinden); Ayarlar sayfalarında sekme seçili görünmez. 1024 px üstünde sol sütunda Takvim bağlantısı.

**Ekran (`/calendar`):** ortak üst çubuk; ay görünümü (pazartesi başlar, bugün turuncu, etkinlikli günde takvim renginde nokta), önceki/sonraki ay, "Bugün"; güne dokununca etkinlik listesi. Ekle / düzenle / sil: başlık, tarih, saat veya tüm gün, yer, not, takvim; silmeden önce onay. Tekrarlayan etkinlikler salt okunur. Davet kartında "Takvime ekle"; aynı iCalUID ikinci kez eklenmez (mevcut .ics okuyucusu kullanılır, yeni kütüphane yok).

**Google bağlantısı:** Ayarlar → Takvim hesapları. Her posta kutusu kendi Google Cloud istemci kimliğini ve gizli anahtarını girer. OAuth web sunucusu akışı (`access_type=offline`, `prompt=consent`, `state`), yönlendirme adresi `https://<site>/calendar/google/callback`. İzinler yalnızca `calendar.calendarlist.readonly` ve `calendar.events`. Takvim seçimi, "Şimdi eşitle", son eşitleme, "Bağlantıyı kes". Yenileme `invalid_grant` verirse "Yeniden bağlan" uyarısı. Kurulum belgesi TR/EN/DE (yayın durumu "In production"; "Testing" durumunda anahtar 7 günde düşer).

**Eşitleme:** asıl kayıt Google'dadır. Ekleme/düzenleme/silme doğrudan Google'a yazılır, başarılıysa kopya güncellenir (çevrimdışı kuyruk yok). Takvim açılınca ve arka plan göreviyle `syncToken` ile yalnızca değişenler alınır. Kopyadan yalnızca "iptal edildi" diye gelen ya da kullanıcının sildiği etkinlik kaldırılır. 410 yanıtında tam eşitleme ayrı hazırlanır, eksiksiz bitmeden eski kopyanın yerine geçmez. Düzenleme `PATCH` + `If-Match`: 412'de üzerine yazılmaz, kullanıcıya sorulur; değişmeyen alanlar (alarm, katılımcı vb.) gönderilmez.

**Veri ve güvenlik:** yeni tablolar `bkm_cal_accounts`, `bkm_calendars`, `bkm_cal_events` (mevcut tablolar değişmez); her kayıt posta kutusuna bağlıdır. Gizli anahtar ve belirteçler `Crypto` ile şifreli; loga ve ekrana yazılmaz. "Bağlantıyı kes" yalnızca yerel kopyayı ve erişim bilgisini siler. Saat dilimi ve yaz saati `DateTimeZone` ile. Testler sahte Google yanıtlarıyla; gerçek hesapta ilk deneme yalnızca "BKmail Test" takviminde.

### iCloud bağlantısı (v1.10.0)

Ayarlar → Takvim hesapları'nda Google ile aynı ekran: Apple hesabı e-postası ve **uygulamaya özel şifre** (account.apple.com → Oturum Açma ve Güvenlik → Uygulamaya Özel Şifreler; iki adımlı doğrulama gerekir). Normal Apple şifresi istenmez. Bağlantı CalDAV iledir (`https://caldav.icloud.com`; Apple bu adresi resmî belgelerinde yayımlamaz, değişirse bağlantı hata verir). Kimlik bilgisi yalnızca `https` ve `icloud.com` adreslerine gönderilir. 401 yanıtında "yeniden bağlan" uyarısı.

**Eşitleme** Google ile aynı kurallardadır: `sync-token` ile yalnızca değişenler (RFC 6578), yanıt eksiksiz gelmeden uygulanmaz, düzenleme ve silme `If-Match` ile. Tekrarlayan etkinliklerin günleri BKmail'de RRULE/EXDATE/RECURRENCE-ID'den hesaplanır (salt okunur); desteklenmeyen kuralda yalnızca ilk tarih görünür. Düzenlemede yalnızca değişen satırlar yazılır; alarm, katılımcı ve bilinmeyen alanlar korunur; değişen saat UTC yazılır. Davet iCloud'a eklenirken `METHOD`, `ORGANIZER`, `ATTENDEE` çıkarılır (sunucu kimseye yanıt göndermesin). Bir etkinlik Google ile iCloud arasında taşınmaz.

**Veri:** yeni tablolar `bkm_icloud_accounts`, `bkm_cal_objects` (ham .ics). Yeni kütüphane yok. Testler sahte CalDAV yanıtlarıyla; gerçek hesapta ilk deneme yalnızca "BKmail Test" takviminde.

## 10. Tasarım dili

**BKtiroid ile birebir aynı tema.** Renkler, yazı tipi, köşe yuvarlaklıkları ve gölgeler BKtiroid'in `public/assets/css/tokens.css` dosyasından alınır; BKmail'in `tokens.css` dosyası bunun kopyası olarak başlar. Açık ve koyu tema var: varsayılan "sistem temasını izle", kullanıcı ayarlardan sabitleyebilir (`<html data-theme="light|dark">`).

**Onaylı ekran taslakları (2026-12-12):** `docs/design/` klasöründe (giriş, gelen kutusu, mail okuma, yeni mail, ayarlar, masaüstü 3 bölme; her biri açık + koyu renk tablosuyla). Önce `docs/design/README.md` okunur. Kod bu taslaklara birebir sadık kalır; farklılık gerekirse geliştiriciye sorulur.

| Rol (token) | Açık | Koyu |
|---|---|---|
| `--bg` | `#EEF5FB` | `#0A1628` |
| `--surface` | `#FFFFFF` | `#12233D` |
| `--ink` | `#14233F` | `#EAF2FB` |
| `--muted` | `#4A5B78` | `#9FB3CC` |
| `--primary` | `#0B72B9` | `#1E8FE0` |
| `--primary-ink` | `#0B5E99` | `#7CC0F5` |
| `--accent` (turuncu) | `#F7821B` | `#F7821B` |
| `--on-accent` (turuncu üstü metin, asla beyaz) | `#14233F` | `#0A1628` |
| `--warn-bg` / `--warn-ink` | `#FFF1E4` / `#8A3D06` | `#3A2410` / `#FFC48A` |
| `--miss` (hata, çıkış) | `#C2362F` | `#E5534B` |
| `--miss-ink` (hata / çıkış metni; koyuda AA için daha açık) | `#C2362F` | `#F06A63` |
| `--line` | `#E3EDF6` | `#1C3354` |
| `--nav` (lacivert düğme) | `#14233F` | `#0A1628` |
| Ana düğme zemini | `#0B72B9` | `#0B5E99` (beyaz metin) |

- **Yazı tipi:** Poppins (kendi sunucunda, Google Fonts yok; OFL lisansı `assets/fonts/poppins/OFL.txt`), 400–800 (latin + latin-ext). 900 ağırlığı yerine 800 kullanılır. Büyük başlıklar 800, sayılar 900.
- **Şekil:** kartlar 24 px, düğmeler 16 px, çipler tam yuvarlak; dokunma hedefi en az 44 px. BKtiroid gölgeleri (`--shadow-card`, `--shadow-nav`).
- **İmza öğeler (BKtiroid'den):** üstte uygulama ikonu + büyük başlık + alt satır; sağ üstte kare tema/yenile düğmesi; **turuncu ana kart** (gelen kutusunda "OKUNMAMIŞ 3 yeni mail"); beyaz/lacivert yuvarlak liste kartları; **yüzen alt menü** ve ortasında turuncu yuvarlak **+ (Yeni mail)** düğmesi.
- **Telefon alt menüsü:** Gelen · Klasörler · (+) · Yıldızlı · Ayarlar. Henüz gelmemiş ekranlar (Klasörler, Yıldızlı v0.4.0; Yeni mail v0.6.0) kabuk içinde "yakında" sayfası gösterir.
- Bileşen CSS'i (`app.css`) renk kodu içermez; tüm renk ve ölçüler `tokens.css` değişkenlerinden gelir (otomatik test). Satır içi stil/script yoktur (CSP).
- **Logo:** mavi yuvarlak kare içinde beyaz zarf, turuncu bildirim noktası, altta "**BK**mail" (BK turuncu). Favicon, 180/192/512 ve maskable ikonlar bundan üretilir.
- Kontrast WCAG AA (≥ 4.5:1); turuncu üzerinde beyaz metin kullanılmaz. `safe-area-inset`, `prefers-reduced-motion` desteklenir.

## 11. Kurulum sihirbazı ve açık sürüm

`/setup/{n}` adresinde, adım adım (BKtiroid'de `/install/` adresi bazı hosting güvenlik duvarlarına takıldığı için):

1. **Gereksinim kontrolü:** PHP ≥ 8.2, gerekli eklentiler, `storage/` ve `config/` yazma izinleri, HTTPS. Eksikler açıkça listelenir.
2. **Veritabanı:** sunucu, ad, kullanıcı, şifre, tablo öneki → bağlantı testi → migration'lar.
3. **Mail sunucusu:** IMAP sunucu/port/şifreleme, SMTP sunucu/port/şifreleme, izin verilen alan adları (ör. yalnızca `@ornek.com` adresleri giriş yapabilir). Bir test hesabıyla **gerçek bağlantı testi**.
4. **Uygulama:** site adı (varsayılan "BKmail"), varsayılan dil, saat dilimi (varsayılan `Europe/Istanbul`).
5. **Anahtarlar:** özet gösterilir; uygulama ana anahtarı (32 bayt, `sodium_crypto_secretbox` anahtarı; + v1.1'de VAPID) üretilir, `config/config.php` geçici dosya + yeniden adlandırma ile yazılır.
6. **Kilit:** `storage/install.lock` oluşur; sihirbaz bir daha çalışmaz (kurulumdan sonra `/setup` → 404).

Sihirbaz ayrıntıları:
- İlerleme oturumda tutulur; girilen şifreler (veritabanı, test hesabı) yalnızca bellekte/oturumda durur. Test hesabının şifresi **hiçbir yere yazılmaz.**
- Her form CSRF korumalıdır; dil `?lang=tr|en` ile değişir (`bkm_lang` çerezi).
- Şifreleme seçenekleri: IMAP/SMTP için `ssl` (doğrudan TLS) veya `starttls`. Şifresiz bağlantı seçeneği yoktur.
- Mail bağlantı testi: test adresinin alan adı izin verilen alan adlarından biri olmalı; IMAP `LOGIN` ve SMTP `AUTH` ayrı ayrı denenir, hangisinin başarısız olduğu söylenir (ayrıntı yalnızca log'a).
- Kendinden imzalı sertifika kutusu işaretlenirse sertifika doğrulaması kapatılır ve uyarı gösterilir.
- Uygulama adresi (`app.url`) istekten algılanır; `config.php` içinden değiştirilebilir.

### Açık sürüm hazırlığı
- Koda hiçbir alan adı, sunucu adı veya kişisel bilgi gömülmez.
- `README.md` (TR + EN): özellikler, gereksinimler, kurulum, güncelleme, zamanlanmış görev ayarı, SSS, ekran görüntüleri.
- Güncelleme: yeni dosyalar yüklenir, ilk girişte bekleyen migration'lar uygulanır.
- `LICENSE`: **MIT** © Bahadır KONDUR / BKroboTech (BKtiroid ile aynı).
- `README.md` BKtiroid düzeninde: ikon, kısa tanıtım, örnek veriyle ekran görüntüleri, özellikler, kurulum, gizlilik, geliştirici, lisans.

---

## 12. Geliştirme ve dağıtım

### Yerel ortam (Windows)
- PHP 8.2+ (geliştirmede 8.3) + Composer kurulumu (Claude Code kontrol edip eksikse adım adım anlatır).
- Yerel sunucu: `php -S localhost:8080 -t public_html`.
- Yerel MySQL/MariaDB (ör. XAMPP veya MariaDB kurulumu) ya da test için SQLite yerine **gerçek MySQL** önerilir.
- Entegrasyon testleri için ayrı bir **test posta kutusu** ve boş bir test veritabanı kullanılır; bilgileri ortam değişkenlerinden gelir (`BKM_TEST_IMAP_*`, `BKM_TEST_DB_*`) ve asla repoya yazılmaz. **Test veritabanındaki tablolar silinir.**

### Dağıtım
1. `composer install --no-dev --optimize-autoloader`
2. `build/` betiği ile dağıtım ZIP'i (`vendor/` dahil; `tests/`, `.git`, `config.php` hariç).
3. ZIP hosting dosya yöneticisiyle alt alanın klasörüne yüklenip açılır (veya FTP).
4. İlk kurulumda `/setup/`, sonraki sürümlerde sadece dosya değişimi.
5. `release.yml`: `v*` etiketinde `vendor/` dahil kurulum ZIP'i, SHA-256 dosyası ve CHANGELOG'dan sürüm notlarıyla GitHub Release.
6. `deploy.yml` (isteğe bağlı, elle başlatılır): FTP sırları GitHub Secrets'ta tanımlıysa FTPS ile yükleme; `config.php`, `install.lock` ve `storage/` asla yüklenmez.

---

## 13. Test ve kalite

- **PHPUnit birim testleri:** Crypto (şifreleme/çözme, yanlış anahtar), RateLimiter, Csrf, Sanitizer (bilinen XSS örnekleri listesi), I18n, adres ayrıştırma, MIME/charset çözme (Türkçe karakterler, `ISO-8859-9`, `windows-1254`, `UTF-8`), tarih biçimlendirme.
- **Entegrasyon testleri:** test posta kutusuna karşı giriş, listeleme, okuma, gönderme, Giden'e kayıt, taslak, taşıma, silme.
  - CI'da gerçek IMAP testleri Dovecot 2.4 sunucusuyla (servis konteyneri; DirectAdmin'in IMAP sunucusu), SMTP gönderim testleri Mailpit ile (gelen maili API'den okuyarak) çalışır; yerelde `BKM_TEST_IMAP_*` tanımlı değilse atlanır. Ekran testleri sahte bir `MailStore` ile yapılır.
- **PHPStan** seviye 6+ temiz.
- **Elle test listesi** (her sürümde): iPhone Safari + ana ekran uygulaması, masaüstü Chrome/Edge/Firefox, açık/koyu tema, TR/EN/DE, büyük ek, uzun konu, yüzlerce mail olan klasör, bozuk HTML mail, oturum zaman aşımı, kilitlenme.
- Erişilebilirlik: klavyeyle tam gezinme, odak halkaları, ekran okuyucu etiketleri.
- Performans hedefi: liste ilk görüntüleme < 1,5 sn (50 mail), JS + CSS toplamı < 200 KB.

---

## 14. Yol haritası — sürüm sürüm

SemVer, **v0.0.0'dan başlar**. Sürüm tek yerde: kökteki `VERSION` dosyası (uygulama "Hakkında" ekranı da buradan okur). Her sürüm: `develop` dalında geliştirilir → testler yeşil → CHANGELOG + `VERSION` → `main`'e birleştirilir → `vX.Y.Z` etiketi → geliştiriciye özet + elle test adımları → **onay**. Hata düzeltmeleri yama sürümüdür (`v0.4.1`).

### Faz 1 — v0.0.0 → v1.0.0

| Sürüm | İçerik | Kabul |
|---|---|---|
| **v0.0.0** | Depo kurulumu: `git init`, klasör iskeleti, `CLAUDE.md`, `docs/SPEC.md`, `docs/design/`, README taslağı, MIT `LICENSE`, `VERSION`, `CHANGELOG.md`, `.gitignore` (`local/`, `config/config.php`, `storage/*`, `vendor/`), `.gitattributes`, `composer.json`, CI (`ci.yml`: PHPUnit, PHPStan, gitleaks, depo hijyeni testi). Private GitHub reposuna ilk push. Kökteki eski `BKmail-plan.md` silinir. | CI yeşil; hijyen taraması temiz. |
| **v0.1.0** | Çekirdek: router, Request/Response, hata yönetimi, log (e-posta maskeleme), config, PDO, migration altyapısı, `.htaccess` dosyaları, **kurulum sihirbazı** (`/setup/{n}`). | Boş veritabanına baştan sona kurulum; `app/` web'den erişilemiyor. |
| **v0.2.0** | Güvenlik çekirdeği + **giriş/çıkış**: Crypto, SessionManager, Csrf, RateLimiter, güvenlik başlıkları, audit_log, IMAP ile doğrulama, "oturumu açık tut", kilitlenme; giriş ekranı. | Doğru/yanlış şifre, kilitlenme, zaman aşımı senaryoları ve testleri. |
| **v0.3.0** | Tasarım sistemi ve uygulama kabuğu: `tokens.css` (BKtiroid), Poppins, bileşenler, alt menü, açık/koyu/otomatik tema, i18n (TR/EN). | `docs/design/` ile görsel olarak birebir. |
| **v0.4.0** | Klasörler + **gelen kutusu**: liste, sayfalama, okunmamış sayıları, turuncu özet kartı, toplu işlemler, kaydırma hareketleri. | Yüzlerce maillik klasörde akıcı. |
| **v0.5.0** | **Mail okuma**: MIME ve charset çözme, HTMLPurifier + sandbox iframe, dış resim engeli, ekler, yazdır, kaynağı göster. | XSS test listesi temiz; Türkçe karakterler doğru. |
| **v0.6.0** | **Yazma / cevap / iletme**: düzenleyici, ekler, SMTP, Giden'e `APPEND`, imza, 5 sn geri al. | Ekli mail alıcıya ulaşıyor, Giden'de görünüyor. |
| **v0.7.0** | Taslaklar (otomatik kayıt) + arama. | Taslak kaldığı yerden açılıyor. |
| **v0.8.0** | Ayarlar ekranı + masaüstü 3 bölmeli düzen + klavye kısayolları. | Tüm ayarlar kalıcı; masaüstü taslağa uygun. |
| **v0.9.0** | PWA (manifest, ikonlar, service worker, çevrimdışı sayfası), erişilebilirlik, performans, güvenlik denetimi (securityheaders.com ≥ A). | Bölüm 15'teki maddeler. |
| **v1.0.0** | Belgeler: `docs/INSTALL.md` + `.en.md` (DirectAdmin, cPanel, Plesk, SSL, güncelleme, sorun giderme), `docs/USER_GUIDE.md` + `.en.md`, README (TR/EN), örnek veriyle ekran görüntüleri, `release.yml`, `deploy.yml`. Geliştiricinin kendi hostinginde kurulum rehberiyle gerçek kurulum testi. **Son hijyen taraması (tüm git geçmişi dahil) → depo public.** | Bölüm 15 tamamı. |
| **v1.0.1** | Almanca (DE) arayüz ve belgeler, `SECURITY.md`, `docs/GIT_WORKFLOW*.md`. | `I18nTest` üç dil için yeşil. |

### Faz 2 — v1.1.0 → v1.5.0 (geliştirici talebi, Aralık 2026)

| Sürüm | İçerik |
|---|---|
| **v1.1.0** | Düzenleme paketi (Bölüm 9A): çöp/spam kutusunu boşalt, her listede "tümünü seç" (klasördeki tüm iletiler dahil), klasör ekle / yeniden adlandır / sil, silme-taşıma için "Geri al". |
| **v1.2.0** | Arka plan altyapısı (Bölüm 9B): `cron/check-mail.php` + gizli `/cron/tick` adresi, **bildirim** (Web Push, Bölüm 9), **gönderimi geri alma** (0–5 dk, Giden kutusu). |
| **v1.3.0** | **Kurallar** (Bölüm 9C): koşul + eylem, sıralama, mevcut iletilere uygula, gelişte otomatik çalışma. |
| **v1.4.0** | Arşivle, spam bildir ve göndericiyi engelle, ekli/okunmamış/yıldızlı süzgeçler, hazır cevap şablonları (Bölüm 9D). |
| **v1.5.0** | Konuşma görünümü, zamanlanmış gönderim, otomatik yanıt, etiketler, kişi defteri, ek önizleme/toplu ek indirme, sonra hatırlat, takvim daveti (.ics) özeti (Bölüm 9E). |
| **v1.6.0** | Çoklu hesap: oturuma hesap ekle, hesaplar arasında geç (Bölüm 9F). |
| **v1.7.0** | Güvenilir cihazlar: kayan 30 gün, cihaza ad verme, son girişlerde yeni cihaz kaydı (Bölüm 9G). |
| **v1.8.0** | Ortak telefon üst çubuğu ve sayfa hizası (Bölüm 9H). |
| **v1.9.0** | Takvim ve Google Takvim eşitlemesi (Bölüm 9I). |
| **v1.10.0** | iCloud Takvim (CalDAV) eşitlemesi (Bölüm 9I). |


Sonraki fikirler (Bölüm 16) yeni bir faz olarak bu tabloya eklenmeden yapılmaz.

## 15. Kabul kriterleri (v1.0.0 "bitti" tanımı)

- [ ] Kendi posta kutusuyla iPhone ana ekran uygulamasından ve masaüstünden giriş yapılıyor.
- [ ] Gelen/Giden/Taslak/Spam/Çöp ve kullanıcı klasörleri doğru, okunmamış sayıları doğru.
- [ ] Türkçe karakterli mailler (konu, gönderen adı, gövde, ek adları) bozulmadan görünüyor.
- [ ] HTML mailler güzel görünüyor, script çalışmıyor, dış resimler izin verilene kadar yüklenmiyor.
- [ ] Ekli mail gönderiliyor, alıcıya düzgün ulaşıyor ve Giden'de görünüyor; Gmail'de spam'e düşmüyor.
- [ ] Taslak otomatik kaydediliyor ve kaldığı yerden açılıyor.
- [ ] 5 hatalı girişten sonra kilitlenme çalışıyor; CSRF tokensız istek reddediliyor.
- [ ] Güvenlik başlıkları mevcut (securityheaders.com en az A).
- [ ] Açık/koyu tema ve TR/EN/DE her ekranda eksiksiz.
- [ ] Kurulum sihirbazı başka bir alan adında sıfırdan çalışıyor (açık sürüm testi).
- [ ] Depo hijyeni: tüm git geçmişinde kişisel bilgi, gerçek e-posta, sır yok.
- [ ] Tüm testler ve PHPStan temiz; README ve CHANGELOG güncel.

---

## 16. Kapsam dışı (şimdilik)

Kart görünümü · iki adımlı doğrulama · resim proxy'si · PGP şifreleme · sunucu tarafı Sieve filtreleri · yapay zekâ özetleri. Bunlar için kod modüler bırakılır; eklenmeden önce bu plana yeni bir bölüm yazılır.

---

## 17. GitHub, yayın ve gizlilik

### Depo
- Uzak depo: `https://github.com/BKroboTech/BKmail.git`, **v1.0.0'a kadar private** (v1.0.0 sonrası public). Dallar: `main` (yayındaki), `develop`, `feature/<konu>`.
- Commit yazar e-postası olarak **GitHub'ın `noreply` adresi** kullanılır (`<id>+<kullanıcı>@users.noreply.github.com`); kişisel e-posta commit geçmişine girmez. Claude Code v0.0.0'da bunu `git config user.email` ile kontrol eder ve geliştiriciye sorar.
- CHANGELOG: Keep a Changelog, Türkçe.

### Depoda bulunabilecek kişisel bilgi
- **Geliştirici kimliği**: README, LICENSE ve "Hakkında" ekranında "Bahadır KONDUR / BKroboTech" ve BKroboTech logosu.
- **Tek resmî iletişim adresi** (README ve `SECURITY.md`): güvenlik bildirimleri ve genel sorular için bir `info@` adresi. Bu, kişisel gizlilik kuralının tek ve bilinçli istisnasıdır; başka hiçbir kişisel bilgi yok.

### Depoya asla girmeyecekler
Geliştiricinin alan adı ve alt alanı, gerçek e-posta adresleri, hosting firması ve sunucu adları, FTP/IMAP/SMTP bilgileri, `config.php`, `.env`, anahtarlar (VAPID özel anahtarı dahil), gerçek mail içerikleri ve gerçek ekran görüntüleri, yerel bilgisayar yolları.

### `local/` klasörü (git'e girmez)
- `local/NOTES.md`: geliştiricinin kendi kurulumu (alan adı, hosting paneli, alt alan klasörü, IMAP/SMTP sunucusu). Claude Code gerektiğinde buradan okur, ama içeriğini asla repoya, CHANGELOG'a, commit mesajına veya koda kopyalamaz.
- `local/hygiene-patterns.txt`: depo hijyeni testinin ek olarak aradığı kişisel ifadeler (satır başına bir tane; ör. geliştiricinin alan adı). Bu dosya yoksa test yalnızca genel kuralları uygular.

### Depo hijyeni (CI + yerel)
- **gitleaks** her push ve PR'da (`.gitleaks.toml`; testlerdeki RFC örnek anahtarları `.gitleaksignore` ile istisna).
- **PHPUnit hijyen testi**: izlenen dosyalarda `ornek.com`, `example.com/.org/.net` ve `users.noreply.github.com` dışındaki e-posta adresleri, özel anahtar blokları, `config.php`/`.env`, `local/hygiene-patterns.txt` ifadeleri aranır; bulunursa test kırmızı.
- Yayından önce (v1.0.0) **tüm git geçmişi** gitleaks ile ve hijyen desenleriyle taranır; bir şey çıkarsa geçmiş temizlenmeden depo public yapılmaz.
