# iCloud Calendar setup

[Türkçe](ICLOUD_CALENDAR.md) · [Deutsch](ICLOUD_CALENDAR.de.md)

Your normal Apple password is never entered in BKmail; only an **app-specific password** is used.

1. **A test calendar first:** on the iPhone, Calendar → Calendars → Add Calendar, create an iCloud calendar named **BKmail Test**.
2. [account.apple.com](https://account.apple.com) → **Sign-In and Security → App-Specific Passwords** → generate one (two-factor authentication required).
3. In BKmail **Settings → Calendar accounts → iCloud**: your Apple Account e-mail and the `xxxx-xxxx-xxxx-xxxx` password.
4. Under "Calendars to show" keep only **BKmail Test** selected for the first try, **Save**.

Changing your Apple password revokes app-specific passwords; create a new one and reconnect. **Disconnect** removes only the copy in BKmail. Apple does not officially document the calendar (CalDAV) server address; if Apple changes it, the connection will report an error.
