# BKmail kurulum rehberi

[English](INSTALL.en.md) · [Deutsch](INSTALL.de.md)

Örneklerde alan adı `ornek.com`, BKmail'in adresi `mail.ornek.com`. Kendi değerlerinle değiştir.

## 1. Gerekenler

- PHP 8.2 veya üstü; eklentiler: openssl, sodium, mbstring, pdo_mysql, fileinfo, iconv, zip
- MySQL 8 veya MariaDB
- Apache (`.htaccess` ve mod_rewrite) ya da LiteSpeed
- HTTPS
- IMAP (993 SSL veya 143 STARTTLS) ve SMTP (465 SSL veya 587 STARTTLS)
- [bkmail-x.y.z.zip](https://github.com/BKroboTech/BKmail/releases/latest). GitHub'ın "Source code" arşivini değil bunu indir: kütüphaneler yalnızca bunun içinde.

## 2. Hosting hazırlığı

Her panelde aynı dört iş var: alt alan, PHP 8.2+, SSL, boş veritabanı.

### DirectAdmin
1. **Subdomain Management** → `mail` alt alanını oluştur. (`mail.` adı panelde doluysa `posta` gibi başka bir ad kullan.)
2. **Select PHP Version** → 8.2 veya üstü.
3. **SSL Certificates** → Let's Encrypt ile alt alan için sertifika al.
4. **MySQL Management** → veritabanı ve kullanıcı oluştur; ad, kullanıcı ve şifreyi not et.
5. **File Manager** → alt alanın klasörüne ZIP'i yükle ve **Extract** ile aç.

### cPanel
1. **Domains** → `mail.ornek.com` ekle; Document Root olarak `bkmail/public_html` yaz. (cPanel `mail.` adını kendisi kullanıyorsa başka bir ad seç.)
2. **MultiPHP Manager** → 8.2+.
3. **SSL/TLS Status** → **Run AutoSSL**.
4. **MySQL Databases** → veritabanı, kullanıcı, kullanıcıya **All Privileges**.
5. **File Manager** → `bkmail` klasörüne ZIP'i yükle ve **Extract**.

### Plesk
1. **Add Subdomain** → `mail`; Document root: `bkmail/public_html`.
2. **PHP Settings** → 8.2+.
3. **SSL/TLS Certificates** → Let's Encrypt.
4. **Databases** → **Add Database**.
5. **Files** → `bkmail` klasörüne ZIP'i yükle ve **Extract Files**.

## 3. Kök klasör

ZIP'in içinde `app/`, `config/`, `public_html/`, `vendor/` … vardır.

- **Önerilen:** alt alanın document root'u ZIP'i açtığın klasörün içindeki `public_html/` olsun. Böylece web'den yalnızca bu klasör görünür.
- **Document root değiştirilemiyorsa:** ZIP'i doğrudan alt alanın kök klasörüne aç. Kökteki `.htaccess` istekleri `public_html/` içine yönlendirir ve diğer klasörleri kapatır. Kurulumdan sonra `https://mail.ornek.com/config/config.php` adresinin **açılmadığını** kontrol et.

ZIP'i açarken `.htaccess` dosyalarının da geldiğinden emin ol (dosya yöneticisinde "gizli dosyaları göster").

## 4. Kurulum sihirbazı

`https://mail.ornek.com/setup` adresini aç.

1. **Gereksinimler.** Kırmızı satır varsa önce onu düzelt (çoğunlukla PHP sürümü ya da `storage/`, `config/` yazma izni).
2. **Veritabanı.** Sunucu genelde `localhost`. Panelde oluşturduğun ad, kullanıcı ve şifre.
3. **Mail sunucusu.** IMAP ve SMTP adresi panelindeki "e-posta istemcisi ayarları"nda yazar. İzin verilen alan adlarına `ornek.com` yaz. Gerçek bir posta kutusuyla bağlantı test edilir; bu şifre kaydedilmez.
4. **Uygulama.** Ad, varsayılan dil, saat dilimi.
5. **Anahtarlar.** `config/config.php` yazılır. Bu dosyayı yedekle ve kimseyle paylaşma.
6. **Kilitle.** Sihirbaz kapanır. Artık mail adresin ve şifrenle giriş yapabilirsin.

## 5. SSL

BKmail HTTPS olmadan kullanılmamalı; `public_html/.htaccess` HTTP isteklerini HTTPS'e yönlendirir. Mail sunucusunun sertifikası da doğrulanır: IMAP/SMTP sunucu adı olarak sertifikadaki adı yaz (çoğunlukla hosting sunucusunun adı). "Kendinden imzalı sertifika" seçeneği doğrulamayı kapatır; yalnızca sunucu sana aitse ve riski biliyorsan kullan.

## 6. Güncelleme

1. Veritabanını ve `config/config.php` dosyasını yedekle.
2. Yeni ZIP'i aynı klasöre aç, dosyaların üzerine yaz. ZIP'te `config.php` yoktur; ayarların ve `storage/` içeriği kalır.
3. BKmail'i aç. Gerekli veritabanı değişiklikleri kendiliğinden uygulanır. Sürümü **Ayarlar → Hakkında**'dan kontrol et.

## 7. Zamanlanmış görev

Bildirimler ve beklemeli gönderim (Giden kutusu) için tek bir cron işi gerekir. DirectAdmin: **Gelişmiş Özellikler → Cron İşleri**, 15 dakikada bir:

```
*/15 * * * * php /domains/ALANADI/mail/cron/check-mail.php
```

Yolu kendi kurulumuna göre düzelt (`cron/` klasörü `public_html/` ile aynı düzeydedir). Hosting cron'u en sık 15 dakikada çalışıyorsa bildirim en çok o kadar gecikir. İsteğe bağlı olarak dakikada bir çağıran dış bir zamanlayıcıya **Ayarlar → Bildirimler** sayfasında yazan `/cron/tick?key=…` adresini verirsen gecikme yaklaşık 1 dakikaya iner; bu adresi gizli tut. Cron kurmasan da uygulama açıkken yeni mail ve Giden kutusu çalışır; yalnızca kapalıyken bildirim gelmez.

## 8. Sorun giderme

| Belirti | Bakılacak yer |
|---|---|
| 500 hatası | PHP sürümü 8.2+ mı; `storage/logs/app-*.log` ne diyor. |
| Her sayfa 404 | `.htaccess` dosyaları yüklendi mi; mod_rewrite açık mı. |
| `vendor/autoload.php` bulunamadı | "Source code" arşivini indirmişsin; release'teki `bkmail-x.y.z.zip` dosyasını kullan. |
| Sihirbazda IMAP/SMTP bağlanamıyor | Sunucu adı ve port; hosting giden 993/465 portlarına izin veriyor mu; sertifika adı tutuyor mu. |
| "E-posta veya şifre hatalı" | Şifreyi hostingin kendi webmail'inde dene; adresin alan adı izin verilenler arasında mı (`config.php` → `mail.allowed_domains`). |
| Girişten hemen sonra tekrar giriş sayfası | HTTPS ile mi açtın; `storage/sessions` yazılabilir mi. |
| Büyük ek gönderilemiyor | Panelde `upload_max_filesize` ve `post_max_size` değerlerini yükselt. |
| Sihirbazı baştan çalıştırmak istiyorum | `storage/install.lock` dosyasını sil. |

## 9. İsteğe bağlı: FTPS ile dağıtım

Depoyu fork'ladıysan `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_DIR` sırlarını ekleyip **Actions → Deploy (FTPS)** akışını elle çalıştırabilirsin. `config.php` ve `storage/` yüklenmez. İlk kurulumu ZIP ile yap.
