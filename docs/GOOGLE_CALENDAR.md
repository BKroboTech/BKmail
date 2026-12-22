# Google Takvim kurulumu

[English](GOOGLE_CALENDAR.en.md) · [Deutsch](GOOGLE_CALENDAR.de.md)

BKmail'in merkezi bir hizmeti yoktur: her kurulum kendi Google Cloud istemcisini kullanır. Google şifren BKmail'e hiç girilmez. Site HTTPS ile açılmalıdır.

1. **Önce deneme takvimi:** Google Takvim'de **BKmail Test** adlı ayrı bir takvim oluştur. İlk denemeyi yalnızca bunda yap.
2. [console.cloud.google.com](https://console.cloud.google.com) adresinde yeni bir proje aç.
3. **APIs & Services → Library**: **Google Calendar API**'yi etkinleştir.
4. **Google Auth Platform (OAuth consent screen)**: uygulama adı ve iletişim adresi gir, kullanıcı türü **External**.
5. **Data access** bölümüne yalnızca şu iki izni ekle:
   `https://www.googleapis.com/auth/calendar.calendarlist.readonly` ve `https://www.googleapis.com/auth/calendar.events`.
6. **Audience → Publish app** ile durumu **In production** yap. "Testing" durumunda bağlantı 7 günde bir düşer.
7. **Clients → Create client → Web application**. **Authorized redirect URIs** alanına BKmail'in ayar ekranında gösterilen adresi aynen yaz: `https://SENIN-ADRESIN/calendar/google/callback`.
8. BKmail'de **Ayarlar → Takvim hesapları**: istemci kimliğini ve gizli anahtarı gir, **Kaydet**, sonra **Google ile bağlan**.
9. Kendi uygulaman doğrulanmadığı için Google bir uyarı gösterir: **Advanced → Go to …** ile devam edip iki izni onayla.
10. "Gösterilecek takvimler"de ilk denemede yalnızca **BKmail Test** seçili kalsın, **Kaydet**.

**Bağlantıyı kes** yalnızca BKmail'deki kopyayı ve erişim bilgisini siler; Google'daki etkinlikler durur. Erişimi Google tarafında da kaldırmak için [myaccount.google.com/permissions](https://myaccount.google.com/permissions).
