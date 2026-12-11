<h1 align="center"><strong>BK</strong>mail</h1>
<p align="center"><strong>Kendi alan adın için webmail</strong> · Self-hosted webmail</p>
<p align="center"><em>by BKroboTech</em></p>

> **Geliştirme aşamasında (v0.0.0).** Henüz kullanıma hazır değildir.

## Ne işe yarar?

BKmail, kendi alan adındaki posta kutuları (ör. `info@ornek.com`) için sıfırdan yazılmış,
kendi sunucuna kurulan bir webmail uygulamasıdır (PWA). Hostinglerin hazır webmail'inin yerine
kullanılır; telefonda ana ekrana eklenip uygulama gibi çalışır.

- Mail şifrenle doğrudan IMAP sunucusuna giriş; ayrı kullanıcı hesabı yok.
- Klasörler, gelen kutusu, mail okuma, yazma / cevap / iletme, ekler.
- Arama ve otomatik kaydedilen taslaklar, imza.
- Zararlı mail HTML'ine karşı temizleme ve sandbox; dış resimler varsayılan olarak engelli.
- Türkçe ve İngilizce. Açık / koyu tema.
- Sonraki sürüm (v1.1): iPhone anlık bildirimi.

Ayrıntılı özellik listesi ve teknik şartname: [docs/SPEC.md](docs/SPEC.md).

## Kendi sunucuna kur (self-hosted)

BKmail merkezi bir hizmet değildir; herkes kendi hostingine kurar.

**Gereksinimler:** PHP ≥ 8.2 (openssl, sodium, mbstring, pdo_mysql, fileinfo, iconv),
MySQL / MariaDB, HTTPS, IMAP + SMTP erişimi olan bir posta kutusu.
SSH, Composer veya Node.js gerekmez — sürüm paketleri `vendor/` ile birlikte gelir.

Kurulum rehberi (`docs/INSTALL.md`) v1.0.0 ile birlikte yayınlanacaktır.

## Gizlilik

- Mailler senin posta sunucunda kalır; BKmail mail içeriğini önbelleğe almaz.
- Harici CDN, analitik veya izleme kodu kullanılmaz; yazı tipleri ve kütüphaneler yereldir.

## Geliştirici

Bahadır KONDUR · *by BKroboTech*

## Lisans

[MIT](LICENSE) © Bahadır KONDUR / BKroboTech
