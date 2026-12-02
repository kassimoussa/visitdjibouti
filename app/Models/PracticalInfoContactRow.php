<?php

namespace App\Models;

use App\Traits\HasLoadedTranslations;
use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ligne d'un bloc « contacts » (libellé traduisible + numéro).
 */
class PracticalInfoContactRow extends Model
{
    use HasLoadedTranslations;
    use PracticalInfoContent;

    protected $fillable = [
        'block_id',
        'number',
        'tel',
        'emphasize',
        'sort_order',
    ];

    protected $casts = [
        'emphasize' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function block(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoBlock::class, 'block_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(PracticalInfoContactRowTranslation::class, 'row_id');
    }
}
