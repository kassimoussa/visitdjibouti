<?php

namespace Tests\Feature;

use App\Models\CountryPresentationFact;
use App\Models\CountryPresentationPhoto;
use App\Models\CountryPresentationSection;
use App\Models\CountryPresentationSetting;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache;
use Tests\Support\SafeDatabaseTestCase;
use Tests\Support\SeedsCountryPresentation;

class CountryPresentationApiTest extends SafeDatabaseTestCase
{
    use SeedsCountryPresentation;

    private const PHOTO_KEYS = ['id', 'slug', 'url', 'thumbnail_url', 'medium_url', 'author', 'license', 'source_url'];

    protected function setUp(): void
    {
        parent::setUp();

        // Drapeau statique de Livewire : posé par un composant d'un test précédent (même processus),
        // il ajouterait « Cache-Control: no-store » à toutes les réponses. Réinitialisé à chaque requête en production.
        SupportDisablingBackButtonCache::$disableBackButtonCache = false;

        $this->seedCountryPresentation();
    }

    private function fetch(string $locale = 'fr', array $headers = [])
    {
        return $this->getJson('/api/country-presentation', ['Accept-Language' => $locale] + $headers);
    }

    private function assertPhoto(array $photo): void
    {
        $this->assertSame(self::PHOTO_KEYS, array_keys($photo));
        foreach (['url', 'thumbnail_url', 'medium_url', 'source_url'] as $key) {
            $this->assertMatchesRegularExpression('#^https?://#', $photo[$key], "{$photo['slug']}.{$key} doit être absolue");
        }
        foreach (['author', 'license'] as $key) {
            $this->assertNotSame('', $photo[$key]);
        }
    }

    public function test_it_returns_the_contract_structure(): void
    {
        $response = $this->fetch('fr')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertHeader('Cache-Control', 'max-age=3600, public');

        $data = $response->json('data.country_presentation');

        $this->assertSame(['updated_at', 'card', 'hero', 'facts_title', 'facts', 'sections', 'credits'], array_keys($data));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $data['updated_at']);

        $this->assertSame(['title', 'subtitle', 'teaser', 'photo'], array_keys($data['card']));
        $this->assertSame(['title', 'subtitle', 'photo'], array_keys($data['hero']));
        $this->assertPhoto($data['card']['photo']);
        $this->assertPhoto($data['hero']['photo']);
        $this->assertSame('hero', $data['card']['photo']['slug']);

        // Variantes WebP de la médiathèque, distinctes de l'original
        $this->assertStringEndsWith('_w400.webp', $data['card']['photo']['thumbnail_url']);
        $this->assertStringEndsWith('_w1200.webp', $data['card']['photo']['medium_url']);
        $this->assertStringNotContainsString('wikimedia', $data['card']['photo']['url']);

        $this->assertCount(6, $data['facts']);
        foreach ($data['facts'] as $fact) {
            $this->assertSame(['slug', 'icon', 'label', 'value'], array_keys($fact));
            $this->assertArrayHasKey($fact['icon'], CountryPresentationFact::ICONS);
        }

        $this->assertCount(6, $data['sections']);
        foreach ($data['sections'] as $section) {
            $this->assertSame(['slug', 'icon', 'title', 'body', 'photos'], array_keys($section));
            $this->assertArrayHasKey($section['icon'], CountryPresentationSection::ICONS);
            $this->assertLessThanOrEqual(2, count($section['photos']));
            array_map(fn ($photo) => $this->assertPhoto($photo), $section['photos']);
        }

        $withPhotos = collect($data['sections'])->filter(fn ($s) => $s['photos'] !== []);
        $this->assertCount(4, $withPhotos);
        $this->assertSame(['geography', 'administrative-organization'], collect($data['sections'])->where('photos', [])->pluck('slug')->values()->all());
        $this->assertSame(['lake-assal', 'lake-abbe'], array_column(collect($data['sections'])->firstWhere('slug', 'lakes-and-islands')['photos'], 'slug'));

        $this->assertSame(['title', 'source', 'items'], array_keys($data['credits']));
        $this->assertCount(7, $data['credits']['items']);
        array_map(fn ($photo) => $this->assertPhoto($photo), $data['credits']['items']);
    }

    public function test_content_is_localized_and_unknown_languages_fall_back_to_french(): void
    {
        foreach (['fr', 'en', 'ar'] as $locale) {
            $data = $this->fetch($locale)->assertOk()->assertJsonPath('locale', $locale)->json('data.country_presentation');

            $this->assertSame($this->countrySeed['card']['title'][$locale], $data['card']['title']);
            $this->assertSame($this->countrySeed['card']['teaser'][$locale], $data['card']['teaser']);
            $this->assertSame($this->countrySeed['hero']['subtitle'][$locale], $data['hero']['subtitle']);
            $this->assertSame($this->countrySeed['facts_title'][$locale], $data['facts_title']);
            $this->assertSame($this->countrySeed['facts'][0]['value'][$locale], $data['facts'][0]['value']);
            $this->assertSame($this->countrySeed['sections'][3]['body'][$locale], $data['sections'][3]['body']);
            $this->assertSame($this->countrySeed['credits']['title'][$locale], $data['credits']['title']);
        }

        $this->assertSame('Découvrir Djibouti', $this->fetch('fr')->json('data.country_presentation.card.title'));
        $this->assertSame('Discover Djibouti', $this->fetch('en')->json('data.country_presentation.card.title'));
        $this->assertSame('اكتشف جيبوتي', $this->fetch('ar')->json('data.country_presentation.card.title'));

        foreach (['de', 'es-ES', '*', ''] as $header) {
            $this->fetch($header)
                ->assertJsonPath('locale', 'fr')
                ->assertJsonPath('data.country_presentation.card.title', 'Découvrir Djibouti');
        }
        $this->fetch('en-US,en;q=0.9')->assertJsonPath('locale', 'en');
    }

    public function test_missing_translations_fall_back_to_french_field_by_field(): void
    {
        // Section : traduction EN absente → titre et texte FR
        $section = CountryPresentationSection::where('slug', 'relief')->first();
        $section->translations()->where('locale', 'en')->first()->delete();

        // Chiffre clé : libellé AR présent, valeur AR vide → libellé AR + valeur FR
        $fact = CountryPresentationFact::where('slug', 'area')->first();
        $fact->translations()->where('locale', 'ar')->first()->update(['value' => null]);

        // Réglages : accroche EN vide → accroche FR, titre EN conservé
        CountryPresentationSetting::first()->translations()->where('locale', 'en')->first()->update(['card_teaser' => '']);

        $en = $this->fetch('en')->json('data.country_presentation');
        $relief = collect($en['sections'])->firstWhere('slug', 'relief');
        $this->assertSame('Relief', $relief['title']);
        $this->assertSame($this->countrySeed['sections'][2]['body']['fr'], $relief['body']);
        $this->assertSame($this->countrySeed['card']['teaser']['fr'], $en['card']['teaser']);
        $this->assertSame('Discover Djibouti', $en['card']['title']);

        $ar = $this->fetch('ar')->json('data.country_presentation');
        $this->assertSame('المساحة', $ar['facts'][0]['label']);
        $this->assertSame($this->countrySeed['facts'][0]['value']['fr'], $ar['facts'][0]['value']);
        $this->assertSame('التضاريس', collect($ar['sections'])->firstWhere('slug', 'relief')['title']);
    }

    public function test_inactive_elements_are_excluded_and_sort_order_is_respected(): void
    {
        CountryPresentationFact::where('slug', 'regions')->first()->update(['is_active' => false]);
        CountryPresentationSection::where('slug', 'climate')->first()->update(['is_active' => false]);
        CountryPresentationFact::where('slug', 'lowest')->first()->update(['sort_order' => 0]);
        CountryPresentationSection::where('slug', 'coast-and-biodiversity')->first()->update(['sort_order' => 0]);

        // Inversion des deux photos de « Lacs et îles »
        $lakes = CountryPresentationSection::where('slug', 'lakes-and-islands')->first();
        $ids = $lakes->photos->pluck('id')->all();
        $lakes->photos()->updateExistingPivot($ids[0], ['sort_order' => 5]);

        $data = $this->fetch('fr')->json('data.country_presentation');

        $this->assertSame(['lowest', 'area', 'coast', 'borders', 'highest'], array_column($data['facts'], 'slug'));
        $this->assertSame(
            ['coast-and-biodiversity', 'geography', 'administrative-organization', 'relief', 'lakes-and-islands'],
            array_column($data['sections'], 'slug')
        );
        $this->assertSame(['lake-abbe', 'lake-assal'], array_column($data['sections'][4]['photos'], 'slug'));

        // La photo « desert » n'apparaît plus que dans une section inactive : absente des crédits
        $this->assertNotContains('desert', array_column($data['credits']['items'], 'slug'));
    }

    public function test_credits_list_each_photo_once_in_display_order(): void
    {
        // La photo de l'en-tête (déjà sur la carte) est aussi ajoutée à une section
        $hero = CountryPresentationPhoto::where('slug', 'hero')->first();
        CountryPresentationSection::where('slug', 'geography')->first()->photos()->attach($hero->id, ['sort_order' => 1]);

        $data = $this->fetch('fr')->json('data.country_presentation');
        $slugs = array_column($data['credits']['items'], 'slug');

        $this->assertSame(array_unique($slugs), $slugs);
        $this->assertSame(['hero', 'relief', 'lake-assal', 'lake-abbe', 'desert', 'maskali', 'moucha'], $slugs);
        $this->assertSame('hero', $data['sections'][0]['photos'][0]['slug']);
    }

    public function test_it_is_public_and_accepts_an_anonymous_token(): void
    {
        $this->getJson('/api/country-presentation')->assertOk();

        $token = $this->postJson('/api/auth/anonymous', ['device_id' => 'test-device-cp'])->json('data.token');
        $this->assertNotEmpty($token);

        $this->getJson('/api/country-presentation', ['Authorization' => "Bearer {$token}", 'Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.country_presentation.card.title', 'Discover Djibouti');
    }

    public function test_it_never_calls_wikimedia_during_an_api_request(): void
    {
        $before = count(Http::recorded());

        $this->fetch('fr')->assertOk();
        $this->fetch('ar')->assertOk();

        $this->assertCount($before, Http::recorded());
    }

    public function test_cache_is_invalidated_when_content_changes(): void
    {
        $this->fetch('en')->assertJsonPath('data.country_presentation.facts_title', 'Djibouti in numbers');

        CountryPresentationSetting::first()->translations()->where('locale', 'en')->first()->update(['facts_title' => 'Key figures']);

        $this->fetch('en')->assertJsonPath('data.country_presentation.facts_title', 'Key figures');
    }

    public function test_it_returns_404_when_nothing_is_configured(): void
    {
        CountryPresentationSetting::query()->delete();

        $this->fetch('fr')->assertNotFound()->assertExactJson([
            'success' => false,
            'message' => 'Country presentation not configured',
        ]);
    }

    public function test_it_returns_404_when_the_hero_photo_has_no_file(): void
    {
        CountryPresentationPhoto::where('slug', 'hero')->first()->update(['media_id' => null]);

        $this->fetch('fr')->assertNotFound()->assertJsonPath('success', false);
    }
}
