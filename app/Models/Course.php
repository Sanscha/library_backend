<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Course extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'library_id',
        'title',
        'code',
        'description',
        'duration_months',
        'fee',
        'discounted_fee',
        'batch_timing',
        'instructor_name',
        'max_students',
        'enrolled_students',
        'status',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_months' => 'integer',
            'fee' => 'decimal:2',
            'discounted_fee' => 'decimal:2',
            'max_students' => 'integer',
            'enrolled_students' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the coaching institute/classes listing this course belongs to.
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * Scope to only active and open courses.
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('status', 'open');
    }
}
