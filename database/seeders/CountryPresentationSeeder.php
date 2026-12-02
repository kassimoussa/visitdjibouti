<?php

namespace Database\Seeders;

use App\Models\CountryPresentationPhoto;
use App\Services\CountryPresentationContentImporter;
use App\Services\CountryPresentationPhotoImporter;
use Illuminate\Database\Seeder;

/**
 * Contenu initial de l'écran « Présentation du pays »
 * (database/seeders/data/country_presentation_seed.json), puis téléchargement unique
 * des photos manquantes depuis Wikimedia Commons vers la médiathèque.
 *
 * Idempotent et sans écrasement : ce qui existe déjà (modifié ou non dans l'administration)
 * est conservé. Pour remettre le contenu du fichier : php artisan country-presentation:import --overwrite
 *
 * php artisan db:seed --class=CountryPresentationSeeder   (sur le serveur : en tant que www-data)
 */
class CountryPresentationSeeder extends Seeder
{
    public function run(CountryPresentationContentImporter $content, CountryPresentationPhotoImporter $photos): void
    {
        $stats = $content->import(CountryPresentationContentImporter::loadDefaultData());

        foreach ($stats as $type => $counts) {
            $this->command?->info(sprintf('%s : %d créé(s), %d conservé(s)', $type, $counts['created'], $counts['kept']));
        }

        $pending = CountryPresentationPhoto::ordered()->with('media')->get()
            ->filter(fn (CountryPresentationPhoto $photo) => ! $photo->media);

        // Pause entre deux téléchargements, pour ne pas déclencher le 429 de Wikimedia
        $delay = max(0, (int) config('services.wikimedia.download_delay', 2));

        foreach ($pending->values() as $index => $photo) {
            if ($index > 0 && $delay > 0) {
                sleep($delay);
            }

            $result = $photos->importFromWikimedia($photo);
            $message = "Photo {$photo->slug} : {$result['status']}".(isset($result['message']) ? " ({$result['message']})" : '');

            $result['status'] === CountryPresentationPhotoImporter::STATUS_FAILED
                ? $this->command?->warn($message.' → relancer : php artisan country-presentation:import')
                : $this->command?->info($message);
        }
    }
}
