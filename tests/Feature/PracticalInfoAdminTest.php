<?php

namespace Tests\Feature;

use App\Livewire\Admin\PracticalInfoManager;
use App\Models\AdminUser;
use App\Models\EmergencyNumber;
use App\Models\PracticalInfoBlock;
use App\Models\PracticalInfoSection;
use App\Models\Role;
use Database\Seeders\PracticalInfoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PracticalInfoAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PracticalInfoSeeder::class);
    }

    public function test_emergency_number_validation(): void
    {
        Livewire::test(PracticalInfoManager::class)
            ->call('openNumberModal')
            ->set('numberForm.number', '17')
            ->set('numberForm.tel', '17-abc')
            ->call('saveNumber')
            ->assertHasErrors(['numberForm.tel', 'numberForm.label.fr']);

        Livewire::test(PracticalInfoManager::class)
            ->call('openNumberModal')
            ->set('numberForm.number', '+253 21 00 00 00')
            ->set('numberForm.tel', '+25321000000')
            ->set('numberForm.label.fr', 'Test')
            ->set('numberForm.label.ar', 'اختبار')
            ->call('saveNumber')
            ->assertHasNoErrors();

        $number = EmergencyNumber::where('number', '+253 21 00 00 00')->first();
        $this->assertSame(7, $number->sort_order);
        $this->assertSame(['ar', 'fr'], $number->translations()->orderBy('locale')->pluck('locale')->all());
    }

    public function test_section_validation_and_creation(): void
    {
        Livewire::test(PracticalInfoManager::class)
            ->call('openSectionModal')
            ->set('sectionForm.slug', 'visa')
            ->set('sectionForm.icon', 'rocket')
            ->set('sectionForm.title.fr', 'Doublon')
            ->call('saveSection')
            ->assertHasErrors(['sectionForm.slug' => 'unique', 'sectionForm.icon' => 'in']);

        Livewire::test(PracticalInfoManager::class)
            ->call('openSectionModal')
            ->set('sectionForm.slug', 'security')
            ->set('sectionForm.icon', 'info')
            ->set('sectionForm.title.fr', 'Sécurité')
            ->call('saveSection')
            ->assertHasNoErrors();

        $this->assertSame(7, PracticalInfoSection::where('slug', 'security')->value('sort_order'));
    }

    public function test_link_block_requires_https_url(): void
    {
        $sectionId = PracticalInfoSection::where('slug', 'visa')->value('id');

        Livewire::test(PracticalInfoManager::class)
            ->call('selectSection', $sectionId)
            ->call('openBlockModal')
            ->set('blockForm.type', 'link')
            ->set('blockForm.fields.fr.label', 'Site')
            ->set('blockForm.url', 'http://example.com')
            ->call('saveBlock')
            ->assertHasErrors(['blockForm.url']);
    }

    public function test_bullets_block_with_items_is_created_and_exposed(): void
    {
        $sectionId = PracticalInfoSection::where('slug', 'climate')->value('id');
        $text = "Premier\u{00A0}: élément";

        Livewire::test(PracticalInfoManager::class)
            ->call('selectSection', $sectionId)
            ->call('openBlockModal')
            ->set('blockForm.type', 'bullets')
            ->set('blockForm.fields.fr.title', 'À emporter')
            ->call('addItem')
            ->call('addItem')
            ->set('blockForm.items.0.fr', $text)
            ->set('blockForm.items.1.fr', 'Second')
            ->set('blockForm.items.1.en', 'Second (EN)')
            ->call('moveItem', 1, 'up')
            ->call('saveBlock')
            ->assertHasNoErrors();

        $blocks = collect($this->getJson('/api/practical-info', ['Accept-Language' => 'en'])
            ->json('data.practical_info.sections'))->firstWhere('slug', 'climate')['blocks'];
        $created = end($blocks);

        $this->assertSame('bullets', $created['type']);
        $this->assertSame('À emporter', $created['title']);
        $this->assertSame(['Second (EN)', $text], $created['items']);
    }

    public function test_contacts_block_requires_valid_rows(): void
    {
        $sectionId = PracticalInfoSection::where('slug', 'health')->value('id');

        Livewire::test(PracticalInfoManager::class)
            ->call('selectSection', $sectionId)
            ->call('openBlockModal')
            ->set('blockForm.type', 'contacts')
            ->call('saveBlock')
            ->assertHasErrors(['blockForm.rows'])
            ->call('addRow')
            ->set('blockForm.rows.0.number', '21 00')
            ->set('blockForm.rows.0.tel', 'abc')
            ->call('saveBlock')
            ->assertHasErrors(['blockForm.rows.0.tel', 'blockForm.rows.0.label.fr']);
    }

    public function test_reordering_sections_and_blocks(): void
    {
        $money = PracticalInfoSection::where('slug', 'money')->first();

        Livewire::test(PracticalInfoManager::class)
            ->call('moveSection', $money->id, 'up');

        $this->assertSame(
            ['money', 'visa'],
            PracticalInfoSection::ordered()->limit(2)->pluck('slug')->all()
        );

        $blocks = PracticalInfoBlock::where('section_id', $money->id)->orderBy('sort_order')->pluck('id')->all();

        Livewire::test(PracticalInfoManager::class)
            ->call('selectSection', $money->id)
            ->call('moveBlock', $blocks[2], 'down');

        $this->assertSame(
            [$blocks[0], $blocks[1], $blocks[3], $blocks[2]],
            PracticalInfoBlock::where('section_id', $money->id)->orderBy('sort_order')->pluck('id')->all()
        );
    }

    public function test_editing_a_block_keeps_its_translations(): void
    {
        $block = PracticalInfoBlock::where('type', 'contacts')->whereHas('rows', null, '>=', 3)->first();
        $before = $this->getJson('/api/practical-info', ['Accept-Language' => 'ar'])->json();

        Livewire::test(PracticalInfoManager::class)
            ->call('selectSection', $block->section_id)
            ->call('openBlockModal', $block->id)
            ->assertSet('blockForm.type', 'contacts')
            ->call('saveBlock')
            ->assertHasNoErrors();

        $after = $this->getJson('/api/practical-info', ['Accept-Language' => 'ar'])->json();
        $this->assertSame(
            $before['data']['practical_info']['sections'],
            $after['data']['practical_info']['sections']
        );
    }

    public function test_settings_page_shows_the_practical_info_tab_to_admins(): void
    {
        $this->get('/settings')->assertRedirect(route('login'));

        $admin = AdminUser::create([
            'name' => 'Admin',
            'username' => 'admin-test',
            'email' => 'admin@test.dj',
            'password' => 'password',
            'role_id' => Role::create(['name' => 'Admin', 'slug' => 'admin'])->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/settings')
            ->assertOk()
            ->assertSee('practical-info-content', false)
            ->assertSeeLivewire(PracticalInfoManager::class);
    }

    public function test_settings_page_renders_the_component(): void
    {
        Livewire::test(PracticalInfoManager::class)
            ->assertSee('Infos pratiques')
            ->assertSee('Police secours')
            ->call('setFormLocale', 'ar')
            ->assertSee('نجدة الشرطة');
    }
}
