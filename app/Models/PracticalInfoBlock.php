<?php

namespace App\Models;

use App\Traits\HasLoadedTranslations;
use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bloc de contenu d'une section « Infos pratiques ».
 *
 * Types :
 *  - paragraph : title?, text (paragraphes séparés par \n\n), muted
 *  - bullets   : title?, intro?, items[], note?
 *  - contacts  : title?, address?, rows[]
 *  - link      : label, url
 */
class PracticalInfoBlock extends Model
{
    use HasLoadedTranslations;
    use PracticalInfoContent;

    public const TYPE_PARAGRAPH = 'paragraph';

    public const TYPE_BULLETS = 'bullets';

    public const TYPE_CONTACTS = 'contacts';

    public const TYPE_LINK = 'link';

    public const TYPES = [
        self::TYPE_PARAGRAPH => 'Paragraphe',
        self::TYPE_BULLETS => 'Liste à puces',
        self::TYPE_CONTACTS => 'Contacts',
        self::TYPE_LINK => 'Lien',
    ];

    /**
     * Champs traduisibles utilisés par chaque type (colonnes de practical_info_block_translations).
     */
    public const TRANSLATABLE_FIELDS = [
        self::TYPE_PARAGRAPH => ['title', 'text'],
        self::TYPE_BULLETS => ['title', 'intro', 'note'],
        self::TYPE_CONTACTS => ['title', 'address'],
        self::TYPE_LINK => ['label'],
    ];

    protected $fillable = [
        'section_id',
        'type',
        'url',
        'muted',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'muted' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoSection::class, 'section_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(PracticalInfoBlockTranslation::class, 'block_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PracticalInfoBlockItem::class, 'block_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(PracticalInfoContactRow::class, 'block_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
