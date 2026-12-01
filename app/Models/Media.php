<?php

namespace App\Models;

use App\Services\MediaVariantGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Media extends Model
{
    use HasFactory;

    protected $fillable = [
        'filename',
        'original_name',
        'mime_type',
        'size',
        'path',
        'thumbnail_path',
        'medium_path',
        'type',
        'dimensions',
        'is_optimized',
    ];

    protected $casts = [
        'dimensions' => 'array',
        'is_optimized' => 'boolean',
    ];

    /**
     * Récupérer toutes les traductions.
     */
    public function translations(): HasMany
    {
        return $this->hasMany(MediaTranslation::class);
    }

    /**
     * Obtenir la traduction dans la langue spécifiée.
     */
    public function translation($locale = null)
    {
        $locale = $locale ?: app()->getLocale();

        return $this->translations()
            ->where('locale', $locale)
            ->first()
                ?? $this->translations()
                    ->where('locale', config('app.fallback_locale'))
                    ->first();
    }

    public function getTranslation(string $locale)
    {
        // Essayer de trouver la traduction dans la langue demandée
        $translation = $this->translations->firstWhere('locale', $locale);

        // Si pas trouvé, utiliser la traduction française (par défaut)
        if (! $translation) {
            $translation = $this->translations->firstWhere('locale', config('app.fallback_locale', 'fr'));
        }

        // Si toujours pas de traduction, renvoyer un objet vide
        if (! $translation) {
            return new MediaTranslation([
                'title' => $this->filename,
                'alt_text' => '',
                'description' => '',
            ]);
        }

        return $translation;
    }

    /**
     * Accesseurs pour les attributs traduits.
     */
    public function getTitleAttribute()
    {
        return $this->translation() ? $this->translation()->title : '';
    }

    public function getAltTextAttribute()
    {
        return $this->translation() ? $this->translation()->alt_text : '';
    }

    public function getDescriptionAttribute()
    {
        return $this->translation() ? $this->translation()->description : '';
    }

    /**
     * Supprimer aussi les fichiers de variantes (miniature / version moyenne) avec le média.
     */
    protected static function booted(): void
    {
        static::deleting(function (Media $media) {
            app(MediaVariantGenerator::class)->deleteVariants($media);
        });
    }

    /**
     * Chemin d'un fichier sur le disque `public`, à partir d'une valeur de colonne
     * (`storage/media/images/x.jpg`, `media/x.jpg`, `x.jpg`). Null pour une URL absolue.
     */
    public static function storageRelativePath(?string $path): ?string
    {
        if (empty($path) || str_starts_with($path, 'http')) {
            return null;
        }

        if (str_starts_with($path, 'storage/')) {
            return substr($path, strlen('storage/'));
        }

        if (str_starts_with($path, 'media/')) {
            return $path;
        }

        return 'media/'.ltrim($path, '/');
    }

    /**
     * URL publique d'une valeur de colonne de chemin (null si vide).
     */
    protected static function publicUrlFor(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        // Si le path commence par http, c'est déjà une URL complète
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        return asset('storage/'.self::storageRelativePath($path));
    }

    /**
     * Obtenir l'URL complète du média (image originale, inchangée).
     */
    public function getUrlAttribute()
    {
        return self::publicUrlFor($this->path);
    }

    /**
     * Obtenir l'URL de la miniature (~400 px). Retombe sur l'original tant qu'elle n'existe pas :
     * jamais null (sauf si le média n'a pas de fichier), jamais d'URL cassée.
     */
    public function getThumbnailUrlAttribute()
    {
        return self::publicUrlFor($this->thumbnail_path) ?? $this->url;
    }

    /**
     * Obtenir l'URL de la version moyenne (~1 200 px). Retombe sur l'original tant qu'elle n'existe pas.
     */
    public function getMediumUrlAttribute()
    {
        return self::publicUrlFor($this->medium_path) ?? $this->url;
    }

    /**
     * Générer la miniature et la version moyenne (sans jamais lever d'exception).
     *
     * @return array{status: string, needs: list<string>, message?: string}
     */
    public function generateVariants(bool $force = false): array
    {
        return app(MediaVariantGenerator::class)->generate($this, $force);
    }

    /**
     * Méthode getImageUrl() pour la compatibilité avec les contrôleurs API
     */
    public function getImageUrl()
    {
        return $this->url;
    }

    /**
     * Relation avec les POIs.
     */
    public function pois()
    {
        return $this->belongsToMany(Poi::class, 'media_poi')
            ->withPivot('order');
    }
}
