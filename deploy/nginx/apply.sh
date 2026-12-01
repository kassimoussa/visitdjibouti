#!/usr/bin/env bash
#
# Applique la configuration nginx de ce dossier : cache 30 jours des images (/storage/media/) et
# compression gzip du JSON de l'API.
#
#   sudo deploy/nginx/apply.sh                       # applique (sauvegarde, nginx -t, reload)
#   sudo deploy/nginx/apply.sh --rollback <dossier>  # restaure une sauvegarde
#   deploy/nginx/apply.sh --check                    # rejoue les contrôles (cache image, gzip API)
#
# Sécurités :
#  - refuse de s'appliquer si /etc/nginx/conf.d/antvidj.conf a changé depuis la préparation
#    (sinon on écraserait une modification faite entre-temps) ;
#  - sauvegarde les fichiers remplacés dans /etc/nginx/backup-<date>/ ;
#  - exécute `nginx -t` AVANT de recharger ; s'il échoue, restaure automatiquement l'ancien état ;
#  - `reload` (sans coupure), jamais `restart` ;
#  - idempotent : relancé quand tout est déjà en place, il ne fait rien.
#
# Variables (utilisées pour tester ce script sans toucher à /etc/nginx) :
#   NGINX_DIR, SRC_DIR, EXPECTED_SHA, NGINX_CONF_FILE, RELOAD_CMD, SKIP_POSTCHECK

set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$(cd "$HERE/../.." && pwd)"
SRC_DIR="${SRC_DIR:-$HERE}"
NGINX_DIR="${NGINX_DIR:-/etc/nginx}"
# sha256 de /etc/nginx/conf.d/antvidj.conf tel qu'il était quand ces fichiers ont été préparés
EXPECTED_SHA="${EXPECTED_SHA:-757795af037869572d9416aa673a8380e1c37d3b57003006b58acf7f6f3f4b77}"
RELOAD_CMD="${RELOAD_CMD:-systemctl reload nginx}"

SITE="$NGINX_DIR/conf.d/antvidj.conf"
GZIP="$NGINX_DIR/conf.d/gzip-json.conf"

nginx_test() {
    if [ -n "${NGINX_CONF_FILE:-}" ]; then nginx -t -c "$NGINX_CONF_FILE"; else nginx -t; fi
}

rollback() {
    local dir="$1"
    [ -d "$dir" ] || { echo "Sauvegarde introuvable : $dir" >&2; exit 1; }
    cp -p "$dir/antvidj.conf" "$SITE"
    if [ -f "$dir/gzip-json.conf" ]; then cp -p "$dir/gzip-json.conf" "$GZIP"; else rm -f "$GZIP"; fi
    nginx_test
    $RELOAD_CMD
    echo "Configuration restaurée depuis $dir"
}

# Contrôles sur le serveur réel. Le reload est asynchrone : on réessaie jusqu'à 5 s avant de conclure.
post_check() {
    local status=0 img header i
    img="$(cd "$APP_DIR/storage/app/public" && ls media/images/variants/*.webp 2>/dev/null | head -1 || true)"

    header=""
    if [ -n "$img" ]; then
        for i in 1 2 3 4 5 6 7 8 9 10; do
            header="$(curl -sI "http://127.0.0.1/storage/$img" | tr -d '\r' | grep -i '^cache-control' || true)"
            [ -n "$header" ] && break; sleep 0.5
        done
        echo "Cache image  : ${header:-ABSENT (problème)}"; [ -n "$header" ] || status=1
    fi

    header=""
    for i in 1 2 3 4 5 6 7 8 9 10; do
        header="$(curl -s -o /dev/null -D - -H 'Accept: application/json' -H 'Accept-Encoding: gzip' 'http://127.0.0.1/api/pois?per_page=5' | tr -d '\r' | grep -i '^content-encoding' || true)"
        [ -n "$header" ] && break; sleep 0.5
    done
    echo "gzip API     : ${header:-ABSENT (problème)}"; [ -n "$header" ] || status=1
    return $status
}

if [ "${1:-}" = "--check" ]; then
    post_check
    exit $?
fi

if [ "$NGINX_DIR" = /etc/nginx ] && [ "$(id -u)" -ne 0 ]; then
    echo "Ce script doit être lancé avec sudo." >&2
    exit 1
fi

if [ "${1:-}" = "--rollback" ]; then
    rollback "${2:?usage: apply.sh --rollback <dossier de sauvegarde>}"
    exit 0
fi

# Déjà en place ?
if cmp -s "$SRC_DIR/antvidj.conf" "$SITE" && cmp -s "$SRC_DIR/gzip-json.conf" "$GZIP" 2>/dev/null; then
    echo "Déjà appliqué : rien à faire."
    exit 0
fi

# Le fichier actuel est-il bien celui sur lequel la modification a été préparée ?
CURRENT_SHA="$(sha256sum "$SITE" | cut -d' ' -f1)"
if [ "$CURRENT_SHA" != "$EXPECTED_SHA" ]; then
    echo "ABANDON : $SITE a changé depuis la préparation." >&2
    echo "  attendu : $EXPECTED_SHA" >&2
    echo "  actuel  : $CURRENT_SHA" >&2
    echo "Relisez : diff -u $SITE $SRC_DIR/antvidj.conf  puis reportez à la main le bloc « location ^~ /storage/media/ »." >&2
    exit 1
fi

BACKUP="$NGINX_DIR/backup-$(date +%Y%m%d-%H%M%S)-$$"
mkdir -p "$BACKUP"
cp -p "$SITE" "$BACKUP/antvidj.conf"
[ -f "$GZIP" ] && cp -p "$GZIP" "$BACKUP/gzip-json.conf"
echo "Sauvegarde : $BACKUP"

cp "$SRC_DIR/antvidj.conf" "$SITE"
cp "$SRC_DIR/gzip-json.conf" "$GZIP"
chmod 644 "$SITE" "$GZIP"

if ! nginx_test; then
    echo "ÉCHEC de nginx -t : restauration de l'ancienne configuration." >&2
    cp -p "$BACKUP/antvidj.conf" "$SITE"
    if [ -f "$BACKUP/gzip-json.conf" ]; then cp -p "$BACKUP/gzip-json.conf" "$GZIP"; else rm -f "$GZIP"; fi
    nginx_test || true
    exit 1
fi

$RELOAD_CMD
echo "nginx rechargé."

if [ -z "${SKIP_POSTCHECK:-}" ]; then
    echo "--- Contrôles"
    post_check || echo "Un contrôle a échoué : vérifiez, ou annulez avec la commande ci-dessous."
fi

echo
echo "Pour annuler : sudo $HERE/apply.sh --rollback $BACKUP"
