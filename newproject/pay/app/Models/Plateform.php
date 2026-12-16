<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plateform extends Model
{
    use HasFactory;

    protected $fillable = [
        'origin',
        'name',
        'api_token',
        'token_created_at',
    ];

    protected function casts(): array
    {
        return [
            'token_created_at' => 'datetime',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'origin', 'origin');
    }
}
