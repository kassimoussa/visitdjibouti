<?php

namespace App\Models;

use App\Traits\HasLoadedTranslations;
use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Section de l'écran « Infos pratiques » (Visa, Argent, Santé…).
 */
class PracticalInfoSection extends Model
{
    use HasLoadedTranslations;
    use PracticalInfoContent;

    /**
     * Clés d'icône reconnues par l'app mobile (libellés pour l'administration).
     */
    public const ICONS = [
        'visa' => 'Visa',
        'money' => 'Argent',
        'on_site' => 'Sur place',
        'climate' => 'Climat',
        'health' => 'Santé',
        'transport' => 'Transports',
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
        return $this->hasMany(PracticalInfoSectionTranslation::class, 'section_id');
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(PracticalInfoBlock::class, 'section_id')
            ->orderBy('sort_order')
            ->orderBy('id');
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
