<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use App\Traits\HasLoadedTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Chiffre clé de la grille « Djibouti en chiffres ».
 */
class CountryPresentationFact extends Model
{
    use CountryPresentationContent;
    use HasLoadedTranslations;

    /** Clés d'icône reconnues par l'app mobile (libellés pour l'administration). */
    public const ICONS = [
        'area' => 'Superficie',
        'coast' => 'Côtes',
        'borders' => 'Frontières',
        'regions' => 'Régions',
        'highest' => 'Point culminant',
        'lowest' => 'Point le plus bas',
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
        return $this->hasMany(CountryPresentationFactTranslation::class, 'fact_id');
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
