#!/usr/bin/env bash
# Meriity Teams: installer and updater for Hostinger shared hosting (run over SSH). See SETUP.md.
#
#   cd ~/domains/teams.meriity.com && unzip -oq meriity-teams.zip -d meriity-teams && bash meriity-teams/deploy/install.sh
#
# The first run asks for the database details, creates the tables and prints the setup key. Later runs keep .env, the
# database and every uploaded file. It only writes to meriity-teams/ and to this domain's own public_html/.

set -euo pipefail
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
HOME_DIR="$(dirname "$APP_DIR")"
SITE="$HOME_DIR/public_html"
DOMAIN="$(basename "$HOME_DIR")"
cd "$APP_DIR"
say() { printf '\n\033[1;31m▸\033[0m %s\n' "$*"; }
die() { printf '\n\033[1;31m✗ %s\033[0m\n' "$*" >&2; exit 1; }

# ---- checks, before anything is changed ----
[ "$(basename "$APP_DIR")" = "meriity-teams" ] || die "The folder must be called meriity-teams (this one is $(basename "$APP_DIR"))."
[ -d "$SITE" ] || die "There is no public_html next to meriity-teams. Upload the zip to domains/teams.meriity.com/."
if [ -f "$SITE/index.php" ] && ! grep -q "meriity-teams" "$SITE/index.php"; then
  die "$SITE already has another site in it. Nothing was changed. Check that this is the folder for teams.meriity.com."
fi
if [ -f "$SITE/index.html" ]; then
  die "$SITE has an index.html, so another site may be there. Nothing was changed. If it's only Hostinger's placeholder, delete it and run this again."
fi

PHP="${PHP:-}"
if [ -z "$PHP" ]; then
  PHP=php
  for v in 85 84 83; do
    if [ -x "/opt/alt/php$v/usr/bin/php" ]; then PHP="/opt/alt/php$v/usr/bin/php"; break; fi
  done
fi
"$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || die "PHP 8.3 or newer is needed (found $("$PHP" -r 'echo PHP_VERSION;')). Set it in hPanel → Advanced → PHP Configuration, then run this again."
for ext in pdo_mysql mbstring openssl fileinfo tokenizer ctype dom; do
  "$PHP" -m | grep -qi "^$ext$" || die "PHP's $ext extension is off. Turn it on in hPanel → Advanced → PHP Configuration → PHP extensions."
done
[ -f vendor/autoload.php ] || die "The vendor folder is missing. Use meriity-teams.zip, which includes it."
say "Using PHP $("$PHP" -r 'echo PHP_VERSION;')"

mkdir -p storage/app/private storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
chmod -R u+rwX storage bootstrap/cache
rm -f bootstrap/cache/*.php

# ---- .env, the first time only ----
NEW=0
if [ ! -f .env ]; then
  NEW=1
  say "Database details, from hPanel → Databases → MySQL Databases (use a new database, not the website's)"
  read -r -p "  Database name: " DB_NAME
  read -r -p "  Database user: " DB_USER
  read -r -s -p "  Database password (hidden): " DB_PASS; echo
  read -r -p "  Time zone [Asia/Kolkata]: " ZONE
  say "Email alerts, from hPanel → Emails (press Enter to skip; you can add it later)"
  read -r -p "  Mailbox address, for example teams@meriity.com: " MAIL_USER
  MAIL_PASS=""
  if [ -n "$MAIL_USER" ]; then read -r -s -p "  Mailbox password (hidden): " MAIL_PASS; echo; fi
  KEY="$("$PHP" -r 'echo bin2hex(random_bytes(16));')"
  # Written by PHP, not sed, so special characters in the password are safe.
  DB_NAME="$DB_NAME" DB_USER="$DB_USER" DB_PASS="$DB_PASS" ZONE="${ZONE:-Asia/Kolkata}" KEY="$KEY" DOMAIN="$DOMAIN" MAIL_USER="$MAIL_USER" MAIL_PASS="$MAIL_PASS" "$PHP" -r '
    $zone = getenv("ZONE");
    if (! in_array($zone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) { fwrite(STDERR, "\"$zone\" is not a time zone name. Examples: Australia/Melbourne, Asia/Kolkata\n"); exit(1); }
    $q = fn ($v) => strpos($v, "\x27") === false ? "\x27$v\x27" : "\"" . addcslashes($v, "\"\\$") . "\"";
    $s = file_get_contents(".env.example");
    $mail = getenv("MAIL_USER") !== "" ? ["MAIL_MAILER" => "smtp", "MAIL_USERNAME" => getenv("MAIL_USER"), "MAIL_PASSWORD" => getenv("MAIL_PASS"), "MAIL_FROM_ADDRESS" => getenv("MAIL_USER")] : [];
    foreach ($mail + ["DB_DATABASE" => getenv("DB_NAME"), "DB_USERNAME" => getenv("DB_USER"), "DB_PASSWORD" => getenv("DB_PASS"), "TEAMS_SETUP_KEY" => getenv("KEY"), "TEAMS_TIMEZONE" => $zone, "APP_URL" => "https://" . getenv("DOMAIN"), "APP_KEY" => "base64:" . base64_encode(random_bytes(32))] as $k => $v) {
      $s = preg_replace_callback("/^$k=.*$/m", fn () => "$k=" . $q($v), $s);
    }
    umask(0077);
    file_put_contents(".env", $s);' || die "Nothing was installed. Run this again."
  chmod 600 .env
else
  say "Keeping the existing .env"
fi

"$PHP" artisan package:discover --quiet

# ---- an update: visitors get a short "back soon" page, and the database is copied before anything in it changes ----
if [ "$NEW" = 0 ]; then
  say "Saving a copy of the database first"
  "$PHP" artisan down --retry=30 --quiet
  trap 'printf "\n\033[1;31m✗ The update stopped before it was finished, so the site is showing its \"back soon\" page. Nothing you had was deleted.\033[0m\n  Run the same command again. If it stops again, send the lines above to whoever helps you with the app.\n\n" >&2' ERR
  "$PHP" artisan teams:backup || die "The database could not be copied, so nothing in it was changed. The site shows its \"back soon\" page until the update is finished. Run this again. If it stops again, send the lines above to whoever helps you with the app."
fi

say "Creating or updating the tables"
if ! "$PHP" artisan migrate --force; then
  if [ "$NEW" = 1 ]; then rm -f .env; die "The database step failed. Check the details in hPanel and run this again."; fi
  die "The database step failed. The site shows its \"back soon\" page and your copy of the database is in meriity-teams/storage/app/private/backups. Run this again. If it stops again, send the lines above to whoever helps you with the app."
fi
"$PHP" artisan config:cache --quiet
"$PHP" artisan route:cache --quiet
"$PHP" artisan view:cache --quiet

say "Publishing to $SITE"
for d in css js fonts brand; do mkdir -p "$SITE/$d"; cp -R "public/$d/." "$SITE/$d/"; done
cp public/.htaccess public/robots.txt "$SITE/"
cp deploy/site-index.php "$SITE/index.php"
trap - ERR
[ "$NEW" = 1 ] || "$PHP" artisan up --quiet

if [ "$NEW" = 1 ]; then
  printf '\n\033[1;32m✓ Installed.\033[0m Open https://%s/setup and create the owner account with this setup key:\n\n    %s\n\n' "$DOMAIN" "$KEY"
else
  printf '\n\033[1;32m✓ Updated.\033[0m\n\n'
fi
if [ "$("$PHP" artisan teams:ran 2>/dev/null)" != "yes" ]; then
  printf 'One more step: in hPanel → Advanced → Cron Jobs, add this to run every 5 minutes:\n\n    %s %s/artisan teams:tick\n\n' "$(command -v "$PHP")" "$APP_DIR"
fi
