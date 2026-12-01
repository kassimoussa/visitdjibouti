<?php

namespace Tests\Feature;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesImages;
use Tests\Support\SafeDatabaseTestCase;

class GenerateMediaVariantsCommandTest extends SafeDatabaseTestCase
{
    use MakesImages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function storeMedia(string $filename, string $bytes, string $mime): Media
    {
        Storage::disk('public')->put('media/images/'.$filename, $bytes);

        return Media::create([
            'filename' => $filename,
            'original_name' => $filename,
            'mime_type' => $mime,
            'size' => strlen($bytes),
            'path' => 'storage/media/images/'.$filename,
            'type' => 'images',
        ]);
    }

    private function seedLibrary(): array
    {
        return [
            'jpg' => $this->storeMedia('a.jpg', $this->jpegBytes(1600, 900), 'image/jpeg'),
            'png' => $this->storeMedia('b.png', $this->pngBytes(900, 900), 'image/png'),
            'gif' => $this->storeMedia('c.gif', $this->gifBytes(500, 500), 'image/gif'),
        ];
    }

    public function test_dry_run_reports_the_work_and_writes_nothing(): void
    {
        $library = $this->seedLibrary();

        $this->artisan('media:generate-variants', ['--dry-run' => true])
            ->expectsOutputToContain('SIMULATION')
            ->expectsOutputToContain('À générer')
            ->assertSuccessful();

        $this->assertSame([], Storage::disk('public')->allFiles('media/images/variants'));
        $this->assertNull($library['jpg']->refresh()->thumbnail_path);
        $this->assertNull($library['png']->refresh()->medium_path);
    }

    public function test_generates_variants_for_existing_images_and_skips_out_of_scope_files(): void
    {
        $library = $this->seedLibrary();

        $this->artisan('media:generate-variants')->assertSuccessful();

        foreach (['jpg', 'png'] as $key) {
            $media = $library[$key]->refresh();
            $this->assertTrue(Storage::disk('public')->exists(Media::storageRelativePath($media->thumbnail_path)), "{$key}: miniature");
            $this->assertTrue(Storage::disk('public')->exists(Media::storageRelativePath($media->medium_path)), "{$key}: version moyenne");
        }

        // GIF : hors périmètre, intact.
        $this->assertNull($library['gif']->refresh()->thumbnail_path);
        $this->assertCount(4, Storage::disk('public')->allFiles('media/images/variants'));
    }

    public function test_second_run_is_idempotent(): void
    {
        $this->seedLibrary();

        $this->artisan('media:generate-variants')->assertSuccessful();
        $filesAfterFirstRun = Storage::disk('public')->allFiles('media/images/variants');

        $this->artisan('media:generate-variants')
            ->expectsTable(['Résultat', 'Médias'], [
                ['Examinés', 2],
                ['Générés', 0],
                ['Déjà à jour', 2],
                ['Fichier source introuvable', 0],
                ['Trop grands pour la mémoire', 0],
                ['Échecs', 0],
                ['Hors périmètre (GIF, SVG, vidéo, documents)', 1],
            ])
            ->assertSuccessful();

        $this->assertSame($filesAfterFirstRun, Storage::disk('public')->allFiles('media/images/variants'));
    }

    public function test_id_and_limit_options_restrict_the_run(): void
    {
        $library = $this->seedLibrary();

        $this->artisan('media:generate-variants', ['--id' => [$library['png']->id]])->assertSuccessful();
        $this->assertNull($library['jpg']->refresh()->thumbnail_path);
        $this->assertNotNull($library['png']->refresh()->thumbnail_path);

        $other = $this->storeMedia('d.jpg', $this->jpegBytes(1000, 700), 'image/jpeg');
        $this->artisan('media:generate-variants', ['--limit' => 1])->assertSuccessful();

        // Un seul des deux médias restants a été traité.
        $this->assertSame(1, collect([$library['jpg'], $other])->filter(fn ($m) => $m->refresh()->thumbnail_path !== null)->count());
    }

    public function test_missing_source_file_does_not_abort_the_run(): void
    {
        $library = $this->seedLibrary();
        Storage::disk('public')->delete('media/images/a.jpg');

        $this->artisan('media:generate-variants')->assertSuccessful();

        $this->assertNull($library['jpg']->refresh()->thumbnail_path);
        $this->assertNotNull($library['png']->refresh()->thumbnail_path);
    }

    public function test_corrupt_file_makes_the_command_report_a_failure_but_processes_the_others(): void
    {
        $this->seedLibrary();
        $this->storeMedia('broken.jpg', 'pas une image', 'image/jpeg');

        $this->artisan('media:generate-variants')->assertFailed();

        $this->assertSame(1, Media::whereNotNull('thumbnail_path')->where('mime_type', 'image/png')->count());
    }
}
