<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProspectOptOut extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'phone_hash',
        'instagram_hash',
        'user_id',
    ];
}
