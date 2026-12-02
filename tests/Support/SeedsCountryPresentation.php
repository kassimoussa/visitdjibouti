<?php

namespace Tests\Support;

use App\Services\CountryPresentationContentImporter;
use Database\Seeders\CountryPresentationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Contenu « Présentation du pays » pour les tests : disque public factice et Wikimedia simulé
 * (aucun appel réseau réel ; tout appel non prévu fait échouer le test).
 */
trait SeedsCountryPresentation
{
    use MakesImages;

    protected array $countrySeed;

    /**
     * @param  bool  $fakeDownloads  false pour enregistrer ses propres réponses Http::fake
     *                               (le premier faux enregistré l'emporte : on ne peut pas le remplacer ensuite)
     */
    protected function fakeCountryPresentationEnvironment(bool $fakeDownloads = true): void
    {
        Storage::fake('public');
        config(['services.wikimedia.download_delay' => 0]);
        Http::preventStrayRequests();

        if ($fakeDownloads) {
            Http::fake([
                'upload.wikimedia.org/*' => Http::response($this->jpegBytes(1600, 1000), 200, ['Content-Type' => 'image/jpeg']),
            ]);
        }

        $this->countrySeed = CountryPresentationContentImporter::loadDefaultData();
    }

    protected function seedCountryPresentation(): void
    {
        $this->fakeCountryPresentationEnvironment();
        $this->seed(CountryPresentationSeeder::class);
    }
}
