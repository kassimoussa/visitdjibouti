<?php

namespace App\Models;

use App\Traits\HasLoadedTranslations;
use App\Traits\PracticalInfoContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réglages de l'écran « Infos pratiques » (enregistrement unique) :
 * intro et avertissement, traduisibles.
 *
 * Porte aussi les utilitaires communs à l'écran (cache API, date de mise à jour).
 */
class PracticalInfoSetting extends Model
{
    use HasLoadedTranslations;
    use PracticalInfoContent;

    public const LOCALES = ['fr', 'en', 'ar'];

    public const CACHE_PREFIX = 'api.practical_info.';

    public const CACHE_TTL = 3600;

    /**
     * Toutes les tables de l'écran, pour le calcul de la date de dernière modification.
     */
    public const TABLES = [
        'practical_info_settings',
        'practical_info_setting_translations',
        'emergency_numbers',
        'emergency_number_translations',
        'practical_info_sections',
        'practical_info_section_translations',
        'practical_info_blocks',
        'practical_info_block_translations',
        'practical_info_block_items',
        'practical_info_block_item_translations',
        'practical_info_contact_rows',
        'practical_info_contact_row_translations',
    ];

    protected $fillable = [];

    public function translations(): HasMany
    {
        return $this->hasMany(PracticalInfoSettingTranslation::class, 'setting_id');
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
