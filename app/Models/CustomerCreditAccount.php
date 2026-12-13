<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerCreditAccount extends Model
{
    protected $table = 'customer_credit_accounts';

    protected $fillable = [
        'user_id',
        'balance',
        'lifetime_purchased',
        'lifetime_granted',
        'version',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'balance' => 'integer',
        'lifetime_purchased' => 'integer',
        'lifetime_granted' => 'integer',
        'version' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class, 'account_id');
    }
}
