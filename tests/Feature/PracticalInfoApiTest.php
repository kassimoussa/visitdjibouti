<?php

namespace Tests\Feature;

use App\Models\EmergencyNumber;
use App\Models\PracticalInfoBlock;
use App\Models\PracticalInfoSection;
use Database\Seeders\PracticalInfoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PracticalInfoApiTest extends TestCase
{
    use RefreshDatabase;

    private const BLOCK_KEYS = [
        'paragraph' => ['id', 'type', 'title', 'text', 'muted'],
        'bullets' => ['id', 'type', 'title', 'intro', 'items', 'note'],
        'contacts' => ['id', 'type', 'title', 'address', 'rows'],
        'link' => ['id', 'type', 'label', 'url'],
    ];

    private array $seed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PracticalInfoSeeder::class);
        $this->seed = json_decode(
            file_get_contents(database_path(PracticalInfoSeeder::DATA_FILE)),
            true
        );
    }

    /**
     * Ne garde que la valeur « fr » des champs traduisibles du fichier source.
     */
    private function frenchOnly(mixed $value): mixed
    {
        if (is_array($value) && array_key_exists('fr', $value)) {
            return $value['fr'];
        }

        return is_array($value) ? array_map(fn ($v) => $this->frenchOnly($v), $value) : $value;
    }

    private function fetch(?string $locale = 'fr')
    {
        $headers = $locale === null ? [] : ['Accept-Language' => $locale];

        return $this->getJson('/api/practical-info', $headers);
    }

    public function test_it_returns_the_contract_structure(): void
    {
        $response = $this->fetch('fr');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('locale', 'fr')
            ->assertJsonStructure([
                'success',
                'locale',
                'data' => [
                    'practical_info' => [
                        'intro',
                        'disclaimer',
                        'emergency_numbers' => [['id', 'label', 'number', 'tel', 'emphasize']],
                        'sections' => [['id', 'slug', 'icon', 'title', 'blocks']],
                        'updated_at',
                    ],
                ],
            ]);

        $info = $response->json('data.practical_info');

        $this->assertCount(6, $info['sections']);
        $this->assertCount(6, $info['emergency_numbers']);
        $this->assertSame(22, collect($info['sections'])->sum(fn ($s) => count($s['blocks'])));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $info['updated_at']);

        $this->assertSame(
            ['id' => 1, 'label' => 'Police secours', 'number' => '17', 'tel' => '17', 'emphasize' => true],
            array_merge($info['emergency_numbers'][0], ['id' => 1])
        );
    }

    public function test_every_block_contains_all_keys_of_its_type(): void
    {
        $sections = $this->fetch('fr')->json('data.practical_info.sections');
        $seenTypes = [];

        foreach ($sections as $section) {
            $this->assertContains($section['icon'], array_keys(PracticalInfoSection::ICONS));

            foreach ($section['blocks'] as $block) {
                $seenTypes[$block['type']] = true;
                $this->assertSame(self::BLOCK_KEYS[$block['type']], array_keys($block), "Bloc {$block['type']} #{$block['id']}");

                match ($block['type']) {
                    'paragraph' => $this->assertTrue(is_string($block['text']) && $block['text'] !== '' && is_bool($block['muted'])),
                    'bullets' => $this->assertTrue(is_array($block['items']) && count($block['items']) > 0),
                    'contacts' => collect($block['rows'])->each(
                        fn ($row) => $this->assertSame(['label', 'number', 'tel', 'emphasize'], array_keys($row))
                    ),
                    'link' => $this->assertStringStartsWith('https://', $block['url']),
                };
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::BLOCK_KEYS), array_keys($seenTypes));
    }

    public function test_optional_fields_are_null_or_empty_but_present(): void
    {
        $section = PracticalInfoSection::where('slug', 'visa')->first();
        $bullets = $section->blocks()->create(['type' => 'bullets', 'sort_order' => 99]);
        $bullets->translations()->create(['locale' => 'fr', 'title' => null]);
        $contacts = $section->blocks()->create(['type' => 'contacts', 'sort_order' => 100]);

        $blocks = collect($this->fetch('fr')->json('data.practical_info.sections'))
            ->firstWhere('slug', 'visa')['blocks'];

        $this->assertSame(
            ['id' => $bullets->id, 'type' => 'bullets', 'title' => null, 'intro' => null, 'items' => [], 'note' => null],
            $blocks[count($blocks) - 2]
        );
        $this->assertSame(
            ['id' => $contacts->id, 'type' => 'contacts', 'title' => null, 'address' => null, 'rows' => []],
            $blocks[count($blocks) - 1]
        );
    }

    public function test_content_is_localized_in_french_english_and_arabic(): void
    {
        $visa = $this->seed['sections'][0];
        $bullets = $visa['blocks'][2];

        foreach (['fr', 'en', 'ar'] as $locale) {
            $info = $this->fetch($locale)
                ->assertOk()
                ->assertJsonPath('locale', $locale)
                ->json('data.practical_info');

            $this->assertSame($this->seed['settings']['intro'][$locale], $info['intro']);
            $this->assertSame($this->seed['settings']['disclaimer'][$locale], $info['disclaimer']);
            $this->assertSame($this->seed['emergency_numbers'][0]['label'][$locale], $info['emergency_numbers'][0]['label']);
            $this->assertSame($visa['title'][$locale], $info['sections'][0]['title']);
            $this->assertSame($visa['blocks'][1]['label'][$locale], $info['sections'][0]['blocks'][1]['label']);
            $this->assertSame(
                array_column($bullets['items'], $locale),
                $info['sections'][0]['blocks'][2]['items']
            );
        }

        $this->assertSame('Visa et formalités d’entrée', $this->fetch('fr')->json('data.practical_info.sections.0.title'));
        $this->assertSame('Visa and entry requirements', $this->fetch('en')->json('data.practical_info.sections.0.title'));
        $this->assertSame('التأشيرة وشروط الدخول', $this->fetch('ar')->json('data.practical_info.sections.0.title'));
    }

    public function test_accept_language_variants_resolve_to_supported_locale(): void
    {
        $this->fetch('en-US,en;q=0.9')->assertJsonPath('locale', 'en');
        $this->fetch('ar-DJ')->assertJsonPath('locale', 'ar');
        $this->fetch('de')->assertJsonPath('locale', 'fr');
        $this->fetch('*')->assertJsonPath('locale', 'fr');
        // Symfony envoie « en-us » par défaut dans les tests : on force un en-tête vide
        $this->fetch('')->assertJsonPath('locale', 'fr')
            ->assertJsonPath('data.practical_info.sections.0.title', 'Visa et formalités d’entrée');
    }

    public function test_missing_translations_fall_back_to_french(): void
    {
        $section = PracticalInfoSection::where('slug', 'visa')->first();

        // Traduction EN de la section absente → titre FR
        $section->translations()->where('locale', 'en')->first()->delete();

        // Traduction AR présente mais champ vide → repli champ par champ sur le FR
        $paragraph = $section->blocks()->where('type', 'paragraph')->orderBy('sort_order')->first();
        $paragraph->translations()->where('locale', 'ar')->first()->update(['text' => '']);

        // Numéro sans aucune traduction EN
        EmergencyNumber::orderBy('sort_order')->first()->translations()->where('locale', 'en')->first()->delete();

        $en = $this->fetch('en')->json('data.practical_info');
        $this->assertSame('Visa et formalités d’entrée', $en['sections'][0]['title']);
        $this->assertSame('Police secours', $en['emergency_numbers'][0]['label']);
        $this->assertSame('Fire brigade', $en['emergency_numbers'][1]['label']);

        $ar = $this->fetch('ar')->json('data.practical_info');
        $this->assertSame($this->seed['sections'][0]['blocks'][0]['text']['fr'], $ar['sections'][0]['blocks'][0]['text']);
        $this->assertSame('التأشيرة وشروط الدخول', $ar['sections'][0]['title']);
    }

    public function test_inactive_elements_are_excluded(): void
    {
        PracticalInfoSection::where('slug', 'climate')->first()->update(['is_active' => false]);
        $visa = PracticalInfoSection::where('slug', 'visa')->first();
        $link = $visa->blocks()->where('type', 'link')->first();
        $link->update(['is_active' => false]);
        EmergencyNumber::where('number', '18')->first()->update(['is_active' => false]);

        $info = $this->fetch('fr')->json('data.practical_info');

        $this->assertNotContains('climate', array_column($info['sections'], 'slug'));
        $this->assertCount(5, $info['sections']);
        $this->assertNotContains($link->id, array_column($info['sections'][0]['blocks'], 'id'));
        $this->assertCount(3, $info['sections'][0]['blocks']);
        $this->assertNotContains('18', array_column($info['emergency_numbers'], 'number'));
    }

    public function test_items_are_sorted_by_sort_order(): void
    {
        $info = $this->fetch('fr')->json('data.practical_info');
        $this->assertSame(
            ['visa', 'money', 'on-site', 'climate', 'health', 'transport'],
            array_column($info['sections'], 'slug')
        );
        $this->assertSame(['17', '18'], array_slice(array_column($info['emergency_numbers'], 'number'), 0, 2));

        PracticalInfoSection::where('slug', 'transport')->first()->update(['sort_order' => 0]);
        EmergencyNumber::where('number', '18')->first()->update(['sort_order' => 0]);
        $visa = PracticalInfoSection::where('slug', 'visa')->first();
        $lastBlock = $visa->blocks()->get()->last();
        $lastBlock->update(['sort_order' => 0]);
        $item = $visa->blocks()->where('type', 'bullets')->first()->items()->get()->last();
        $item->update(['sort_order' => 0]);

        $info = $this->fetch('fr')->json('data.practical_info');
        $this->assertSame('transport', $info['sections'][0]['slug']);
        $this->assertSame('18', $info['emergency_numbers'][0]['number']);

        $visaBlocks = collect($info['sections'])->firstWhere('slug', 'visa')['blocks'];
        $this->assertSame($lastBlock->id, $visaBlocks[0]['id']);
        $this->assertSame('2 formulaires de demande de visa', collect($visaBlocks)->firstWhere('type', 'bullets')['items'][0]);
    }

    public function test_non_breaking_spaces_and_paragraph_breaks_are_preserved(): void
    {
        $expected = [];
        foreach ($this->seed['sections'] as $sectionIndex => $section) {
            foreach ($section['blocks'] as $blockIndex => $block) {
                if ($block['type'] === 'paragraph' && str_contains($block['text']['fr'], "\n\n")) {
                    $expected[] = [$sectionIndex, $blockIndex, $block['text']['fr']];
                }
            }
        }
        $this->assertNotEmpty($expected);

        $response = $this->fetch('fr');
        foreach ($expected as [$sectionIndex, $blockIndex, $text]) {
            $this->assertSame($text, $response->json("data.practical_info.sections.{$sectionIndex}.blocks.{$blockIndex}.text"));
        }

        // Espaces insécables (U+00A0) : autant dans la réponse que dans le fichier source
        $nbsp = "\u{00A0}";
        $seedCount = substr_count(json_encode($this->seed['sections'], JSON_UNESCAPED_UNICODE), $nbsp);
        $apiCount = substr_count(json_encode($response->json('data.practical_info.sections'), JSON_UNESCAPED_UNICODE), $nbsp);
        $this->assertGreaterThan(0, $seedCount);
        $this->assertSame(
            substr_count(json_encode(array_map(fn ($s) => $this->frenchOnly($s), $this->seed['sections']), JSON_UNESCAPED_UNICODE), $nbsp),
            $apiCount
        );
    }

    public function test_cache_is_invalidated_and_updated_at_moves_on_changes(): void
    {
        Carbon::setTestNow(now()->addHour());
        $first = $this->fetch('en')->json('data.practical_info');
        $this->fetch('fr');

        $section = PracticalInfoSection::where('slug', 'visa')->first();
        $section->translations()->where('locale', 'en')->first()->update(['title' => 'Visas']);

        $this->assertSame('Visas', $this->fetch('en')->json('data.practical_info.sections.0.title'));

        // Une suppression doit aussi faire avancer updated_at
        Carbon::setTestNow(now()->addDay());
        PracticalInfoBlock::where('section_id', $section->id)->where('type', 'link')->first()->delete();

        $after = $this->fetch('fr')->json('data.practical_info');
        $this->assertCount(3, $after['sections'][0]['blocks']);
        $this->assertGreaterThan($first['updated_at'], $after['updated_at']);
        $this->assertSame(now()->utc()->format('Y-m-d\TH:i:s\Z'), $after['updated_at']);

        Carbon::setTestNow();
    }

    public function test_authentication_behaves_like_the_organization_endpoint(): void
    {
        // /api/organization est public : aucun token requis (pas de 401)
        $this->assertNotSame(401, $this->getJson('/api/organization')->status());

        $this->getJson('/api/practical-info')->assertOk();
        $this->getJson('/api/practical-info', ['Authorization' => 'Bearer whatever'])->assertOk();
    }

    public function test_it_returns_empty_lists_when_no_content_exists(): void
    {
        PracticalInfoSection::query()->delete();
        EmergencyNumber::query()->delete();
        \App\Models\PracticalInfoSetting::query()->delete();

        $this->fetch('fr')
            ->assertOk()
            ->assertJsonPath('data.practical_info.intro', '')
            ->assertJsonPath('data.practical_info.disclaimer', '')
            ->assertJsonPath('data.practical_info.sections', [])
            ->assertJsonPath('data.practical_info.emergency_numbers', [])
            ->assertJsonPath('data.practical_info.updated_at', null);
    }
}
