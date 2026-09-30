<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory, Auditable;

    protected $fillable = [
        'name',
        'description',
        'code',
    ];

    public function items()
    {
        return $this->hasMany(Item::class);
    }
}