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

## Cache et compression (nginx)

La configuration nginx du serveur est hors dépôt (`/etc/nginx/conf.d/antvidj.conf`). Les fichiers prêts à
appliquer sont dans `deploy/nginx/` :

| Fichier | Rôle |
|---|---|
| `antvidj.conf` | Site actuel + une `location ^~ /storage/media/` : `Cache-Control: public, max-age=2592000` (30 jours) sur les originaux et les variantes, 404 direct pour un fichier absent, et aucune exécution PHP dans ce dossier |
| `gzip-json.conf` | `gzip_types application/json` (+ `gzip_vary`, niveau 5, minimum 1 Ko). `gzip on;` existe déjà dans `nginx.conf`, mais `gzip_types` y est commenté : seul `text/html` était compressé, donc l'API partait brute |
| `apply.sh` | Applique tout : sauvegarde, `nginx -t`, `reload`, retour arrière automatique si le test échoue |

```bash
diff -u /etc/nginx/conf.d/antvidj.conf deploy/nginx/antvidj.conf     # relire (+10 lignes)
sudo deploy/nginx/apply.sh                                           # appliquer
sudo deploy/nginx/apply.sh --rollback /etc/nginx/backup-<date>-<pid> # annuler
```

Le script refuse de s'appliquer si `antvidj.conf` a changé depuis la préparation (empreinte sha256), et ne
fait jamais de `restart`. Une variante régénérée avec `--force` garde la même URL : les clients qui l'ont
déjà en cache la conserveront jusqu'à 30 jours.
