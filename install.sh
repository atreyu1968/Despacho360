#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Ejecute como root"; exit 1; }
[[ ! -e /opt/despacho360 && ! -e /var/lib/despacho360 && ! -e /etc/despacho360 ]] || { echo "Existe una instalación o datos anteriores. No se sobrescriben."; exit 1; }
source_repo=https://github.com/atreyu1968/Despacho360.git
if [[ $# -ne 0 ]]; then
    [[ $# -eq 2 && "$1" == --local-checkout && -d "$2" ]] || { echo 'Uso: install.sh [--local-checkout DIRECTORIO_DE_CONFIANZA]'; exit 1; }
    source_repo=$(realpath -- "$2")
    git -C "$source_repo" rev-parse --verify refs/heads/main >/dev/null
fi
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y git nginx php-cli php-fpm php-sqlite3 php-curl php-xml sqlite3 util-linux python3-reportlab python3-qrcode python3-openpyxl fonts-dejavu-core curl ca-certificates openssl
read -rsp 'Contraseña inicial de administrador (mínimo 12 caracteres): ' password; echo
[[ ${#password} -ge 12 ]] || { echo 'Contraseña demasiado corta'; exit 1; }
install -d -m 0750 -o www-data -g www-data /var/lib/despacho360
install -d -m 0700 -o www-data -g www-data /var/lib/despacho360/sessions
install -d -m 0750 -o root -g www-data /etc/despacho360
umask 027
printf '%s' "$password" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;' > /etc/despacho360/admin.hash
unset password
chown root:www-data /etc/despacho360/admin.hash
chmod 0640 /etc/despacho360/admin.hash
umask 022
/usr/bin/python3 -c 'import reportlab, qrcode, openpyxl'
git clone --no-local --branch main -- "$source_repo" /opt/despacho360
find /opt/despacho360/public -name '*.php' -print0 | xargs -0 -n1 php -l
runuser -u www-data -- env DESPACHO_DATA_DIR=/var/lib/despacho360 DESPACHO_ADMIN_HASH_FILE=/etc/despacho360/admin.hash php /opt/despacho360/public/index.php health-check
version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
cat > "/etc/php/$version/fpm/pool.d/despacho360.conf" <<'EOF'
[despacho360]
user = www-data
group = www-data
listen = /run/php/despacho360.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 5
pm.process_idle_timeout = 10s
env[DESPACHO_DATA_DIR] = /var/lib/despacho360
env[DESPACHO_ADMIN_HASH_FILE] = /etc/despacho360/admin.hash
php_admin_flag[display_errors] = off
php_admin_value[session.save_path] = /var/lib/despacho360/sessions
php_admin_value[session.gc_maxlifetime] = 28800
php_admin_value[upload_max_filesize] = 5M
php_admin_value[post_max_size] = 6M
EOF
cat > /etc/nginx/sites-available/despacho360 <<'EOF'
server {
    listen 8080;
    client_max_body_size 6m;
    server_name _;
    root /opt/despacho360/public;
    index index.php;
    location / { try_files $uri $uri/ =404; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/despacho360.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
EOF
ln -sfn /etc/nginx/sites-available/despacho360 /etc/nginx/sites-enabled/despacho360
nginx -t
systemctl enable --now "php$version-fpm" nginx
systemctl restart "php$version-fpm"
systemctl reload nginx
response=$(curl --fail --silent --show-error --max-time 15 http://127.0.0.1:8080/)
grep -q 'Bienvenido a Despacho360' <<< "$response"
echo 'Instalado en el puerto 8080. Versión piloto: use únicamente datos ficticios en red privada.'
