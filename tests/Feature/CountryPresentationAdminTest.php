<?php

namespace Tests\Feature;

use App\Livewire\Admin\CountryPresentationManager;
use App\Models\AdminUser;
use App\Models\CountryPresentationFact;
use App\Models\CountryPresentationPhoto;
use App\Models\CountryPresentationSection;
use App\Models\CountryPresentationSetting;
use App\Models\Role;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\SafeDatabaseTestCase;
use Tests\Support\SeedsCountryPresentation;

class CountryPresentationAdminTest extends SafeDatabaseTestCase
{
    use SeedsCountryPresentation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCountryPresentation();
    }

    public function test_settings_require_french_texts_and_photos(): void
    {
        Livewire::test(CountryPresentationManager::class)
            ->set('settingsForm.fr.card_title', '')
            ->set('heroPhotoId', '')
            ->call('saveSettings')
            ->assertHasErrors(['settingsForm.fr.card_title', 'heroPhotoId']);

        $relief = CountryPresentationPhoto::where('slug', 'relief')->value('id');

        Livewire::test(CountryPresentationManager::class)
            ->set('settingsForm.en.card_title', 'Explore Djibouti')
            ->set('settingsForm.ar.card_title', '')
            ->set('cardPhotoId', (string) $relief)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->getJson('/api/country-presentation', ['Accept-Language' => 'en'])
            ->assertJsonPath('data.country_presentation.card.title', 'Explore Djibouti')
            ->assertJsonPath('data.country_presentation.card.photo.slug', 'relief')
            ->assertJsonPath('data.country_presentation.credits.items.0.slug', 'relief');
    }

    public function test_fact_icon_and_slug_are_validated(): void
    {
        Livewire::test(CountryPresentationManager::class)
            ->call('openFactModal')
            ->set('factForm.slug', 'area')
            ->set('factForm.icon', 'rocket')
            ->call('saveFact')
            ->assertHasErrors(['factForm.slug' => 'unique', 'factForm.icon' => 'in', 'factForm.label.fr', 'factForm.value.fr']);

        Livewire::test(CountryPresentationManager::class)
            ->call('openFactModal')
            ->set('factForm.slug', 'population')
            ->set('factForm.icon', 'regions')
            ->set('factForm.label.fr', 'Population')
            ->set('factForm.value.fr', '1,1 million')
            ->call('saveFact')
            ->assertHasNoErrors();

        $this->assertSame(7, CountryPresentationFact::where('slug', 'population')->value('sort_order'));
    }

    public function test_section_accepts_up_to_two_distinct_ordered_photos(): void
    {
        $section = CountryPresentationSection::where('slug', 'geography')->first();
        $moucha = (string) CountryPresentationPhoto::where('slug', 'moucha')->value('id');
        $relief = (string) CountryPresentationPhoto::where('slug', 'relief')->value('id');

        Livewire::test(CountryPresentationManager::class)
            ->call('openSectionModal', $section->id)
            ->set('sectionForm.icon', 'unknown')
            ->set('sectionForm.photo_ids', [$moucha, $moucha])
            ->call('saveSection')
            ->assertHasErrors(['sectionForm.icon', 'sectionForm.photo_ids.0']);

        Livewire::test(CountryPresentationManager::class)
            ->call('openSectionModal', $section->id)
            ->set('sectionForm.photo_ids', [$moucha, $relief, $moucha])
            ->call('saveSection')
            ->assertHasErrors(['sectionForm.photo_ids']);

        Livewire::test(CountryPresentationManager::class)
            ->call('openSectionModal', $section->id)
            ->set('sectionForm.photo_ids', [$moucha, $relief])
            ->call('saveSection')
            ->assertHasNoErrors();

        $this->assertSame(['moucha', 'relief'], $section->fresh()->photos->pluck('slug')->all());
    }

    public function test_photo_requires_credits_and_is_processed_by_the_media_library(): void
    {
        Livewire::test(CountryPresentationManager::class)
            ->call('openPhotoModal')
            ->set('photoForm.slug', 'hero')
            ->call('savePhoto')
            ->assertHasErrors(['photoForm.slug' => 'unique', 'photoForm.author', 'photoForm.license', 'photoForm.source_url', 'upload']);

        Livewire::test(CountryPresentationManager::class)
            ->call('openPhotoModal')
            ->set('upload', UploadedFile::fake()->image('arta-plage.jpg', 1800, 1000))
            ->set('photoForm.slug', 'arta-beach')
            ->set('photoForm.author', 'Office du tourisme')
            ->set('photoForm.license', 'CC BY 4.0')
            ->set('photoForm.source_url', 'https://example.org/arta')
            ->call('savePhoto')
            ->assertHasNoErrors();

        $media = CountryPresentationPhoto::where('slug', 'arta-beach')->first()->media;
        $this->assertNotNull($media);
        $this->assertNotNull($media->thumbnail_path);
        $this->assertStringEndsWith('_w1200.webp', $media->medium_url);
    }

    public function test_photo_used_by_the_card_or_hero_cannot_be_deleted(): void
    {
        $hero = CountryPresentationPhoto::where('slug', 'hero')->first();
        $desert = CountryPresentationPhoto::where('slug', 'desert')->first();

        Livewire::test(CountryPresentationManager::class)->call('deletePhoto', $hero->id);
        $this->assertTrue(CountryPresentationPhoto::whereKey($hero->id)->exists());

        Livewire::test(CountryPresentationManager::class)->call('deletePhoto', $desert->id);
        $this->assertFalse(CountryPresentationPhoto::whereKey($desert->id)->exists());
        $this->assertTrue(\App\Models\Media::whereKey($desert->media_id)->exists());
        $this->assertSame([], CountryPresentationSection::where('slug', 'climate')->first()->photos->all());
    }

    public function test_reordering_facts_and_sections(): void
    {
        $coast = CountryPresentationFact::where('slug', 'coast')->first();
        $relief = CountryPresentationSection::where('slug', 'relief')->first();

        Livewire::test(CountryPresentationManager::class)
            ->call('moveFact', $coast->id, 'up')
            ->call('moveSection', $relief->id, 'down');

        $this->assertSame(['coast', 'area'], CountryPresentationFact::ordered()->limit(2)->pluck('slug')->all());
        $this->assertSame(
            ['geography', 'administrative-organization', 'lakes-and-islands', 'relief'],
            CountryPresentationSection::ordered()->limit(4)->pluck('slug')->all()
        );
    }

    public function test_settings_page_shows_the_country_presentation_tab_to_admins(): void
    {
        $this->get('/settings')->assertRedirect(route('login'));

        $admin = AdminUser::create([
            'name' => 'Admin',
            'username' => 'admin-cp',
            'email' => 'admin-cp@test.dj',
            'password' => 'password',
            'role_id' => Role::create(['name' => 'Admin', 'slug' => 'admin'])->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/settings')
            ->assertOk()
            ->assertSee('country-presentation-content', false)
            ->assertSeeLivewire(CountryPresentationManager::class);

        Livewire::test(CountryPresentationManager::class)
            ->assertSee('Djibouti en chiffres')
            ->call('setFormLocale', 'ar')
            ->assertSee('المساحة');

        $this->assertNotNull(CountryPresentationSetting::first());
    }
}
