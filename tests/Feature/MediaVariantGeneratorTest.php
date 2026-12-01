<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Services\MediaVariantGenerator;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesImages;
use Tests\Support\SafeDatabaseTestCase;

class MediaVariantGeneratorTest extends SafeDatabaseTestCase
{
    use MakesImages;

    private MediaVariantGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->generator = app(MediaVariantGenerator::class);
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

    public function test_generates_a_400px_thumbnail_and_a_1200px_medium_version_in_webp(): void
    {
        $original = $this->jpegBytes(2400, 1600);
        $media = $this->storeMedia('big.jpg', $original, 'image/jpeg');

        $result = $this->generator->generate($media);

        $this->assertSame(MediaVariantGenerator::GENERATED, $result['status']);

        $media->refresh();
        $this->assertSame('storage/media/images/variants/'.$media->id.'_w400.webp', $media->thumbnail_path);
        $this->assertSame('storage/media/images/variants/'.$media->id.'_w1200.webp', $media->medium_path);

        [$tw, $th, $tmime] = $this->describe(Storage::disk('public')->get('media/images/variants/'.$media->id.'_w400.webp'));
        [$mw, $mh, $mmime] = $this->describe(Storage::disk('public')->get('media/images/variants/'.$media->id.'_w1200.webp'));

        $this->assertSame([400, 267], [$tw, $th]);
        $this->assertSame([1200, 800], [$mw, $mh]);
        $this->assertSame('image/webp', $tmime);
        $this->assertSame('image/webp', $mmime);

        // L'original n'est jamais modifié.
        $this->assertSame($original, Storage::disk('public')->get('media/images/big.jpg'));
        $this->assertSame('storage/media/images/big.jpg', $media->path);
    }

    public function test_never_upscales_a_small_image(): void
    {
        $media = $this->storeMedia('small.jpg', $this->jpegBytes(300, 200), 'image/jpeg');

        $this->generator->generate($media);
        $media->refresh();

        [$tw, $th] = $this->describe(Storage::disk('public')->get(Media::storageRelativePath($media->thumbnail_path)));
        [$mw, $mh] = $this->describe(Storage::disk('public')->get(Media::storageRelativePath($media->medium_path)));

        $this->assertSame([300, 200], [$tw, $th]);
        $this->assertSame([300, 200], [$mw, $mh]);
    }

    public function test_keeps_transparency_of_png_logos(): void
    {
        $media = $this->storeMedia('logo.png', $this->pngBytes(800, 400, transparent: true), 'image/png');

        $this->generator->generate($media);
        $media->refresh();

        $webp = imagecreatefromstring(Storage::disk('public')->get(Media::storageRelativePath($media->thumbnail_path)));
        $leftPixelAlpha = (imagecolorat($webp, 10, 10) >> 24) & 0x7F; // 127 = totalement transparent

        $this->assertGreaterThan(100, $leftPixelAlpha, 'La zone transparente du logo doit rester transparente.');
    }

    public function test_is_idempotent_and_force_regenerates(): void
    {
        $media = $this->storeMedia('a.jpg', $this->jpegBytes(1600, 900), 'image/jpeg');

        $this->assertSame(MediaVariantGenerator::GENERATED, $this->generator->generate($media)['status']);
        $this->assertSame(MediaVariantGenerator::UP_TO_DATE, $this->generator->generate($media->refresh())['status']);
        $this->assertSame(MediaVariantGenerator::GENERATED, $this->generator->generate($media->refresh(), force: true)['status']);
    }

    public function test_regenerates_only_what_is_missing(): void
    {
        $media = $this->storeMedia('b.jpg', $this->jpegBytes(1600, 900), 'image/jpeg');
        $this->generator->generate($media);
        $media->refresh();

        Storage::disk('public')->delete(Media::storageRelativePath($media->thumbnail_path));

        $this->assertSame(['thumbnail'], $this->generator->inspect($media)['needs']);

        $this->generator->generate($media);
        $this->assertTrue(Storage::disk('public')->exists(Media::storageRelativePath($media->thumbnail_path)));
    }

    public function test_a_legacy_thumbnail_path_equal_to_the_original_counts_as_missing(): void
    {
        // Ancien MediaLibraryModal : thumbnail_path == path (pas une vraie miniature).
        $media = $this->storeMedia('legacy.jpg', $this->jpegBytes(1600, 900), 'image/jpeg');
        $media->update(['thumbnail_path' => $media->path]);

        $this->assertContains('thumbnail', $this->generator->inspect($media)['needs']);

        $this->generator->generate($media);
        $media->refresh();

        $this->assertNotSame($media->path, $media->thumbnail_path);
        $this->assertStringContainsString('/variants/', $media->thumbnail_path);
    }

    public function test_dry_run_inspection_writes_nothing(): void
    {
        $media = $this->storeMedia('c.jpg', $this->jpegBytes(1600, 900), 'image/jpeg');

        $plan = $this->generator->inspect($media);

        $this->assertSame(MediaVariantGenerator::PENDING, $plan['status']);
        $this->assertSame(['medium', 'thumbnail'], $plan['needs']);
        $this->assertSame([], Storage::disk('public')->allFiles('media/images/variants'));
        $this->assertNull($media->refresh()->thumbnail_path);
    }

    public function test_ignores_unsupported_types_without_touching_them(): void
    {
        $gif = $this->storeMedia('anim.gif', $this->gifBytes(900, 600), 'image/gif');
        $svg = $this->storeMedia('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml');
        $pdf = $this->storeMedia('doc.pdf', '%PDF-1.4', 'application/pdf');

        foreach ([$gif, $svg, $pdf] as $media) {
            $this->assertSame(MediaVariantGenerator::UNSUPPORTED, $this->generator->generate($media)['status']);
            $this->assertNull($media->refresh()->thumbnail_path);
            $this->assertNull($media->medium_path);
        }
    }

    public function test_missing_source_file_is_reported_without_exception(): void
    {
        $media = Media::create([
            'filename' => 'ghost.jpg', 'original_name' => 'ghost.jpg', 'mime_type' => 'image/jpeg',
            'size' => 1, 'path' => 'storage/media/images/ghost.jpg', 'type' => 'images',
        ]);

        $this->assertSame(MediaVariantGenerator::MISSING_SOURCE, $this->generator->generate($media)['status']);
        $this->assertNull($media->refresh()->thumbnail_path);
    }

    public function test_corrupt_image_fails_gracefully_and_leaves_columns_empty(): void
    {
        $media = $this->storeMedia('broken.jpg', 'ceci n\'est pas une image', 'image/jpeg');

        $result = $this->generator->generate($media);

        $this->assertSame(MediaVariantGenerator::FAILED, $result['status']);
        $this->assertNull($media->refresh()->thumbnail_path);
        $this->assertNull($media->medium_path);
    }

    public function test_deleting_a_media_removes_its_variants_but_never_the_original(): void
    {
        $media = $this->storeMedia('d.jpg', $this->jpegBytes(1600, 900), 'image/jpeg');
        $this->generator->generate($media);
        $media->refresh();
        $thumb = Media::storageRelativePath($media->thumbnail_path);
        $medium = Media::storageRelativePath($media->medium_path);

        $media->delete();

        $this->assertFalse(Storage::disk('public')->exists($thumb));
        $this->assertFalse(Storage::disk('public')->exists($medium));
        $this->assertTrue(Storage::disk('public')->exists('media/images/d.jpg'));
    }

    public function test_deleting_a_media_whose_thumbnail_path_is_the_original_keeps_the_original_file(): void
    {
        $media = $this->storeMedia('e.jpg', $this->jpegBytes(600, 400), 'image/jpeg');
        $media->update(['thumbnail_path' => $media->path]);

        $media->delete();

        $this->assertTrue(Storage::disk('public')->exists('media/images/e.jpg'));
    }

    public function test_generate_variants_helper_on_the_model(): void
    {
        $media = $this->storeMedia('f.jpg', $this->jpegBytes(1600, 900), 'image/jpeg');

        $this->assertSame(MediaVariantGenerator::GENERATED, $media->generateVariants()['status']);
        $this->assertNotNull($media->refresh()->medium_path);
    }
}
