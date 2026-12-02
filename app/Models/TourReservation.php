<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourReservation extends Model
{
    protected $fillable = [
        'tour_id',
        'app_user_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'number_of_people',
        'status',
        'notes',
    ];

    /**
     * Relations to always load with the model.
     */
    protected $with = ['tour', 'tour.tourOperator'];

    /**
     * Hide redundant fields from API responses.
     */
    protected $hidden = ['tour_id', 'app_user_id'];

    /**
     * Get the tour that this reservation belongs to.
     * Include soft-deleted tours to preserve reservation history.
     */
    public function tour()
    {
        return $this->belongsTo(Tour::class)->withTrashed();
    }

    /**
     * Get the user that made this reservation.
     */
    public function appUser()
    {
        return $this->belongsTo(AppUser::class);
    }
}
