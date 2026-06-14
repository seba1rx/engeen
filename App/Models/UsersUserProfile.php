<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class UsersUserProfile extends Pivot
{
    protected $table = "users_user_profiles";

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'user_profile_id',
        'is_active',
    ];

    protected $hidden = [];

    protected $casts = [
        'is_active' => 'bool',
    ];
}
