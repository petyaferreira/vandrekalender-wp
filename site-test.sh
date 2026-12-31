#!/bin/bash
# Starts a new, empty WordPress with this theme, this plugin and every plugin
# from composer.json, and checks it in a real browser (tests/site/). This is how
# you know that an update did not break the site, without having a live one.
#
#   ./site-test.sh          start, test, delete
#   ./site-test.sh --keep   the same, but leave the site running to look at
#   ./site-test.sh --stop   delete a site left running by --keep
#
# It uses the newest WordPress, because live sites update themselves. It has its
# own name, ports and database (tests/site/site-test.env), so the local site
# from .env is not touched. CI runs it: .github/workflows/site-test.yml.

set -euo pipefail
cd "$(dirname "$0")"

ENV_FILE=tests/site/site-test.env
PROJECT=$(grep '^PROJECT_NAME=' "$ENV_FILE" | cut -d '=' -f2)
PORT=$(grep '^WORDPRESS_PORT=' "$ENV_FILE" | cut -d '=' -f2)
MAIL_PORT=$(grep '^MAILPIT_PORT=' "$ENV_FILE" | cut -d '=' -f2)

# For the throwaway site only.
export SITE_URL="http://localhost:$PORT" SITE_USER=admin SITE_PASSWORD=site-test
# Mailpit catches the emails the site sends, and the tests read them there.
export SITE_MAIL_URL="http://localhost:$MAIL_PORT"

compose() {
    docker compose --env-file "$ENV_FILE" -p "$PROJECT" \
        -f docker-compose.yml -f tests/site/docker-compose.override.yml "$@"
}
wp() {
    compose exec -T wordpress wp "$@"
}
stop() {
    compose down --volumes --remove-orphans >/dev/null 2>&1
}

KEEP=0
case "${1:-}" in
    '') ;;
    --keep) KEEP=1 ;;
    --stop) stop; echo "Deleted the test site."; exit 0 ;;
    *) sed -n '2,12p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac

for needed in vendor node_modules/@playwright \
    wp-content/themes/vandrekalender-theme/public wp-content/plugins/vandrekalender-events/build; do
    if [ ! -e "$needed" ]; then
        echo "Missing $needed. Run ./update.sh first." >&2
        exit 1
    fi
done

finish() {
    local status=$?
    if [ "$KEEP" = 1 ]; then
        echo "Still running: $SITE_URL/wp-admin/ ($SITE_USER / $SITE_PASSWORD). Delete it with ./site-test.sh --stop"
    else
        stop || true
    fi
    exit "$status"
}
stop || true
trap finish EXIT

echo "==> Starting WordPress"
compose build --pull --quiet wordpress
compose up -d --quiet-pull wordpress db mailpit
for _ in $(seq 60); do
    # Ready when the core files are copied and the database answers.
    wp db check >/dev/null 2>&1 && ready=1 && break
    sleep 2
done
if [ -z "${ready:-}" ]; then
    compose logs --tail 40
    echo "WordPress did not start." >&2
    exit 1
fi
compose exec -T wordpress chown www-data:www-data wp-content/uploads wp-content/uploads-webpc

echo "==> Installing"
wp core install --url="$SITE_URL" --title="Site test" --admin_user="$SITE_USER" \
    --admin_password="$SITE_PASSWORD" --admin_email=site-test@example.com --skip-email
# The Docker image can be some days behind a WordPress release.
wp core update
wp core update-db
# WordPress must not update itself, or add a language, while the tests run.
wp config set AUTOMATIC_UPDATER_DISABLED true --raw
# Our own texts in Danish, as visitors see them. WordPress accepts the language
# when it has a file for it. An empty one: the real one comes from wordpress.org,
# and the tests must not need that. So month names stay English.
compose exec -T wordpress sh -c 'mkdir -p wp-content/languages && echo "<?php return [ \"messages\" => [] ];" >wp-content/languages/da_DK.l10n.php'
wp site switch-language da_DK
wp option update timezone_string Europe/Copenhagen
wp rewrite structure '/%postname%/'
wp theme activate vandrekalender-theme
wp plugin activate --all
echo "WordPress $(wp core version), with:"
# Without loading them: a plugin's welcome redirect after activation ends WP-CLI.
wp plugin list --status=active --fields=name,version --skip-plugins --skip-themes

SITE_CONTENT=$(wp eval-file - "$(base64 <tests/site/blocks.html | tr -d '\n')" <tests/site/setup.php)
export SITE_CONTENT

echo "==> Testing"
failed=0
npx playwright test --config tests/site/playwright.config.mjs || failed=1

# A page can look right and still log errors. Other plugins' warnings are theirs
# to fix; a fatal error, or anything from our own code, is a failure.
log=$(compose exec -T wordpress sh -c 'cat wp-content/debug.log 2>/dev/null || true')
if errors=$(grep -E 'PHP (Fatal|Parse) error|vandrekalender-(theme|events)/' <<<"$log" | sed 's/^\[[^]]*\] //' | sort | uniq -c); then
    echo "✗ PHP errors in debug.log:"
    echo "$errors"
    failed=1
fi
exit "$failed"
