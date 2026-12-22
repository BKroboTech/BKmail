# Git ve sürüm düzeni

**BKroboTech standardı.** Tüm BKroboTech projeleri (BKmail, BKtiroid, BKhealth, BKstok) aynı düzeni izler.
English: [GIT_WORKFLOW.en.md](GIT_WORKFLOW.en.md) · Deutsch: [GIT_WORKFLOW.de.md](GIT_WORKFLOW.de.md)

## Kavramlar

| Kavram | Anlamı |
|---|---|
| **Commit** | Geçmişe eklenen tek bir kayıt. |
| **Branch (dal)** | Ana kodu bozmadan paralel çalışma hattı. |
| **`main`** | Yalnızca **yayınlanmış, kararlı** kod. İçindeki her uç nokta bir sürümdür. |
| **`develop`** | Sıradaki sürümün birleştirildiği hat. Test edilmiş, henüz yayınlanmamış iş. |
| **`feature/…`** | Tek bir sürümün çalışma dalı. Bitince `develop`'a birleşir, sonra silinir. |
| **Tag (etiket)** | Geçmişte belli bir commit'e yapıştırılmış sabit sürüm işareti (`v1.2.0`). |
| **Release** | Tag'in GitHub'daki vitrini: sürüm notu ve indirilebilir paket. |

## Akış

```
feature/vX.Y.Z-ad → develop → main → tag vX.Y.Z → release
   (çalışılır)     (--no-ff)  (--no-ff) (açıklamalı)  (CI üretir)
```

1. `develop`'tan dal aç: `feature/vX.Y.Z-kisa-ad`.
2. Küçük, anlamlı commit'ler at (aşağıdaki biçim).
3. Testler yeşil, `CHANGELOG.md` ve `VERSION` güncel olunca `develop`'a `--no-ff` ile birleştir.
4. Geliştirici onaylayınca `develop` → `main`, yine `--no-ff`.
5. `main` üzerinde açıklamalı tag at ve gönder. Release'i CI üretir.
6. Birleşen `feature/*` dalını sil (yerelde ve GitHub'da). Geçmiş ve tag'ler korunur.

## Dal adları

| Tür | Biçim | Örnek |
|---|---|---|
| Sürüm / özellik | `feature/vX.Y.Z-kisa-ad` | `feature/v1.1.0-push` |
| Belge, bakım | `feature/docs-ad`, `feature/chore-ad` | `feature/docs-git-workflow` |
| Hata düzeltme | `fix/kisa-ad` | `fix/login-redirect` |
| Acil yama | `hotfix/vX.Y.Z-ad` | `hotfix/v1.0.1-session` |

`hotfix/…` doğrudan `main`'den açılır, hem `main`'e hem `develop`'a birleşir.
Dal adları küçük harf, kısa çizgiyle, İngilizcedir.

## Commit biçimi

[Conventional Commits](https://www.conventionalcommits.org/): `tür(alan): özet`

- Türler: `feat`, `fix`, `docs`, `test`, `refactor`, `perf`, `ci`, `build`, `chore`.
- Özet emir kipinde, küçük harfle, noktasız; commit mesajı İngilizce.
- Sürüm commit'i: `chore(release): vX.Y.Z` (yalnızca `VERSION` + `CHANGELOG.md`).
- Birleştirme mesajı: `Merge feature/vX.Y.Z-ad: vX.Y.Z kısa özet`.
- Yazar e-postası her zaman GitHub `noreply` adresidir.

## Sürüm numarası

[Semantik Sürümleme](https://semver.org/lang/tr/): `MAJOR.MINOR.PATCH`

- Hata düzeltmesi → PATCH (`1.0.1`)
- Geriye uyumlu yeni özellik → MINOR (`1.1.0`)
- Geriye uyumsuz değişiklik → MAJOR (`2.0.0`)

Sürüm **tek yerde** tutulur: kökteki `VERSION` dosyası. Depo iskeleti `v0.0.0` ile başlar.
Tag her zaman **açıklamalı** olur: `git tag -a vX.Y.Z -m "vX.Y.Z - özet"`.

## Sürüm kontrol listesi

- [ ] Testler ve statik analiz yeşil, CI yeşil.
- [ ] `CHANGELOG.md` ve `VERSION` güncel.
- [ ] Kişisel bilgi taraması temiz (aşağıya bakın).
- [ ] Geliştirici özeti ve elle test adımları paylaşıldı, **onay alındı**.
- [ ] `develop` → `main` (`--no-ff`), açıklamalı tag, push.
- [ ] CI release'i üretti: paket (`.zip`) ve `.sha256` ekli.
- [ ] GitHub Releases'te yalnızca bu sürüm kaldı (eskiler silindi, tag'ler duruyor).
- [ ] Birleşen `feature/*` dalı silindi.

## Release notu şablonu

Release metni `CHANGELOG.md`'deki ilgili bölümden üretilir. Başlık: `<Proje> vX.Y.Z`.

```markdown
## Öne çıkanlar
- Tek cümlelik, kullanıcıya dönük 2–4 madde.

## Eklendi / Değişti / Düzeltildi / Güvenlik
(Keep a Changelog başlıkları; yalnızca dolu olanlar)

## Kurulum
- Yeni kurulum: `bkmail-X.Y.Z.zip` indir, `docs/INSTALL.md`'yi izle.
- Güncelleme: dosyaları yükle; veritabanı kendiliğinden güncellenir.
- Doğrulama: `sha256sum -c bkmail-X.Y.Z.zip.sha256`

## Bilinen sınırlar
- Varsa; yoksa bu başlık yazılmaz.
```

## Her depoda bulunması gerekenler

`README.md` (tek dosya, TR/EN/DE bölümleri), `LICENSE`, `SECURITY.md`, `CHANGELOG.md` (Keep a Changelog, Türkçe),
`VERSION`, `docs/INSTALL*.md`, `docs/USER_GUIDE*.md` (her biri TR/EN/DE), `.gitignore`, `.gitleaks.toml`,
`.github/workflows/ci.yml` ve `release.yml`.

## Diller

Her proje **Türkçe (varsayılan), İngilizce ve Almanca** yayınlanır: arayüz (`lang/tr.json`, `lang/en.json`,
`lang/de.json`) ve belgeler (`*.md`, `*.en.md`, `*.de.md`). Bir test, tüm dil dosyalarının aynı anahtarlara
sahip olduğunu denetler.

## GitHub vitrini (About)

Her repo GitHub ana sayfasında aynı düzende görünür.

- **Açıklama (description):** tek cümle, İngilizce, en çok 140 karakter. Biçim: `Self-hosted PWA <ne olduğu>: <3–5 özellik>. TR · EN · DE.` Örnek: `Self-hosted PWA webmail for your own domain: IMAP sign-in, compose, search, drafts. TR · EN · DE.`
- Açıklamada proje adı, alan adı, e-posta, URL, emoji ve kişisel bilgi olmaz. Sonu `TR · EN · DE.` ile biter.
- **Konular (topics):** 5–8 adet, küçük harf, tireli. Her projede `self-hosted`, `pwa`, `php` bulunur; ardından alana özgü 2–5 konu (ör. `webmail`, `imap`, `inventory`, `health`).
- **Website alanı boş kalır** (kişisel alan adı yazılmaz).
- Lisans (MIT) ve görünürlük GitHub'ın kendi alanlarından görünür; README'deki rozetlerle çelişmemelidir.
- Açıklama ve konular her ana sürümde (MAJOR) ve özellik değişince gözden geçirilir; `gh repo edit` ile güncellenir.

## Yalnızca son release

GitHub **Releases** sayfasında yalnızca **en son sürüm** durur. Yeni sürüm yayınlanınca eski release'ler silinir
(`gh release delete vX.Y.Z --yes`). **Tag'ler ve git geçmişi silinmez**; `--cleanup-tag` kullanılmaz.
Sürüm kontrol listesinin son adımı budur.

## README şablonu (tüm projelerde aynı)

Tek dosya: `README.md`. TR, EN ve DE içerik aynı dosyada, üç bölümde durur (`## Türkçe`, `## English`, `## Deutsch`); ayrı `README.en.md` / `README.de.md` olmaz.
Örnek: BKtiroid ve BKmail README'si.

**Başlık bloğu (ortalı):** uygulama ikonu (`icon-512.png`, genişlik 160) · proje adı (`h1`) · üç dilli alt başlık · `by BKroboTech` ·
tek cümlelik vaat (TR kalın, EN küçük) · rozetler (sürüm, lisans, PHP, dil) · dil bağlantıları (`#türkçe · #english · #deutsch`) ·
**4 ekran görüntüsü** (2 açık, 2 koyu tema; genişlik 200; dosyalar `docs/screenshots/`) · "uydurma örnek veri" notu.

**Her dil bölümünün sırası (başlıklar aynı):**
1. Giriş: sorun ve çözüm, 2–3 paragraf; sonda kalın "<Proje> bunu çözer."
2. `### Kimler için?`
3. `### Size ne kazandırır?` (emojili maddeler, sonda "gerçek ihtiyaçtan doğdu" notu)
4. `### Özellikler`
5. `### Kurulum` (süre tahmini ile; gereksinimler ve belge bağlantıları)
6. `### Gizlilik`
7. `### Sorumluluk notu`
8. `### Sık sorulanlar`

Dil bölümlerinden sonra sırayla: `İletişim / Contact / Kontakt`, `Geliştirme / Development`, `Geliştirici / Developer`, `Lisans / License`.
Ekran görüntüleri yalnızca uydurma örnek veriyle alınır. Başlık adları: TR "Kimler için? / Size ne kazandırır? / Özellikler / Kurulum / Gizlilik / Sorumluluk notu / Sık sorulanlar".

## README alt bölümleri (tüm projelerde aynı)

README'nin sonu her projede şu üç bölümle biter, başlıklar üç dillidir:

1. `## İletişim / Contact / Kontakt`: başlıksız 2 sütunlu tablo; satırlar: 🐞 Hata ve öneri → GitHub Issues,
   🔐 Güvenlik açığı → `SECURITY.md`, ✉️ Diğer her şey → resmî e-posta adresi. Altında projeye uygun tek satırlık
   üç dilli uyarı (ör. "parola, mail içeriği veya özel bağlantı paylaşmayın").
2. `## Geliştirici / Developer`: `Bahadır KONDUR · <resmî e-posta>`, altında BKroboTech logosu (`<docroot>/assets/brand/bkrobotech-logo.png`,
   `width="64"`) ve `by BKroboTech`.
3. `## Lisans / License`: `[MIT](LICENSE) © <yıl> Bahadır KONDUR / BKroboTech.` (varsa üçüncü taraf lisansı aynı satıra).

## Uygulama ikonu (tüm projelerde aynı)

Kaynak: BKtiroid ikonu. Yazı **yol (path) olarak** çizilir, tek yazı tipi ve tek kalınlıkla: **Poppins ExtraBold**.

- Tuval 512×512, yuvarlatılmış kare (`rx=112`), zemin `#0B72B9`. Simge üstte, yazı altta.
- Yazı: `BK` turuncu `#F7821B`, geri kalanı beyaz `#FFFFFF`. Boyut **87** (büyük harf yüksekliği ≈ 61 px), taban çizgisi **y = 478**, yatayda **ortalı** (x = 256).
- Maskable: aynı grup `translate(256 256) scale(0.8) translate(-256 -256)` ile küçültülür, zemin köşesiz tam kare.
- 192 ve 180 (apple-touch) simgeleri aynı çizimin ölçeklenmiş halidir; yazı ayrıca yeniden boyutlandırılmaz.
- Favicon (`favicon.svg`) yazısızdır, yalnızca simge.
- Yol üretimi: `scripts/dev-icons/glyphs.py` içindeki `path_for(metin, ttf, x, taban, boyut)`.
- İkon değişince manifest'teki ikon adreslerinin `?v=N` değeri artırılır; iPhone'da ana ekran simgesi silinip yeniden eklenir.

## Gizlilik

Depo public olsun ya da olmasın, **herkese açıkmış gibi** çalışılır.

- Depoya **girmez**: gerçek alan adı, sunucu/hosting adı, kişisel e-posta, şifre, anahtar,
  `config/config.php`, `.env`, FTP bilgisi, gerçek kullanıcı verisi, geliştiricinin yerel yolları.
- Örnekler yalnızca `example.com`, `ornek.com` ve uydurma kişilerle yazılır.
- Tek istisna: README ve `SECURITY.md`'de yayınlanan **bir resmî iletişim adresi**.
- `local/` klasörü git'e girmez; içeriği koda, belgeye, CHANGELOG'a ve commit mesajına yazılmaz.
- Yayınlamadan önce tüm geçmiş taranır (dosya adları, commit mesajları, yazar e-postaları).
