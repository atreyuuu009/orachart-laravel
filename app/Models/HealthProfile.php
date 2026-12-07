<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthProfile extends Model
{
    protected $table = 'pat_health_profiles';
    protected $primaryKey = 'health_profile_id';
    public $timestamps = false;   // created_at / updated_at are handled by MySQL defaults
    protected $guarded = [];
    protected $casts = [
        'height_cm' => 'float',
        'weight_kg' => 'float',
        'structured_checklist' => 'array',
        'intake_data' => 'array',
        'reported_intake_data' => 'array',
        'medical_history' => 'array',
        'self_reported_medical_history' => 'array',
        'last_reviewed_at' => 'datetime',
        'clinical_reviewed_at' => 'datetime',
        'self_reported_at' => 'datetime',
    ];
    public function updatedBy() { return $this->belongsTo(User::class, 'updated_by_user_id'); }
    public function selfReportedBy() { return $this->belongsTo(User::class, 'self_reported_by_user_id'); }
}
