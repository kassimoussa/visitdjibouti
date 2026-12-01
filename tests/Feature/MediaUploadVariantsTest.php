<?php

namespace Tests\Feature;

use App\Livewire\Admin\Media\MediaLibraryModal;
use App\Livewire\Admin\MediaManager;
use App\Livewire\Admin\MediaUpload;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\SafeDatabaseTestCase;

/**
 * Les points d'upload de l'admin génèrent la miniature et la version moyenne,
 * et un échec de génération n'empêche jamais l'upload.
 */
class MediaUploadVariantsTest extends SafeDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function assertHasRealVariants(Media $media): void
    {
        $this->assertNotNull($media->thumbnail_path, 'miniature manquante');
        $this->assertNotNull($media->medium_path, 'version moyenne manquante');
        $this->assertNotSame($media->path, $media->thumbnail_path);

        foreach ([$media->thumbnail_path, $media->medium_path] as $path) {
            $this->assertTrue(Storage::disk('public')->exists(Media::storageRelativePath($path)), "{$path} absent du disque");
        }

        $this->assertTrue(Storage::disk('public')->exists(Media::storageRelativePath($media->path)), 'l\'original doit rester');
    }

    public function test_media_upload_component_generates_variants(): void
    {
        Livewire::test(MediaUpload::class)
            ->set('file', UploadedFile::fake()->image('plage.jpg', 2000, 1200))
            ->call('save')
            ->assertSet('errorMessage', '');

        $media = Media::sole();
        $this->assertHasRealVariants($media);
        $this->assertSame('image/jpeg', $media->mime_type);
    }

    public function test_media_library_modal_generates_real_variants_instead_of_reusing_the_original(): void
    {
        Livewire::test(MediaLibraryModal::class)
            ->set('upload', UploadedFile::fake()->image('desert.png', 1800, 900))
            ->call('uploadFile');

        $media = Media::sole();
        $this->assertHasRealVariants($media);
    }

    public function test_media_manager_generates_variants_for_each_uploaded_image(): void
    {
        Livewire::test(MediaManager::class)
            ->set('files', [
                UploadedFile::fake()->image('a.jpg', 1600, 900),
                UploadedFile::fake()->image('b.jpg', 1400, 800),
            ])
            ->set('translations.fr.title', 'Titre')
            ->call('save');

        $this->assertSame(2, Media::count());
        Media::all()->each(fn (Media $media) => $this->assertHasRealVariants($media));
    }

    public function test_a_variant_failure_never_breaks_the_upload(): void
    {
        // Un FICHIER nommé « variants » empêche de créer le dossier des variantes : l'écriture échoue.
        Storage::disk('public')->put('media/images/variants', 'bloque');

        Livewire::test(MediaUpload::class)
            ->set('file', UploadedFile::fake()->image('ok.jpg', 1600, 900))
            ->call('save');

        // L'upload (stockage de l'original + ligne en base) a réussi malgré l'échec des variantes.
        $media = Media::sole();
        $this->assertTrue(Storage::disk('public')->exists(Media::storageRelativePath($media->path)));
        $this->assertNull($media->thumbnail_path);
        $this->assertNull($media->medium_path);
        $this->assertSame($media->url, $media->thumbnail_url, 'l\'API retombe sur l\'original');
        $this->assertSame($media->url, $media->medium_url);
    }
}
