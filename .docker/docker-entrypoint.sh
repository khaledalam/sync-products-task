#!/bin/sh
set -eu

is_root() { [ "$(id -u)" -eq 0 ]; }

maybe_mv() {
  src="$1"; dst="$2"
  [ -f "$src" ] || return 0
  if is_root; then
    mv -f "$src" "$dst"
  else
    echo "Skip: $src -> $dst (not root)"
  fi
}

# Enable Laravel schedule
if [ "${ENABLE_CRONTAB:-0}" = "1" ]; then
  maybe_mv /etc/supervisor.d/cron.conf.default /etc/supervisor.d/cron.conf

  if is_root; then
    CRON_FILE=/etc/crontabs/root  # busybox crond reads /etc/crontabs/<user>
    # append once
    if ! grep -q "artisan schedule:run" "${CRON_FILE}" 2>/dev/null; then
      printf '* * * * * php /var/www/html/artisan schedule:run >>/dev/null 2>&1\n' >> "${CRON_FILE}"
    fi
  else
    echo "Skip: writing crontab (not root)"
  fi
fi


exec "$@"
