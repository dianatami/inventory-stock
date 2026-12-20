<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MasterDataActivity extends Model
{
    protected $fillable = [
        'actor_id',
        'actor_name',
        'actor_username',
        'actor_role',
        'entity_type',
        'entity_id',
        'entity_name',
        'action',
        'changes',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'changes' => 'array',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
