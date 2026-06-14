<?php

namespace App\Models;

use Exhaust\DB\DBConnection\DatabaseHandler;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    private static $null_val = null;

    protected $table = "users";

    public $timestamps = false;

    protected $fillable = [
        'email',
        'password',
        'person_id',
        'user_image',
    ];

    protected $hidden = [
        'password',
    ];

    public function profiles(): array
    {
        return $this
            ->belongsToMany(UserProfile::class, 'users_user_profiles', 'user_id', 'user_profile_id')
            ->withPivot('is_active')
            ->get()
            ->all();
    }

    public function activeProfile(): mixed
    {
        return $this
            ->belongsToMany(UserProfile::class, 'users_user_profiles', 'user_id', 'user_profile_id')
            ->wherePivot('is_active', '=', '1')
            ->get()
            ->first();
    }

    public function person(): mixed
    {
        return $this
            ->belongsTo(Person::class)
            ->get()
            ->first();
    }

    public static function checkCredentials(string $email, string $password): array
    {
        $conn = new DatabaseHandler(self::$null_val);
        $query = "
            SELECT
                u.id,
                u.email,
                u.person_id,
                p.name AS 'person_name'
            FROM users u
            LEFT JOIN people p ON p.id = u.person_id
            WHERE u.email = ?
            AND u.password = ?
        ";
        return $conn->rawQuery($query, 'select_one', ['email' => $email, 'password' => $password]);
    }

    public function getUserImageAttribute($value): string
    {
        return $value ?? '';
    }
}
