<?php

namespace Tests\Feature;

use App\Models\CountryPresentationFact;
use App\Models\CountryPresentationPhoto;
use App\Models\CountryPresentationSection;
use App\Models\CountryPresentationSectionPhoto;
use App\Models\CountryPresentationSetting;
use App\Models\Media;
use App\Services\CountryPresentationPhotoImporter;
use Database\Seeders\CountryPresentationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SafeDatabaseTestCase;
use Tests\Support\SeedsCountryPresentation;

class CountryPresentationSeederTest extends SafeDatabaseTestCase
{
    use SeedsCountryPresentation;

    private function counts(): array
    {
        return [
            'settings' => CountryPresentationSetting::count(),
            'photos' => CountryPresentationPhoto::count(),
            'photos_with_file' => CountryPresentationPhoto::whereNotNull('media_id')->count(),
            'media' => Media::count(),
            'facts' => CountryPresentationFact::count(),
            'sections' => CountryPresentationSection::count(),
            'section_photos' => CountryPresentationSectionPhoto::count(),
        ];
    }

    public function test_it_imports_content_and_downloads_each_photo_once(): void
    {
        $this->seedCountryPresentation();

        $this->assertSame([
            'settings' => 1, 'photos' => 7, 'photos_with_file' => 7, 'media' => 7,
            'facts' => 6, 'sections' => 6, 'section_photos' => 6,
        ], $this->counts());

        // Fichier original (sans /thumb/ ni /960px-…) essayé en premier ; une seule requête par photo
        Http::assertSentCount(7);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://upload.wikimedia.org/wikipedia/commons/0/07/Observatoire%2C_Djibouti.jpg');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/thumb/'));

        // User-Agent descriptif (nom de l'app + contact du projet)
        Http::assertSent(fn (Request $r) => str_contains($r->header('User-Agent')[0] ?? '', 'VisitDjibouti')
            && str_contains($r->header('User-Agent')[0], (string) config('mail.from.address')));

        // Fichiers et variantes dans la médiathèque
        $media = CountryPresentationPhoto::where('slug', 'relief')->first()->media;
        Storage::disk('public')->assertExists(Media::storageRelativePath($media->path));
        $this->assertNotNull($media->thumbnail_path);
        $this->assertNotNull($media->medium_path);
        Storage::disk('public')->assertExists(Media::storageRelativePath($media->medium_path));
    }

    public function test_running_it_twice_creates_no_duplicates_and_no_new_download(): void
    {
        $this->seedCountryPresentation();
        $first = $this->counts();

        $this->seed(CountryPresentationSeeder::class);

        $this->assertSame($first, $this->counts());
        Http::assertSentCount(7);
    }

    public function test_it_keeps_changes_made_in_the_admin_unless_overwrite_is_requested(): void
    {
        $this->seedCountryPresentation();

        $fact = CountryPresentationFact::where('slug', 'area')->first();
        $fact->translations()->where('locale', 'fr')->first()->update(['value' => '23 200 km² (modifié)']);
        $section = CountryPresentationSection::where('slug', 'climate')->first();
        $section->update(['is_active' => false, 'icon' => 'info']);
        $section->photos()->sync([]);
        CountryPresentationPhoto::where('slug', 'moucha')->first()->update(['author' => 'Auteur corrigé']);

        $this->seed(CountryPresentationSeeder::class);

        $this->assertSame('23 200 km² (modifié)', $fact->translations()->where('locale', 'fr')->value('value'));
        $section->refresh();
        $this->assertFalse($section->is_active);
        $this->assertSame('info', $section->icon);
        $this->assertCount(0, $section->photos);
        $this->assertSame('Auteur corrigé', CountryPresentationPhoto::where('slug', 'moucha')->value('author'));

        // Option explicite : on remet le contenu du fichier
        $this->artisan('country-presentation:import', ['--overwrite' => true, '--skip-photos' => true])
            ->expectsConfirmation('Écraser les modifications faites dans l\'administration par le contenu du fichier ?', 'yes')
            ->assertSuccessful();

        $this->assertSame($this->countrySeed['facts'][0]['value']['fr'], $fact->translations()->where('locale', 'fr')->value('value'));
        $section->refresh();
        $this->assertTrue($section->is_active);
        $this->assertSame('climate', $section->icon);
        $this->assertSame(['desert'], $section->photos->pluck('slug')->all());
        $this->assertSame('Clovis conchou', CountryPresentationPhoto::where('slug', 'desert')->value('author'));
        $this->assertSame('Anai171', CountryPresentationPhoto::where('slug', 'moucha')->value('author'));
        $this->assertSame(7, Media::count());
    }

    public function test_it_restores_admin_additions_without_deleting_them(): void
    {
        $this->seedCountryPresentation();
        CountryPresentationFact::create(['slug' => 'population', 'icon' => 'regions', 'sort_order' => 7]);
        CountryPresentationFact::where('slug', 'coast')->first()->delete();

        $this->seed(CountryPresentationSeeder::class);

        $this->assertTrue(CountryPresentationFact::where('slug', 'population')->exists());
        $this->assertTrue(CountryPresentationFact::where('slug', 'coast')->exists());
        $this->assertSame(7, CountryPresentationFact::count());
    }

    public function test_it_falls_back_to_the_960px_version_when_the_original_fails(): void
    {
        $this->fakeCountryPresentationEnvironment(fakeDownloads: false);
        $image = $this->jpegBytes(960, 600);
        Http::fake(function (Request $request) use ($image) {
            return str_contains($request->url(), '/thumb/')
                ? Http::response($image, 200, ['Content-Type' => 'image/jpeg'])
                : Http::response('Not found', 404);
        });

        $this->seed(CountryPresentationSeeder::class);

        $this->assertSame(7, CountryPresentationPhoto::whereNotNull('media_id')->count());
        $media = CountryPresentationPhoto::where('slug', 'hero')->first()->media;
        $this->assertStringStartsWith('960px-', $media->original_name);
    }

    public function test_it_waits_and_retries_when_wikimedia_answers_429(): void
    {
        $this->fakeCountryPresentationEnvironment(fakeDownloads: false);
        $waits = [];
        $this->app->instance(CountryPresentationPhotoImporter::class, new CountryPresentationPhotoImporter(function (int $s) use (&$waits) {
            $waits[] = $s;
        }));

        Http::fake([
            'upload.wikimedia.org/*' => Http::sequence()
                ->push('Too many requests', 429, ['Retry-After' => '7'])
                ->push($this->jpegBytes(800, 500), 200, ['Content-Type' => 'image/jpeg'])
                ->whenEmpty(Http::response($this->jpegBytes(800, 500), 200, ['Content-Type' => 'image/jpeg'])),
        ]);

        $this->seed(CountryPresentationSeeder::class);

        $this->assertSame([7], $waits);
        $this->assertSame(7, CountryPresentationPhoto::whereNotNull('media_id')->count());
        Http::assertSentCount(8);
    }

    public function test_failed_downloads_leave_the_photo_without_file_and_can_be_retried(): void
    {
        $this->fakeCountryPresentationEnvironment(fakeDownloads: false);
        $available = false;
        $image = $this->jpegBytes(800, 500);
        Http::fake(function () use (&$available, $image) {
            return $available
                ? Http::response($image, 200, ['Content-Type' => 'image/jpeg'])
                : Http::response('<html>Not an image</html>', 200, ['Content-Type' => 'text/html']);
        });

        $this->seed(CountryPresentationSeeder::class);

        $this->assertSame(0, CountryPresentationPhoto::whereNotNull('media_id')->count());
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->getJson('/api/country-presentation')->assertNotFound();

        $available = true;
        $this->artisan('country-presentation:import', ['--delay' => 0])->assertSuccessful();

        $this->assertSame(7, CountryPresentationPhoto::whereNotNull('media_id')->count());
        $this->getJson('/api/country-presentation')->assertOk();
    }

    public function test_original_url_is_derived_from_the_thumbnail_url(): void
    {
        $this->assertSame(
            'https://upload.wikimedia.org/wikipedia/commons/f/f3/Lac_Abbe-01.JPG',
            CountryPresentationPhotoImporter::originalUrl('https://upload.wikimedia.org/wikipedia/commons/thumb/f/f3/Lac_Abbe-01.JPG/960px-Lac_Abbe-01.JPG')
        );
        $this->assertNull(CountryPresentationPhotoImporter::originalUrl('https://upload.wikimedia.org/wikipedia/commons/f/f3/Lac_Abbe-01.JPG'));
    }
}
