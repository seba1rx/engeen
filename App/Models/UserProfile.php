<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserProfile extends Model
{
    protected $table = "user_profiles";

    public $timestamps = false;

    protected $fillable = [
        'name',
        'description',
    ];

    protected $hidden = [];

    public function users()
    {
        return $this
            ->belongsToMany(User::class)
            ->using(UsersUserProfile::class)
            ->withPivot('is_active');
    }

    public function getDescriptionAttribute($value): string
    {
        return $value ?? '';
    }
}
