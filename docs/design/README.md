# BKmail onaylı ekran taslakları

Geliştirici tarafından 2026-12-12 tarihinde onaylandı.

| Dosya | Ekran |
|---|---|
| Giris.dc.html | Giriş (telefon) |
| GelenKutusu.dc.html | Gelen kutusu (telefon) |
| Okuma.dc.html | Mail okuma (telefon) |
| Yaz.dc.html | Cevap / yeni mail (telefon) |
| Ayarlar.dc.html | Ayarlar (telefon) |
| Masaustu.dc.html | Masaüstü 3 bölme |

Notlar (Claude Code için):
- Bunlar tasarım referansıdır, doğrudan uygulama kodu değildir. Düzen, boşluklar, renkler, yazı boyutları ve metinler buradan alınır; gerçek kod `public_html/assets/css/tokens.css` + bileşen CSS'leri ve PHP şablonlarıyla yazılır.
- Her dosyanın sonundaki `renderVals()` içinde `L` (açık) ve `D` (koyu) renk tabloları vardır; BKtiroid `tokens.css` ile aynıdır.
- `<x-dc>`, `<sc-for>`, `<sc-if>`, `{{...}}` tasarım aracının söz dizimidir; uygulamada kullanılmaz.
- Ekrandaki alan adı (ornek.com), mailler ve kişiler tamamen uydurma örnektir.
