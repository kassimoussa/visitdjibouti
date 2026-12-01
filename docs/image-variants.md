# Variantes d'images (miniature et version moyenne)

Pour chaque image de média (lieux, événements, circuits, activités, logos d'opérateurs…), le serveur
génère à l'upload deux versions WebP en plus de l'original, qui n'est **jamais modifié** :

| Version | Largeur | Qualité | Colonne `media` | Fichier |
|---|---|---|---|---|
| Miniature (listes) | 400 px | 75 | `thumbnail_path` | `media/images/variants/{id}_w400.webp` |
| Moyenne (fiches) | 1 200 px | 80 | `medium_path` | `media/images/variants/{id}_w1200.webp` |

Une image plus étroite que la cible n'est pas agrandie. GIF (animés), SVG, vidéos et documents sont ignorés.

## Contrat de l'API

Partout où une image apparaît (`featured_image`, `media[]`, `gallery[]`, logos, settings de l'app) :

```json
{
  "url":           "…/storage/media/images/photo.jpg",        // original, INCHANGÉ
  "thumbnail_url": "…/storage/media/images/variants/42_w400.webp",   // ~400 px
  "medium_url":    "…/storage/media/images/variants/42_w1200.webp"   // ~1 200 px
}
```

Tant qu'une variante n'existe pas (image pas encore traitée, GIF, SVG…), `thumbnail_url` et `medium_url`
valent `url` : jamais `null`, jamais d'URL cassée. Une colonne n'est renseignée qu'**après** l'écriture réussie du fichier.

Réglages de l'app (`/api/app-settings`) : `media_url` = original (inchangé), `thumbnail_url` / `medium_url` comme ci-dessus.
Les champs `logo` qui sont de simples chaînes (`tour.tour_operator.logo`, `activity.tour_operator.logo`) restent des chaînes.

## Images existantes

```bash
# 1. Simulation : n'écrit rien (ni fichier, ni base)
sudo -u www-data php artisan media:generate-variants --dry-run

# 2. Génération (idempotente, relançable ; les variantes déjà présentes sont ignorées)
sudo -u www-data php artisan media:generate-variants

# Options : --id=12 --id=15   --limit=10 (essai)   --force (régénérer)   -v (détail par image)
```

Toujours lancer la commande **en tant qu'utilisateur du serveur web** (`www-data`) : les dossiers `variants/` créés
par un autre utilisateur ne seraient pas inscriptibles par PHP-FPM lors des prochains uploads.

## Cache et compression (nginx, hors dépôt)

Fichier : `/etc/nginx/conf.d/antvidj.conf`, dans le bloc `server { … }` :

```nginx
location ^~ /storage/media/ {
    try_files $uri =404;
    add_header Cache-Control "public, max-age=2592000";   # 30 jours
    access_log off;
}
```

Et dans `/etc/nginx/nginx.conf` (bloc `http { … }`, `gzip on;` est déjà actif mais `gzip_types` est commenté :
seul `text/html` est compressé, donc le JSON de l'API part brut) :

```nginx
gzip_vary on;
gzip_comp_level 5;
gzip_min_length 1024;
gzip_types application/json;
```

Puis `sudo nginx -t && sudo systemctl reload nginx`.
