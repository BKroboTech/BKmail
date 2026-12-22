# BKmail user guide

[Türkçe](USER_GUIDE.md) · [Deutsch](USER_GUIDE.de.md)

## Signing in
Use your mail address and mail password. **Trusted device** means you are not asked for your password again when the session times out; every use extends it, and a device unused for 30 days drops off. Leave it off on a shared computer. See, name and remove devices under Settings → Sessions. Repeated wrong attempts lock sign-in for a while.

## Add to your phone
- **iPhone:** open BKmail in Safari → Share → **Add to Home Screen**.
- **Android:** open it in Chrome → menu → **Install app**.

## Messages
- On a phone, the top of Inbox, Starred and Folders has the language (TR/EN/DE) and theme (Automatic, Light, Dark) controls, refresh and a **Settings** button.
- The orange card shows the unread count; you can list unread mail or mark everything as read.
- Tap **Select** to act on several messages. On a phone you can also swipe a row.
- Deleted mail goes to Trash. Deleting from Trash is permanent and asks first.
- The selection bar has **Select all**; when a folder spans several pages, "Select all messages in this folder" applies an action to everything at once. Search results can be selected too.
- Trash and Spam have an **Empty** button; after you confirm, it deletes everything in that folder for good.
- After delete, move and spam, **Undo** stays visible for 6 seconds.
- On the **Folders** screen, **Edit** lets you create, rename and delete folders (system folders are protected).
- Remote images are blocked. Show them once or always for a sender; edit that list in Settings.

## Writing
- **+** opens a new message. Reply, Reply all and Forward are below an open message.
- Drafts save themselves while you write; continue from the **Drafts** folder.
- After **Send** you have 5 seconds to undo.
- Write your signature under **Settings → Signature**.

## Search
Type in the box above the list. The search runs on your mail server.

## Calendar
The **Calendar** tab at the bottom (the left column on a computer) shows the month; tap a day to list its events. You can add, edit and, after confirming, delete events; repeating events are read-only. **Add to calendar** on an invitation adds it once. For the iCloud (iPhone) calendar see **[iCloud Calendar setup](ICLOUD_CALENDAR.en.md)**. To connect Google Calendar see **[Google Calendar setup](GOOGLE_CALENDAR.en.md)**. Settings open from the **Settings** button at the top.

## Settings
Theme, language, messages per page, session timeout, signature, image permissions. The sessions screen lets you remove remembered devices, sign out everywhere and review recent sign-ins.

## Notifications and taking mail back
- **Settings → Notifications:** first allow the **Background check** (your password is stored encrypted and deleted whenever you want), then **Turn on notifications on this device**. On an iPhone add the app to the Home Screen first (iOS 16.4+). **Send a test notification** shows it works; for privacy a notification can show only "New mail".
- **Settings → Undo sending:** Off, 5 s (countdown in the compose screen), 10 s, 30 s, 1 min or 5 min. Beyond 5 s the mail waits in the **Outbox**; **Take back** opens it again as a draft, **Send now** sends it at once.

## Archive, blocking, filters, templates
- **Archive:** select a message and tap *Archive*, or use the ⋯ menu while reading. The archive folder is created if missing.
- **Block sender:** in the ⋯ menu of the reader. Their future mail goes to Spam; the rule is listed under Settings → Rules, and deleting it lifts the block.
- **Filters:** the All / Unread / Starred / With attachment buttons above the list.
- **Templates:** save canned replies under Settings → Templates; insert one with *Insert template* while writing.

## Rules
**Settings → Rules** sorts incoming mail for you: pick conditions (sender, recipient, subject, attachment…), then move to a folder, mark as read, star or trash. Rules run in order; a rule marked "do not run further rules" ends the chain. A rule only applies to mail that arrives **after it is saved**; use **Apply to existing mail** for older messages. To run while the app is closed, the background check under Notifications must be on.

## Labels, contacts, snooze, auto-reply, scheduled sending
- **Labels:** define colored labels under Settings → Labels (up to 20); apply them from the list (*Add label*) or the reader's ⋯ menu, and filter with the label buttons above the list. Labels are stored on the IMAP server, so other clients keep them.
- **Contacts:** keep an address book under Settings → Contacts (up to 500); entries appear as recipient suggestions while writing.
- **Snooze:** pick a delay (1 hour – 1 week) in the reader's ⋯ menu. The mail moves to "Snoozed" and returns to the Inbox as unread when due. A message without a Message-ID cannot be snoozed.
- **Auto-reply:** Settings → Auto-reply; date range, subject and text. Each sender gets at most one reply per 7 days; mailing lists, bulk/automatic mail and no-reply addresses get none. It needs the background check and the cron job to work while the app is closed.
- **Schedule:** *Schedule* in the compose screen, from 1 minute to 30 days ahead; the mail waits in the Outbox, where you can take it back or send it now.
- **Conversation:** while reading, mail on the same subject (Inbox + Sent) is listed below; the list shows a count badge. **Attachments:** *Download all* gives one ZIP. **Invitations:** a .ics attachment shows an event card. The ⋯ menu also has *Search sender* and *Download .eml*.

## Several accounts
- **Add account:** Settings → *Add account*; enter the address and password (up to 5 accounts). Switch with *Switch to …* in Settings. An added account stays signed in only for this session. *Sign out* ends only the active account.

## Keyboard shortcuts (desktop)

| Key | Action |
|---|---|
| `c` | New message |
| `r` / `a` / `f` | Reply / Reply all / Forward |
| `e` or `Del` | Delete |
| `j` / `k` | Next / previous message |
| `/` | Search |
| `?` | Shortcut list |

You can turn shortcuts off in **Settings → Keyboard shortcuts**.

## When you are offline
BKmail keeps no mail on the device; without a connection you see an offline screen.
