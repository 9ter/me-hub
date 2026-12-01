#!/usr/bin/env bash
# เพิ่ม Me Hub (/me-hub) เข้า vhost 8443/8445 ของ ERP
# ใช้: sudo bash /var/www/Me-Hub/deploy/install-apache.sh
# สำรอง vhost ก่อนแก้ และคืนไฟล์เดิมอัตโนมัติถ้า configtest ไม่ผ่าน
set -Eeuo pipefail

vhost=/etc/apache2/sites-available/web-erp-ssl.conf
line='    Include /var/www/Me-Hub/deploy/apache-me-hub.conf'

[[ ${EUID} -eq 0 ]] || { echo 'ต้องรันด้วย sudo' >&2; exit 1; }

if grep -qF 'Me-Hub/deploy/apache-me-hub.conf' "$vhost"; then
    echo 'มี Include ของ Me Hub อยู่แล้ว — ข้ามการแก้ไฟล์'
else
    count=$(grep -cE '^\s*DocumentRoot /var/www/web-erp/public\s*$' "$vhost" || true)
    [[ $count == 2 ]] || { echo "คาดว่าจะเจอ DocumentRoot 2 ที่ แต่เจอ $count — ไม่แก้ไฟล์" >&2; exit 1; }

    backup="$vhost.bak.mehub-$(date +%Y%m%d%H%M%S)"
    cp -a "$vhost" "$backup"
    echo "สำรองไฟล์เดิมไว้ที่ $backup"

    sed -i -E "s#^(\s*DocumentRoot /var/www/web-erp/public\s*)\$#$line\n\n\1#" "$vhost"

    if ! apache2ctl configtest; then
        cp -a "$backup" "$vhost"
        echo 'configtest ไม่ผ่าน — คืนไฟล์เดิมแล้ว ERP ไม่ได้รับผลกระทบ' >&2
        exit 1
    fi
fi

install -d -o erp -g www-data -m 2775 /var/www/Me-Hub/storage/uploads

systemctl reload apache2
sleep 1

check() {
    local url=$1 expect=$2 code
    code=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 15 "$url")
    printf '%-50s %s %s\n' "$url" "$code" "$([[ $code == "$expect" ]] && echo OK || echo "FAIL (ต้องได้ $expect)")"
}
check https://127.0.0.1:8445/login 200
check https://127.0.0.1:8445/it-hub/ 200
check https://127.0.0.1:8445/me-hub/ 200
check https://127.0.0.1:8445/me-hub/api/meta 200
check https://127.0.0.1:8443/me-hub/api/meta 200
