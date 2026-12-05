<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['attendance_session_id', 'student_id', 'status', 'absence_reason', 'note'])]
class AttendanceRecord extends Model
{
    // Present, absent, or away with permission (ច្បាប់). A student who is away may have a reason.
    public const STATUSES = ['present', 'absent', 'permission'];
    public const ABSENCE_REASONS = ['not_given', 'sick', 'family_matter', 'school_activity', 'other'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Every change made to this record after it was first saved. */
    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }

    /** The newest request on this record that the admin approved or rejected (shown to the teacher). */
    public function latestDecision(): HasOne
    {
        return $this->hasOne(AttendanceCorrection::class)
            ->ofMany(['decided_at' => 'max', 'id' => 'max'], fn ($q) => $q->whereIn('status', AttendanceCorrection::DECIDED));
    }
}
