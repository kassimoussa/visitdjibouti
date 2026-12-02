<?php

namespace App\Services;

use App\Models\CountryPresentationFact;
use App\Models\CountryPresentationPhoto;
use App\Models\CountryPresentationSection;
use App\Models\CountryPresentationSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importe les textes et métadonnées de l'écran « Présentation du pays »
 * (format de database/seeders/data/country_presentation_seed.json).
 *
 * Idempotent (clé : slug). Sans $overwrite, un élément déjà présent n'est pas modifié :
 * les changements faits dans l'administration sont conservés. Seul ce qui manque est créé
 * (et une photo de carte / d'en-tête vide est renseignée). Avec $overwrite, les éléments
 * du fichier sont remis à l'identique ; ce qui a été ajouté dans l'administration est gardé.
 *
 * Les fichiers des photos ne sont pas téléchargés ici (voir CountryPresentationPhotoImporter).
 */
class CountryPresentationContentImporter
{
    public const DATA_FILE = 'seeders/data/country_presentation_seed.json';

    private array $stats = [];

    public static function loadDefaultData(): array
    {
        $path = database_path(self::DATA_FILE);

        if (! is_file($path)) {
            throw new RuntimeException("Fichier introuvable : {$path}");
        }

        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, array{created: int, updated: int, kept: int}>
     */
    public function import(array $data, bool $overwrite = false): array
    {
        $this->stats = [];
        $this->validate($data);

        DB::transaction(function () use ($data, $overwrite) {
            $photos = $this->importPhotos($data['photos'], $overwrite);
            $this->importSettings($data, $photos, $overwrite);
            $this->importFacts($data['facts'], $overwrite);
            $this->importSections($data['sections'], $photos, $overwrite);
        });

        CountryPresentationSetting::flushCache();

        return $this->stats;
    }

    private function validate(array $data): void
    {
        foreach (['photos', 'card', 'hero', 'facts_title', 'facts', 'sections', 'credits'] as $key) {
            if (! array_key_exists($key, $data)) {
                throw new RuntimeException("Clé « {$key} » absente du fichier");
            }
        }

        $slugs = array_column($data['photos'], 'slug');
        $references = [$data['card']['photo'], $data['hero']['photo']];
        foreach ($data['sections'] as $section) {
            array_push($references, ...($section['photos'] ?? []));

            if (count($section['photos'] ?? []) > CountryPresentationSection::MAX_PHOTOS) {
                throw new RuntimeException("Section « {$section['slug']} » : plus de ".CountryPresentationSection::MAX_PHOTOS.' photos');
            }
            if (! array_key_exists($section['icon'], CountryPresentationSection::ICONS)) {
                throw new RuntimeException("Icône de section inconnue : {$section['icon']}");
            }
        }
        foreach ($data['facts'] as $fact) {
            if (! array_key_exists($fact['icon'], CountryPresentationFact::ICONS)) {
                throw new RuntimeException("Icône de chiffre clé inconnue : {$fact['icon']}");
            }
        }

        foreach (array_unique($references) as $slug) {
            if (! in_array($slug, $slugs, true)) {
                throw new RuntimeException("Photo « {$slug} » référencée mais absente de photos[]");
            }
        }
    }

    /**
     * @return array<string, CountryPresentationPhoto> photos indexées par slug
     */
    private function importPhotos(array $photos, bool $overwrite): array
    {
        $bySlug = [];

        foreach ($photos as $index => $data) {
            $attributes = [
                'author' => $data['author'],
                'license' => $data['license'],
                'source_url' => $data['source_url'],
                'import_from' => $data['import_from'] ?? null,
                'sort_order' => $data['sort_order'] ?? $index + 1,
            ];

            $photo = CountryPresentationPhoto::where('slug', $data['slug'])->first();

            if (! $photo) {
                $photo = CountryPresentationPhoto::create(['slug' => $data['slug']] + $attributes);
                $this->count('photos', 'created');
            } elseif ($overwrite) {
                $photo->update($attributes);
                $this->count('photos', 'updated');
            } else {
                $this->count('photos', 'kept');
            }

            $bySlug[$photo->slug] = $photo;
        }

        return $bySlug;
    }

    private function importSettings(array $data, array $photos, bool $overwrite): void
    {
        $fields = [
            'card_title' => $data['card']['title'] ?? null,
            'card_subtitle' => $data['card']['subtitle'] ?? null,
            'card_teaser' => $data['card']['teaser'] ?? null,
            'hero_title' => $data['hero']['title'] ?? null,
            'hero_subtitle' => $data['hero']['subtitle'] ?? null,
            'facts_title' => $data['facts_title'] ?? null,
            'credits_title' => $data['credits']['title'] ?? null,
            'credits_source' => $data['credits']['source'] ?? null,
        ];
        $photoIds = [
            'card_photo_id' => $photos[$data['card']['photo']]->id,
            'hero_photo_id' => $photos[$data['hero']['photo']]->id,
        ];

        $setting = CountryPresentationSetting::query()->orderBy('id')->first();

        if (! $setting) {
            $setting = CountryPresentationSetting::create($photoIds);
            $this->syncTranslations($setting, $fields);
            $this->count('settings', 'created');

            return;
        }

        if ($overwrite) {
            $setting->update($photoIds);
            $this->syncTranslations($setting, $fields);
            $setting->touch();
            $this->count('settings', 'updated');

            return;
        }

        // Photo de carte / d'en-tête vide (photo supprimée dans l'administration) : on la rétablit
        $missing = array_filter($photoIds, fn ($id, $column) => $setting->{$column} === null, ARRAY_FILTER_USE_BOTH);
        if ($missing !== []) {
            $setting->update($missing);
        }
        $this->count('settings', 'kept');
    }

    private function importFacts(array $facts, bool $overwrite): void
    {
        foreach ($facts as $index => $data) {
            $attributes = [
                'icon' => $data['icon'],
                'sort_order' => $data['sort_order'] ?? $index + 1,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];
            $fields = ['label' => $data['label'], 'value' => $data['value']];

            $fact = CountryPresentationFact::where('slug', $data['slug'])->first();

            if (! $fact) {
                $fact = CountryPresentationFact::create(['slug' => $data['slug']] + $attributes);
                $this->syncTranslations($fact, $fields);
                $this->count('facts', 'created');
            } elseif ($overwrite) {
                $fact->update($attributes);
                $this->syncTranslations($fact, $fields);
                $fact->touch();
                $this->count('facts', 'updated');
            } else {
                $this->count('facts', 'kept');
            }
        }
    }

    private function importSections(array $sections, array $photos, bool $overwrite): void
    {
        foreach ($sections as $index => $data) {
            $attributes = [
                'icon' => $data['icon'],
                'sort_order' => $data['sort_order'] ?? $index + 1,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];
            $fields = ['title' => $data['title'], 'body' => $data['body']];

            $pivot = [];
            foreach (array_values($data['photos'] ?? []) as $position => $slug) {
                $pivot[$photos[$slug]->id] = ['sort_order' => $position + 1];
            }

            $section = CountryPresentationSection::where('slug', $data['slug'])->first();

            if (! $section) {
                $section = CountryPresentationSection::create(['slug' => $data['slug']] + $attributes);
                $this->syncTranslations($section, $fields);
                $section->photos()->sync($pivot);
                $this->count('sections', 'created');
            } elseif ($overwrite) {
                $section->update($attributes);
                $this->syncTranslations($section, $fields);
                $section->photos()->sync($pivot);
                $section->touch();
                $this->count('sections', 'updated');
            } else {
                $this->count('sections', 'kept');
            }
        }
    }

    /**
     * $fields : ['champ' => ['fr' => '…', 'en' => '…', 'ar' => '…'] | null].
     * Une ligne par locale ayant au moins une valeur ; les autres sont supprimées. Aucun trim.
     */
    private function syncTranslations(Model $owner, array $fields): void
    {
        foreach (CountryPresentationSetting::LOCALES as $locale) {
            $values = [];
            foreach ($fields as $field => $translations) {
                $value = is_array($translations) ? ($translations[$locale] ?? null) : null;
                $values[$field] = ($value === '' ? null : $value);
            }

            if (count(array_filter($values, fn ($value) => $value !== null)) === 0) {
                $owner->translations()->where('locale', $locale)->get()->each->delete();

                continue;
            }

            $owner->translations()->updateOrCreate(['locale' => $locale], $values);
        }
    }

    private function count(string $type, string $what): void
    {
        $this->stats[$type] ??= ['created' => 0, 'updated' => 0, 'kept' => 0];
        $this->stats[$type][$what]++;
    }
}
