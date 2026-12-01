<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\Media;
use App\Models\Poi;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SafeDatabaseTestCase;
use Tests\Support\SeedsApiListContent;

class ApiListsTest extends SafeDatabaseTestCase
{
    use SeedsApiListContent;

    /**
     * Champs renvoyés aujourd'hui pour chaque lieu d'une LISTE : aucun ne doit disparaître ni être renommé.
     */
    private const POI_LIST_FIELDS = [
        'id', 'slug', 'name', 'short_description', 'address', 'full_address', 'region', 'latitude', 'longitude',
        'is_featured', 'allow_reservations', 'website', 'featured_image', 'categories', 'contacts',
        'contacts_count', 'has_contacts', 'primary_contact', 'tour_operators', 'tour_operators_count',
        'has_tour_operators', 'primary_tour_operator', 'favorites_count', 'is_favorited', 'created_at', 'updated_at',
    ];

    /**
     * Champs supplémentaires que l'app lit, fournis uniquement par la FICHE détaillée.
     */
    private const POI_DETAIL_ONLY_FIELDS = ['description', 'opening_hours', 'entry_fee', 'tips', 'media'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSharedContent();
    }

    private function queryCount(string $uri, ?AppUser $user = null): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $user
            ? $this->actingAs($user, 'sanctum')->getJson($uri, ['Accept-Language' => 'fr'])
            : $this->getJson($uri, ['Accept-Language' => 'fr']);

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk();

        return $count;
    }

    // ------------------------------------------------------------------
    // Contrat : aucun champ retiré / renommé
    // ------------------------------------------------------------------

    public function test_poi_list_items_keep_every_field_the_app_reads(): void
    {
        $this->seedPois(3);

        $response = $this->getJson('/api/pois?per_page=15')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data.pois')
            ->assertJsonStructure(['data' => [
                'pois',
                'pagination' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
                'filters' => ['regions', 'categories', 'contact_types'],
            ]]);

        foreach ($response->json('data.pois') as $item) {
            foreach (self::POI_LIST_FIELDS as $field) {
                $this->assertArrayHasKey($field, $item, "Champ « {$field} » absent de la liste des lieux");
            }
            foreach (['id', 'url', 'thumbnail_url', 'medium_url', 'alt'] as $field) {
                $this->assertArrayHasKey($field, $item['featured_image'], "featured_image.{$field}");
            }
            foreach (['id', 'name', 'slug', 'level', 'parent_id', 'parent_name'] as $field) {
                $this->assertArrayHasKey($field, $item['categories'][0], "categories[].{$field}");
            }
            foreach (['id', 'name', 'description', 'slug', 'service_type', 'service_type_label', 'is_primary', 'notes',
                'phone', 'email', 'website', 'website_url', 'address', 'latitude', 'longitude', 'is_active',
                'featured', 'logo', 'created_at', 'updated_at'] as $field) {
                $this->assertArrayHasKey($field, $item['tour_operators'][0], "tour_operators[].{$field}");
            }
            $this->assertArrayHasKey('logo', $item['primary_tour_operator']);
        }
    }

    public function test_poi_detail_still_provides_the_detail_only_fields_and_full_operator_descriptions(): void
    {
        $poi = $this->seedPois(1)->first();

        $detail = $this->getJson("/api/pois/{$poi->id}")->assertOk()->json('data.poi');

        foreach (array_merge(self::POI_LIST_FIELDS, self::POI_DETAIL_ONLY_FIELDS) as $field) {
            $this->assertArrayHasKey($field, $detail, "Champ « {$field} » absent de la fiche détaillée");
        }

        $this->assertGreaterThan(200, mb_strlen($detail['tour_operators'][0]['description']), 'La fiche garde la description complète');
        $this->assertGreaterThan(200, mb_strlen($detail['primary_tour_operator']['description']));
        $this->assertNotEmpty($detail['media']);
        $this->assertArrayHasKey('medium_url', $detail['media'][0]);
    }

    public function test_nearby_pois_keep_distance_and_all_list_fields(): void
    {
        $this->seedPois(3);

        $items = $this->getJson('/api/pois/nearby?latitude=11.5&longitude=43.1&radius=100')->assertOk()->json('data.pois');

        $this->assertCount(3, $items);
        foreach ($items as $item) {
            foreach (array_merge(self::POI_LIST_FIELDS, ['distance']) as $field) {
                $this->assertArrayHasKey($field, $item, "nearby : champ « {$field} » absent");
            }
            $this->assertSame(2, $item['favorites_count']);
        }
    }

    // ------------------------------------------------------------------
    // Allègement : description des opérateurs raccourcie dans les listes uniquement
    // ------------------------------------------------------------------

    public function test_operator_description_is_shortened_in_every_poi_list_but_not_in_the_detail(): void
    {
        $poi = $this->seedPois(2)->first();
        $category = $this->seedCategories[0];

        $lists = [
            'index' => $this->getJson('/api/pois?per_page=15')->json('data.pois'),
            'category' => $this->getJson("/api/pois/category/{$category->id}")->json('data.pois'),
            'nearby' => $this->getJson('/api/pois/nearby?latitude=11.5&longitude=43.1&radius=100')->json('data.pois'),
        ];

        foreach ($lists as $name => $items) {
            $this->assertNotEmpty($items, $name);
            foreach ($items as $item) {
                foreach ($item['tour_operators'] as $operator) {
                    $this->assertLessThanOrEqual(201, mb_strlen($operator['description']), "{$name} : tour_operators[].description trop longue");
                    $this->assertStringEndsWith('…', $operator['description']);
                }
                $this->assertLessThanOrEqual(201, mb_strlen($item['primary_tour_operator']['description']), "{$name} : primary_tour_operator.description");
            }
        }

        // La partie utile du texte est conservée (début identique à la description complète).
        $full = $this->getJson("/api/pois/{$poi->id}")->json('data.poi.tour_operators.0.description');
        $short = collect($lists['index'])->firstWhere('id', $poi->id)['tour_operators'][0]['description'];
        $this->assertStringStartsWith(rtrim(mb_substr($short, 0, 150)), $full);
    }

    public function test_short_operator_descriptions_are_left_untouched(): void
    {
        $poi = $this->seedPois(1)->first();
        DB::table('tour_operator_translations')->update(['description' => 'Courte description.']);

        $item = collect($this->getJson('/api/pois?per_page=15')->json('data.pois'))->firstWhere('id', $poi->id);

        $this->assertSame('Courte description.', $item['tour_operators'][0]['description']);
    }

    // ------------------------------------------------------------------
    // Pas de N+1 : le nombre de requêtes ne dépend pas du nombre d'éléments
    // ------------------------------------------------------------------

    public static function listEndpoints(): array
    {
        return [
            'pois' => ['/api/pois?per_page=15', 'seedPois'],
            'events' => ['/api/events?per_page=15', 'seedEvents'],
            'tours' => ['/api/tours?per_page=15', 'seedTours'],
            'activities' => ['/api/activities?per_page=15', 'seedActivities'],
        ];
    }

    #[DataProvider('listEndpoints')]
    public function test_sql_query_count_does_not_depend_on_the_number_of_items(string $uri, string $seeder): void
    {
        $this->{$seeder}(2);
        $with2 = $this->queryCount($uri);

        $this->{$seeder}(13); // 15 éléments au total
        $with15 = $this->queryCount($uri);

        $this->assertSame($with2, $with15, "{$uri} : {$with2} requêtes pour 2 éléments mais {$with15} pour 15 (N+1)");
    }

    public function test_poi_list_query_count_is_constant_for_an_authenticated_user_too(): void
    {
        $user = $this->seedUsers->first();

        $this->seedPois(2);
        $with2 = $this->queryCount('/api/pois?per_page=15', $user);

        $this->seedPois(13);
        $with15 = $this->queryCount('/api/pois?per_page=15', $user);

        $this->assertSame($with2, $with15, "Liste des lieux authentifiée : {$with2} requêtes pour 2 éléments, {$with15} pour 15");
    }

    public function test_other_poi_lists_have_no_n_plus_one_either(): void
    {
        $category = $this->seedCategories[0];

        foreach (["/api/pois/category/{$category->id}", '/api/pois/nearby?latitude=11.5&longitude=43.1&radius=100'] as $uri) {
            DB::table('pois')->delete();
            $this->seedPois(2);
            $with2 = $this->queryCount($uri);

            $this->seedPois(13);
            $with15 = $this->queryCount($uri);

            $this->assertSame($with2, $with15, "{$uri} : N+1 ({$with2} → {$with15})");
        }
    }

    // ------------------------------------------------------------------
    // Valeurs préchargées = valeurs réelles
    // ------------------------------------------------------------------

    public function test_favorites_count_and_is_favorited_are_exact_in_lists(): void
    {
        [$first, $second, $third] = $this->seedPois(3, withFavorites: false)->all();

        [$alice, $bob, $carol] = $this->seedUsers->all();
        $alice->addToFavorites($first);
        $bob->addToFavorites($first);
        $carol->addToFavorites($first);
        $alice->addToFavorites($second);

        // Anonyme d'abord (actingAs conserve l'utilisateur pour le reste du test).
        $anonymous = collect($this->getJson('/api/pois?per_page=15')->json('data.pois'))->keyBy('id');
        $asAlice = collect($this->actingAs($alice, 'sanctum')->getJson('/api/pois?per_page=15')->json('data.pois'))->keyBy('id');

        $this->assertSame(3, $asAlice[$first->id]['favorites_count']);
        $this->assertSame(1, $asAlice[$second->id]['favorites_count']);
        $this->assertSame(0, $asAlice[$third->id]['favorites_count']);

        $this->assertTrue($asAlice[$first->id]['is_favorited']);
        $this->assertTrue($asAlice[$second->id]['is_favorited']);
        $this->assertFalse($asAlice[$third->id]['is_favorited']);

        $this->assertSame(3, $anonymous[$first->id]['favorites_count']);
        $this->assertFalse($anonymous[$first->id]['is_favorited'], 'Un visiteur anonyme n\'a aucun favori');
    }

    public function test_poi_favorites_count_accessor_still_queries_when_not_preloaded(): void
    {
        $poi = $this->seedPois(1, withFavorites: false)->first();
        $this->seedUsers->each(fn (AppUser $u) => $u->addToFavorites($poi));

        $this->assertSame(3, Poi::find($poi->id)->favorites_count);
        $this->assertSame(3, Poi::withCount('favorites')->find($poi->id)->favorites_count);
    }

    // ------------------------------------------------------------------
    // Traductions : lecture en mémoire == requête SQL d'origine
    // ------------------------------------------------------------------

    public function test_translation_lookup_is_identical_with_and_without_eager_loading(): void
    {
        $poi = $this->seedPois(1)->first();
        $event = $this->seedEvents(1)->first();
        $tour = $this->seedTours(1)->first();
        $activity = $this->seedActivities(1)->first();
        $category = $this->seedCategories[0];
        $operator = $this->seedOperators[0];
        $media = Media::first();

        $subjects = [$poi, $event, $tour, $activity, $category, $operator, $media];

        foreach ($subjects as $subject) {
            $class = $subject::class;

            // fr/en existent ; ar n'existe que pour les lieux ; « de » et '' n'existent pas ; casse différente.
            foreach (['fr', 'en', 'ar', 'FR', 'En', 'de', null] as $locale) {
                $fresh = $class::find($subject->id)->translation($locale);
                $eager = $class::with('translations')->find($subject->id)->translation($locale);

                $this->assertSame(
                    $fresh?->only(['id', 'locale']),
                    $eager?->only(['id', 'locale']),
                    "{$class}::translation(".var_export($locale, true).') diffère avec eager loading'
                );
            }
        }
    }

    public function test_list_names_follow_accept_language_with_fallback(): void
    {
        $this->seedPois(1);

        $name = fn (string $lang) => $this->getJson('/api/pois?per_page=15', ['Accept-Language' => $lang])->json('data.pois.0.name');

        $this->assertSame('Lieu 1 (fr)', $name('fr'));
        $this->assertSame('Lieu 1 (en)', $name('en'));
        $this->assertSame('Lieu 1 (en)', $name('EN'));
        $this->assertSame('Lieu 1 (ar)', $name('ar'));
        $this->assertSame('Lieu 1 ('.config('app.fallback_locale').')', $name('de'));
    }

    public function test_other_lists_keep_their_documented_envelope_and_fields(): void
    {
        $this->seedEvents(2);
        $this->seedTours(2);
        $this->seedActivities(2);

        $this->getJson('/api/events?per_page=15')->assertOk()
            ->assertJsonStructure(['success', 'data' => ['events' => [['id', 'slug', 'title', 'featured_image', 'categories', 'tour_operator']], 'pagination', 'filters' => ['categories']]]);

        $this->getJson('/api/tours?per_page=15')->assertOk()
            ->assertJsonStructure(['success', 'data' => ['tours' => [['id', 'slug', 'title', 'tour_operator' => ['id', 'name', 'slug', 'logo'], 'featured_image']], 'pagination', 'filters' => ['operators', 'types', 'difficulties']]]);

        $this->getJson('/api/activities?per_page=15')->assertOk()
            ->assertJsonStructure(['success', 'data' => [['id', 'slug', 'title', 'featured_image', 'gallery', 'tour_operator']], 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    }
}
