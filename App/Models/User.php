<?php

namespace App\Models;

use Exhaust\DB\DBConnection\DatabaseHandler;
use Exhaust\Security\Password;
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
     * ['is_ok' => true, 'data' => false] on wrong credentials. The row must carry
     * 'credential_version' (see CredentialVersion in Authenticate).
     *
     * Looks up the user by email and verifies the given plaintext password with
     * Exhaust\Security\Password (it refuses passwords over 72 bytes instead of
     * letting bcrypt truncate them). The password is never compared in SQL, the
     * hash is stripped from the returned row, and an outdated hash is upgraded.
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
                u.credential_version,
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
            Password::verify($password, self::DUMMY_HASH);
            return ['is_ok' => true, 'data' => false];
        }

        if (!Password::verify($password, $result['data']['password'])) {
            return ['is_ok' => true, 'data' => false];
        }

        if (Password::needsRehash($result['data']['password'])) {
            self::query()->whereKey($result['data']['id'])->update(['password' => Password::hash($password)]);
        }

        unset($result['data']['password']);
        return $result;
    }

    /**
     * The user's credential version now (null when the user no longer exists).
     *
     * Read, with the session's user id, by App\Support\Realtime::credentialVersion,
     * the resolver of the `credentials` middleware in config/routes.php.
     *
     * @param int|string $id user id as stored in the session
     * @return int|null
     */
    public static function currentCredentialVersion(int|string $id): ?int
    {
        $version = self::query()->whereKey((int) $id)->value('credential_version');

        return $version === null ? null : (int) $version;
    }

    /**
     * Sets a new password and bumps credential_version, which ends every other
     * session of the user (`credentials` middleware). In the request of the user's
     * own change, call App\Support\Realtime::rememberCredentialVersion($newVersion) to keep that session.
     *
     * @return int the new credential version
     */
    public static function changePassword(int $id, #[\SensitiveParameter] string $password): int
    {
        self::query()->whereKey($id)->update([
            'password' => Password::hash($password),
            'credential_version' => \Illuminate\Database\Capsule\Manager::raw('credential_version + 1'),
        ]);

        return (int) self::currentCredentialVersion($id);
    }

    public function getUserImageAttribute($value): string
    {
        return $value ?? '';
    }
}
