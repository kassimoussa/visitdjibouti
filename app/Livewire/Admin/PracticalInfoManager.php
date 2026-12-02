<?php

namespace App\Livewire\Admin;

use App\Models\EmergencyNumber;
use App\Models\PracticalInfoBlock;
use App\Models\PracticalInfoSection;
use App\Models\PracticalInfoSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Administration de l'écran « Infos pratiques » de l'app mobile :
 * réglages, numéros d'urgence, sections et blocs (FR obligatoire, EN/AR facultatifs).
 *
 * Les textes sont enregistrés tels quels (pas de trim) pour conserver
 * espaces insécables et sauts de paragraphe (\n\n).
 */
class PracticalInfoManager extends Component
{
    public const LOCALES = PracticalInfoSetting::LOCALES;

    public const LOCALE_LABELS = ['fr' => 'Français', 'en' => 'English', 'ar' => 'العربية'];

    /** Langue affichée dans les formulaires et les listes. */
    public string $formLocale = 'fr';

    /** Modal ouvert : null | number | section | block */
    public ?string $activeModal = null;

    public ?int $selectedSectionId = null;

    public array $settingsForm = [];

    public array $numberForm = [];

    public array $sectionForm = [];

    public array $blockForm = [];

    public function mount(): void
    {
        $this->loadSettings();
        $this->resetForms();
        $this->selectedSectionId = PracticalInfoSection::ordered()->value('id');
    }

    public function render()
    {
        $numbers = EmergencyNumber::with('translations')->ordered()->get();
        $sections = PracticalInfoSection::with('translations')->withCount('blocks')->ordered()->get();

        $selectedSection = $this->selectedSectionId
            ? PracticalInfoSection::with([
                'translations',
                'blocks.translations',
                'blocks.items.translations',
                'blocks.rows.translations',
            ])->find($this->selectedSectionId)
            : null;

        return view('livewire.admin.settings.practical-info-manager', [
            'numbers' => $numbers,
            'sections' => $sections,
            'selectedSection' => $selectedSection,
            'icons' => PracticalInfoSection::ICONS,
            'blockTypes' => PracticalInfoBlock::TYPES,
            'locales' => self::LOCALE_LABELS,
            'updatedAt' => PracticalInfoSetting::contentUpdatedAt(),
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
    // Réglages
    // ------------------------------------------------------------------

    public function saveSettings(): void
    {
        $this->validate([
            'settingsForm.fr.intro' => 'required|string|max:2000',
            'settingsForm.fr.disclaimer' => 'required|string|max:2000',
            'settingsForm.*.intro' => 'nullable|string|max:2000',
            'settingsForm.*.disclaimer' => 'nullable|string|max:2000',
        ], [
            'settingsForm.fr.intro.required' => 'L\'introduction en français est obligatoire.',
            'settingsForm.fr.disclaimer.required' => 'L\'avertissement en français est obligatoire.',
        ]);

        DB::transaction(function () {
            $setting = PracticalInfoSetting::instance();
            $this->syncTranslations($setting, $this->settingsForm);
            $setting->touch();
        });

        session()->flash('message', 'Réglages des infos pratiques enregistrés.');
    }

    // ------------------------------------------------------------------
    // Numéros d'urgence
    // ------------------------------------------------------------------

    public function openNumberModal(?int $id = null): void
    {
        $this->resetForms();
        $this->resetValidation();

        if ($id) {
            $number = EmergencyNumber::with('translations')->findOrFail($id);
            $this->numberForm = [
                'id' => $number->id,
                'number' => $number->number,
                'tel' => $number->tel ?? '',
                'emphasize' => $number->emphasize,
                'is_active' => $number->is_active,
                'label' => $this->translationValues($number, 'label'),
            ];
        }

        $this->activeModal = 'number';
    }

    public function saveNumber(): void
    {
        $this->validate([
            'numberForm.number' => 'required|string|max:50',
            'numberForm.tel' => ['nullable', 'string', 'regex:'.EmergencyNumber::TEL_REGEX],
            'numberForm.emphasize' => 'boolean',
            'numberForm.is_active' => 'boolean',
            'numberForm.label.fr' => 'required|string|max:255',
            'numberForm.label.*' => 'nullable|string|max:255',
        ], $this->messages(), [
            'numberForm.number' => 'numéro affiché',
            'numberForm.tel' => 'numéro composable',
        ]);

        DB::transaction(function () {
            $attributes = [
                'number' => $this->numberForm['number'],
                'tel' => $this->nullIfEmpty($this->numberForm['tel']),
                'emphasize' => (bool) $this->numberForm['emphasize'],
                'is_active' => (bool) $this->numberForm['is_active'],
            ];

            if ($this->numberForm['id']) {
                $number = EmergencyNumber::findOrFail($this->numberForm['id']);
                $number->update($attributes);
            } else {
                $number = EmergencyNumber::create($attributes + [
                    'sort_order' => (int) EmergencyNumber::max('sort_order') + 1,
                ]);
            }

            $this->syncTranslations($number, $this->perLocale(['label' => $this->numberForm['label']]));
            $number->touch();
        });

        session()->flash('message', 'Numéro d\'urgence enregistré.');
        $this->closeModal();
    }

    public function toggleNumber(int $id): void
    {
        $number = EmergencyNumber::findOrFail($id);
        $number->update(['is_active' => ! $number->is_active]);
    }

    public function moveNumber(int $id, string $direction): void
    {
        $this->move(EmergencyNumber::ordered()->get(), $id, $direction);
    }

    public function deleteNumber(int $id): void
    {
        EmergencyNumber::findOrFail($id)->delete();
        session()->flash('message', 'Numéro d\'urgence supprimé.');
    }

    // ------------------------------------------------------------------
    // Sections
    // ------------------------------------------------------------------

    public function selectSection(int $id): void
    {
        $this->selectedSectionId = $id;
    }

    public function openSectionModal(?int $id = null): void
    {
        $this->resetForms();
        $this->resetValidation();

        if ($id) {
            $section = PracticalInfoSection::with('translations')->findOrFail($id);
            $this->sectionForm = [
                'id' => $section->id,
                'slug' => $section->slug,
                'icon' => $section->icon,
                'is_active' => $section->is_active,
                'title' => $this->translationValues($section, 'title'),
            ];
        }

        $this->activeModal = 'section';
    }

    public function saveSection(): void
    {
        $this->validate([
            'sectionForm.slug' => [
                'required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
                Rule::unique('practical_info_sections', 'slug')->ignore($this->sectionForm['id']),
            ],
            'sectionForm.icon' => ['required', Rule::in(array_keys(PracticalInfoSection::ICONS))],
            'sectionForm.is_active' => 'boolean',
            'sectionForm.title.fr' => 'required|string|max:255',
            'sectionForm.title.*' => 'nullable|string|max:255',
        ], $this->messages(), [
            'sectionForm.slug' => 'slug',
            'sectionForm.icon' => 'icône',
        ]);

        DB::transaction(function () {
            $attributes = [
                'slug' => $this->sectionForm['slug'],
                'icon' => $this->sectionForm['icon'],
                'is_active' => (bool) $this->sectionForm['is_active'],
            ];

            if ($this->sectionForm['id']) {
                $section = PracticalInfoSection::findOrFail($this->sectionForm['id']);
                $section->update($attributes);
            } else {
                $section = PracticalInfoSection::create($attributes + [
                    'sort_order' => (int) PracticalInfoSection::max('sort_order') + 1,
                ]);
            }

            $this->syncTranslations($section, $this->perLocale(['title' => $this->sectionForm['title']]));
            $section->touch();
            $this->selectedSectionId = $section->id;
        });

        session()->flash('message', 'Section enregistrée.');
        $this->closeModal();
    }

    public function toggleSection(int $id): void
    {
        $section = PracticalInfoSection::findOrFail($id);
        $section->update(['is_active' => ! $section->is_active]);
    }

    public function moveSection(int $id, string $direction): void
    {
        $this->move(PracticalInfoSection::ordered()->get(), $id, $direction);
    }

    public function deleteSection(int $id): void
    {
        PracticalInfoSection::findOrFail($id)->delete();

        if ($this->selectedSectionId === $id) {
            $this->selectedSectionId = PracticalInfoSection::ordered()->value('id');
        }

        session()->flash('message', 'Section et blocs supprimés.');
    }

    // ------------------------------------------------------------------
    // Blocs
    // ------------------------------------------------------------------

    public function openBlockModal(?int $id = null): void
    {
        if (! $this->selectedSectionId) {
            return;
        }

        $this->resetForms();
        $this->resetValidation();

        if ($id) {
            $block = PracticalInfoBlock::with(['translations', 'items.translations', 'rows.translations'])
                ->where('section_id', $this->selectedSectionId)
                ->findOrFail($id);

            $fields = [];
            foreach (self::LOCALES as $locale) {
                $translation = $block->translations->firstWhere('locale', $locale);
                foreach (['title', 'text', 'intro', 'note', 'label', 'address'] as $field) {
                    $fields[$locale][$field] = $translation?->{$field} ?? '';
                }
            }

            $this->blockForm = [
                'id' => $block->id,
                'type' => $block->type,
                'url' => $block->url ?? '',
                'muted' => $block->muted,
                'is_active' => $block->is_active,
                'fields' => $fields,
                'items' => $block->items
                    ->map(fn ($item) => $this->translationValues($item, 'text'))
                    ->values()
                    ->all(),
                'rows' => $block->rows
                    ->map(fn ($row) => [
                        'number' => $row->number,
                        'tel' => $row->tel ?? '',
                        'emphasize' => $row->emphasize,
                        'label' => $this->translationValues($row, 'label'),
                    ])
                    ->values()
                    ->all(),
            ];
        }

        $this->activeModal = 'block';
    }

    public function addItem(): void
    {
        $this->blockForm['items'][] = $this->emptyTranslations();
    }

    public function removeItem(int $index): void
    {
        unset($this->blockForm['items'][$index]);
        $this->blockForm['items'] = array_values($this->blockForm['items']);
    }

    public function moveItem(int $index, string $direction): void
    {
        $this->blockForm['items'] = $this->swap($this->blockForm['items'], $index, $direction);
    }

    public function addRow(): void
    {
        $this->blockForm['rows'][] = ['number' => '', 'tel' => '', 'emphasize' => false, 'label' => $this->emptyTranslations()];
    }

    public function removeRow(int $index): void
    {
        unset($this->blockForm['rows'][$index]);
        $this->blockForm['rows'] = array_values($this->blockForm['rows']);
    }

    public function moveRow(int $index, string $direction): void
    {
        $this->blockForm['rows'] = $this->swap($this->blockForm['rows'], $index, $direction);
    }

    public function saveBlock(): void
    {
        $type = $this->blockForm['type'] ?? null;

        $rules = [
            'blockForm.type' => ['required', Rule::in(array_keys(PracticalInfoBlock::TYPES))],
            'blockForm.is_active' => 'boolean',
            'blockForm.fields.*.title' => 'nullable|string|max:255',
        ];

        switch ($type) {
            case PracticalInfoBlock::TYPE_PARAGRAPH:
                $rules['blockForm.fields.fr.text'] = 'required|string|max:10000';
                $rules['blockForm.fields.*.text'] = 'nullable|string|max:10000';
                $rules['blockForm.muted'] = 'boolean';
                break;
            case PracticalInfoBlock::TYPE_BULLETS:
                $rules['blockForm.fields.*.intro'] = 'nullable|string|max:2000';
                $rules['blockForm.fields.*.note'] = 'nullable|string|max:2000';
                $rules['blockForm.items'] = 'required|array|min:1';
                $rules['blockForm.items.*.fr'] = 'required|string|max:1000';
                $rules['blockForm.items.*.en'] = 'nullable|string|max:1000';
                $rules['blockForm.items.*.ar'] = 'nullable|string|max:1000';
                break;
            case PracticalInfoBlock::TYPE_CONTACTS:
                $rules['blockForm.fields.*.address'] = 'nullable|string|max:1000';
                $rules['blockForm.rows'] = 'required|array|min:1';
                $rules['blockForm.rows.*.number'] = 'required|string|max:50';
                $rules['blockForm.rows.*.tel'] = ['nullable', 'string', 'regex:'.EmergencyNumber::TEL_REGEX];
                $rules['blockForm.rows.*.emphasize'] = 'boolean';
                $rules['blockForm.rows.*.label.fr'] = 'required|string|max:255';
                $rules['blockForm.rows.*.label.*'] = 'nullable|string|max:255';
                break;
            case PracticalInfoBlock::TYPE_LINK:
                $rules['blockForm.fields.fr.label'] = 'required|string|max:255';
                $rules['blockForm.fields.*.label'] = 'nullable|string|max:255';
                $rules['blockForm.url'] = 'required|string|max:255|url:https';
                break;
        }

        $this->validate($rules, $this->messages(), [
            'blockForm.url' => 'URL',
            'blockForm.rows.*.tel' => 'numéro composable',
            'blockForm.rows.*.number' => 'numéro affiché',
        ]);

        DB::transaction(function () use ($type) {
            $attributes = [
                'type' => $type,
                'url' => $type === PracticalInfoBlock::TYPE_LINK ? $this->blockForm['url'] : null,
                'muted' => $type === PracticalInfoBlock::TYPE_PARAGRAPH && $this->blockForm['muted'],
                'is_active' => (bool) $this->blockForm['is_active'],
            ];

            if ($this->blockForm['id']) {
                $block = PracticalInfoBlock::where('section_id', $this->selectedSectionId)
                    ->findOrFail($this->blockForm['id']);
                $block->update($attributes);
            } else {
                $block = PracticalInfoBlock::create($attributes + [
                    'section_id' => $this->selectedSectionId,
                    'sort_order' => (int) PracticalInfoBlock::where('section_id', $this->selectedSectionId)->max('sort_order') + 1,
                ]);
            }

            // Seuls les champs du type courant sont conservés
            $allowed = PracticalInfoBlock::TRANSLATABLE_FIELDS[$type];
            $fields = [];
            foreach (self::LOCALES as $locale) {
                foreach (['title', 'text', 'intro', 'note', 'label', 'address'] as $field) {
                    $fields[$locale][$field] = in_array($field, $allowed, true)
                        ? ($this->blockForm['fields'][$locale][$field] ?? '')
                        : '';
                }
            }
            $this->syncTranslations($block, $fields);

            // Items et lignes : remplacement complet dans l'ordre du formulaire
            $block->items()->delete();
            $block->rows()->delete();

            if ($type === PracticalInfoBlock::TYPE_BULLETS) {
                foreach (array_values($this->blockForm['items']) as $index => $item) {
                    $model = $block->items()->create(['sort_order' => $index + 1]);
                    $this->syncTranslations($model, $this->perLocale(['text' => $item]));
                }
            }

            if ($type === PracticalInfoBlock::TYPE_CONTACTS) {
                foreach (array_values($this->blockForm['rows']) as $index => $row) {
                    $model = $block->rows()->create([
                        'number' => $row['number'],
                        'tel' => $this->nullIfEmpty($row['tel'] ?? ''),
                        'emphasize' => (bool) ($row['emphasize'] ?? false),
                        'sort_order' => $index + 1,
                    ]);
                    $this->syncTranslations($model, $this->perLocale(['label' => $row['label']]));
                }
            }

            $block->touch();
        });

        session()->flash('message', 'Bloc enregistré.');
        $this->closeModal();
    }

    public function toggleBlock(int $id): void
    {
        $block = PracticalInfoBlock::where('section_id', $this->selectedSectionId)->findOrFail($id);
        $block->update(['is_active' => ! $block->is_active]);
    }

    public function moveBlock(int $id, string $direction): void
    {
        $blocks = PracticalInfoBlock::where('section_id', $this->selectedSectionId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $this->move($blocks, $id, $direction);
    }

    public function deleteBlock(int $id): void
    {
        PracticalInfoBlock::where('section_id', $this->selectedSectionId)->findOrFail($id)->delete();
        session()->flash('message', 'Bloc supprimé.');
    }

    // ------------------------------------------------------------------
    // Utilitaires
    // ------------------------------------------------------------------

    protected function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            '*.fr.required' => 'Ce champ est obligatoire en français.',
            'numberForm.label.fr.required' => 'Le libellé en français est obligatoire.',
            'sectionForm.title.fr.required' => 'Le titre en français est obligatoire.',
            'blockForm.rows.*.label.fr.required' => 'Le libellé en français est obligatoire.',
            'blockForm.items.*.fr.required' => 'Le texte en français est obligatoire.',
            'blockForm.items.required' => 'Ajoutez au moins un élément.',
            'blockForm.rows.required' => 'Ajoutez au moins une ligne.',
            'regex' => 'Le :attribute doit contenir uniquement des chiffres (2 à 15), avec un « + » initial facultatif.',
            'sectionForm.slug.regex' => 'Le slug ne doit contenir que des minuscules, chiffres, tirets ou soulignés.',
            'sectionForm.slug.unique' => 'Ce slug est déjà utilisé.',
            'in' => 'La valeur choisie pour :attribute n\'est pas autorisée.',
            'url' => 'L\':attribute doit être une adresse https valide.',
        ];
    }

    private function loadSettings(): void
    {
        $setting = PracticalInfoSetting::with('translations')->orderBy('id')->first();

        foreach (self::LOCALES as $locale) {
            $translation = $setting?->translations->firstWhere('locale', $locale);
            $this->settingsForm[$locale] = [
                'intro' => $translation->intro ?? '',
                'disclaimer' => $translation->disclaimer ?? '',
            ];
        }
    }

    private function resetForms(): void
    {
        $this->numberForm = [
            'id' => null, 'number' => '', 'tel' => '', 'emphasize' => false, 'is_active' => true,
            'label' => $this->emptyTranslations(),
        ];

        $this->sectionForm = [
            'id' => null, 'slug' => '', 'icon' => 'info', 'is_active' => true,
            'title' => $this->emptyTranslations(),
        ];

        $fields = [];
        foreach (self::LOCALES as $locale) {
            $fields[$locale] = array_fill_keys(['title', 'text', 'intro', 'note', 'label', 'address'], '');
        }

        $this->blockForm = [
            'id' => null, 'type' => PracticalInfoBlock::TYPE_PARAGRAPH, 'url' => '', 'muted' => false,
            'is_active' => true, 'fields' => $fields, 'items' => [], 'rows' => [],
        ];
    }

    private function emptyTranslations(): array
    {
        return array_fill_keys(self::LOCALES, '');
    }

    /**
     * ['fr' => '…', 'en' => '…', 'ar' => '…'] pour un champ du modèle.
     */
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
     * Une ligne de traduction par langue renseignée ; une langue entièrement vide
     * est supprimée (l'API retombe alors sur le français). Valeurs non modifiées (pas de trim).
     *
     * @param  array  $values  ['fr' => ['champ' => '…'], 'en' => […], 'ar' => […]]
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

        if ($index === false) {
            return;
        }

        $list = $this->swap($list, $index, $direction);

        DB::transaction(function () use ($list) {
            foreach ($list as $position => $model) {
                if ($model->sort_order !== $position + 1) {
                    $model->update(['sort_order' => $position + 1]);
                }
            }
        });
    }

    private function swap(array $list, int $index, string $direction): array
    {
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if (! isset($list[$index], $list[$target])) {
            return array_values($list);
        }

        [$list[$index], $list[$target]] = [$list[$target], $list[$index]];

        return array_values($list);
    }
}
