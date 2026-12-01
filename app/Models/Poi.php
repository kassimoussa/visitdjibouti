<?php

namespace App\Models;

use App\Models\Concerns\ResolvesTranslation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Poi extends Model
{
    use HasFactory, ResolvesTranslation;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'slug',
        'latitude',
        'longitude',
        'region',
        'contacts',
        'website',
        'is_featured',
        'allow_reservations',
        'status',
        'creator_id',
        'featured_image_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'is_featured' => 'boolean',
        'allow_reservations' => 'boolean',
        'contacts' => 'array',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        // Génération automatique du slug basé sur le nom de la traduction par défaut
        static::creating(function ($poi) {
            if (empty($poi->slug) && request()->has('translations')) {
                $defaultLocale = config('app.fallback_locale', 'fr');
                $name = request()->input("translations.{$defaultLocale}.name");
                if ($name) {
                    $poi->slug = Str::slug($name);
                }
            }
        });
    }

    /**
     * Récupérer toutes les traductions.
     */
    public function translations(): HasMany
    {
        return $this->hasMany(PoiTranslation::class, 'poi_id');
    }

    /**
     * Obtenir la traduction dans la langue spécifiée.
     */
    public function translation($locale = null)
    {
        $locale = $locale ?: app()->getLocale();

        return $this->resolveTranslation($locale, config('app.fallback_locale'));
    }

    /**
     * Accesseurs pour les attributs traduits.
     */
    public function getNameAttribute()
    {
        return $this->translation() ? $this->translation()->name : '';
    }

    public function getDescriptionAttribute()
    {
        return $this->translation() ? $this->translation()->description : '';
    }

    public function getShortDescriptionAttribute()
    {
        return $this->translation() ? $this->translation()->short_description : '';
    }

    public function getAddressAttribute()
    {
        return $this->translation() ? $this->translation()->address : '';
    }

    public function getOpeningHoursAttribute()
    {
        return $this->translation() ? $this->translation()->opening_hours : '';
    }

    public function getEntryFeeAttribute()
    {
        return $this->translation() ? $this->translation()->entry_fee : '';
    }

    public function getTipsAttribute()
    {
        return $this->translation() ? $this->translation()->tips : '';
    }

    /**
     * Get the creator of this point of interest.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'creator_id');
    }

    /**
     * Get the featured image.
     */
    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'featured_image_id');
    }

    /**
     * Get the categories for this point of interest.
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_poi');
    }

    /**
     * Get the media (images) for this point of interest.
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'media_poi')
            ->withPivot('order')
            ->orderBy('order');
    }

    /**
     * Relation many-to-many avec les tour operators
     */
    public function tourOperators(): BelongsToMany
    {
        return $this->belongsToMany(TourOperator::class, 'poi_tour_operator')
            ->withPivot(['service_type', 'is_primary', 'is_active', 'notes'])
            ->withTimestamps()
            ->where('poi_tour_operator.is_active', true)
            ->orderByPivot('is_primary', 'desc');
    }

    /**
     * Obtenir les tour operators actifs
     */
    public function activeTourOperators(): BelongsToMany
    {
        return $this->tourOperators()
            ->where('tour_operators.is_active', true);
    }

    /**
     * Obtenir le tour operator principal
     */
    public function primaryTourOperator()
    {
        return $this->tourOperators()
            ->wherePivot('is_primary', true)
            ->first();
    }

    /**
     * Vérifier si ce POI a des tour operators
     */
    public function hasTourOperators(): bool
    {
        return $this->tourOperators()->exists();
    }

    /**
     * Check if the POI has a specific status.
     */
    public function hasStatus(string $status): bool
    {
        return $this->status === $status;
    }

    /**
     * Get all published POIs.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    /**
     * Get all featured POIs.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Get formatted address with region.
     */
    public function getFullAddressAttribute(): string
    {
        if (empty($this->address)) {
            return $this->region ?? '';
        }

        return $this->address.($this->region ? ', '.$this->region : '');
    }

    /**
     * Get users who favorited this POI.
     */
    public function favoritedByUsers()
    {
        return $this->belongsToMany(AppUser::class, 'user_favorites', 'favoritable_id', 'app_user_id')
            ->where('user_favorites.favoritable_type', static::class)
            ->withTimestamps();
    }

    /**
     * Favoris de ce POI (permet withCount('favorites') sur les listes).
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(UserFavorite::class, 'favoritable_id')
            ->where('favoritable_type', static::class);
    }

    /**
     * Get favorites count for this POI.
     *
     * Utilise le compteur pré-calculé par withCount('favorites') quand il est présent
     * (listes), sinon interroge la base (comportement historique).
     */
    public function getFavoritesCountAttribute(): int
    {
        if (array_key_exists('favorites_count', $this->attributes)) {
            return (int) $this->attributes['favorites_count'];
        }

        return UserFavorite::where('favoritable_id', $this->id)
            ->where('favoritable_type', static::class)
            ->count();
    }

    /**
     * Check if POI is favorited by a specific user.
     */
    public function isFavoritedBy($userId): bool
    {
        if (! $userId) {
            return false;
        }

        return UserFavorite::isFavorited($userId, $this->id, static::class);
    }

    /**
     * Scope to include favorites count.
     */
    public function scopeWithFavoritesCount($query)
    {
        return $query->withCount(['favoritedByUsers as favorites_count']);
    }

    /**
     * Scope to filter by favorited by user.
     */
    public function scopeFavoritedByUser($query, $userId)
    {
        return $query->whereHas('favoritedByUsers', function ($q) use ($userId) {
            $q->where('app_user_id', $userId);
        });
    }

    /**
     * Get all reservations for this POI.
     */
    public function reservations()
    {
        return $this->morphMany(Reservation::class, 'reservable');
    }

    /**
     * Get confirmed reservations for this POI.
     */
    public function confirmedReservations()
    {
        return $this->reservations()->confirmed();
    }

    /**
     * Get pending reservations for this POI.
     */
    public function pendingReservations()
    {
        return $this->reservations()->pending();
    }

    /**
     * Get upcoming reservations for this POI.
     */
    public function upcomingReservations()
    {
        return $this->reservations()->upcoming();
    }

    /**
     * Get reservations count.
     */
    public function getReservationsCountAttribute(): int
    {
        return $this->reservations()->count();
    }

    /**
     * Get confirmed reservations count.
     */
    public function getConfirmedReservationsCountAttribute(): int
    {
        return $this->confirmedReservations()->count();
    }

    /**
     * Check if POI allows reservations and has availability.
     */
    public function isAvailableForReservation(): bool
    {
        return $this->allow_reservations && $this->status === 'published';
    }

    /**
     * Get primary contact.
     */
    public function getPrimaryContactAttribute()
    {
        if (empty($this->contacts)) {
            return null;
        }

        $primaryContact = collect($this->contacts)->firstWhere('is_primary', true);

        return $primaryContact ?: $this->contacts[0] ?? null;
    }

    /**
     * Get contacts by type.
     */
    public function getContactsByType(string $type): array
    {
        if (empty($this->contacts)) {
            return [];
        }

        return collect($this->contacts)->where('type', $type)->values()->toArray();
    }

    /**
     * Get all contact types for this POI.
     */
    public function getContactTypesAttribute(): array
    {
        if (empty($this->contacts)) {
            return [];
        }

        return collect($this->contacts)->pluck('type')->unique()->values()->toArray();
    }

    /**
     * Check if POI has contacts.
     */
    public function hasContacts(): bool
    {
        return ! empty($this->contacts) && count($this->contacts) > 0;
    }

    /**
     * Get tours that target this POI (polymorphic relation).
     */
    public function tours()
    {
        return $this->morphMany(Tour::class, 'target');
    }

    /**
     * Get all reviews for this POI.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Get approved reviews only.
     */
    public function approvedReviews(): HasMany
    {
        return $this->reviews()->where('is_approved', true);
    }

    /**
     * Get average rating.
     */
    public function getAverageRatingAttribute(): float
    {
        return round($this->approvedReviews()->avg('rating') ?? 0, 1);
    }

    /**
     * Get reviews count.
     */
    public function getReviewsCountAttribute(): int
    {
        return $this->approvedReviews()->count();
    }

    /**
     * Get rating distribution (count by rating).
     */
    public function getRatingDistributionAttribute(): array
    {
        $distribution = [];
        for ($i = 1; $i <= 5; $i++) {
            $distribution[$i] = $this->approvedReviews()->where('rating', $i)->count();
        }

        return $distribution;
    }

    /**
     * Get all comments for this POI (polymorphic).
     */
    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * Get approved comments only.
     */
    public function approvedComments()
    {
        return $this->comments()->where('is_approved', true);
    }
}
