<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    protected $table = "people";

    public $timestamps = true;

    protected $dateFormat = 'U';

    protected $fillable = [
        'name',
        'other_names',
        'father_family_name',
        'mother_family_name',
        'birth_date',
        'gender_id',
        'address',
    ];

    protected $hidden = [];

    protected $casts = [
        'birth_date' => 'date',
    ];

    public function gender()
    {
        return $this->belongsTo(Gender::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function getOtherNamesAttribute($value): string
    {
        return $value ?? '';
    }

    public function getFatherFamilyNameAttribute($value): string
    {
        return $value ?? '';
    }

    public function getMotherFamilyNameAttribute($value): string
    {
        return $value ?? '';
    }

    public function getAddressAttribute($value): string
    {
        return $value ?? '';
    }
}
