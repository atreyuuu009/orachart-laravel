<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthReview extends Model
{
    protected $table = 'pat_health_reviews';
    protected $primaryKey = 'health_review_id';
    public $timestamps = false;
    protected $guarded = [];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_fields' => 'array',
        'is_guardian' => 'boolean',
        'guardian_confirmed' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function patient() { return $this->belongsTo(Patient::class, 'patient_id'); }
    public function appointment() { return $this->belongsTo(Appointment::class, 'appointment_id'); }
    public function user() { return $this->belongsTo(User::class, 'user_id'); }
}
