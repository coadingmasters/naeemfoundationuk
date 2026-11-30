#!/bin/bash
# READ-ONLY. Finds WHAT rewrote vendor/autoload.php on 27 Nov ~02:00 (run AFTER the clean-up command).
#   cd /home/naeeupql/naeemfoundation && git fetch -q origin main && git show origin/main:deploy/security-hunt2.sh > /root/hunt2.sh && bash /root/hunt2.sh
# Nothing is changed. Output is also saved to /root/hunt2-<date>.log

APP=/home/naeeupql/naeemfoundation
ACCOUNT=naeeupql
HOME_DIR=/home/$ACCOUNT
LOG=/root/hunt2-$(date +%F-%H%M).log
exec > >(tee "$LOG") 2>&1
cd "$APP" || exit 1
sec() { echo; echo "================ $* ================"; }
Q=$(ls -d /root/quarantine-*/ 2>/dev/null | tail -1)
INF=$(ls "$Q"autoload.php.infected 2>/dev/null | head -1)
[ -n "$INF" ] || INF=vendor/autoload.php
LOGS=$(ls /var/log/apache2/domlogs/naeemfoundation.co.uk* 2>/dev/null | grep -v '\.gz$')

sec "1. The infected vendor/autoload.php ($INF)"
ls -la --time-style=full-iso "$INF"
echo "--- lines that are not part of a normal composer loader (cut to 220 chars):"
grep -nE 'pages\.dev|http|curl|file_get_contents|HTTP_USER_AGENT|REQUEST_URI|eval|base64|gzinflate|\$_(GET|POST|REQUEST|COOKIE)' "$INF" | cut -c1-220 | head -20

sec "2. Everything touched on the account 27 Nov 01:50-02:10"
find "$HOME_DIR" -xdev -type f -newermt "2026-11-27 01:50:00" ! -newermt "2026-11-27 02:10:00" \
  -not -path '*/.git/*' -not -path '*/storage/framework/*' -not -path '*/mail/*' -not -path '*/tmp/*' 2>/dev/null | head -25

sec "3. Web requests 27 Nov 01:40-02:10 (HTTP + HTTPS logs, static files hidden)"
for f in $LOGS; do
  echo "--- $f"
  grep -E '27/Nov/2026:(01:(4[0-9]|5[0-9])|02:(0[0-9]|10))' "$f" | grep -vE '\.(css|js|jpe?g|png|webp|svg|gif|woff2?|ico|mp4|map) ' | cut -c1-230 | head -40
done

sec "4. Laravel log + PHP error logs around that time"
grep -hE '2026-11-27 0(1:[45]|2:0)' storage/logs/laravel*.log 2>/dev/null | cut -c1-230 | head -12
for e in public/error_log error_log "$HOME_DIR/error_log"; do [ -f "$e" ] && { echo "--- $e"; grep -E '27-Nov-2026 0(1:[45]|2:0)|27/Nov/2026' "$e" | cut -c1-230 | head -8; }; done

sec "5. PHP / .htaccess / .ini files created or changed since the last clean-up (25 Nov 04:14), not in git"
find "$HOME_DIR" -xdev -type f -newermt "2026-11-25 04:14:00" \( -name '*.php' -o -name '.htaccess' -o -name '*.ini' -o -name '*.phtml' -o -name '*.phar' \) \
  -not -path '*/.git/*' -not -path '*/storage/framework/*' -not -path '*/node_modules/*' -not -path '*/mail/*' -not -path '*/vendor/*' 2>/dev/null \
  | while read -r f; do r=${f#$APP/}; git ls-files --error-unmatch "$r" >/dev/null 2>&1 || echo "NOT IN GIT: $f"; done | head -20

sec "6. Uploaded files: anything executable or odd in the upload folders"
find public/images public/videos public/uploads storage/app/public -type f \( -name '*.php*' -o -name '*.phtml' -o -name '*.phar' -o -name '*.htaccess' -o -name '*.ini' \) 2>/dev/null | head
echo "--- images that contain PHP code:"; grep -rla '<?php' public/images public/videos public/uploads storage/app/public 2>/dev/null | head

sec "7. App settings that matter for security (only these two lines of .env)"
grep -E '^(APP_DEBUG|APP_ENV)=' .env 2>/dev/null

sec "8. Other sites on this account (anything else that can run PHP here)"
ls -la "$HOME_DIR" | grep -vE '^\s*total' | awk '{print $1, $3, $6, $7, $8, $9}' | head -30
find "$HOME_DIR" -maxdepth 3 -name 'index.php' -not -path '*/vendor/*' -not -path '*/node_modules/*' 2>/dev/null | head

echo; echo "Full output saved in: $LOG"; echo "=== DONE ==="
