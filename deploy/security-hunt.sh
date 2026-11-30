#!/bin/bash
# READ-ONLY. Finds WHERE the spam is injected from when it comes back (run as root in WHM Terminal):
#   cd /home/naeeupql/naeemfoundation && git fetch -q origin main && git show origin/main:deploy/security-hunt.sh > /root/hunt.sh && bash /root/hunt.sh
# Nothing is changed or deleted. Output is also saved to /root/hunt-<date>.log

APP=/home/naeeupql/naeemfoundation
ACCOUNT=naeeupql
HOME_DIR=/home/$ACCOUNT
LOG=/root/hunt-$(date +%F-%H%M).log
exec > >(tee "$LOG") 2>&1
cd "$APP" || exit 1
sec() { echo; echo "================ $* ================"; }
SPAM='pages\.dev|mainlah-naeemfoundation|MBG11|SAKTI33|Portal Hiburan|Hiburan Digital|postimg\.cc'
DL=/var/log/apache2/domlogs/naeemfoundation.co.uk
[ -f "$DL" ] || DL=$(ls /var/log/apache2/domlogs/naeemfoundation.co.uk* 2>/dev/null | head -1)

sec "1. Which pages show spam right now (title + size)"
for p in / /zakat /sadaqah /about /lillah /qurbani /healthcare /contact /fidya-and-kaffarah /clean-water; do
  printf '%-22s ' "$p"; curl -s -m 20 "https://naeemfoundation.co.uk$p" -o /tmp/hunt.html -w '%{size_download} bytes  '; grep -oiE '<title>[^<]*' /tmp/hunt.html | head -1 | cut -c1-60
done

sec "2. Spam text in files: account, Apache, PHP config, cron (not logs)"
grep -rIlsiE "$SPAM" "$HOME_DIR" /etc/apache2 /usr/local/apache /opt/cpanel/ea-php*/root/etc /var/cpanel/userdata/$ACCOUNT /etc/cron* /var/spool/cron /etc/php* 2>/dev/null \
  | grep -vE '/logs/|domlogs|/mail/|/node_modules/|security-(check|forensics|hunt)\.sh|/quarantine' | head -20

sec "3. PHP files with 'bot / user-agent + remote fetch' behaviour (cloaking code), outside vendor"
grep -rIlsiE "googlebot|HTTP_USER_AGENT" "$HOME_DIR" --include='*.php' --include='*.phtml' --include='*.inc' 2>/dev/null \
  | grep -vE '/vendor/|/node_modules/|/storage/framework/views/|security-|/tests/' | head -15
echo "--- in vendor (a few legit ones are normal; look for odd folder names):"
grep -rIlsiE "pages\.dev|file_get_contents\(.https?://.*(HTTP_USER_AGENT|googlebot)" "$APP/vendor" 2>/dev/null | head -5

sec "4. PHP settings that run code before the site (auto_prepend / auto_append)"
grep -rnsE 'auto_prepend_file|auto_append_file' /opt/cpanel/ea-php*/root/etc /etc/php* "$HOME_DIR"/.user.ini "$HOME_DIR"/public_html/.user.ini "$APP"/public/.user.ini "$APP"/public/.htaccess "$HOME_DIR"/.htaccess /var/cpanel/userdata/$ACCOUNT 2>/dev/null | head
echo "--- Apache includes for this account:"
ls -la /etc/apache2/conf.d/userdata/*/$ACCOUNT/ /etc/apache2/conf.d/userdata/*/*/naeemfoundation.co.uk/ 2>/dev/null | head -12

sec "5. Is the app code the same as git? (tracked files changed, index.php lock)"
git status --short | grep -v '^??' | head
git diff --stat | tail -3
lsattr public/index.php 2>&1
ls -la --time-style=full-iso public/index.php bootstrap/app.php vendor/autoload.php composer.json 2>&1
git ls-files --others --exclude-standard -- '*.php' | head

sec "6. Files changed in the last 4 days (code, config), whole account + server config"
find "$HOME_DIR" /etc/apache2/conf.d /opt/cpanel/ea-php*/root/etc -xdev -type f -mtime -4 \
  \( -name '*.php' -o -name '.htaccess' -o -name '*.ini' -o -name '*.conf' -o -name '*.html' -o -name '*.sh' -o -name '*.phtml' \) \
  -not -path '*/node_modules/*' -not -path '*/.git/*' -not -path '*/storage/*' -not -path '*/vendor/*' -not -path '*/public/build/*' -not -path '*/mail/*' -not -path '*/logs/*' 2>/dev/null | head -30

sec "7. Scheduled jobs and running processes"
for u in root $ACCOUNT; do echo "--- crontab $u:"; crontab -l -u $u 2>&1 | grep -v '^#' | head -8; done
ls /etc/cron.d /var/spool/cron 2>/dev/null | head
ps -u $ACCOUNT -o pid,etime,args 2>/dev/null | grep -v 'ps -u' | head -10

sec "8. Who has access: other root-level users, SSH keys, recent logins"
awk -F: '$3==0{print "uid0 user: "$1}' /etc/passwd
echo "--- root authorized_keys:"; cut -c1-80 /root/.ssh/authorized_keys 2>/dev/null
echo "--- $ACCOUNT authorized_keys:"; cut -c1-80 $HOME_DIR/.ssh/authorized_keys 2>/dev/null
last -n 12 2>/dev/null | head -12
grep -E "$ACCOUNT" /usr/local/cpanel/logs/login_log 2>/dev/null | tail -8 | cut -c1-170
echo "--- FTP accounts:"; uapi --user="$ACCOUNT" Ftp list_ftp 2>/dev/null | grep -E '^\s+(user|homedir):' | head -12

sec "9. Web log: who received the spam (big responses) and who sent odd requests"
if [ -f "$DL" ]; then
  echo "--- GET responses bigger than 1 MB (the spam page is ~3 MB), last 12:"
  awk '$9==200 && $10>1000000' "$DL" | tail -12 | cut -c1-210
  echo "--- how many per day:"
  awk '$9==200 && $10>1000000 {split($4,a,":"); print substr(a[1],2)}' "$DL" | sort | uniq -c | tail -6
  echo "--- POST requests to unusual paths (last 10):"
  grep '"POST ' "$DL" | grep -vE 'donate|paypal|contact|login|volunteer|newsletter|admin|hajj|cart|order|career|mufti|enquir|webhook|logout|address|sponsor|shop|checkout' | tail -10 | cut -c1-200
else echo "(domain log not found)"; fi

sec "10. What was moved aside last time"
ls -d /root/quarantine-* 2>/dev/null; for q in $(ls -d /root/quarantine-* 2>/dev/null | tail -2); do find "$q" -type f 2>/dev/null | grep -v '/vendor/' | head -10; done

echo; echo "Full output saved in: $LOG"; echo "=== DONE ==="
