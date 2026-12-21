<p align="center"><img src="public_html/assets/icons/icon-192.png" width="96" height="96" alt="BKmail ikonu"></p>
<h1 align="center"><strong>BK</strong>mail</h1>
<p align="center"><strong>Kendi alan adın için webmail</strong><br><em>by BKroboTech</em></p>
<p align="center"><strong>Türkçe</strong> · <a href="README.en.md">English</a> · <a href="README.de.md">Deutsch</a></p>

BKmail, kendi alan adındaki posta kutuları (ör. `info@ornek.com`) için kendi hostingine kurduğun bir
webmail uygulamasıdır. Hostingin hazır webmail'inin yerine kullanılır; telefonda ana ekrana eklenip
uygulama gibi çalışır.

<p align="center">
  <img src="docs/screenshots/inbox.png" width="230" alt="Gelen kutusu">
  <img src="docs/screenshots/message.png" width="230" alt="Mail okuma">
  <img src="docs/screenshots/compose.png" width="230" alt="Yeni mail">
  <img src="docs/screenshots/settings-dark.png" width="230" alt="Ayarlar, koyu tema">
</p>
<p align="center"><img src="docs/screenshots/desktop.png" width="940" alt="Masaüstünde üç sütunlu görünüm"></p>

<p align="center"><em>Görüntülerdeki kişiler ve mailler örnek veridir.</em></p>

## Özellikler

- Mail adresin ve şifrenle doğrudan IMAP sunucusuna giriş; ayrı kullanıcı hesabı yok.
- Klasörler (oluştur, yeniden adlandır, sil), okunmamış sayıları, yıldız, tümünü seç, toplu işlemler, geri al, Çöp/Spam boşalt.
- Arşivle, göndericiyi engelle, süzgeçler (okunmamış / yıldızlı / ekli), hazır cevap şablonları.
- Kurallar: gelen mailleri otomatik taşı, okundu yap, yıldızla, çöpe at.
- Etiketler, kişi defteri, erteleme, otomatik yanıt, zamanlı gönderim, konuşma görünümü, ek ZIP, takvim daveti özeti.
- Bildirimler (Web Push), arka planda kontrol, 5 dakikaya kadar göndermeyi geri alma (Giden kutusu).
- Yazma, cevaplama, iletme, ekler, imza, göndermeyi 5 saniye içinde geri alma.
- Otomatik kaydedilen taslaklar ve arama.
- Masaüstünde üç sütunlu görünüm ve klavye kısayolları.
- PWA: ana ekrana eklenir, açık / koyu tema, Türkçe ve İngilizce.
- Açık cihazları görme, tüm oturumları kapatma, son girişler.

## Kurulum

1. [Son sürümden](https://github.com/BKroboTech/BKmail/releases/latest) `bkmail-x.y.z.zip` dosyasını indir.
2. Hostinginde bir alt alan (ör. `mail.ornek.com`), SSL sertifikası ve boş bir MySQL veritabanı aç.
3. ZIP'i yükleyip aç, alt alanın kök klasörünü `public_html/` yap.
4. `https://mail.ornek.com/setup` adresini aç ve sihirbazı izle.

**Gereksinimler:** PHP ≥ 8.2, MySQL 8 / MariaDB, HTTPS, IMAP + SMTP erişimi.
SSH, Composer, Node.js ve zamanlanmış görev (cron) gerekmez.

## Belgeler

- [Kurulum rehberi](docs/INSTALL.md): DirectAdmin, cPanel, Plesk, güncelleme, sorun giderme
- [Kullanım kılavuzu](docs/USER_GUIDE.md)
- [Değişiklikler](CHANGELOG.md) · [Teknik şartname](docs/SPEC.md) · [Git ve sürüm düzeni](docs/GIT_WORKFLOW.md)
- [Güvenlik açığı bildirimi](SECURITY.md)

## Sık sorulanlar

**Maillerim nerede durur?** Kendi posta sunucunda. BKmail onları IMAP ile okur, kopyasını tutmaz.

**Gmail / Outlook hesabımı ekleyebilir miyim?** Hayır. BKmail, kurulumda tanımladığın tek mail sunucusu ve alan adları içindir.

**Birden fazla kişi kullanabilir mi?** Evet. İzin verilen alan adındaki her posta kutusu kendi adresi ve şifresiyle girer.

**iPhone'a bildirim gelir mi?** Henüz değil; v1.1'de planlanıyor.

## Gizlilik

- Mail içeriği sunucuda veya tarayıcı önbelleğinde saklanmaz.
- Dış resimler (takip pikselleri) sen izin verene kadar yüklenmez.
- Harici CDN, analitik veya izleme kodu yok; yazı tipleri ve kütüphaneler yerel.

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
