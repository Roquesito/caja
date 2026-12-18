<?php
declare(strict_types=1);

namespace Core;

final class Auth
{
    private static bool $revalidated = false;

    public static function user(): ?array
    {
        if (!isset($_SESSION['user']['id'])) {
            return null;
        }
        if (!self::$revalidated) {
            self::$revalidated = true;
            try {
                $fresh = Database::fetch(
                    'SELECT id, name, username, email, role, active FROM users WHERE id = :id LIMIT 1',
                    ['id' => (int) $_SESSION['user']['id']]
                );
                if (!$fresh || !(bool) $fresh['active']) {
                    self::logout();
                    return null;
                }
                $_SESSION['user']['name'] = (string) $fresh['name'];
                $_SESSION['user']['role'] = (string) $fresh['role'];
                $_SESSION['user']['email'] = (string) $fresh['email'];
            } catch (\Throwable) {
                // Si la BD no responde en un chequeo puntual, mantener sesión hasta que se capture arriba
            }
        }
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function hasRole(array $roles): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }
        return in_array($u['role'], $roles, true);
    }

    public static function attempt(string $username, string $password): bool
    {
        $user = Database::fetch(
            'SELECT id, name, username, email, role, password_hash, active FROM users WHERE (username = :u OR email = :e) LIMIT 1',
            ['u' => $username, 'e' => $username]
        );
        if (!$user || !(bool) $user['active']) {
            return false;
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        self::$revalidated = true;
        $_SESSION['user'] = [
            'id'       => (int) $user['id'],
            'name'     => (string) $user['name'],
            'username' => (string) $user['username'],
            'email'    => (string) $user['email'],
            'role'     => (string) $user['role'],
        ];
        return true;
    }

    public static function verifySupervisorPin(string $pin): ?array
    {
        $pin = trim($pin);
        if ($pin === '') {
            return null;
        }
        $supervisors = Database::fetchAll(
            "SELECT id, name, role, supervisor_pin_hash FROM users WHERE active = 1 AND role IN ('admin', 'supervisor') AND supervisor_pin_hash IS NOT NULL"
        );
        foreach ($supervisors as $sup) {
            if (password_verify($pin, (string) $sup['supervisor_pin_hash'])) {
                return [
                    'id'   => (int) $sup['id'],
                    'name' => (string) $sup['name'],
                    'role' => (string) $sup['role'],
                ];
            }
        }
        return null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
