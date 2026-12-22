# Google-Kalender einrichten

[Türkçe](GOOGLE_CALENDAR.md) · [English](GOOGLE_CALENDAR.en.md)

BKmail hat keinen zentralen Dienst: Jede Installation verwendet ihren eigenen Google-Cloud-Client. Ihr Google-Passwort wird in BKmail nie eingegeben. Die Seite muss über HTTPS erreichbar sein.

1. **Zuerst ein Testkalender:** Legen Sie in Google Kalender einen eigenen Kalender **BKmail Test** an und probieren Sie zuerst nur dort.
2. Erstellen Sie auf [console.cloud.google.com](https://console.cloud.google.com) ein neues Projekt.
3. **APIs & Services → Library**: **Google Calendar API** aktivieren.
4. **Google Auth Platform (OAuth consent screen)**: App-Name und Kontaktadresse eingeben, Nutzertyp **External**.
5. Unter **Data access** nur diese zwei Berechtigungen hinzufügen:
   `https://www.googleapis.com/auth/calendar.calendarlist.readonly` und `https://www.googleapis.com/auth/calendar.events`.
6. **Audience → Publish app**, damit der Status **In production** ist. Bei „Testing“ endet die Verbindung alle 7 Tage.
7. **Clients → Create client → Web application**. Tragen Sie unter **Authorized redirect URIs** genau die Adresse ein, die BKmail in den Einstellungen zeigt: `https://IHRE-ADRESSE/calendar/google/callback`.
8. In BKmail **Einstellungen → Kalenderkonten**: Client-ID und Clientschlüssel eingeben, **Speichern**, dann **Mit Google verbinden**.
9. Google zeigt eine Warnung, weil Ihre eigene App nicht geprüft ist: über **Advanced → Go to …** fortfahren und beide Berechtigungen erlauben.
10. Unter „Angezeigte Kalender“ beim ersten Versuch nur **BKmail Test** ausgewählt lassen, **Speichern**.

**Verbindung trennen** entfernt nur die Kopie und die Zugangsdaten in BKmail; die Termine bei Google bleiben. Den Zugriff auch bei Google entziehen: [myaccount.google.com/permissions](https://myaccount.google.com/permissions).
