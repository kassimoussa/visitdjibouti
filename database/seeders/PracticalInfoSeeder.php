<?php

namespace Database\Seeders;

use App\Models\EmergencyNumber;
use App\Models\PracticalInfoBlock;
use App\Models\PracticalInfoSection;
use App\Models\PracticalInfoSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importe le contenu de l'écran « Infos pratiques » depuis
 * database/seeders/data/practical_info_seed.json.
 *
 * Idempotent : réglages et numéros mis à jour (clé : `number`), sections
 * mises à jour par `slug`, blocs d'une section remplacés. Les sections et numéros
 * ajoutés depuis l'administration (absents du fichier) sont conservés.
 *
 * php artisan db:seed --class=PracticalInfoSeeder
 */
class PracticalInfoSeeder extends Seeder
{
    public const DATA_FILE = 'seeders/data/practical_info_seed.json';

    public function run(): void
    {
        $data = $this->loadData();

        DB::transaction(function () use ($data) {
            $this->seedSettings($data['settings'] ?? []);
            $this->seedEmergencyNumbers($data['emergency_numbers'] ?? []);
            $this->seedSections($data['sections'] ?? []);
        });

        PracticalInfoSetting::flushCache();

        $this->command?->info(sprintf(
            'Infos pratiques : %d sections, %d blocs, %d numéros d\'urgence.',
            PracticalInfoSection::count(),
            PracticalInfoBlock::count(),
            EmergencyNumber::count(),
        ));
    }

    private function loadData(): array
    {
        $path = database_path(self::DATA_FILE);

        if (! is_file($path)) {
            throw new RuntimeException("Fichier introuvable : {$path}");
        }

        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    private function seedSettings(array $settings): void
    {
        $setting = PracticalInfoSetting::instance();

        $this->syncTranslations($setting, [
            'intro' => $settings['intro'] ?? null,
            'disclaimer' => $settings['disclaimer'] ?? null,
        ]);

        $setting->touch();
    }

    private function seedEmergencyNumbers(array $numbers): void
    {
        foreach ($numbers as $index => $data) {
            $number = EmergencyNumber::updateOrCreate(
                ['number' => $data['number']],
                [
                    'tel' => $data['tel'] ?? null,
                    'emphasize' => (bool) ($data['emphasize'] ?? false),
                    'sort_order' => $data['sort_order'] ?? $index + 1,
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]
            );

            $this->syncTranslations($number, ['label' => $data['label']]);
        }
    }

    private function seedSections(array $sections): void
    {
        foreach ($sections as $index => $data) {
            $section = PracticalInfoSection::updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'icon' => $data['icon'],
                    'sort_order' => $data['sort_order'] ?? $index + 1,
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]
            );

            $this->syncTranslations($section, ['title' => $data['title']]);

            // Remplacement complet des blocs (cascade sur items, lignes et traductions)
            $section->blocks()->delete();

            foreach ($data['blocks'] ?? [] as $blockIndex => $blockData) {
                $this->createBlock($section, $blockData, $blockIndex + 1);
            }
        }
    }

    private function createBlock(PracticalInfoSection $section, array $data, int $sortOrder): void
    {
        $type = $data['type'];

        if (! array_key_exists($type, PracticalInfoBlock::TYPES)) {
            throw new RuntimeException("Type de bloc inconnu : {$type}");
        }

        $block = $section->blocks()->create([
            'type' => $type,
            'url' => $data['url'] ?? null,
            'muted' => (bool) ($data['muted'] ?? false),
            'sort_order' => $data['sort_order'] ?? $sortOrder,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $fields = [];
        foreach (PracticalInfoBlock::TRANSLATABLE_FIELDS[$type] as $field) {
            $fields[$field] = $data[$field] ?? null;
        }
        $this->syncTranslations($block, $fields);

        foreach ($data['items'] ?? [] as $itemIndex => $itemText) {
            $item = $block->items()->create(['sort_order' => $itemIndex + 1]);
            $this->syncTranslations($item, ['text' => $itemText]);
        }

        foreach ($data['rows'] ?? [] as $rowIndex => $rowData) {
            $row = $block->rows()->create([
                'number' => $rowData['number'],
                'tel' => $rowData['tel'] ?? null,
                'emphasize' => (bool) ($rowData['emphasize'] ?? false),
                'sort_order' => $rowIndex + 1,
            ]);
            $this->syncTranslations($row, ['label' => $rowData['label']]);
        }
    }

    /**
     * $owner : modèle ayant une relation translations().
     * $fields : ['champ' => ['fr' => '…', 'en' => '…', 'ar' => '…'] | null].
     * Une ligne par locale ayant au moins une valeur ; les autres sont supprimées.
     * Les valeurs sont enregistrées telles quelles (aucun trim).
     */
    private function syncTranslations(Model $owner, array $fields): void
    {
        foreach (PracticalInfoSetting::LOCALES as $locale) {
            $values = [];
            foreach ($fields as $field => $translations) {
                $value = is_array($translations) ? ($translations[$locale] ?? null) : null;
                $values[$field] = ($value === '' ? null : $value);
            }

            if (count(array_filter($values, fn ($value) => $value !== null)) === 0) {
                $owner->translations()->where('locale', $locale)->get()
                    ->each(fn (Model $translation) => $translation->delete());

                continue;
            }

            $owner->translations()->updateOrCreate(['locale' => $locale], $values);
        }
    }
}
