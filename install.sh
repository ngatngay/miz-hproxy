#!/usr/bin/env bash
set -euo pipefail


# >> check os

os_id=$(sed -n 's/^ID=//p' /etc/os-release | tr -d "\"'")
os_version_id=$(sed -n 's/^VERSION_ID=//p' /etc/os-release | tr -d "\"'")

if [[ "$os_id" != "ubuntu" ]]; then
    echo "Requires Ubuntu" >&2
    exit 1
fi


# >> install tool

if [[ "$os_version_id" == "26.04" ]]; then
    php_fpm_bin=/usr/sbin/php-fpm8.5
elif [[ "$os_version_id" == "24.04" ]]; then
    php_fpm_bin=/usr/sbin/php-fpm8.3
    apt-get update --yes
    apt-get install --yes --no-install-recommends software-properties-common
    add-apt-repository --yes --no-update ppa:vbernat/haproxy-3.2
else
    echo "Requires Ubuntu 26.04 LTS or 24.04 LTS" >&2
    exit 1
fi

apt-get update --yes
apt-get install --yes --no-upgrade sudo 'haproxy=3.2.*' apache2 socat fail2ban fish neovim cron php-cli php-fpm php-sqlite3 ssl-cert python3 curl openssl


# >> setup basedir

mkdir -p /miz-hproxy/data
mkdir -p /miz-hproxy/data/acme


# >> setup main user

getent group miz-hproxy >/dev/null || groupadd --system miz-hproxy
getent passwd miz-hproxy >/dev/null || useradd --system --gid miz-hproxy --no-create-home --shell /usr/sbin/nologin miz-hproxy
usermod --home /nonexistent --shell /usr/sbin/nologin miz-hproxy


# >> setup self cert

mkdir -p /var/lib/haproxy/certs
chmod 750 /var/lib/haproxy/certs
chown haproxy:haproxy /var/lib/haproxy/certs

openssl req -x509 -newkey rsa:2048 -nodes \
  -keyout /miz-hproxy/data/default-cert.key \
  -out /miz-hproxy/data/default-cert.crt \
  -days 3650 \
  -subj "/CN=localhost"

chmod 600 /miz-hproxy/data/default-cert.key
cat /miz-hproxy/data/default-cert.crt /miz-hproxy/data/default-cert.key > /var/lib/haproxy/certs/0.pem


# >> setup admin panel service

cat > /etc/systemd/system/miz-hproxy-admin.service <<EOF
[Unit]
Description=Miz HProxy Admin PHP-FPM
After=network.target

[Service]
Type=simple
ExecStart=$php_fpm_bin --allow-to-run-as-root --fpm-config /miz-hproxy/template/php-fpm-admin.conf --nodaemonize
Restart=always
RestartSec=2

User=root
Group=root

StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable miz-hproxy-admin
systemctl restart miz-hproxy-admin


# >> setup apache for static content

mkdir -p /home/www
chmod 750 /home/www
chown www-data:www-data /home/www

usermod -aG miz-hproxy www-data

cat > /etc/apache2/ports.conf <<'EOL'
Listen 18080
Listen 18081
EOL

a2dismod -f '*' || true
a2enmod access_compat alias auth_basic authn_core authn_file authz_core authz_host authz_user autoindex deflate dir env expires filter headers mime mpm_event proxy proxy_fcgi proxy_http remoteip rewrite setenvif || true

cp /miz-hproxy/template/apache.conf /etc/apache2/conf-available/0-nightmare.conf
a2disconf '*' 1>/dev/null || true
a2enconf '0-*' 1>/dev/null

rm -f /etc/apache2/sites-available/*
cp -f /miz-hproxy/template/apache-vhost-default.conf /etc/apache2/sites-available/0-nightmare.conf

a2dissite '*' >/dev/null
a2ensite '0-nightmare' >/dev/null
apachectl configtest && systemctl restart apache2


# >> setup proxy

cp -f /miz-hproxy/template/haproxy.cfg /etc/haproxy/haproxy.cfg
haproxy -c -f /etc/haproxy/haproxy.cfg
systemctl restart haproxy


# >> final setup

chmod 750 /miz-hproxy
chmod 700 /miz-hproxy/data/acme

chmod +x /miz-hproxy/bin/*
ln -sfn /miz-hproxy/bin/* /usr/local/sbin/

chown -R miz-hproxy:miz-hproxy /miz-hproxy


# >> setup config and certificate services

cat > /etc/systemd/system/miz-hproxy-config.service <<'EOF'
[Unit]
Description=Miz HProxy Config
Requires=haproxy.service apache2.service miz-hproxy-admin.service
After=haproxy.service apache2.service miz-hproxy-admin.service

[Service]
Type=exec
Environment=MIZ_HPROXY_SERVICE=true
ExecStart=/usr/bin/php /miz-hproxy/panel/_service-config.php
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
EOF

cat > /etc/systemd/system/miz-hproxy-cert-issue.service <<'EOF'
[Unit]
Description=Miz HProxy Certificate Issue
Requires=miz-hproxy-config.service
After=miz-hproxy-config.service

[Service]
Type=exec
Environment=MIZ_HPROXY_SERVICE=true
ExecStart=/usr/bin/php /miz-hproxy/panel/_service-cert-issue.php
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
EOF

cat > /etc/systemd/system/miz-hproxy-cert-renew.service <<'EOF'
[Unit]
Description=Miz HProxy Certificate Renew
Requires=miz-hproxy-cert-issue.service
After=miz-hproxy-cert-issue.service

[Service]
Type=exec
Environment=MIZ_HPROXY_SERVICE=true
ExecStart=/usr/bin/php /miz-hproxy/panel/_service-cert-renew.php
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable miz-hproxy-config.service miz-hproxy-cert-issue.service miz-hproxy-cert-renew.service
systemctl restart miz-hproxy-config.service miz-hproxy-cert-issue.service miz-hproxy-cert-renew.service

echo
echo DONE.
