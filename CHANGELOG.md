# Değişiklik Günlüğü

Bu projedeki tüm önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/) esas alınır ve proje
[Semantik Sürümleme](https://semver.org/lang/tr/) kullanır.

## [Yayınlanmamış]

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

[Yayınlanmamış]: https://github.com/BKroboTech/BKmail/compare/v0.0.0...HEAD
[0.0.0]: https://github.com/BKroboTech/BKmail/releases/tag/v0.0.0
