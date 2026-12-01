<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AppUser;
use App\Models\Event;
use App\Models\Poi;
use App\Models\Tour;
use App\Models\TourOperator;
use App\Models\UserFavorite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /api/favorites/{pois|events|tours|activities}/{id} est un ajout idempotent :
 * il ne bascule jamais le favori (le retrait est réservé à DELETE).
 */
class FavoriteIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private AppUser $user;

    /**
     * Garde-fou : RefreshDatabase exécute `migrate:fresh` (supprime toutes les tables).
     * On refuse de continuer si la connexion ne vise pas une base dédiée aux tests.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $database = (string) DB::connection()->getDatabaseName();

        if ($database !== ':memory:' && ! str_ends_with($database, '_testing')) {
            throw new \RuntimeException(
                "Refus d'exécuter RefreshDatabase sur la base « {$database} » : ".
                'seules les bases dédiées (*_testing) ou SQLite en mémoire sont autorisées. '.
                'Vérifier DB_DATABASE dans phpunit.xml.'
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = AppUser::factory()->create(['is_active' => true]);
    }

    public static function favoritableTypes(): array
    {
        return [
            'poi' => ['pois'],
            'event' => ['events'],
            'tour' => ['tours'],
            'activity' => ['activities'],
        ];
    }

    #[DataProvider('favoritableTypes')]
    public function test_repeated_post_keeps_the_favorite_and_reports_already_favorited(string $type): void
    {
        $item = $this->makeItem($type);

        $first = $this->actingAs($this->user, 'sanctum')->postJson($this->url($type, $item));

        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.action', 'added');
        $this->assertStringContainsString('ajout', $first->json('message'));
        $this->assertSame(1, $this->favoriteRows($item));

        $second = $this->actingAs($this->user, 'sanctum')->postJson($this->url($type, $item));

        $second->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.action', 'already_favorited');
        $this->assertStringContainsString('déjà dans vos favoris', $second->json('message'));
        $this->assertSame(1, $this->favoriteRows($item), 'Un POST répété ne doit ni retirer ni dupliquer le favori.');
    }

    #[DataProvider('favoritableTypes')]
    public function test_post_does_not_remove_a_favorite_added_from_another_device(string $type): void
    {
        $item = $this->makeItem($type);

        // Favori déjà présent côté serveur (ajouté depuis un autre appareil).
        $this->assertTrue($this->user->addToFavorites($item));

        $response = $this->actingAs($this->user, 'sanctum')->postJson($this->url($type, $item));

        $response->assertOk()
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.action', 'already_favorited');
        $this->assertSame(1, $this->favoriteRows($item));
    }

    #[DataProvider('favoritableTypes')]
    public function test_delete_removes_the_favorite(string $type): void
    {
        $item = $this->makeItem($type);

        $this->actingAs($this->user, 'sanctum')->postJson($this->url($type, $item))->assertOk();
        $this->assertSame(1, $this->favoriteRows($item));

        $this->actingAs($this->user, 'sanctum')->deleteJson($this->url($type, $item))
            ->assertOk()
            ->assertJsonPath('data.is_favorited', false)
            ->assertJsonPath('data.removed', true);
        $this->assertSame(0, $this->favoriteRows($item));

        // Le retrait reste idempotent.
        $this->actingAs($this->user, 'sanctum')->deleteJson($this->url($type, $item))
            ->assertOk()
            ->assertJsonPath('data.is_favorited', false)
            ->assertJsonPath('data.removed', false);
    }

    #[DataProvider('favoritableTypes')]
    public function test_post_on_unavailable_item_returns_404_and_creates_nothing(string $type): void
    {
        $item = $this->makeItem($type, available: false);

        $this->actingAs($this->user, 'sanctum')->postJson($this->url($type, $item))
            ->assertNotFound()
            ->assertJsonPath('success', false);

        $this->assertSame(0, $this->favoriteRows($item));
    }

    #[DataProvider('favoritableTypes')]
    public function test_post_requires_authentication(string $type): void
    {
        $item = $this->makeItem($type);

        $this->postJson($this->url($type, $item))->assertUnauthorized();

        $this->assertSame(0, $this->favoriteRows($item));
    }

    public function test_poi_favorites_count_reflects_the_real_count_and_does_not_change_on_repeat(): void
    {
        $poi = $this->makeItem('pois');

        // Un autre utilisateur a déjà ce lieu en favori.
        AppUser::factory()->create(['is_active' => true])->addToFavorites($poi);

        $first = $this->actingAs($this->user, 'sanctum')->postJson($this->url('pois', $poi));
        $first->assertOk()->assertJsonPath('data.action', 'added');
        $this->assertSame(2, $first->json('data.favorites_count'));

        $second = $this->actingAs($this->user, 'sanctum')->postJson($this->url('pois', $poi));
        $second->assertOk()->assertJsonPath('data.action', 'already_favorited');
        $this->assertSame(2, $second->json('data.favorites_count'));
    }

    public function test_identical_request_inserted_concurrently_is_reported_as_already_favorited(): void
    {
        $poi = $this->makeItem('pois');
        $raced = false;

        // Simule une requête identique qui insère le favori entre le contrôle
        // d'existence et l'INSERT (contrainte unique `unique_user_favorite`).
        UserFavorite::creating(function (UserFavorite $favorite) use (&$raced) {
            if (! $raced) {
                $raced = true;
                DB::table('user_favorites')->insert([
                    'app_user_id' => $favorite->app_user_id,
                    'favoritable_id' => $favorite->favoritable_id,
                    'favoritable_type' => $favorite->favoritable_type,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->actingAs($this->user, 'sanctum')->postJson($this->url('pois', $poi))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.action', 'already_favorited');

        $this->assertTrue($raced);
        $this->assertSame(1, $this->favoriteRows($poi));
    }

    private function url(string $type, Model $item): string
    {
        return "/api/favorites/{$type}/{$item->getKey()}";
    }

    private function favoriteRows(Model $item): int
    {
        return UserFavorite::forUser($this->user->id)
            ->where('favoritable_type', $item::class)
            ->where('favoritable_id', $item->getKey())
            ->count();
    }

    /**
     * Crée un élément « disponible » (publié / approuvé / actif) ou non.
     */
    private function makeItem(string $type, bool $available = true): Model
    {
        return match ($type) {
            'pois' => Poi::create([
                'slug' => 'poi-'.Str::uuid(),
                'status' => $available ? 'published' : 'draft',
            ]),
            'events' => Event::factory()->create([
                'status' => $available ? 'published' : 'draft',
            ]),
            'tours' => Tour::factory()->create([
                'status' => $available ? 'approved' : 'pending_approval',
            ]),
            'activities' => Activity::create([
                'tour_operator_id' => TourOperator::factory()->create()->id,
                'slug' => 'activity-'.Str::uuid(),
                'status' => $available ? 'active' : 'inactive',
            ]),
        };
    }
}
