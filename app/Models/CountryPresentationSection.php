<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use App\Traits\HasLoadedTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Section de texte de la page « Présentation du pays » (0 à 2 photos ordonnées).
 */
class CountryPresentationSection extends Model
{
    use CountryPresentationContent;
    use HasLoadedTranslations;

    public const MAX_PHOTOS = 2;

    /** Clés d'icône reconnues par l'app mobile (libellés pour l'administration). */
    public const ICONS = [
        'geography' => 'Géographie',
        'admin' => 'Administration',
        'relief' => 'Relief',
        'water' => 'Eau (lacs, îles)',
        'climate' => 'Climat',
        'coast' => 'Littoral',
        'info' => 'Information',
    ];

    protected $fillable = [
        'slug',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function translations(): HasMany
    {
        return $this->hasMany(CountryPresentationSectionTranslation::class, 'section_id');
    }

    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(
            CountryPresentationPhoto::class,
            'country_presentation_section_photo',
            'section_id',
            'photo_id'
        )
            ->using(CountryPresentationSectionPhoto::class)
            ->withPivot(['id', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderByPivot('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
