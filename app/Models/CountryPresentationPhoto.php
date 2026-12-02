<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Photo de l'écran « Présentation du pays ». Le fichier et ses variantes
 * (miniature ~400 px, version moyenne ~1 200 px) sont dans la médiathèque.
 *
 * Les licences CC BY / CC BY-SA imposent de toujours fournir auteur, licence et page d'origine.
 */
class CountryPresentationPhoto extends Model
{
    use CountryPresentationContent;

    protected $fillable = [
        'slug',
        'media_id',
        'author',
        'license',
        'source_url',
        'import_from',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(
            CountryPresentationSection::class,
            'country_presentation_section_photo',
            'photo_id',
            'section_id'
        )->using(CountryPresentationSectionPhoto::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Une photo n'est publiable que si son fichier est dans la médiathèque.
     */
    public function isAvailable(): bool
    {
        return $this->media !== null && ! empty($this->media->url);
    }

    /**
     * Forme d'une photo dans l'API (URL absolues ; variantes = original tant qu'elles n'existent pas).
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'url' => $this->media->url,
            'thumbnail_url' => $this->media->thumbnail_url,
            'medium_url' => $this->media->medium_url,
            'author' => $this->author,
            'license' => $this->license,
            'source_url' => $this->source_url,
        ];
    }
}
