<?php

namespace Tests\Feature;

use App\Models\EmergencyNumber;
use App\Models\PracticalInfoBlock;
use App\Models\PracticalInfoBlockItem;
use App\Models\PracticalInfoBlockTranslation;
use App\Models\PracticalInfoContactRow;
use App\Models\PracticalInfoSection;
use App\Models\PracticalInfoSetting;
use Database\Seeders\PracticalInfoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PracticalInfoSeederTest extends TestCase
{
    use RefreshDatabase;

    private function counts(): array
    {
        return [
            'settings' => PracticalInfoSetting::count(),
            'sections' => PracticalInfoSection::count(),
            'blocks' => PracticalInfoBlock::count(),
            'block_translations' => PracticalInfoBlockTranslation::count(),
            'items' => PracticalInfoBlockItem::count(),
            'rows' => PracticalInfoContactRow::count(),
            'emergency_numbers' => EmergencyNumber::count(),
        ];
    }

    public function test_it_imports_the_expected_content(): void
    {
        $this->seed(PracticalInfoSeeder::class);

        $counts = $this->counts();
        $this->assertSame(1, $counts['settings']);
        $this->assertSame(6, $counts['sections']);
        $this->assertSame(22, $counts['blocks']);
        $this->assertSame(6, $counts['emergency_numbers']);
    }

    public function test_it_is_idempotent(): void
    {
        $this->seed(PracticalInfoSeeder::class);
        $first = $this->counts();

        $this->seed(PracticalInfoSeeder::class);

        $this->assertSame($first, $this->counts());
    }

    public function test_it_keeps_content_added_from_the_admin(): void
    {
        $this->seed(PracticalInfoSeeder::class);
        $extra = PracticalInfoSection::create(['slug' => 'custom', 'icon' => 'info', 'sort_order' => 10]);

        $this->seed(PracticalInfoSeeder::class);

        $this->assertTrue(PracticalInfoSection::whereKey($extra->id)->exists());
        $this->assertSame(7, PracticalInfoSection::count());
        $this->assertSame(22, PracticalInfoBlock::count());
    }
}
