<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'payment_id',
        'library_id',
        'user_id',
        'amount',
        'platform_fee',
        'currency',
        'transfer_mode',
        'destination',
        'beneficiary_name',
        'cashfree_transfer_id',
        'cashfree_reference_id',
        'status',
        'failure_reason',
        'response_payload',
        'transferred_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'platform_fee' => 'decimal:2',
            'response_payload' => 'array',
            'transferred_at' => 'datetime',
        ];
    }

    /**
     * Get the original student payment that generated this payout.
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Get the library receiving the funds.
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * Get the owner user receiving the funds.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
