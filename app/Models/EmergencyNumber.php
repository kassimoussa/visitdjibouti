<?php

namespace App\Models;

use App\Traits\HasLoadedTranslations;
use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Numéro d'urgence affiché en tête de l'écran « Infos pratiques ».
 */
class EmergencyNumber extends Model
{
    use HasLoadedTranslations;
    use PracticalInfoContent;

    /**
     * Valeur composable : chiffres, « + » initial facultatif.
     */
    public const TEL_REGEX = '/^\+?[0-9]{2,15}$/';

    protected $fillable = [
        'number',
        'tel',
        'emphasize',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'emphasize' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function translations(): HasMany
    {
        return $this->hasMany(EmergencyNumberTranslation::class);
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
