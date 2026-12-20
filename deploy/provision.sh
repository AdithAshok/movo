#!/usr/bin/env bash
# MOVO pilot server on a fresh Ubuntu 24.04 VM (Oracle Cloud Always Free Ampere/ARM, or any
# x86_64 VPS as fallback): the MOVO web app (nginx + PHP-FPM 8.3 + MariaDB + scheduler cron),
# Traccar, nightly backups. GitHub Actions deploys the code (deploy/deploy.sh) on each push to main.
#
# Before running: point DNS A records app.<DOMAIN>, gps.<DOMAIN> and track.<DOMAIN> at this VM
# (Cloudflare: "DNS only" until certificates are issued), and open TCP 80/443 in the
# cloud firewall (Oracle: VCN security list ingress rules).
#
# Usage:  sudo DOMAIN=example.in EMAIL=you@example.in DEPLOY_KEY="ssh-ed25519 AAAA... github-actions" bash provision.sh
#   DEPLOY_KEY: the public half of the SSH key GitHub Actions deploys with (can be left out on re-runs).
# Safe to re-run: secrets, databases, the app's .env and the Traccar install are reused if present.
set -euo pipefail

: "${DOMAIN:?set DOMAIN, e.g. DOMAIN=example.in}"
: "${EMAIL:?set EMAIL for Lets Encrypt expiry notices}"
TRACCAR_VERSION=6.17.0
APP_HOST="app.$DOMAIN"      # MOVO
GPS_HOST="gps.$DOMAIN"      # Traccar web UI (admin only, for now)
TRACK_HOST="track.$DOMAIN"  # phones / head unit send OsmAnd positions here over HTTPS
SECRETS=/root/movo-secrets.env
APP_DIR=/var/www/movo       # the repo; deploys rsync into it, and the app is $APP_DIR/backend
PUBLIC_IP=$(curl -4 -fsS --max-time 10 https://ifconfig.me || echo "<this server's public IP>")

[ "$(id -u)" = 0 ] || { echo "Run as root: sudo DOMAIN=... EMAIL=... bash $0"; exit 1; }
export DEBIAN_FRONTEND=noninteractive

echo "== Base packages =="
apt-get update
apt-get -y upgrade
apt-get -y install nginx certbot python3-certbot-nginx unzip curl openssl rclone unattended-upgrades rsync git \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath composer
dpkg-reconfigure -f noninteractive unattended-upgrades

# Small fallback VPS: add swap so Java + MariaDB survive. Oracle ARM has plenty of RAM.
if [ "$(awk '/MemTotal/ {print $2}' /proc/meminfo)" -lt 3000000 ] && ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "== Host firewall =="
# Oracle's Ubuntu images ship iptables rules that REJECT everything except SSH.
if [ -f /etc/iptables/rules.v4 ]; then
  for port in 80 443; do
    iptables -C INPUT -p tcp --dport "$port" -m state --state NEW -j ACCEPT 2>/dev/null \
      || iptables -I INPUT 1 -p tcp --dport "$port" -m state --state NEW -j ACCEPT
  done
  netfilter-persistent save
fi

echo "== Secrets =="
if [ ! -f "$SECRETS" ]; then
  umask 077
  echo "TRACCAR_DB_PASSWORD=$(openssl rand -hex 16)" > "$SECRETS"
  umask 022
fi
grep -q '^MOVO_DB_PASSWORD=' "$SECRETS" || echo "MOVO_DB_PASSWORD=$(openssl rand -hex 16)" >> "$SECRETS"
# shellcheck disable=SC1090
. "$SECRETS"

echo "== MariaDB 11.4 LTS =="
if ! command -v mariadb >/dev/null || ! mariadb --version | grep -q '11\.4'; then
  curl -fsSLo /tmp/mariadb_repo_setup https://r.mariadb.com/downloads/mariadb_repo_setup
  bash /tmp/mariadb_repo_setup --mariadb-server-version=mariadb-11.4
  apt-get update
  apt-get -y install mariadb-server
fi
systemctl enable --now mariadb
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS traccar CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'traccar'@'localhost' IDENTIFIED BY '${TRACCAR_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON traccar.* TO 'traccar'@'localhost';
CREATE DATABASE IF NOT EXISTS movo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'movo'@'localhost' IDENTIFIED BY '${MOVO_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON movo.* TO 'movo'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "== Traccar ${TRACCAR_VERSION} =="
if [ ! -d /opt/traccar ]; then
  case "$(uname -m)" in
    aarch64) pkg=linux-arm ;;   # bundles an aarch64 JRE (checked for 6.17.0)
    x86_64)  pkg=linux-64 ;;
    *) echo "Unsupported CPU $(uname -m)"; exit 1 ;;
  esac
  rm -rf /tmp/traccar && mkdir -p /tmp/traccar
  curl -fsSLo /tmp/traccar/t.zip "https://github.com/traccar/traccar/releases/download/v${TRACCAR_VERSION}/traccar-${pkg}-${TRACCAR_VERSION}.zip"
  (cd /tmp/traccar && unzip -q t.zip && ./traccar.run)
fi

# Only the OsmAnd protocol (phones, head unit) is enabled, bound to localhost behind nginx/TLS.
# When a hardware tracker arrives: add its protocol to protocols.enable and open its port.
cat > /opt/traccar/conf/traccar.xml <<XML
<?xml version='1.0' encoding='UTF-8'?>
<!DOCTYPE properties SYSTEM 'http://java.sun.com/dtd/properties.dtd'>
<properties>
    <entry key='database.driver'>com.mysql.cj.jdbc.Driver</entry>
    <entry key='database.url'>jdbc:mysql://localhost:3306/traccar?zeroDateTimeBehavior=round&amp;serverTimezone=UTC&amp;allowPublicKeyRetrieval=true&amp;useSSL=false&amp;allowMultiQueries=true&amp;autoReconnect=true&amp;useUnicode=yes&amp;characterEncoding=UTF-8&amp;sessionVariables=sql_mode=''</entry>
    <entry key='database.user'>traccar</entry>
    <entry key='database.password'>${TRACCAR_DB_PASSWORD}</entry>
    <entry key='web.address'>127.0.0.1</entry>
    <entry key='web.port'>8082</entry>
    <entry key='protocols.enable'>osmand</entry>
    <entry key='osmand.address'>127.0.0.1</entry>
    <entry key='osmand.port'>5055</entry>
</properties>
XML
chmod 640 /opt/traccar/conf/traccar.xml
systemctl enable traccar
systemctl restart traccar

echo "== MOVO app =="
# The app runs as its own user "movo"; GitHub Actions logs in as it to deploy.
id movo >/dev/null 2>&1 || useradd --create-home --shell /bin/bash movo
if [ -n "${DEPLOY_KEY:-}" ]; then
  install -d -m 700 -o movo -g movo /home/movo/.ssh
  grep -qxF "$DEPLOY_KEY" /home/movo/.ssh/authorized_keys 2>/dev/null || echo "$DEPLOY_KEY" >> /home/movo/.ssh/authorized_keys
  chown movo:movo /home/movo/.ssh/authorized_keys
  chmod 600 /home/movo/.ssh/authorized_keys
fi
install -d -o movo -g movo "$APP_DIR" "$APP_DIR/backend"
for d in storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache; do
  install -d -o movo -g movo "$APP_DIR/backend/$d"
done
# install -d gives only the last folder to movo; the parents (storage, storage/framework, bootstrap) stay root's.
chown -R movo:movo "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap"
chmod 750 "$APP_DIR/backend/storage"   # documents live here; nginx only serves public/

if [ ! -f "$APP_DIR/backend/.env" ]; then
  umask 077
  cat > "$APP_DIR/backend/.env" <<ENV
APP_NAME=MOVO
APP_ENV=production
APP_KEY=base64:$(openssl rand -base64 32)
APP_DEBUG=false
APP_URL=https://${APP_HOST}
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_IN
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=info

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=movo
DB_USERNAME=movo
DB_PASSWORD=${MOVO_DB_PASSWORD}

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_SECURE_COOKIE=true
FILESYSTEM_DISK=local
# Nothing is queued yet; switch to database plus a worker when something is.
QUEUE_CONNECTION=sync
CACHE_STORE=database

# Brevo SMTP (Brevo > SMTP & API). Until MAIL_MAILER=smtp, emails only go to storage/logs.
MAIL_MAILER=log
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS="noreply@${DOMAIN}"
MAIL_FROM_NAME=MOVO

# Sign-up creates an organisation: turn it on only to make the first account, then off again.
MOVO_REGISTRATION=false

# Trip planner: Places API (New) + Routes API, restricted to this server's IP address.
GOOGLE_MAPS_KEY=
ENV
  umask 022
  chown movo:movo "$APP_DIR/backend/.env"
fi

# PHP-FPM pool running as movo. Upload limits allow 5 photos at once (about 60 MB).
cat > /etc/php/8.3/fpm/pool.d/movo.conf <<POOL
[movo]
user = movo
group = movo
listen = /run/php/movo.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
php_admin_value[upload_max_filesize] = 64M
php_admin_value[post_max_size] = 64M
php_admin_value[memory_limit] = 256M
POOL
systemctl enable php8.3-fpm
systemctl restart php8.3-fpm

# Scheduler: reminders (hourly, from 08:00 local), GPS check (every minute), GPS pruning. Idle until the first deploy.
echo "* * * * * movo [ -f $APP_DIR/backend/artisan ] && cd $APP_DIR/backend && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/movo-schedule

# Behind the Cloudflare proxy every request arrives from a Cloudflare address. Hand the app the visitor's IP
# (sign-in throttling and the trip-link and planner rate limits are per IP), trusting only Cloudflare's ranges.
{
  for ip in $(curl -fsS https://www.cloudflare.com/ips-v4) $(curl -fsS https://www.cloudflare.com/ips-v6); do
    echo "set_real_ip_from $ip;"
  done
  echo "real_ip_header CF-Connecting-IP;"
} > /etc/nginx/conf.d/cloudflare-realip.conf

echo "== nginx + TLS =="
cat > /etc/nginx/sites-available/movo-app <<NGINX
server {
    listen 80;
    server_name ${APP_HOST};
    root ${APP_DIR}/backend/public;
    index index.php;
    charset utf-8;
    client_max_body_size 64m;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/movo.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_read_timeout 120s;
    }
    location ~ /\.(?!well-known) {
        deny all;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/movo-app /etc/nginx/sites-enabled/movo-app

cat > /etc/nginx/sites-available/movo-gps <<NGINX
server {
    listen 80;
    server_name ${GPS_HOST};
    location / {
        proxy_pass http://127.0.0.1:8082;
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header Upgrade \$http_upgrade;   # live map websocket (/api/socket)
        proxy_set_header Connection "upgrade";
        proxy_read_timeout 3600s;
    }
}
server {
    listen 80;
    server_name ${TRACK_HOST};
    location / {
        proxy_pass http://127.0.0.1:5055;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/movo-gps /etc/nginx/sites-enabled/movo-gps
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

if ! certbot --nginx --non-interactive --agree-tos --expand -m "$EMAIL" --redirect -d "$APP_HOST" -d "$GPS_HOST" -d "$TRACK_HOST"; then
  echo "!! Certificate failed. Check that all three DNS records point here and ports 80/443 are open, then re-run."
fi

echo "== Nightly backup =="
cat > /usr/local/bin/movo-backup <<'BACKUP'
#!/usr/bin/env bash
# Dumps all MOVO databases and the app's uploaded files (documents, photos, logo); keeps 7 days of
# local copies; copies off-server if the rclone remote "movo-backup" exists (create it with:
# rclone config — a "crypt" remote over Cloudflare R2, so backups are encrypted).
set -euo pipefail
dir=/var/backups/movo; mkdir -p "$dir"; chmod 700 "$dir"
stamp=$(date -u +%Y%m%dT%H%MZ)
# One file per database, without CREATE DATABASE/USE, so a dump loads into any database name.
for db in movo traccar; do
  mariadb-dump --single-transaction --routines "$db" | gzip > "$dir/$db-$stamp.sql.gz"
done
tar -czf "$dir/files-$stamp.tar.gz" -C /var/www/movo/backend/storage app
find "$dir" -name '*.gz' -mtime +7 -delete
if rclone listremotes | grep -q '^movo-backup:'; then
  rclone copy "$dir" movo-backup:nightly/ --include "*-$stamp.*"
else
  echo "WARNING: rclone remote 'movo-backup' not configured; backup kept on this server only" >&2
fi
BACKUP
chmod 700 /usr/local/bin/movo-backup
# 21:00 UTC = 02:30 IST
echo '0 21 * * * root /usr/local/bin/movo-backup >> /var/log/movo-backup.log 2>&1' > /etc/cron.d/movo-backup

# Restore drill: loads the newest MOVO dump into a scratch database and compares every table's row count with live.
# Run it right after movo-backup (rows added in between show up as differences).
cat > /usr/local/bin/movo-restore-check <<'RESTORE'
#!/usr/bin/env bash
set -euo pipefail
latest=$(ls -t /var/backups/movo/movo-*.sql.gz | head -1)
echo "Restoring $latest into movo_restore"
mariadb -e 'DROP DATABASE IF EXISTS movo_restore; CREATE DATABASE movo_restore'
gunzip -c "$latest" | mariadb movo_restore
bad=0
for t in $(mariadb -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='movo' AND table_type='BASE TABLE'"); do
  a=$(mariadb -N -e "SELECT COUNT(*) FROM movo.\`$t\`"); b=$(mariadb -N -e "SELECT COUNT(*) FROM movo_restore.\`$t\`" 2>/dev/null || echo missing)
  [ "$a" = "$b" ] || { echo "DIFF $t: live $a, restored $b"; bad=1; }
done
mariadb -e 'DROP DATABASE movo_restore'
[ "$bad" = 0 ] && echo "Restore OK: every table's row count matches." || { echo "Restore check found differences."; exit 1; }
RESTORE
chmod 700 /usr/local/bin/movo-restore-check

cat <<DONE

== Server ready ==
MOVO (live after the first deploy from GitHub Actions):
a. GitHub > Settings > Secrets and variables > Actions: secret DEPLOY_SSH_KEY (the private half of DEPLOY_KEY);
   variables DEPLOY_HOST=${PUBLIC_IP} and DEPLOY_KNOWN_HOSTS (the output of: ssh-keyscan ${PUBLIC_IP}).
   (The IP, not ${APP_HOST}: behind the Cloudflare proxy that name does not reach SSH.)
   Then push to main: CI tests, builds the assets and runs deploy/deploy.sh on this server.
b. First account: sudo -u movo php ${APP_DIR}/backend/artisan movo:create-organization "Business name" owner@email "Owner name"
   It prints a link where the owner sets their password. (movo:organizations lists businesses; movo:suspend-organization pauses one.)
c. Mail: put the Brevo SMTP login in that .env (MAIL_MAILER=smtp, MAIL_USERNAME, MAIL_PASSWORD), then optimize.
d. GOOGLE_MAPS_KEY in that .env too (restrict the key to this server's IP address), then optimize.

Traccar:
1. Open https://${GPS_HOST} and register the first user: it becomes the Traccar admin.
   Then turn off self-registration: Settings > Server > untick "Registration".
2. Add a device per tracking source (driver phone, head unit) with a long random identifier.
3. In Traccar Client on each device: server URL https://${TRACK_HOST}, same identifier,
   frequency 15 s, distance 50 m, accuracy high.

Backups: rclone config  (an R2 remote, then a "crypt" remote over it named movo-backup).
Restore drill: movo-backup && movo-restore-check
Secrets: ${SECRETS} (root only). Logs: ${APP_DIR}/backend/storage/logs, /opt/traccar/logs/tracker-server.log
DONE
