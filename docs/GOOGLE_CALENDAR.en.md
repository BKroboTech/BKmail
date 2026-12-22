# Google Calendar setup

[Türkçe](GOOGLE_CALENDAR.md) · [Deutsch](GOOGLE_CALENDAR.de.md)

BKmail has no central service: every installation uses its own Google Cloud client. Your Google password is never entered in BKmail. The site must be served over HTTPS.

1. **A test calendar first:** in Google Calendar create a separate calendar named **BKmail Test**. Try everything there first.
2. At [console.cloud.google.com](https://console.cloud.google.com) create a new project.
3. **APIs & Services → Library**: enable the **Google Calendar API**.
4. **Google Auth Platform (OAuth consent screen)**: enter an app name and contact address, user type **External**.
5. Under **Data access** add only these two scopes:
   `https://www.googleapis.com/auth/calendar.calendarlist.readonly` and `https://www.googleapis.com/auth/calendar.events`.
6. **Audience → Publish app** so the status is **In production**. In "Testing" the connection ends every 7 days.
7. **Clients → Create client → Web application**. In **Authorized redirect URIs** enter exactly the address shown on BKmail's settings screen: `https://YOUR-ADDRESS/calendar/google/callback`.
8. In BKmail open **Settings → Calendar accounts**: enter the client ID and secret, **Save**, then **Connect with Google**.
9. Google shows a warning because your own app is not verified: continue with **Advanced → Go to …** and allow both permissions.
10. Under "Calendars to show" keep only **BKmail Test** selected for the first try, **Save**.

**Disconnect** removes only the copy and the access data in BKmail; events at Google stay. To revoke access at Google too, see [myaccount.google.com/permissions](https://myaccount.google.com/permissions).
