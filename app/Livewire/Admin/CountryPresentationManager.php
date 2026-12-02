<?php

namespace App\Livewire\Admin;

use App\Models\CountryPresentationFact;
use App\Models\CountryPresentationPhoto;
use App\Models\CountryPresentationSection;
use App\Models\CountryPresentationSetting;
use App\Services\CountryPresentationPhotoImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Administration de l'écran « Présentation du pays » de l'app mobile :
 * carte d'accueil, en-tête, titres, chiffres clés, sections et photos (avec crédits).
 * FR obligatoire, EN/AR facultatifs (l'API retombe sur le français champ par champ).
 */
class CountryPresentationManager extends Component
{
    use WithFileUploads;

    public const LOCALES = CountryPresentationSetting::LOCALES;

    public const LOCALE_LABELS = ['fr' => 'Français', 'en' => 'English', 'ar' => 'العربية'];

    /** Langue affichée dans les formulaires et les listes. */
    public string $formLocale = 'fr';

    /** Modal ouvert : null | fact | section | photo */
    public ?string $activeModal = null;

    public array $settingsForm = [];

    public $cardPhotoId = null;

    public $heroPhotoId = null;

    public array $factForm = [];

    public array $sectionForm = [];

    public array $photoForm = [];

    /** Fichier envoyé pour une photo (traité par la médiathèque) */
    public $upload;

    public function mount(): void
    {
        $this->loadSettings();
        $this->resetForms();
    }

    public function render()
    {
        return view('livewire.admin.settings.country-presentation-manager', [
            'facts' => CountryPresentationFact::with('translations')->ordered()->get(),
            'sections' => CountryPresentationSection::with(['translations', 'photos'])->ordered()->get(),
            'photos' => CountryPresentationPhoto::with(['media', 'sections'])->ordered()->get(),
            'factIcons' => CountryPresentationFact::ICONS,
            'sectionIcons' => CountryPresentationSection::ICONS,
            'locales' => self::LOCALE_LABELS,
            'updatedAt' => CountryPresentationSetting::contentUpdatedAt(),
        ]);
    }

    public function setFormLocale(string $locale): void
    {
        if (in_array($locale, self::LOCALES, true)) {
            $this->formLocale = $locale;
        }
    }

    public function closeModal(): void
    {
        $this->activeModal = null;
        $this->resetForms();
        $this->resetValidation();
    }

    // ------------------------------------------------------------------
    // Carte, en-tête, titres
    // ------------------------------------------------------------------

    public function saveSettings(): void
    {
        $rules = [
            'cardPhotoId' => ['required', 'integer', Rule::exists('country_presentation_photos', 'id')],
            'heroPhotoId' => ['required', 'integer', Rule::exists('country_presentation_photos', 'id')],
        ];
        foreach (CountryPresentationSetting::TRANSLATABLE_FIELDS as $field) {
            $max = $field === 'card_teaser' ? 1000 : 255;
            $rules["settingsForm.*.{$field}"] = "nullable|string|max:{$max}";
            if (in_array($field, CountryPresentationSetting::REQUIRED_FIELDS, true)) {
                $rules["settingsForm.fr.{$field}"] = "required|string|max:{$max}";
            }
        }

        $this->validate($rules, $this->messages(), [
            'cardPhotoId' => 'photo de la carte',
            'heroPhotoId' => 'photo de l\'en-tête',
        ]);

        DB::transaction(function () {
            $setting = CountryPresentationSetting::instance();
            $setting->update(['card_photo_id' => $this->cardPhotoId, 'hero_photo_id' => $this->heroPhotoId]);
            $this->syncTranslations($setting, $this->settingsForm);
            $setting->touch();
        });

        session()->flash('message', 'Carte, en-tête et titres enregistrés.');
    }

    // ------------------------------------------------------------------
    // Chiffres clés
    // ------------------------------------------------------------------

    public function openFactModal(?int $id = null): void
    {
        $this->resetForms();
        $this->resetValidation();

        if ($id) {
            $fact = CountryPresentationFact::with('translations')->findOrFail($id);
            $this->factForm = [
                'id' => $fact->id,
                'slug' => $fact->slug,
                'icon' => $fact->icon,
                'is_active' => $fact->is_active,
                'label' => $this->translationValues($fact, 'label'),
                'value' => $this->translationValues($fact, 'value'),
            ];
        }

        $this->activeModal = 'fact';
    }

    public function saveFact(): void
    {
        $this->validate([
            'factForm.slug' => $this->slugRules('country_presentation_facts', $this->factForm['id']),
            'factForm.icon' => ['required', Rule::in(array_keys(CountryPresentationFact::ICONS))],
            'factForm.is_active' => 'boolean',
            'factForm.label.fr' => 'required|string|max:255',
            'factForm.label.*' => 'nullable|string|max:255',
            'factForm.value.fr' => 'required|string|max:100',
            'factForm.value.*' => 'nullable|string|max:100',
        ], $this->messages(), ['factForm.slug' => 'slug', 'factForm.icon' => 'icône']);

        DB::transaction(function () {
            $attributes = [
                'slug' => $this->factForm['slug'],
                'icon' => $this->factForm['icon'],
                'is_active' => (bool) $this->factForm['is_active'],
            ];

            if ($this->factForm['id']) {
                $fact = CountryPresentationFact::findOrFail($this->factForm['id']);
                $fact->update($attributes);
            } else {
                $fact = CountryPresentationFact::create($attributes + [
                    'sort_order' => (int) CountryPresentationFact::max('sort_order') + 1,
                ]);
            }

            $this->syncTranslations($fact, $this->perLocale([
                'label' => $this->factForm['label'],
                'value' => $this->factForm['value'],
            ]));
            $fact->touch();
        });

        session()->flash('message', 'Chiffre clé enregistré.');
        $this->closeModal();
    }

    public function toggleFact(int $id): void
    {
        $fact = CountryPresentationFact::findOrFail($id);
        $fact->update(['is_active' => ! $fact->is_active]);
    }

    public function moveFact(int $id, string $direction): void
    {
        $this->move(CountryPresentationFact::ordered()->get(), $id, $direction);
    }

    public function deleteFact(int $id): void
    {
        CountryPresentationFact::findOrFail($id)->delete();
        session()->flash('message', 'Chiffre clé supprimé.');
    }

    // ------------------------------------------------------------------
    // Sections
    // ------------------------------------------------------------------

    public function openSectionModal(?int $id = null): void
    {
        $this->resetForms();
        $this->resetValidation();

        if ($id) {
            $section = CountryPresentationSection::with(['translations', 'photos'])->findOrFail($id);
            $photoIds = $section->photos->pluck('id')->map(fn ($v) => (string) $v)->all();
            $this->sectionForm = [
                'id' => $section->id,
                'slug' => $section->slug,
                'icon' => $section->icon,
                'is_active' => $section->is_active,
                'title' => $this->translationValues($section, 'title'),
                'body' => $this->translationValues($section, 'body'),
                'photo_ids' => array_pad(array_slice($photoIds, 0, CountryPresentationSection::MAX_PHOTOS), CountryPresentationSection::MAX_PHOTOS, ''),
            ];
        }

        $this->activeModal = 'section';
    }

    public function saveSection(): void
    {
        $this->validate([
            'sectionForm.slug' => $this->slugRules('country_presentation_sections', $this->sectionForm['id']),
            'sectionForm.icon' => ['required', Rule::in(array_keys(CountryPresentationSection::ICONS))],
            'sectionForm.is_active' => 'boolean',
            'sectionForm.title.fr' => 'required|string|max:255',
            'sectionForm.title.*' => 'nullable|string|max:255',
            'sectionForm.body.fr' => 'required|string|max:10000',
            'sectionForm.body.*' => 'nullable|string|max:10000',
            'sectionForm.photo_ids' => 'array|max:'.CountryPresentationSection::MAX_PHOTOS,
            'sectionForm.photo_ids.*' => ['nullable', 'distinct', Rule::exists('country_presentation_photos', 'id')],
        ], $this->messages(), [
            'sectionForm.slug' => 'slug',
            'sectionForm.icon' => 'icône',
            'sectionForm.photo_ids.*' => 'photo',
        ]);

        DB::transaction(function () {
            $attributes = [
                'slug' => $this->sectionForm['slug'],
                'icon' => $this->sectionForm['icon'],
                'is_active' => (bool) $this->sectionForm['is_active'],
            ];

            if ($this->sectionForm['id']) {
                $section = CountryPresentationSection::findOrFail($this->sectionForm['id']);
                $section->update($attributes);
            } else {
                $section = CountryPresentationSection::create($attributes + [
                    'sort_order' => (int) CountryPresentationSection::max('sort_order') + 1,
                ]);
            }

            $this->syncTranslations($section, $this->perLocale([
                'title' => $this->sectionForm['title'],
                'body' => $this->sectionForm['body'],
            ]));

            $pivot = [];
            foreach (array_values(array_filter($this->sectionForm['photo_ids'], fn ($id) => $id !== '' && $id !== null)) as $position => $photoId) {
                $pivot[(int) $photoId] = ['sort_order' => $position + 1];
            }
            $section->photos()->sync($pivot);
            $section->touch();
        });

        session()->flash('message', 'Section enregistrée.');
        $this->closeModal();
    }

    public function toggleSection(int $id): void
    {
        $section = CountryPresentationSection::findOrFail($id);
        $section->update(['is_active' => ! $section->is_active]);
    }

    public function moveSection(int $id, string $direction): void
    {
        $this->move(CountryPresentationSection::ordered()->get(), $id, $direction);
    }

    public function deleteSection(int $id): void
    {
        CountryPresentationSection::findOrFail($id)->delete();
        session()->flash('message', 'Section supprimée.');
    }

    // ------------------------------------------------------------------
    // Photos
    // ------------------------------------------------------------------

    public function openPhotoModal(?int $id = null): void
    {
        $this->resetForms();
        $this->resetValidation();

        if ($id) {
            $photo = CountryPresentationPhoto::findOrFail($id);
            $this->photoForm = [
                'id' => $photo->id,
                'slug' => $photo->slug,
                'author' => $photo->author,
                'license' => $photo->license,
                'source_url' => $photo->source_url,
                'has_file' => $photo->media_id !== null,
            ];
        }

        $this->activeModal = 'photo';
    }

    public function savePhoto(): void
    {
        $importer = app(CountryPresentationPhotoImporter::class);
        $needsFile = ! $this->photoForm['id'] || ! $this->photoForm['has_file'];

        $this->validate([
            'photoForm.slug' => $this->slugRules('country_presentation_photos', $this->photoForm['id']),
            'photoForm.author' => 'required|string|max:255',
            'photoForm.license' => 'required|string|max:100',
            'photoForm.source_url' => 'required|string|max:500|url:http,https',
            'upload' => [$needsFile ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
        ], $this->messages(), [
            'photoForm.slug' => 'slug',
            'photoForm.author' => 'auteur',
            'photoForm.license' => 'licence',
            'photoForm.source_url' => 'lien source',
            'upload' => 'fichier',
        ]);

        try {
            // Fichier d'abord (médiathèque + variantes), hors transaction : écriture disque
            $media = $this->upload
                ? $importer->storeInMediaLibrary($this->upload->get(), $this->upload->getClientOriginalName(), 'Présentation du pays – '.$this->photoForm['slug'])
                : null;

            $attributes = [
                'slug' => $this->photoForm['slug'],
                'author' => $this->photoForm['author'],
                'license' => $this->photoForm['license'],
                'source_url' => $this->photoForm['source_url'],
            ] + ($media ? ['media_id' => $media->id] : []);

            if ($this->photoForm['id']) {
                CountryPresentationPhoto::findOrFail($this->photoForm['id'])->update($attributes);
            } else {
                CountryPresentationPhoto::create($attributes + [
                    'sort_order' => (int) CountryPresentationPhoto::max('sort_order') + 1,
                ]);
            }
        } catch (\Throwable $e) {
            $this->addError('upload', 'Envoi impossible : '.$e->getMessage());

            return;
        }

        session()->flash('message', 'Photo enregistrée.');
        $this->closeModal();
    }

    public function deletePhoto(int $id): void
    {
        $setting = CountryPresentationSetting::query()->orderBy('id')->first();
        if ($setting && in_array($id, [$setting->card_photo_id, $setting->hero_photo_id], true)) {
            session()->flash('error', 'Cette photo est utilisée par la carte ou l\'en-tête : choisissez-en une autre avant de la supprimer.');

            return;
        }

        // Le fichier reste dans la médiathèque ; la photo est retirée des sections
        CountryPresentationPhoto::findOrFail($id)->delete();
        session()->flash('message', 'Photo supprimée de la présentation (le fichier reste dans la médiathèque).');
    }

    // ------------------------------------------------------------------
    // Utilitaires
    // ------------------------------------------------------------------

    protected function messages(): array
    {
        return [
            'required' => 'Le champ :attribute est obligatoire.',
            '*.fr.required' => 'Ce champ est obligatoire en français.',
            'settingsForm.fr.*.required' => 'Ce champ est obligatoire en français.',
            'regex' => 'Le slug ne doit contenir que des minuscules, chiffres, tirets ou soulignés.',
            'unique' => 'Ce :attribute est déjà utilisé.',
            'in' => 'La valeur choisie pour :attribute n\'est pas autorisée.',
            'url' => 'Le :attribute doit être une adresse web valide.',
            'distinct' => 'La même photo est choisie deux fois.',
            'exists' => 'La :attribute choisie n\'existe pas.',
            'image' => 'Le fichier doit être une image.',
            'mimes' => 'Formats acceptés : JPG, PNG, WebP.',
            'upload.max' => 'Le fichier ne doit pas dépasser 20 Mo.',
        ];
    }

    private function slugRules(string $table, ?int $ignoreId): array
    {
        return [
            'required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
            Rule::unique($table, 'slug')->ignore($ignoreId),
        ];
    }

    private function loadSettings(): void
    {
        $setting = CountryPresentationSetting::with('translations')->orderBy('id')->first();

        foreach (self::LOCALES as $locale) {
            $translation = $setting?->translations->firstWhere('locale', $locale);
            foreach (CountryPresentationSetting::TRANSLATABLE_FIELDS as $field) {
                $this->settingsForm[$locale][$field] = $translation?->{$field} ?? '';
            }
        }

        $this->cardPhotoId = $setting?->card_photo_id;
        $this->heroPhotoId = $setting?->hero_photo_id;
    }

    private function resetForms(): void
    {
        $this->factForm = [
            'id' => null, 'slug' => '', 'icon' => array_key_first(CountryPresentationFact::ICONS), 'is_active' => true,
            'label' => $this->emptyTranslations(), 'value' => $this->emptyTranslations(),
        ];

        $this->sectionForm = [
            'id' => null, 'slug' => '', 'icon' => 'info', 'is_active' => true,
            'title' => $this->emptyTranslations(), 'body' => $this->emptyTranslations(),
            'photo_ids' => array_fill(0, CountryPresentationSection::MAX_PHOTOS, ''),
        ];

        $this->photoForm = [
            'id' => null, 'slug' => '', 'author' => '', 'license' => '', 'source_url' => '', 'has_file' => false,
        ];

        $this->upload = null;
    }

    private function emptyTranslations(): array
    {
        return array_fill_keys(self::LOCALES, '');
    }

    private function translationValues(Model $model, string $field): array
    {
        $values = $this->emptyTranslations();
        foreach ($model->translations as $translation) {
            if (array_key_exists($translation->locale, $values)) {
                $values[$translation->locale] = $translation->{$field} ?? '';
            }
        }

        return $values;
    }

    /**
     * ['label' => ['fr' => …]] → ['fr' => ['label' => …]]
     */
    private function perLocale(array $fieldsByName): array
    {
        $result = [];
        foreach (self::LOCALES as $locale) {
            foreach ($fieldsByName as $field => $values) {
                $result[$locale][$field] = $values[$locale] ?? '';
            }
        }

        return $result;
    }

    /**
     * Une ligne de traduction par langue renseignée ; une langue entièrement vide est supprimée
     * (l'API retombe alors sur le français). Valeurs non modifiées (pas de trim).
     */
    private function syncTranslations(Model $owner, array $values): void
    {
        foreach (self::LOCALES as $locale) {
            $fields = array_map(fn ($value) => $this->nullIfEmpty($value), $values[$locale] ?? []);

            if (count(array_filter($fields, fn ($value) => $value !== null)) === 0) {
                $owner->translations()->where('locale', $locale)->get()->each->delete();

                continue;
            }

            $owner->translations()->updateOrCreate(['locale' => $locale], $fields);
        }
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        return ($value === null || $value === '' || (is_string($value) && trim($value) === ''))
            ? null
            : (string) $value;
    }

    /**
     * Échange un élément avec son voisin puis renumérote sort_order (1..n).
     */
    private function move(Collection $models, int $id, string $direction): void
    {
        $list = $models->values()->all();
        $index = collect($list)->search(fn ($model) => $model->id === $id);
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index === false || ! isset($list[$target])) {
            return;
        }

        [$list[$index], $list[$target]] = [$list[$target], $list[$index]];

        DB::transaction(function () use ($list) {
            foreach (array_values($list) as $position => $model) {
                if ($model->sort_order !== $position + 1) {
                    $model->update(['sort_order' => $position + 1]);
                }
            }
        });
    }
}
