<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\AppUser;
use App\Models\Media;
use App\Models\OrganizationInfo;
use Illuminate\Support\Facades\DB;
use Tests\Support\SafeDatabaseTestCase;
use Tests\Support\SeedsApiListContent;

/**
 * Chaque objet image de l'API expose :
 *  - url           : image originale, INCHANGÉE ;
 *  - thumbnail_url : miniature ~400 px (sinon l'original) ;
 *  - medium_url    : version ~1 200 px (sinon l'original).
 * Jamais vide, jamais d'URL cassée.
 */
class MediaApiVariantsTest extends SafeDatabaseTestCase
{
    use SeedsApiListContent;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSharedContent(operators: 2);

        $poi = $this->seedPois(2)->first();
        $event = $this->seedEvents(2)->first();
        $tour = $this->seedTours(2)->first();
        $activity = $this->seedActivities(2)->first();

        // Galeries (media[]) des fiches détaillées événement / circuit
        $event->media()->attach($this->seedMedia('event-gallery.jpg')->id, ['order' => 1]);
        $tour->media()->attach($this->seedMedia('tour-gallery.jpg')->id, ['order' => 1]);
        $this->seedOperators->first()->media()->attach($this->seedMedia('operator-gallery.jpg')->id, ['order' => 1]);

        OrganizationInfo::create(['logo_id' => $this->seedMedia('org-logo.png', 'image/png')->id, 'email' => 'org@test.dj']);
        AppSetting::create([
            'key' => 'splash_1', 'type' => 'image', 'is_active' => true,
            'media_id' => $this->seedMedia('splash.jpg')->id,
            'content' => ['translations' => ['fr' => ['title' => 'Bienvenue']]],
        ]);

        $this->ids = [
            'poi' => $poi->id, 'event' => $event->id, 'tour' => $tour->id,
            'activity' => $activity->id, 'operator' => $this->seedOperators->first()->id,
            'category' => $this->seedCategories[0]->id,
        ];
    }

    /**
     * Toutes les routes qui renvoient des images (listes et fiches).
     */
    private function endpoints(): array
    {
        return [
            'pois (liste)' => '/api/pois?per_page=15',
            'pois (fiche)' => "/api/pois/{$this->ids['poi']}",
            'pois (proches)' => '/api/pois/nearby?latitude=11.5&longitude=43.1&radius=100',
            'pois (catégorie)' => "/api/pois/category/{$this->ids['category']}",
            'events (liste)' => '/api/events?per_page=15',
            'events (fiche)' => "/api/events/{$this->ids['event']}",
            'tours (liste)' => '/api/tours?per_page=15',
            'tours (fiche)' => "/api/tours/{$this->ids['tour']}",
            'activities (liste)' => '/api/activities?per_page=15',
            'activities (fiche)' => "/api/activities/{$this->ids['activity']}",
            'tour-operators (liste)' => '/api/tour-operators',
            'tour-operators (fiche)' => "/api/tour-operators/{$this->ids['operator']}",
            'content/all' => '/api/content/all',
            'regions (Djibouti)' => '/api/regions/Djibouti',
            'organization' => '/api/organization',
            'app-settings' => '/api/app-settings',
        ];
    }

    /**
     * Parcourt une réponse JSON et renvoie tous les objets « image » (clé url ou media_url vers /storage/media/).
     * `gallery_preview` est exclu : son `url` est volontairement la miniature (aperçu).
     *
     * @return list<array>
     */
    private function imageObjects(mixed $node, string $path = ''): array
    {
        if (! is_array($node)) {
            return [];
        }

        $found = [];
        foreach (['url', 'media_url'] as $key) {
            if (isset($node[$key]) && is_string($node[$key]) && str_contains($node[$key], '/storage/media/') && ! str_contains($path, 'gallery_preview')) {
                $found[] = $node + ['__path' => $path];
                break;
            }
        }

        foreach ($node as $key => $child) {
            $found = array_merge($found, $this->imageObjects($child, $path.'.'.$key));
        }

        return $found;
    }

    private function fetchImages(string $uri, ?AppUser $user = null): array
    {
        $response = $user
            ? $this->actingAs($user, 'sanctum')->getJson($uri)
            : $this->getJson($uri);

        $response->assertOk();

        return $this->imageObjects($response->json());
    }

    public function test_without_generated_variants_thumbnail_and_medium_fall_back_to_the_original(): void
    {
        foreach ($this->endpoints() as $label => $uri) {
            $images = $this->fetchImages($uri);

            $this->assertNotEmpty($images, "{$label} : aucun objet image trouvé (test vide)");

            foreach ($images as $image) {
                $original = $image['url'] ?? $image['media_url'];
                $where = "{$label} {$image['__path']}";

                $this->assertNotEmpty($image['thumbnail_url'] ?? null, "{$where} : thumbnail_url manquant ou vide");
                $this->assertNotEmpty($image['medium_url'] ?? null, "{$where} : medium_url manquant ou vide");
                $this->assertSame($original, $image['thumbnail_url'], "{$where} : thumbnail_url doit retomber sur l'original");
                $this->assertSame($original, $image['medium_url'], "{$where} : medium_url doit retomber sur l'original");
            }
        }
    }

    public function test_with_generated_variants_each_url_points_to_its_variant_and_url_is_unchanged(): void
    {
        $before = [];
        foreach ($this->endpoints() as $label => $uri) {
            $before[$label] = collect($this->fetchImages($uri))->map(fn ($i) => $i['url'] ?? $i['media_url'])->all();
        }

        // Simule le résultat de media:generate-variants pour tous les médias.
        DB::table('media')->update([
            'thumbnail_path' => DB::raw("CONCAT('storage/media/images/variants/', id, '_w400.webp')"),
            'medium_path' => DB::raw("CONCAT('storage/media/images/variants/', id, '_w1200.webp')"),
        ]);

        foreach ($this->endpoints() as $label => $uri) {
            $images = $this->fetchImages($uri);

            $this->assertSame($before[$label], collect($images)->map(fn ($i) => $i['url'] ?? $i['media_url'])->all(), "{$label} : url modifiée !");

            foreach ($images as $image) {
                $where = "{$label} {$image['__path']}";
                $original = $image['url'] ?? $image['media_url'];

                $this->assertStringNotContainsString('/variants/', $original, "{$where} : url ne doit pas pointer vers une variante");
                $this->assertMatchesRegularExpression('#/storage/media/images/variants/\d+_w400\.webp$#', $image['thumbnail_url'], $where);
                $this->assertMatchesRegularExpression('#/storage/media/images/variants/\d+_w1200\.webp$#', $image['medium_url'], $where);
            }
        }
    }

    public function test_favorites_endpoints_expose_the_variants(): void
    {
        $user = $this->seedUsers->first();
        $user->addToFavorites(\App\Models\Poi::find($this->ids['poi']));
        DB::table('media')->update([
            'thumbnail_path' => DB::raw("CONCAT('storage/media/images/variants/', id, '_w400.webp')"),
            'medium_path' => DB::raw("CONCAT('storage/media/images/variants/', id, '_w1200.webp')"),
        ]);

        foreach (['/api/favorites', '/api/favorites/pois'] as $uri) {
            $images = $this->fetchImages($uri, $user);

            $this->assertNotEmpty($images, $uri);
            foreach ($images as $image) {
                $this->assertStringEndsWith('_w400.webp', $image['thumbnail_url'], $uri);
                $this->assertStringEndsWith('_w1200.webp', $image['medium_url'], $uri);
                $this->assertStringNotContainsString('/variants/', $image['url'], $uri);
            }
        }
    }

    public static function pathShapes(): array
    {
        return [
            'storage/…' => ['storage/media/images/a.jpg', '/storage/media/images/a.jpg'],
            'media/…' => ['media/images/a.jpg', '/storage/media/images/a.jpg'],
            'nom seul' => ['a.jpg', '/storage/media/a.jpg'],
            'slash initial' => ['/a.jpg', '/storage/media/a.jpg'],
            'URL absolue' => ['https://cdn.example.com/x/a.jpg', 'https://cdn.example.com/x/a.jpg'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pathShapes')]
    public function test_url_accessor_is_unchanged_for_every_path_shape(string $path, string $expectedSuffix): void
    {
        $media = new Media(['path' => $path]);

        if (str_starts_with($expectedSuffix, 'http')) {
            $this->assertSame($expectedSuffix, $media->url);
        } else {
            $this->assertSame(asset(ltrim($expectedSuffix, '/')), $media->url);
        }

        // Sans variante : thumbnail_url et medium_url retombent sur l'original.
        $this->assertSame($media->url, $media->thumbnail_url);
        $this->assertSame($media->url, $media->medium_url);
    }

    public function test_media_without_a_file_has_no_urls_at_all(): void
    {
        $media = new Media(['path' => null]);

        $this->assertNull($media->url);
        $this->assertNull($media->thumbnail_url);
        $this->assertNull($media->medium_url);
    }

    public function test_variant_columns_use_the_same_path_conventions_as_the_original(): void
    {
        $media = new Media([
            'path' => 'storage/media/images/a.jpg',
            'thumbnail_path' => 'storage/media/images/variants/1_w400.webp',
            'medium_path' => 'storage/media/images/variants/1_w1200.webp',
        ]);

        $this->assertSame(asset('storage/media/images/variants/1_w400.webp'), $media->thumbnail_url);
        $this->assertSame(asset('storage/media/images/variants/1_w1200.webp'), $media->medium_url);
        $this->assertSame(asset('storage/media/images/a.jpg'), $media->url);
    }
}
