# Değişiklik Günlüğü

Bu projedeki tüm önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/) esas alınır ve proje
[Semantik Sürümleme](https://semver.org/lang/tr/) kullanır.

## [Yayınlanmamış]

## [1.10.1] - 2026-12-22

### Düzeltildi
- 1024px üstündeki sol sütunda **Takvim** bağlantısı, klasör listesi yüklenince kayboluyordu.

## [1.10.0] - 2026-12-22

### Eklendi
- iCloud Takvim ile iki yönlü eşitleme (CalDAV). Ayarlar → Takvim hesapları: Apple hesabı e-postası ve uygulamaya özel şifre; Google ile aynı takvim seçimi, "Şimdi eşitle" ve "Bağlantıyı kes" (SPEC 9I).
- Kurulum rehberi: `docs/ICLOUD_CALENDAR.md` (TR/EN/DE).

### Değiştirildi
- Yeni veritabanı tabloları (`010_icloud`); mevcut tablolar değişmedi.

## [1.9.0] - 2026-12-22

### Eklendi
- Takvim ekranı: ay görünümü, günün etkinlikleri, ekleme, düzenleme ve onaylı silme; tekrarlayan etkinlikler salt okunur (SPEC 9I).
- Google Takvim ile iki yönlü eşitleme (OAuth; yalnızca takvim listesi ve etkinlik izinleri). Ayarlar → Takvim hesapları: takvim seçimi, "Şimdi eşitle", son eşitleme, "Bağlantıyı kes".
- Maildeki davet kartında "Takvime ekle".
- Kurulum rehberi: `docs/GOOGLE_CALENDAR.md` (TR/EN/DE).

### Değiştirildi
- Alt menü: Gelen / Klasörler / + / Yıldızlı / Takvim. Ayarlar üst çubuktan açılır. Sol sütuna Takvim bağlantısı eklendi.
- Yeni veritabanı tabloları (`009_calendar`); mevcut tablolar değişmedi.

## [1.8.0] - 2026-12-22

### Eklendi
- Telefonda Gelen kutusu, Yıldızlı ve Klasörler için BKtiroid düzeninde ortak üst çubuk: dil seçici, Otomatik/Açık/Koyu tema düğmeleri, yenile (Klasörler'de Düzenle) ve "Ayarlar" düğmesi (SPEC 9H).

### Değiştirildi
- Telefonda tüm sayfalar aynı yükseklikten başlar (güvenli alan + 28 px).

## [1.7.4] - 2026-12-22

### Değiştirildi
- README tek dosyada, BKtiroid düzeninde yeniden yazıldı: başlık bloğu, 2 açık + 2 koyu tema ekran görüntüsü; her dilde Kimler için? / Size ne kazandırır? / Özellikler / Kurulum / Gizlilik / Sorumluluk notu / Sık sorulanlar.
- `README.en.md` ve `README.de.md` kaldırıldı (içerik `README.md` içinde).
- `docs/GIT_WORKFLOW*`: README şablonu standardı eklendi.

## [1.7.3] - 2026-12-22

### Değiştirildi
- Uygulama ikonlarındaki yazı BKtiroid ile birebir aynı yapıldı: tek yazı tipi ve kalınlık (Poppins ExtraBold, yol olarak), aynı boyut, taban çizgisi ve ortalama. Manifest ikon adresleri `?v=3`.
- README'lerin sonu ortak standarda getirildi: üç dilli İletişim tablosu, Geliştirici (BKroboTech logosu), Lisans.
- `docs/GIT_WORKFLOW*`: «yalnızca son release», README alt bölümleri ve uygulama ikonu standartları eklendi.

## [1.7.2] - 2026-12-22

İkon yenilemesi.

### Düzeltildi
- Manifest'teki ikon adreslerine sürüm eklendi (`?v=2`); kurulu uygulamalar (Windows, Android) yeni ikonu hemen algılar. iPhone Ana Ekran ikonu bir kez kaldırılıp yeniden eklenmelidir.

## [1.7.1] - 2026-12-22

Küçük görsel düzeltme.

### Değiştirildi
- Uygulama ikonlarındaki **BKmail** yazısı BKtiroid ikonundaki ölçü ve hizaya getirildi (yazı boyu, alt çizgi, ortalama); 512, 192, maskable ve Apple ikonları.

## [1.7.0] - 2026-12-22

Güvenilir cihazlar.

### Değiştirildi
- "Beni hatırla" artık **Güvenilir cihaz**: süre her kullanımda yeniden 30 gün olur (kayan süre); 30 gün hiç kullanılmayan cihaz düşer. Kutu yine varsayılan kapalı; girişte uyarı notu eklendi.
- Ayarlar → Açık oturumlar'daki liste **Güvenilir cihazlar** oldu: eklenme, son kullanım ve düşme zamanı görünür.

### Eklendi
- Güvenilir cihaza ad verme (`008_device_name.sql`).
- Yeni güvenilir cihaz eklenince "Son girişler"e kayıt düşer.

## [1.6.2] - 2026-12-20

Küçük iyileştirme.

### Eklendi
- *Hesap ekle* sayfasındaki şifre alanına da giriş ekranındaki gibi göster/gizle düğmesi; ortak `password-toggle.js` modülü.

## [1.6.1] - 2026-12-20

Küçük düzeltme.

### Düzeltildi
- *Çöp kutusunu / Spam'i boşalt* düğmesinin yazısı görünmüyordu (arka plan ve yazı aynı kırmızıydı); artık açık kırmızı zeminde okunur ve içeriği kadar geniş.

## [1.6.0] - 2026-12-20

Çoklu hesap.

### Eklendi
- **Çoklu hesap:** aynı oturumda en çok 5 posta kutusu; Ayarlar → *Hesap ekle* ve *… hesabına geç*. Şifreler tek oturum anahtarıyla şifrelenir. Eklenen hesap oturum boyunca açık kalır; *Çıkış yap* yalnızca etkin hesabı kapatır.

### Değiştirildi
- Önceki sürümdeki "çoklu hesap yoktur" notu kalktı.

## [1.5.0] - 2026-12-20

Üst düzey özellikler.

### Eklendi
- **Konuşma görünümü:** okurken aynı konudaki mailler (Gelen + Gönderilen); listede sayı rozeti.
- **Zamanlı gönderim:** yazma ekranında *Zamanla* (1 dakika – 30 gün); Giden kutusunda bekler.
- **Otomatik yanıt:** Ayarlar → Otomatik yanıt; tarih aralığı, konu, metin; gönderen başına 7 günde bir; liste/toplu/otomatik/noreply maillere gitmez. Arka plan işi gerekir.
- **Etiketler:** renkli, en çok 20; IMAP anahtar kelimesi olarak saklanır; listede süzülür, toplu atanır/kaldırılır.
- **Kişiler:** adres defteri (en çok 500); yazma ekranı önerilerine karışır.
- **Ertele:** 1 saat – 1 hafta; "Snoozed" klasörü, vakti gelince okunmamış olarak Gelen kutusuna döner.
- **Ek ZIP:** *Tümünü indir*. **Takvim daveti:** .ics etkinlik kartı. **Göndericiyi ara**, **.eml indir**.
- Veritabanı: `007_power`.

### Değiştirildi
- Çoklu hesap bu sürümde **yoktur**: oturum yapısının yeniden tasarımını gerektirir, sonraya kaldı.
- Konuşma rozeti yalnızca görünen sayfadaki iletileri sayar.

## [1.4.0] - 2026-12-20

Arşiv, engelleme, süzgeçler ve şablonlar.

### Eklendi
- **Arşivle:** liste seçim çubuğunda ve okuma ekranının menüsünde; arşiv klasörü yoksa "Archive" oluşturulur. 6 saniyelik Geri al desteklenir.
- **Göndericiyi engelle:** okuma ekranında; en başa "gönderen eşittir … → Spam" kuralı (sonrakileri durdurur) eklenir ve ileti Spam'e taşınır. Kural Ayarlar → Kurallar'da görünür ve silinebilir.
- **Süzgeçler:** liste başında Tümü / Okunmamış / Yıldızlı / Ekli; "tümünü seç" süzgece göre çalışır.
- **Şablonlar:** Ayarlar → Şablonlar (en çok 30); yazma ekranında "Şablon ekle".
- Veritabanı: `006_templates`.

### Düzeltildi
- Kurallar ekranının eksik biçimleri eklendi.

## [1.3.0] - 2026-12-20

Kurallar.

### Eklendi
- **Kurallar** (Ayarlar → Kurallar): Gönderen, Alıcı, Cc, Konu ve "Eki var" koşulları; içerir, içermez, eşittir, ile başlar, ile biter işleçleri; "hepsi" ya da "biri" geçerli. İşlemler: klasöre taşı, okundu yap, yıldızla, çöp kutusuna at; "sonra kural çalıştırma" işareti.
- Kuralları ekleme, düzenleme, sıralama, açma/kapama ve silme; kural başına **Mevcut iletilere uygula** (en yeni 2000 ileti).
- Yeni gelen mail otomatik işlenir: açık sayfa, hosting cron'u ya da dış zamanlayıcı (arka plan erişimi açıksa) çalıştırır. Kuraldan önce gelen iletilere dokunulmaz.
- Veritabanı: `005_rules` (`rules`, `rule_state`). Liste özetine Alıcı ve Cc başlıkları eklendi.

### Güvenlik
- Kurallar posta kutusuna aittir; başkasının kuralı görülemez, değiştirilemez. Kural girdileri doğrulanır (alan/işleç beyaz listesi, uzunluk sınırları, hedef klasör kontrolü).

## [1.2.0] - 2026-12-20

Arka plan altyapısı: bildirimler ve geri alınabilir gönderim.

### Eklendi
- **Bildirimler (Web Push):** yeni mail geldiğinde cihaza bildirim; ek kütüphane yok, RFC 8291 şifreleme ve RFC 8292 VAPID imzası `openssl` ile (RFC örnek vektörüyle test edilir). Cihaz ekleme/kaldırma, test bildirimi, gizlilik kipi ("Yeni mail" göster), üçten fazla mailde tek özet bildirim.
- **Arka planda kontrol:** kullanıcının açık izniyle posta şifresi uygulama anahtarıyla şifrelenip saklanır; izin kapatılınca silinir, üç başarısız girişte kendiliğinden kapanır.
- `cron/check-mail.php` (hosting cron'u) ve isteğe bağlı `/cron/tick?key=…` (dış zamanlayıcı, en çok 45 sn'de bir, kilitli, anahtarsız 404).
- **Giden kutusu ve geri alma:** Göndermeyi geri alma süresi (yok, 5 sn, 10 sn, 30 sn, 1 dk, 5 dk). 5 sn'den uzunsa mail şifreli olarak bekler; **Geri al** taslağa çevirir, **Şimdi gönder** hemen yollar. Zamanı gelince açık sayfa ya da arka plan işi gönderir; Gönderilmiş'e kopya, cevaplandı işareti ve taslak temizliği yapılır.
- Ayarlar'da Bildirimler sayfası ve Göndermeyi geri alma satırı; gelen kutusunda bekleyen mail kartı.
- Veritabanı: `004_background` (`push_subscriptions`, `push_accounts`, `outbox`, `user_prefs.undo_delay`, `push_privacy`).

### Güvenlik
- Push uç noktaları yalnızca bilinen push servislerine (https) izin verir; sunucu rastgele adrese istek atmaz.
- Giden kutusu içeriği ve arka plan şifresi `Crypto` ile şifrelenir; gönderildikten sonra içerik silinir.

### Bilinen sınırlar
- Hosting cron'u en sık 15 dakikada çalışıyorsa kapalı uygulamada bildirim o kadar gecikebilir; dış zamanlayıcıyla ~1 dakika.
- iPhone'da bildirim için uygulama Ana Ekrana eklenmiş olmalı (iOS 16.4+).

## [1.1.0] - 2026-12-20

Düzenleme paketi: toplu seçim, boşaltma, klasör yönetimi ve geri alma.

### Eklendi
- Çöp ve Spam klasörlerinde onaylı **Boşalt** düğmesi (yalnızca bu iki klasörde, gelen kutusu boşaltılamaz).
- Seçim çubuğunda **Tümünü seç**; çok sayfalı klasörlerde "Klasördeki tüm iletileri seç" (en çok 5000).
- Arama sonuçlarında seçim ve toplu işlem (birden çok klasörden).
- **Klasörler** ekranında düzenleme kipi: yeni klasör (isteğe bağlı üst klasör), yeniden adlandırma, onaylı silme; sistem klasörleri korunur, ad kuralları sunucuda denetlenir.
- Sil, taşı ve spam işlemlerinde 6 saniyelik **Geri al** (kalıcı silme geri alınamaz).

### Değişti
- Toplu işlem çubuğu listelerle aramada ortak bir parçadan çiziliyor.
- Kaydırma hareketi yalnızca klasör listelerinde çalışıyor (arama sonuçlarında seçim kullanılır).

## [1.0.1] - 2026-12-20

Almanca dil desteği, belgeler ve ortak BKroboTech git düzeni.

### Eklendi
- Arayüz Almancası (`lang/de.json`); kurulum sihirbazında, girişte ve ayarlarda dil seçiciye DE eklendi.
- Almanca belgeler: `README.de.md`, `docs/INSTALL.de.md`, `docs/USER_GUIDE.de.md`, `docs/GIT_WORKFLOW.de.md`.
- `SECURITY.md` (TR / EN / DE): güvenlik açığı bildirimi için tek resmî iletişim adresi.
- `docs/GIT_WORKFLOW.md` (+ `.en.md`, `.de.md`): dal adları, commit biçimi, release notu şablonu, sürüm kontrol listesi.

### Değişti
- Dil dosyası testleri tüm diller için aynı anahtarları ve yer tutucuları denetliyor.
- Dosya boyutlarında ondalık ayırıcı Almanca için virgül.
- SPEC §17: tek resmî iletişim adresi, gizlilik kuralının bilinçli istisnasıdır.

## [1.0.0] - 2026-12-16

İlk kararlı sürüm.

### Eklendi
- Kurulum ZIP'i (`vendor/` dahil) ve her `v*` etiketinde GitHub Release (SHA-256 dosyasıyla).
- CI'da paket testi: ZIP açılır, sihirbazla kurulur, giriş yapılır.
- İsteğe bağlı, elle çalıştırılan FTPS dağıtım akışı.
- Kurulum rehberi ve kullanım kılavuzu (TR / EN), README (TR / EN), örnek veriyle ekran görüntüleri.

## [0.9.0] - 2026-12-16

### Eklendi
- Ana ekrana eklenebilen uygulama (PWA): manifest, logodan üretilen ikonlar, iOS meta etiketleri.
- Service worker: yalnızca uygulama dosyalarını ve çevrimdışı sayfasını önbelleğe alır; mail içeriği saklanmaz. Bağlantı yokken "Bağlantı yok" ekranı.
- Tek tuşlu klavye kısayolları kapatılabilir (kısayol penceresi; masaüstünde Ayarlar'dan açılır).
- Apache'de CSS, JS ve SVG için gzip sıkıştırması.

### Düzeltildi
- Koyu temada okunmamış sayısı rozetleri ve hata / çıkış metinleri WCAG AA kontrastına getirildi.

### Güvenlik
- Kontrol karakteri içeren yönlendirme hedefleri reddedilir (CR/LF ile dış siteye yönlendirme açığı kapatıldı).
- `X-Powered-By` başlığı gönderilmez.

## [0.8.0] - 2026-12-16

### Eklendi
- **Ayarlar ekranı:** sayfa başına mail (25 / 50 / 100), oturum zaman aşımı (15 / 30 / 60 dk), imza,
  dış resimleri gösterilen gönderenler listesi, Hakkında (sürüm).
- **Açık oturumlar:** hatırlanan cihazlar tek tek kaldırılır, "Tüm oturumları kapat" bütün
  cihazlardaki oturumları sonlandırır; son 10 giriş olayı listelenir.
- **Masaüstü düzeni:** 1024 px ve üstünde klasörler | mail listesi | okuma alanı. Okunmamış sayıları,
  sunucu bildiriyorsa kota; sütun genişlikleri ayarlanır ve tarayıcıda hatırlanır.
- **Klavye kısayolları:** `c` yeni mail, `r` cevapla, `a` tümünü cevapla, `f` ilet, `e` / `Del` sil,
  `j` / `k` sonraki / önceki, `/` ara, `?` kısayol listesi.
- Migration `003_session_settings.sql` (güncellemede kendiliğinden uygulanır).
- Testler: ayarlar, cihaz kaldırma, tüm oturumları kapatma, zaman aşımı, masaüstü uç noktaları.

## [0.7.0] - 2026-12-16

### Eklendi
- **Taslaklar:** yazılan mail 30 saniyede bir, sekme gizlenince ve sayfadan çıkarken Taslaklar
  klasörüne kaydedilir; JavaScript yoksa "Taslak kaydet" düğmesiyle. Taslağı açınca alıcılar, metin,
  ekler ve cevap / iletme bağlamı kaldığı yerden gelir. Başka bir programda yazılmış taslaklar da
  açılır. Gönderilince taslak silinir; "Taslağı sil" ile elle de silinebilir.
- **Arama:** liste ekranlarında arama alanı; gönderen, konu, içerik, tarih aralığı ve "yalnızca ekli
  olanlar" filtreleri; bu klasörde ya da tüm klasörlerde (IMAP `SEARCH`, Türkçe karakterlerle).
  Arama metni sunucuya literal olarak gönderilir; hiçbir sonuç saklanmaz.
- Testler: taslak kaydı, yeniden açma, ekler, silme, arama ekranı; CI'da Dovecot'a karşı taslak
  sürümleri ve `SEARCH`.

## [0.6.0] - 2026-12-16

### Eklendi
- **Mail yazma ve gönderme:** yeni mail, Cevapla, Tümünü cevapla, İlet; Kime / Bilgi / Gizli alanları,
  adres doğrulama (en fazla 100 alıcı). Gönderim oturumdaki hesapla SMTP üzerinden yapılır, kopyası
  Giden klasörüne kaydedilir.
- **Zengin metin düzenleyici:** kalın, italik, altı çizili, liste, bağlantı, alıntı; gövde sunucuda
  temizlenir ve düz metin alternatifiyle gönderilir. JavaScript yoksa düz metin kutusu.
- Alıntılı cevap (`In-Reply-To` / `References`, orijinal mail "cevaplandı" işaretlenir) ve ekleri
  seçilebilir iletme.
- **Ekler:** dosya seçici ve sürükle-bırak, yükleme ilerleme çubuğu, sunucu boyut sınırı uyarısı;
  dosya türü içerikten belirlenir, geçici dosyalar istek sonunda silinir.
- **Geri al:** Gönder'e bastıktan sonra 5 saniye içinde gönderimden vazgeçilebilir.
- Alıcı önerileri Giden klasöründen okunur, hiçbir yerde saklanmaz.
- **İmza:** Ayarlar'da düzenlenir, yeni mail ve cevaplara eklenir.
- Testler: yazma ekranı, başlık enjeksiyonu, gövde temizliği, yüklemeler; CI'da Dovecot'a karşı
  `APPEND` ve Mailpit'e karşı gerçek SMTP gönderimi.

### Güvenlik
- `symfony/http-foundation` 7.4.27'ye yükseltildi (yayınlanan güvenlik uyarıları).

## [0.5.0] - 2026-12-12

### Eklendi
- **Mail okuma ekranı:** gönderen (ad ve adres), alıcılar, Bilgi (CC), tarih, konu; açılan mail
  okundu işaretlenir.
- MIME ve karakter seti çözme: `multipart/alternative`, `related`, `mixed`, ekli mail; UTF-8,
  ISO-8859-9, windows-1254; RFC 2231 / 2047 dosya adları (Türkçe karakterler doğru).
- **Güvenli HTML gösterimi:** HTMLPurifier ile temizlik (script, form, iframe, olay öznitelikleri,
  `javascript:` bağlantıları, `<style>` blokları silinir); gövde kendi sıkı CSP'si olan, script
  izni olmayan sandbox'lı bir iframe'de açılır. Bağlantılar yeni sekmede, `noopener noreferrer`.
- **Dış resimler varsayılan olarak engelli:** "Göster" (bu mail) ve "Bu göndericiden hep göster".
  Gömülü (`cid:`) resimler mailin içinden gösterilir.
- HTML / Düz metin geçişi; düz metindeki web bağlantıları tıklanabilir.
- **Ekler:** ad, boyut, tür; güvenli indirme (dosya adı temizlenir); resim ve PDF için önizleme.
- Yıldız, Sil, Taşı, Spam / Spam değil, Okunmadı işaretle, **Kaynağı göster**, **Yazdır**.
- Cevapla / Tümü / İlet düğmeleri (yazma ekranı v0.6.0'da).
- Testler: bilinen XSS örnekleri listesi (31 örnek), MIME/charset çözme, okuma ekranı ve güvenlik
  başlıkları; CI'da Dovecot'a karşı ham mail okuma.

### Değişti
- Mail gövdesi `srcdoc` yerine ayrı bir adresten iframe'e yüklenir (SPEC 1.7): `srcdoc` ana sayfanın
  sıkı CSP'sini miras aldığı için mailin satır içi stilleri çalışmıyordu.

## [0.4.0] - 2026-12-12

### Eklendi
- **Gelen kutusu:** gerçek IMAP listesi; gruplar (Bugün, Dün, Bu hafta, Daha eski) ve her grupta
  "okunmamış / toplam". Satırda gönderen, konu, önizleme, tarih, yıldız, ek ikonu, okunmamış işareti.
- Turuncu özet kartı: okunmamış sayısı, son kontrol saati, en son okunmamış mail, "Okunmamışlar"
  filtresi ve "Tümü okundu".
- **Klasörler** ekranı: özel klasörler (Gelen, Taslaklar, Giden, Arşiv, Spam, Çöp) önce, sonra kullanıcı
  klasörleri; okunmamış sayıları; alt klasörler girintili; Türkçe klasör adları (IMAP UTF-7) doğru görünür.
- **Yıldızlı** sekmesi: Gelen kutusundaki yıldızlı mailler.
- Toplu işlemler: okundu, okunmadı, yıldız, taşı, spam / spam değil, sil. Sil Çöp'e taşır; Çöp'te
  onay sorup kalıcı siler. JavaScript olmadan da çalışır.
- Telefonda kaydırma: sola kaydır = sil, sağa = okundu/okunmadı; uzun basınca seçim modu.
- Sonsuz kaydırma (sayfa başına 50 mail; JavaScript yoksa "Daha fazla göster"), açıkken her
  60 saniyede yeni mail kontrolü.
- Posta sunucusuna ulaşılamazsa hata ekranı; şifre artık geçersizse oturum kapanır ve bilgi verilir.
- Testler: başlık/karakter seti çözme (UTF-8, ISO-8859-9, windows-1254), önizleme, klasör rolleri,
  tarih biçimleri, ekranlar ve işlemler; CI'da **Dovecot 2.4** sunucusuna karşı gerçek IMAP testleri
  (300 maillik klasörde ilk 50 mail 1,5 saniyenin altında).

### Düzeltildi
- "Oturumu açık tut" ile geri dönülen ilk istekte posta kutusu açılamayıp oturumun kapanması.

## [0.3.0] - 2026-12-12

### Eklendi
- Poppins yazı tipi kendi sunucumuzda (400–800, latin + latin-ext, OFL lisansıyla); Google Fonts yok.
- Uygulama kabuğu (onaylı taslaklara göre): logolu üst başlık, kare ikon düğmesi, yüzen alt menü
  (Gelen · Klasörler · + · Yıldızlı · Ayarlar) ve ortasında turuncu "Yeni mail" düğmesi.
- Gelen kutusu çerçevesi: başlık ve dile göre tarih ("Cumartesi, 12 Aralık"); mail listesi v0.4.0 ile.
- Ayarlar ekranı, Görünüm bölümü: tema (Otomatik / Açık / Koyu) ve dil (Türkçe / English) seçimi,
  Çıkış yap. Diğer ayarlar v0.8.0 ile.
- Tema ve dil tercihi posta kutusuna bağlı olarak `user_prefs` tablosuna kaydedilir; başka cihazda
  da geçerlidir. Giriş ekranında tema düğmesi (çerezle hatırlanır).
- Klasörler, Yıldızlı ve Yeni mail için "yakında" sayfaları.
- Bileşenler: ikon düğmesi, liste kartı, panel, segment seçici, anahtar (switch), çip, avatar,
  turuncu özet kartı, boş durum.
- Testler: tasarım kuralları (bileşen CSS'inde renk kodu yok, her değişken `tokens.css`'te
  tanımlı, iki koyu tema bloğu aynı, satır içi stil/script yok, harici kaynak yok, yazı tipi
  dosyaları yerinde), tema ve dil tercihleri, kabuk ve alt menü.

### Değişti
- Tüm sayfalar seçilen temayı `<html data-theme>` ile uygular; tarayıcı tema rengi temaya uyar.

## [0.2.0] - 2026-12-12

### Eklendi
- Giriş ekranı (`/login`, onaylı taslağa göre): TR/EN seçici, logo, e-posta, şifre (göster/gizle),
  "Bu cihazda oturumu açık tut", bekleme durumu, kilitlenme geri sayımı. Satır içi script/stil yok.
- Giriş mail sunucusunda (IMAP) doğrulanır; yanlış bilgide genel bir hata mesajı gösterilir.
  Yalnızca izin verilen alan adlarındaki adresler sunucuya gönderilir. Sunucuya ulaşılamazsa
  ayrı bir mesaj gösterilir.
- Oturum: mail şifresi sunucu tarafı oturumda yalnızca şifreli durur; anahtarı ayrı bir HttpOnly
  çerezde. Girişte oturum kimliği ve CSRF anahtarı yenilenir. 30 dakika hareketsizlikte oturum kapanır.
- "Oturumu açık tut": cihaz başına 30 günlük, her kullanımda yenilenen token. Veritabanında
  token'ın özeti ve token'dan türetilen anahtarla şifrelenmiş mail şifresi tutulur; cihazda şifre
  saklanmaz. Mail şifresi değişince cihaz unutulur.
- Kaba kuvvet koruması: IP ve e-posta başına 15 dakikada 5 hatalı denemeden sonra 1, 5, 15 dakika
  bekleme (`login_attempts`).
- Denetim kaydı (`audit_log`): başarılı/başarısız giriş, kilitlenme, çıkış, zaman aşımı;
  IP ve tarayıcı bilgisiyle.
- Çıkış (`POST /logout`, CSRF korumalı): oturum, anahtar çerezi ve bu cihazın token'ı silinir.
- Tüm sayfalar giriş ister; giriş yapmayan kullanıcı `/login` sayfasına yönlenir.
- `Crypto` (libsodium secretbox), `SessionManager`, `Authenticator`, `RateLimiter`, `AuditLog`.
- Migration `002_remember_secret`: `remember_tokens.secret` sütunu.
- Testler: şifreleme, oturum, zaman aşımı, kilitlenme süreleri, giriş sayfası ve MySQL üzerinde
  doğru/yanlış şifre, kilitlenme, zaman aşımı, oturumu açık tut ve çıkış senaryoları.

### Değişti
- Çerezler yanıt nesnesi üzerinden gönderilir; HTTPS'te `__Host-` önekli ve Secure (dil çerezi dahil).
- Giriş yapılmış başlangıç sayfası (gelen kutusu v0.4.0 ile gelecek).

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

[Yayınlanmamış]: https://github.com/BKroboTech/BKmail/compare/v0.7.0...HEAD
[0.7.0]: https://github.com/BKroboTech/BKmail/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/BKroboTech/BKmail/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/BKroboTech/BKmail/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/BKroboTech/BKmail/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/BKroboTech/BKmail/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/BKroboTech/BKmail/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/BKroboTech/BKmail/compare/v0.0.0...v0.1.0
[0.0.0]: https://github.com/BKroboTech/BKmail/releases/tag/v0.0.0
