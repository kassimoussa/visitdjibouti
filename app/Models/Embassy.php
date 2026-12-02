<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Embassy extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'country_code',
        'phones',
        'emails',
        'fax',
        'website',
        'ld',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
    ];

    /**
     * Les types d'ambassades disponibles
     */
    public const TYPES = [
        'foreign_in_djibouti' => 'Ambassades étrangères à Djibouti',
        'djiboutian_abroad' => 'Ambassades djiboutiennes à l\'étranger',
    ];

    /**
     * Récupérer toutes les traductions
     */
    public function translations(): HasMany
    {
        return $this->hasMany(EmbassyTranslation::class);
    }

    /**
     * Obtenir la traduction dans la langue spécifiée
     */
    public function translation($locale = null)
    {
        $locale = $locale ?: app()->getLocale();

        return $this->translations()
            ->where('locale', $locale)
            ->first()
                ?? $this->translations()
                    ->where('locale', config('app.fallback_locale', 'fr'))
                    ->first();
    }

    public function getTranslation(string $locale)
    {
        $translation = $this->translations->firstWhere('locale', $locale);

        if (! $translation) {
            $translation = $this->translations->firstWhere('locale', config('app.fallback_locale', 'fr'));
        }

        if (! $translation) {
            return new EmbassyTranslation([
                'name' => '',
                'ambassador_name' => '',
                'address' => '',
                'postal_box' => '',
            ]);
        }

        return $translation;
    }

    /**
     * Obtenir le nom traduit avec fallback
     */
    public function getTranslatedName(string $locale = 'fr')
    {
        $translation = $this->translations->firstWhere('locale', $locale);
        if ($translation && $translation->name) {
            return $translation->name;
        }

        // Fallback vers français
        $fallback = $this->translations->firstWhere('locale', 'fr');

        return $fallback ? $fallback->name : '';
    }

    /**
     * Obtenir le nom de l'ambassadeur traduit avec fallback
     */
    public function getTranslatedAmbassadorName(string $locale = 'fr')
    {
        $translation = $this->translations->firstWhere('locale', $locale);
        if ($translation && $translation->ambassador_name) {
            return $translation->ambassador_name;
        }

        // Fallback vers français
        $fallback = $this->translations->firstWhere('locale', 'fr');

        return $fallback ? $fallback->ambassador_name : '';
    }

    /**
     * Accesseurs pour les attributs traduits
     */
    public function getNameAttribute()
    {
        return $this->translation() ? $this->translation()->name : '';
    }

    public function getAmbassadorNameAttribute()
    {
        return $this->translation() ? $this->translation()->ambassador_name : '';
    }

    public function getAddressAttribute()
    {
        return $this->translation() ? $this->translation()->address : '';
    }

    public function getPostalBoxAttribute()
    {
        return $this->translation() ? $this->translation()->postal_box : '';
    }

    /**
     * Obtenir les téléphones sous forme de tableau
     */
    public function getPhonesArrayAttribute()
    {
        return $this->phones ? explode('|', $this->phones) : [];
    }

    /**
     * Obtenir les emails sous forme de tableau
     */
    public function getEmailsArrayAttribute()
    {
        return $this->emails ? explode('|', $this->emails) : [];
    }

    /**
     * Obtenir les LD sous forme de tableau
     */
    public function getLdArrayAttribute()
    {
        return $this->ld ? explode('|', $this->ld) : [];
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForeignInDjibouti($query)
    {
        return $query->where('type', 'foreign_in_djibouti');
    }

    public function scopeDjiboutianAbroad($query)
    {
        return $query->where('type', 'djiboutian_abroad');
    }

    /**
     * Obtenir le libellé du type
     */
    public function getTypeLabelAttribute()
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /**
     * Obtenir l'URL du site web formatée
     */
    public function getWebsiteUrlAttribute()
    {
        if (! $this->website) {
            return null;
        }

        // Si l'URL commence déjà par http:// ou https://, la retourner telle quelle
        if (preg_match('/^https?:\/\//', $this->website)) {
            return $this->website;
        }

        // Sinon, ajouter https:// par défaut
        return 'https://'.$this->website;
    }

    /**
     * Convertir code ISO alpha-3 en alpha-2 pour l'affichage des drapeaux
     */
    public function getFlagCodeAttribute()
    {
        if (!$this->country_code) {
            return null;
        }

        // Map des codes ISO 3166-1 alpha-3 vers alpha-2
        $alpha3ToAlpha2 = [
            'AFG' => 'af', 'ALA' => 'ax', 'ALB' => 'al', 'DZA' => 'dz', 'ASM' => 'as',
            'AND' => 'ad', 'AGO' => 'ao', 'AIA' => 'ai', 'ATA' => 'aq', 'ATG' => 'ag',
            'ARG' => 'ar', 'ARM' => 'am', 'ABW' => 'aw', 'AUS' => 'au', 'AUT' => 'at',
            'AZE' => 'az', 'BHS' => 'bs', 'BHR' => 'bh', 'BGD' => 'bd', 'BRB' => 'bb',
            'BLR' => 'by', 'BEL' => 'be', 'BLZ' => 'bz', 'BEN' => 'bj', 'BMU' => 'bm',
            'BTN' => 'bt', 'BOL' => 'bo', 'BES' => 'bq', 'BIH' => 'ba', 'BWA' => 'bw',
            'BVT' => 'bv', 'BRA' => 'br', 'IOT' => 'io', 'BRN' => 'bn', 'BGR' => 'bg',
            'BFA' => 'bf', 'BDI' => 'bi', 'CPV' => 'cv', 'KHM' => 'kh', 'CMR' => 'cm',
            'CAN' => 'ca', 'CYM' => 'ky', 'CAF' => 'cf', 'TCD' => 'td', 'CHL' => 'cl',
            'CHN' => 'cn', 'CXR' => 'cx', 'CCK' => 'cc', 'COL' => 'co', 'COM' => 'km',
            'COG' => 'cg', 'COD' => 'cd', 'COK' => 'ck', 'CRI' => 'cr', 'CIV' => 'ci',
            'HRV' => 'hr', 'CUB' => 'cu', 'CUW' => 'cw', 'CYP' => 'cy', 'CZE' => 'cz',
            'DNK' => 'dk', 'DJI' => 'dj', 'DMA' => 'dm', 'DOM' => 'do', 'ECU' => 'ec',
            'EGY' => 'eg', 'SLV' => 'sv', 'GNQ' => 'gq', 'ERI' => 'er', 'EST' => 'ee',
            'SWZ' => 'sz', 'ETH' => 'et', 'FLK' => 'fk', 'FRO' => 'fo', 'FJI' => 'fj',
            'FIN' => 'fi', 'FRA' => 'fr', 'GUF' => 'gf', 'PYF' => 'pf', 'ATF' => 'tf',
            'GAB' => 'ga', 'GMB' => 'gm', 'GEO' => 'ge', 'DEU' => 'de', 'GHA' => 'gh',
            'GIB' => 'gi', 'GRC' => 'gr', 'GRL' => 'gl', 'GRD' => 'gd', 'GLP' => 'gp',
            'GUM' => 'gu', 'GTM' => 'gt', 'GGY' => 'gg', 'GIN' => 'gn', 'GNB' => 'gw',
            'GUY' => 'gy', 'HTI' => 'ht', 'HMD' => 'hm', 'VAT' => 'va', 'HND' => 'hn',
            'HKG' => 'hk', 'HUN' => 'hu', 'ISL' => 'is', 'IND' => 'in', 'IDN' => 'id',
            'IRN' => 'ir', 'IRQ' => 'iq', 'IRL' => 'ie', 'IMN' => 'im', 'ISR' => 'il',
            'ITA' => 'it', 'JAM' => 'jm', 'JPN' => 'jp', 'JEY' => 'je', 'JOR' => 'jo',
            'KAZ' => 'kz', 'KEN' => 'ke', 'KIR' => 'ki', 'PRK' => 'kp', 'KOR' => 'kr',
            'KWT' => 'kw', 'KGZ' => 'kg', 'LAO' => 'la', 'LVA' => 'lv', 'LBN' => 'lb',
            'LSO' => 'ls', 'LBR' => 'lr', 'LBY' => 'ly', 'LIE' => 'li', 'LTU' => 'lt',
            'LUX' => 'lu', 'MAC' => 'mo', 'MDG' => 'mg', 'MWI' => 'mw', 'MYS' => 'my',
            'MDV' => 'mv', 'MLI' => 'ml', 'MLT' => 'mt', 'MHL' => 'mh', 'MTQ' => 'mq',
            'MRT' => 'mr', 'MUS' => 'mu', 'MYT' => 'yt', 'MEX' => 'mx', 'FSM' => 'fm',
            'MDA' => 'md', 'MCO' => 'mc', 'MNG' => 'mn', 'MNE' => 'me', 'MSR' => 'ms',
            'MAR' => 'ma', 'MOZ' => 'mz', 'MMR' => 'mm', 'NAM' => 'na', 'NRU' => 'nr',
            'NPL' => 'np', 'NLD' => 'nl', 'NCL' => 'nc', 'NZL' => 'nz', 'NIC' => 'ni',
            'NER' => 'ne', 'NGA' => 'ng', 'NIU' => 'nu', 'NFK' => 'nf', 'MKD' => 'mk',
            'MNP' => 'mp', 'NOR' => 'no', 'OMN' => 'om', 'PAK' => 'pk', 'PLW' => 'pw',
            'PSE' => 'ps', 'PAN' => 'pa', 'PNG' => 'pg', 'PRY' => 'py', 'PER' => 'pe',
            'PHL' => 'ph', 'PCN' => 'pn', 'POL' => 'pl', 'PRT' => 'pt', 'PRI' => 'pr',
            'QAT' => 'qa', 'REU' => 're', 'ROU' => 'ro', 'RUS' => 'ru', 'RWA' => 'rw',
            'BLM' => 'bl', 'SHN' => 'sh', 'KNA' => 'kn', 'LCA' => 'lc', 'MAF' => 'mf',
            'SPM' => 'pm', 'VCT' => 'vc', 'WSM' => 'ws', 'SMR' => 'sm', 'STP' => 'st',
            'SAU' => 'sa', 'SEN' => 'sn', 'SRB' => 'rs', 'SYC' => 'sc', 'SLE' => 'sl',
            'SGP' => 'sg', 'SXM' => 'sx', 'SVK' => 'sk', 'SVN' => 'si', 'SLB' => 'sb',
            'SOM' => 'so', 'ZAF' => 'za', 'SGS' => 'gs', 'SSD' => 'ss', 'ESP' => 'es',
            'LKA' => 'lk', 'SDN' => 'sd', 'SUR' => 'sr', 'SJM' => 'sj', 'SWE' => 'se',
            'CHE' => 'ch', 'SYR' => 'sy', 'TWN' => 'tw', 'TJK' => 'tj', 'TZA' => 'tz',
            'THA' => 'th', 'TLS' => 'tl', 'TGO' => 'tg', 'TKL' => 'tk', 'TON' => 'to',
            'TTO' => 'tt', 'TUN' => 'tn', 'TUR' => 'tr', 'TKM' => 'tm', 'TCA' => 'tc',
            'TUV' => 'tv', 'UGA' => 'ug', 'UKR' => 'ua', 'ARE' => 'ae', 'GBR' => 'gb',
            'USA' => 'us', 'UMI' => 'um', 'URY' => 'uy', 'UZB' => 'uz', 'VUT' => 'vu',
            'VEN' => 've', 'VNM' => 'vn', 'VGB' => 'vg', 'VIR' => 'vi', 'WLF' => 'wf',
            'ESH' => 'eh', 'YEM' => 'ye', 'ZMB' => 'zm', 'ZWE' => 'zw',
        ];

        return $alpha3ToAlpha2[strtoupper($this->country_code)] ?? strtolower($this->country_code);
    }
}
