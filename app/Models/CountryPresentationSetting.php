<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use App\Traits\HasLoadedTranslations;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réglages de l'écran « Présentation du pays » (enregistrement unique) :
 * textes de la carte d'accueil, de l'en-tête, titre des chiffres clés et crédits.
 *
 * Porte aussi les utilitaires communs à l'écran (cache API, date de mise à jour).
 */
class CountryPresentationSetting extends Model
{
    use CountryPresentationContent;
    use HasLoadedTranslations;

    public const LOCALES = ['fr', 'en', 'ar'];

    /** Champs traduisibles (colonnes de country_presentation_setting_translations). */
    public const TRANSLATABLE_FIELDS = [
        'card_title', 'card_subtitle', 'card_teaser',
        'hero_title', 'hero_subtitle',
        'facts_title',
        'credits_title', 'credits_source',
    ];

    /** Champs obligatoires en français. */
    public const REQUIRED_FIELDS = [
        'card_title', 'card_subtitle', 'card_teaser', 'hero_title', 'hero_subtitle', 'facts_title', 'credits_title',
    ];

    public const CACHE_PREFIX = 'api.country_presentation.';

    public const CACHE_TTL = 3600;

    /** Toutes les tables de l'écran, pour le calcul de la date de dernière modification. */
    public const TABLES = [
        'country_presentation_photos',
        'country_presentation_settings',
        'country_presentation_setting_translations',
        'country_presentation_facts',
        'country_presentation_fact_translations',
        'country_presentation_sections',
        'country_presentation_section_translations',
        'country_presentation_section_photo',
    ];

    protected $fillable = [
        'card_photo_id',
        'hero_photo_id',
    ];

    public function translations(): HasMany
    {
        return $this->hasMany(CountryPresentationSettingTranslation::class, 'setting_id');
    }

    public function cardPhoto(): BelongsTo
    {
        return $this->belongsTo(CountryPresentationPhoto::class, 'card_photo_id');
    }

    public function heroPhoto(): BelongsTo
    {
        return $this->belongsTo(CountryPresentationPhoto::class, 'hero_photo_id');
    }

    /**
     * L'enregistrement unique (créé à la volée si absent).
     */
    public static function instance(): self
    {
        return static::query()->orderBy('id')->first() ?? static::create();
    }

    public static function cacheKey(string $locale): string
    {
        return self::CACHE_PREFIX.$locale;
    }

    /**
     * Invalide le cache de l'API pour toutes les langues (après commit si une transaction est en cours).
     */
    public static function flushCache(): void
    {
        DB::afterCommit(function () {
            foreach (self::LOCALES as $locale) {
                Cache::forget(self::cacheKey($locale));
            }
        });
    }

    /**
     * Appelé après une suppression : MAX(updated_at) ne voit pas les lignes supprimées,
     * on rafraîchit donc la date des réglages (requête directe, sans événement).
     */
    public static function markContentChanged(): void
    {
        static::query()->update(['updated_at' => now()]);
        self::flushCache();
    }

    /**
     * Date de dernière modification de l'ensemble du contenu (max sur toutes les tables).
     */
    public static function contentUpdatedAt(): ?CarbonImmutable
    {
        $union = collect(self::TABLES)
            ->map(fn (string $table) => "SELECT MAX(updated_at) AS m FROM {$table}")
            ->implode(' UNION ALL ');

        $max = DB::selectOne("SELECT MAX(m) AS m FROM ({$union}) AS t")?->m;

        return $max ? CarbonImmutable::parse($max, config('app.timezone')) : null;
    }
}
