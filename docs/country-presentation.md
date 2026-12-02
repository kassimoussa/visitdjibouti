# Présentation du pays : exploitation

Écran « Présentation du pays » de l'app mobile : `GET /api/country-presentation`.
Contrat de l'API : `MOBILE_API_INTEGRATION.md`, § « Présentation du pays ».
Administration : Paramètres › onglet « Présentation du pays ».

## Mise en place sur le serveur

Les photos sont écrites dans la médiathèque (`storage/app/public/media/images`, variantes dans `variants/`).
Comme pour `media:generate-variants`, lancer l'import **en tant que `www-data`** : des fichiers
créés par un autre utilisateur ne seraient plus modifiables par PHP-FPM.

```bash
php artisan migrate                                                  # tables country_presentation_*
sudo -u www-data php artisan db:seed --class=CountryPresentationSeeder # textes + téléchargement unique des 7 photos
```

`public/storage` doit pointer vers `storage/app/public` (`php artisan storage:link`), déjà le cas pour la médiathèque.

## Commande dédiée

```bash
sudo -u www-data php artisan country-presentation:import             # crée ce qui manque, télécharge les photos sans fichier
sudo -u www-data php artisan country-presentation:import --overwrite # remet le contenu du fichier JSON (écrase l'admin)
sudo -u www-data php artisan country-presentation:import --refresh-photos   # retélécharge toutes les photos
php artisan country-presentation:import --skip-photos                # textes seulement
```

- Idempotente (clé : `slug`). Sans `--overwrite`, rien de ce qui existe n'est modifié : les changements faits
  dans l'administration sont conservés ; un élément supprimé dans l'administration est recréé.
- Source : `database/seeders/data/country_presentation_seed.json`.
- Téléchargement : fichier original Wikimedia d'abord (URL sans `/thumb/…/960px-…`), version 960 px en secours.
  User-Agent descriptif (`WIKIMEDIA_USER_AGENT`, par défaut nom de l'app + `APP_URL` + `MAIL_FROM_ADDRESS`).
  Pause de 2 s entre deux fichiers (`WIKIMEDIA_DOWNLOAD_DELAY` ou `--delay`) ; un 429 est réessayé
  en respectant `Retry-After` (max 30 s, 3 tentatives). Fichiers limités à 20 Mo.
- L'API ne contacte jamais Wikimedia. Tant que la photo de la carte ou de l'en-tête n'a pas de fichier,
  l'endpoint répond 404 : relancer la commande.
- `--refresh-photos` et le remplacement d'un fichier dans l'administration laissent l'ancien média
  dans la médiathèque (rien n'est supprimé automatiquement).
