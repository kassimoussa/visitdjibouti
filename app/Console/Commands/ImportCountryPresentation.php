<?php

namespace App\Console\Commands;

use App\Models\CountryPresentationPhoto;
use App\Services\CountryPresentationContentImporter;
use App\Services\CountryPresentationPhotoImporter;
use Illuminate\Console\Command;

/**
 * Importe / réimporte le contenu de l'écran « Présentation du pays » et ses photos.
 *
 * À lancer en tant qu'utilisateur du serveur web (fichiers de la médiathèque) :
 *   sudo -u www-data php artisan country-presentation:import
 */
class ImportCountryPresentation extends Command
{
    protected $signature = 'country-presentation:import
        {--overwrite : Remet les textes, icônes, ordres et photos du fichier (écrase les modifications de l\'administration)}
        {--skip-photos : Ne télécharge aucune photo}
        {--refresh-photos : Retélécharge aussi les photos qui ont déjà un fichier}
        {--delay= : Pause (secondes) entre deux téléchargements Wikimedia (défaut : services.wikimedia.download_delay = 2)}';

    protected $description = 'Importe le contenu « Présentation du pays » (JSON) et télécharge une fois ses photos depuis Wikimedia Commons';

    public function handle(CountryPresentationContentImporter $content, CountryPresentationPhotoImporter $photos): int
    {
        if ($this->option('overwrite') && ! $this->confirm('Écraser les modifications faites dans l\'administration par le contenu du fichier ?', true)) {
            return self::FAILURE;
        }

        $stats = $content->import(CountryPresentationContentImporter::loadDefaultData(), (bool) $this->option('overwrite'));

        $this->table(
            ['Élément', 'Créés', 'Mis à jour', 'Conservés'],
            collect($stats)->map(fn ($c, $type) => [$type, $c['created'], $c['updated'], $c['kept']])->values()->all()
        );

        if ($this->option('skip-photos')) {
            return self::SUCCESS;
        }

        $refresh = (bool) $this->option('refresh-photos');
        $delay = max(0, (int) ($this->option('delay') ?? config('services.wikimedia.download_delay', 2)));
        $failed = 0;
        $downloaded = 0;

        $this->line('User-Agent : '.CountryPresentationPhotoImporter::userAgent());

        foreach (CountryPresentationPhoto::ordered()->with('media')->get() as $photo) {
            if ($photo->media && ! $refresh) {
                $this->line("  {$photo->slug} : déjà dans la médiathèque");

                continue;
            }

            if ($downloaded > 0 && $delay > 0) {
                sleep($delay);
            }
            $downloaded++;

            $result = $photos->importFromWikimedia($photo, $refresh);

            if ($result['status'] === CountryPresentationPhotoImporter::STATUS_FAILED) {
                $failed++;
                $this->error("  {$photo->slug} : échec ({$result['message']})");
            } else {
                $this->info("  {$photo->slug} : {$result['status']} ← {$result['url']}");
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
