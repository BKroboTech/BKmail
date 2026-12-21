# CLAUDE.md — BKmail

**BKmail · by BKroboTech.** Geliştirici: Bahadır KONDUR.
Tek doğruluk kaynağı: **[docs/SPEC.md](docs/SPEC.md)**. Bir konu orada yoksa varsayım yapma, geliştiriciye sor.
Değişiklikler önce SPEC'e işlenir, sonra koda yansıtılır. Onaylı ekranlar: **[docs/design/](docs/design/README.md)**.

## Proje özeti
- Kendi alan adındaki posta kutuları için **self-hosted webmail** (PWA): IMAP ile giriş, okuma, yazma, ekler, arama, taslak (SPEC §1, §8).
- Faz 1 = v0.0.0 → v1.0.0 (temel posta kutusu + belgeler, ardından depo public). Faz 2 = v1.1.0 (iPhone bildirimi). Kapsam dışı: SPEC §16.
- Açık kaynak (MIT); merkezi hizmet yok. Depo şu an private ama **"herkese açıkmış gibi"** çalışılır.
- Diller: TR (varsayılan), EN, DE (arayüz ve belgeler).

## Teknoloji
- Sade **PHP 8.2+**, framework yok; tek giriş `public_html/index.php`. **MySQL/MariaDB**, PDO + hazırlanmış ifadeler, `utf8mb4`.
- Sunucuda üretilen HTML + sade JS (ES modülleri), build adımı yok. webklex/php-imap (ext-imap'siz), PHPMailer, HTMLPurifier, minishlink/web-push (v1.1).
- Hedef: paylaşımlı hosting (DirectAdmin öncelikli) — **SSH/Composer/Node yok**, `vendor/` CI'da kurulup paketlenir. Cron en sık 15 dk varsay.

## Çalışma kuralları
1. Belirsizlikte, geri alınması zor veya kapsamı değiştiren kararlarda **önce sor**. Kapsamı genişletme; fikirleri "öneri" olarak not et.
2. **Küçük, anlamlı commit'ler**, Conventional Commits (`feat(login): …`, `fix(reader): …`).
3. **Kişisel / gizli bilgi yok** (SPEC §17; tek istisna: README ve `SECURITY.md`'deki resmî iletişim adresi): alan adı, gerçek e-posta, hosting firması, sunucu adları, `config/config.php`, `.env`, şifre, FTP bilgisi, gerçek mail içeriği depoya girmez. Örnekler yalnızca `ornek.com` / `example.com` ve uydurma kişilerle.
4. `local/` klasörü git'e girmez. `local/NOTES.md` geliştiricinin kendi kurulumu içindir: okuyabilirsin, içeriğini **asla** koda, belgeye, CHANGELOG'a veya commit mesajına yazma.
5. **Arayüz metinleri yalnızca `lang/*.json`**; kodda düz kullanıcı metni yok.
6. **Renk/ölçü yalnızca `tokens.css` değişkenleriyle** (BKtiroid ile aynı tema). Turuncu üstünde beyaz yazı yok (`--on-accent`).
7. **Harici CDN / analitik / izleme yok**; Poppins ve kütüphaneler yerel.
8. Kod dili: tanımlayıcılar ve yorumlar **İngilizce**.
9. Güvenlik SPEC §6'nın tamamı; her önlemin testi var. Mail HTML'i her zaman temizlenir ve sandbox'ta gösterilir.
10. Her sürüm sonunda: testler yeşil, CHANGELOG + `VERSION` güncel, tag, geliştiriciye özet ve elle test adımları; **onay alınmadan sonraki sürüme geçilmez** (SPEC §14).

## Git ve sürüm
- Uzak depo: `https://github.com/BKroboTech/BKmail.git` (v1.0.0'a kadar private). Dallar: `main`, `develop`, `feature/…`.
- Commit e-postası: GitHub `noreply` adresi (SPEC §17).
- SemVer, **`v0.0.0`'dan başlar**; sürüm tek yerde: `VERSION`. Her sürümde git tag (`v0.x.0`).
- CHANGELOG: Keep a Changelog, Türkçe.
- Dal adları, commit biçimi, release notu şablonu ve sürüm kontrol listesi: **[docs/GIT_WORKFLOW.md](docs/GIT_WORKFLOW.md)** (tüm BKroboTech projeleri için ortak standart). Birleşen `feature/*` dalları silinir. GitHub Releases'te yalnızca son sürüm durur; README alt bölümleri ve ikon biçimi de aynı belgede standarttır.

## Yol haritası (SPEC §14)
v0.0.0 depo + iskelet ✔ · v0.1.0 çekirdek + kurulum sihirbazı ✔ · v0.2.0 güvenlik + giriş ✔ · v0.3.0 tasarım sistemi + tema + dil ✔
· v0.4.0 gelen kutusu ✔ · v0.5.0 mail okuma ✔ · v0.6.0 yazma/gönderme ✔ · v0.7.0 taslak + arama ✔ · v0.8.0 ayarlar + masaüstü ✔
· v0.9.0 PWA, erişilebilirlik, güvenlik denetimi ✔ · v1.0.0 belgeler, release ✔ · **v1.0.1 DE dili, SECURITY, git düzeni, public** · v1.1.0 iPhone bildirimi.
