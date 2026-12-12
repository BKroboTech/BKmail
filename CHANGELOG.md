# Değişiklik Günlüğü

Bu projedeki tüm önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/) esas alınır ve proje
[Semantik Sürümleme](https://semver.org/lang/tr/) kullanır.

## [Yayınlanmamış]

## [0.1.0] - 2026-12-12

### Eklendi
- Çekirdek: tek giriş noktası `public_html/index.php`, yönlendirici (`/mail/{folder}/{uid}` gibi
  parametreli yollar, 404/405), Request/Response, görünüm katmanı ve hata sayfaları (404, 405, 419, 500).
  Hatalar kullanıcıya gösterilmez; günlüğe yazılır.
- Yapılandırma (`config/config.php`, nokta gösterimi), PDO veritabanı katmanı (hazırlanmış ifadeler,
  `utf8mb4`, tablo öneki).
- Migration altyapısı: `database/migrations/NNN_ad.sql`, `{prefix}` yer tutucusu,
  `{prefix}schema_migrations` tablosu; güncellemeden sonra bekleyen migration'lar ilk istekte
  kendiliğinden uygulanır. `001_init`: ayarlar, kullanıcı tercihleri, giriş denemeleri,
  "beni hatırla" anahtarları ve denetim kaydı tabloları.
- Günlük (`storage/logs/`): e-posta adresleri maskelenir (`i***@ornek.com`), veritabanı hata
  iletilerindeki değerler gizlenir.
- Güvenlik temeli: CSRF anahtarı (form alanı veya `X-CSRF-Token`), oturum çerezi (HttpOnly,
  SameSite=Strict, HTTPS'te `__Host-` önekli ve Secure), sıkı CSP ve diğer güvenlik başlıkları.
- `.htaccess` dosyaları: `app/`, `config/`, `storage/`, `vendor/`, `cron/`, `database/` web'den
  erişilemez; web kökünde yalnızca `index.php` çalışır, HTTP → HTTPS yönlendirmesi.
- Kurulum sihirbazı (`/setup/1` … `/setup/6`): gereksinim denetimi, veritabanı bağlantısı ve
  tabloların oluşturulması, IMAP ve SMTP sunucusuna gerçek bir posta kutusuyla deneme girişi,
  izin verilen alan adları, uygulama adı / dil / saat dilimi, özet, `config/config.php` yazımı ve
  kilitleme. Deneme şifresi hiçbir yerde saklanmaz. Kurulumdan sonra `/setup` 404 döner.
- TR / EN arayüz metinleri (`lang/tr.json`, `lang/en.json`), dil seçimi.
- Tasarım belirteçleri (`tokens.css`, BKtiroid ile aynı tema) ve kurulum ekranlarının stilleri.
- Bağımlılıklar: webklex/php-imap (ext-imap gerekmez), PHPMailer.
- Testler: birim testleri (yönlendirici, istek/yanıt, CSRF, başlıklar, günlük maskeleme, migration,
  dil dosyaları, `.htaccess`, sihirbaz akışı) ve MySQL entegrasyon testleri; CI'da MySQL 8 servisi.

### Değişti
- En düşük PHP sürümü her yerde 8.2 (SPEC §11 düzeltildi).

## [0.0.0] - 2026-12-12

### Eklendi
- Depo iskeleti ve klasör yapısı (SPEC §4): `app/`, `config/`, `database/migrations/`, `lang/`,
  `storage/`, `public_html/assets/`, `tests/`.
- `.gitignore` (`local/`, `config/config.php`, `.env`, `storage/*`, `vendor/`), `.gitattributes`
  (LF satır sonları, sürüm paketinden hariç tutmalar).
- `composer.json` (PHP ≥ 8.2, PSR-4 `App\` otomatik yükleme, PHPUnit, PHPStan),
  `phpunit.xml.dist`, `phpstan.neon.dist` (seviye 6).
- `config/config.example.php` — yalnızca yer tutucular.
- Depo hijyeni testi: izlenen dosyalarda izin verilmeyen e-posta adresi, özel anahtar, sır dosyası
  ve `local/hygiene-patterns.txt` ifadeleri aranır.
- CI (`.github/workflows/ci.yml`): composer doğrulama ve güvenlik denetimi, PHP sözdizimi, JSON
  doğrulama, PHPStan, PHPUnit (PHP 8.2 / 8.3 / 8.4), gitleaks gizli bilgi taraması (`.gitleaks.toml`).
- `CLAUDE.md`, `docs/SPEC.md` (teknik şartname), `docs/design/` (onaylı ekran taslakları).
- `README.md` taslağı, MIT `LICENSE`, `VERSION`.

[Yayınlanmamış]: https://github.com/BKroboTech/BKmail/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/BKroboTech/BKmail/compare/v0.0.0...v0.1.0
[0.0.0]: https://github.com/BKroboTech/BKmail/releases/tag/v0.0.0
