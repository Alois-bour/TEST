#!/usr/bin/env bash
# Installe un WordPress de test avec le plugin, pour les tests de bout en bout.
#
#   WP_DIR=/tmp/wp WP_CLI=/chemin/wp-cli.phar DB_NAME=wp DB_USER=root DB_PASSWORD=root \
#   DB_HOST=127.0.0.1 tests/e2e/installer.sh
#
# Une installation existante (wp-config.php présent) est réutilisée : seuls le plugin, le
# module de test et la configuration sont remis à jour.
set -euo pipefail

: "${WP_DIR:?WP_DIR : dossier du WordPress de test}"
WP_URL="${WP_URL:-http://127.0.0.1:8099}"
DEPOT="$(cd "$(dirname "$0")/../.." && pwd)"
wp() { php "${WP_CLI:?WP_CLI : chemin de wp-cli.phar}" --path="$WP_DIR" --allow-root "$@"; }

mkdir -p "$WP_DIR"
if [ ! -f "$WP_DIR/wp-load.php" ]; then
  wp core download --version="${WP_VERSION:-latest}" --skip-content
fi
if [ ! -f "$WP_DIR/wp-config.php" ]; then
  wp config create --dbname="${DB_NAME:-wp}" --dbuser="${DB_USER:-root}" --dbpass="${DB_PASSWORD:-}" \
    --dbhost="${DB_HOST:-127.0.0.1}" --skip-check --extra-php <<'PHP'
define( 'DISABLE_WP_CRON', true );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
PHP
fi
if ! wp core is-installed 2>/dev/null; then
  wp core install --url="$WP_URL" --title="Test" --admin_user=admin --admin_password=adminpass \
    --admin_email=admin@example.test --skip-email
fi
# Adresse du site forcée : installé en ligne de commande, WordPress peut la deviner à partir du
# dossier (« …/wordpress »), et les cookies de connexion ne vaudraient plus pour /gestion-traiteur/.
wp option update siteurl "$WP_URL" --quiet
wp option update home "$WP_URL" --quiet
wp option update timezone_string Europe/Paris

# Le plugin tel qu'il sera déployé (sans les tests ni la documentation).
CIBLE="$WP_DIR/wp-content/plugins/espace-traiteur"
rm -rf "$CIBLE" && mkdir -p "$CIBLE" "$WP_DIR/wp-content/mu-plugins"
tar -C "$DEPOT" --exclude=.git --exclude=.github --exclude=docs --exclude=tests --exclude=.claude -cf - . | tar -xf - -C "$CIBLE"
cp "$DEPOT"/tests/e2e/mu-plugins/*.php "$WP_DIR/wp-content/mu-plugins/"
wp plugin activate espace-traiteur
# Adresses lisibles (/gestion-traiteur/, /espace-traiteur/), comme sur le site.
wp rewrite structure '/%postname%/' --quiet
wp rewrite flush --quiet
echo "WordPress de test prêt : $WP_URL"
