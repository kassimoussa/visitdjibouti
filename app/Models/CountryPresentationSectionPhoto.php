<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Lien ordonné section ↔ photo (modèle de pivot pour que attach/detach/sync invalident le cache).
 */
class CountryPresentationSectionPhoto extends Pivot
{
    use CountryPresentationContent;

    protected $table = 'country_presentation_section_photo';

    public $incrementing = true;

    protected $casts = [
        'sort_order' => 'integer',
    ];
}
