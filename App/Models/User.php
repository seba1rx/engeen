<?php

namespace App\Models;

use Exhaust\DB\DBConnection\DatabaseHandler;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    /** bcrypt (cost 12) of a throwaway string: equalises timing for unknown emails */
    private const DUMMY_HASH = '$2y$12$j6Uc.pb9Yl3y5Rmr3CJaP.jTu0ER4hzDrEj04UECgQKfr7nJqDk/.';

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

    /**
     * DEMO IMPLEMENTATION: it exists to show the integration with the skeleton.
     * Real apps are expected to replace it with their own credential logic
     * (user store, password policy, MFA...). Keep the contract: return
     * ['is_ok' => true, 'data' => row with 'id'] on success and
     * ['is_ok' => true, 'data' => false] on wrong credentials.
     *
     * Looks up the user by email and verifies the given plaintext password
     * against the stored hash with password_verify(). The password is never
     * compared in SQL and the hash is stripped from the returned row.
     *
     * @param string $email
     * @param string $password - plaintext, as submitted by the login form
     * @return array {is_ok: bool, data: array|false}
     */
    public static function checkCredentials(string $email, string $password): array
    {
        $conn = new DatabaseHandler(self::$null_val);
        $query = "
            SELECT
                u.id,
                u.email,
                u.password,
                u.person_id,
                p.name AS 'person_name'
            FROM users u
            LEFT JOIN people p ON p.id = u.person_id
            WHERE u.email = ?
        ";
        $result = $conn->rawQuery($query, 'select_one', ['email' => $email]);

        if (!$result['is_ok']) {
            return ['is_ok' => false, 'data' => false];
        }

        if ($result['data'] === false || $result['data'] === null) {
            // unknown email: verify against a dummy hash so the response time
            // does not tell whether the account exists
            password_verify($password, self::DUMMY_HASH);
            return ['is_ok' => true, 'data' => false];
        }

        if (!password_verify($password, $result['data']['password'])) {
            return ['is_ok' => true, 'data' => false];
        }

        unset($result['data']['password']);
        return $result;
    }

    public function getUserImageAttribute($value): string
    {
        return $value ?? '';
    }
}
