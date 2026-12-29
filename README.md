# miz-hproxy

## requirements

- Ubuntu 24.04 LTS
- Ubuntu 26.04 LTS

## install

Run as root on a dedicated server. The installer replaces the Apache sites and HAProxy configuration.

```bash
cd /
git clone --depth 1 https://github.com/ngatngay/miz-hproxy.git
git config --global --add safe.directory /miz-hproxy
cd /miz-hproxy
bash install.sh
```

## admin panel

Open `https://<host>:2087/` and sign in as `admin`. Apache Basic Auth covers the entire panel, including `/file-manager/`.

The installer keeps an existing, nonempty `/etc/apache2/miz-hproxy.htpasswd`. If the file is missing or empty, it uses `MIZ_PASSWD` from the environment or generates a random 12-character password and prints it once at the end. Include the password file in backups.

To change or reset the password, run the following command as root and enter the new password twice. The change takes effect immediately.

```bash
miz-hproxy-passwd
```

For unattended changes, pass `MIZ_PASSWD` to the command through the environment. Use at least 8 characters, all ASCII letters or digits. The command uses Apache's default `htpasswd` format.

## upgrading from PHP authentication

Run `bash /miz-hproxy/install.sh` as root to activate the new Apache configuration. Updating the PHP files alone leaves the panel unavailable. The old PHP password is ignored. Set `MIZ_PASSWD` during the first Apache setup if you want to choose the new password.
