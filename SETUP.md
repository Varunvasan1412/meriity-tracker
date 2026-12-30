# Putting Meriity Teams on Hostinger

It takes about 20 minutes. Your website, its API and the admin panel are not touched.

## Try it on your computer first (optional)

On Windows, double-click `TRY-LOCALLY.bat` in the `teams` folder. It uses its own small database, so there is nothing to set up, and nothing you type there reaches the live site. Leave the black window open while you work: when a file of the app changes, the trial updates itself within a few seconds, and refreshing the browser shows it. What you added stays. Close the window to stop it. To start again from empty, stop it and delete `local-trial/data`.

## 1. In hPanel

1. **Add the site:** add `teams.meriity.com` as its own website, the same way `demo.meriity.com` was added. You should then have a folder `domains/teams.meriity.com/public_html`.
2. **SSL:** check that a certificate is active for `teams.meriity.com`. Sign-in only works over https.
3. **PHP:** under Advanced → PHP Configuration for this site, choose **PHP 8.3 or newer**. Set `upload_max_filesize` and `post_max_size` to at least **32M**.
4. **Database:** under Databases → MySQL Databases, create a **new** database and user. Keep the name, user and password.
5. **Mailbox for alerts:** under Emails, create one such as `teams@meriity.com` and keep its password. You can skip this and add it later.

## 2. Upload and install

1. In File Manager, upload `meriity-teams.zip` to `domains/teams.meriity.com/`, next to `public_html`, not inside it.
2. If `public_html` has a Hostinger placeholder page, delete that placeholder.
3. Connect over SSH and run:

```bash
cd ~/domains/teams.meriity.com && unzip -oq meriity-teams.zip -d meriity-teams && bash meriity-teams/deploy/install.sh
```

It asks for the database details, your time zone and the mailbox, then prints a **setup key** and a **cron line**.

4. In hPanel → Advanced → Cron Jobs, choose a custom command, paste the cron line and set it to every 5 minutes (`*/5 * * * *`). Recurring tasks, alert emails and the morning email depend on it.

## 3. First sign-in

1. Open `https://teams.meriity.com/setup`, enter the setup key and create the owner account.
2. Turn on **two-step sign-in** under your initials, top right.
3. Switch setup off: in `meriity-teams/.env`, change the line to `TEAMS_SETUP_KEY=`, then run `php artisan config:cache` in `meriity-teams`. (If that says the PHP version is too old, use `/opt/alt/php83/usr/bin/php artisan config:cache`.)
4. **Team → Add someone** for each employee. You get a temporary password to pass on, and they choose their own at first sign-in.
5. **Settings**, under your name, shows what is running. "Scheduled job" should say Running within 5 minutes. Use **Send a test email to me** to check the mailbox.
6. Add a client, then a project. The blueprint suggests one internal test project first, alongside your current spreadsheets.

## 4. Letting clients in

Do this when the team is comfortable with it. No client can sign in until you make an account for them.

1. Open the client and choose **Add someone** under sign-ins. You get a temporary password to pass on.
2. Both kinds of client can send requests, comment and answer approvals. A **client admin** can also add their own colleagues.
3. When the work for a request is finished, its owner gets an alert and marks the request as resolved. The client then sees it as resolved.
4. Clients see their own projects, and only the tasks, comments and files marked client-visible. Internal notes, hours, workload and health scores never show.

To refuse every client account at once, set `TEAMS_CLIENT_PORTAL=false` and run the command under "Changing a setting".

## Updating later

1. In File Manager, upload the new `meriity-teams.zip` to `domains/teams.meriity.com/` and let it replace the old one.
2. Connect over SSH and run the same command:

```bash
cd ~/domains/teams.meriity.com && unzip -oq meriity-teams.zip -d meriity-teams && bash meriity-teams/deploy/install.sh
```

Your settings, database and uploaded files stay. The command first saves a copy of the database in `meriity-teams/storage/app/private/backups` and keeps the last five. It ends with "Updated". While it runs, visitors see a short "back soon" page.

**To go back to the copy:** in hPanel, open phpMyAdmin for this database, choose Import and pick the newest `teams-….sql.gz` (download it in File Manager first). Everything entered after the copy was made is lost, and the older app files are needed too, so ask for help before doing this.

Never delete `meriity-teams/storage` or `meriity-teams/.env`: uploaded files live in the first, and the second holds the key that two-step sign-in needs.

## Changing a setting

Settings and passwords live in `meriity-teams/.env`. After changing one, run this in `meriity-teams`:

```bash
/opt/alt/php83/usr/bin/php artisan config:cache
```

**Email, if you skipped it:** fill in `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS`, and set `MAIL_MAILER=smtp`. Put quotes around a password that has spaces or a `#`. If port 465 doesn't connect, use `MAIL_PORT=587` with `MAIL_SCHEME=smtp`.

## Optional extras

Everything works without these.

- **Claude reads meeting notes.** "Clear your head" has a free built-in reader that understands lines such as "Ethan to fix the menu by Friday". With a key from [platform.claude.com](https://platform.claude.com) in `ANTHROPIC_API_KEY`, Claude reads longer, messier notes. It costs roughly 3 US cents each time. The notes, and the names of your team and projects, are sent to Anthropic, which keeps them for up to 30 days.
- **WhatsApp for urgent alerts.** Sharing a task on WhatsApp yourself is free and already there. Automatic messages need a WhatsApp Business account with Meta, a phone number for it, and an approved "utility" template whose body has two variables. Fill in `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_ID` and `WHATSAPP_TEMPLATE`. Meta charges for each message. Each person then adds their number and turns it on under their name.
- **Google Calendar.** Under your name, copy the calendar address, then in Google Calendar choose Other calendars → From URL. This works only on the live site, and Google can take several hours to show a change.

## Backups

Before relying on it, check in hPanel → Files → Backups that backups cover both this site's files and its database, and try restoring one.
