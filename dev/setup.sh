#!/usr/bin/env bash
# Starts a local WordPress at http://localhost:8089 (admin / admin) with Redirection,
# Plugin Check, this plugin and sample PDFs. Usage: dev/setup.sh [down]
set -euo pipefail
cd "$(dirname "$0")"

if [ "${1:-}" = "down" ]; then
	docker compose --profile tools down -v
	exit 0
fi

wp() { docker compose run --rm -T cli wp "$@"; }

docker compose up -d

until wp db check >/dev/null 2>&1; do
	echo "Waiting for the database..."
	sleep 3
done

wp core install --url=http://localhost:8089 --title="Webbame MCR dev" --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp rewrite structure '/%postname%/'
wp plugin install redirection --activate
wp redirection database install
wp plugin install plugin-check --activate
wp plugin activate webbame-media-cleanup-for-redirection
wp eval-file wp-content/plugins/webbame-media-cleanup-for-redirection/dev/seed.php

cat <<'EOF'

Ready: http://localhost:8089/wp-admin (admin / admin)
Try:   docker compose -f dev/docker-compose.yml run --rm cli wp webbame-mcr clean "catalogo wedding" --to=https://example.com/new
Check: docker compose -f dev/docker-compose.yml run --rm cli wp plugin check webbame-media-cleanup-for-redirection --require=wp-content/plugins/plugin-check/cli.php --exclude-directories=dev
Reset: dev/setup.sh down
EOF
