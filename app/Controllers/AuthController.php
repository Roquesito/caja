<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use Core\Auth;
use Core\Database;
use Core\RateLimit;
use Core\Request;
use Core\Response;

final class AuthController
{
    public function showLogin(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/');
        }
        Response::view('auth/login', ['title' => 'Iniciar Sesión'], 'layouts/auth');
    }

    public function login(Request $request): void
    {
        $rlKey = 'login:' . RateLimit::clientIp();
        $locked = RateLimit::remainingLockSeconds($rlKey);
        if ($locked > 0) {
            $wait = (int) ceil($locked / 60);
            Response::redirect('/login', 'error', "Demasiados intentos fallidos. Espera {$wait} min antes de reintentar.");
        }

        $username = trim((string) $request->input('username', ''));
        $password = (string) $request->input('password', '');

        if ($username === '' || $password === '') {
            Response::redirect('/login', 'error', 'Ingresa tu usuario y contraseña.');
        }

        if (!Auth::attempt($username, $password)) {
            RateLimit::hit($rlKey, 5, 300, 300);
            AuditService::log('auth.login_failed', 'users', null, ['username' => $username, 'ip' => RateLimit::clientIp()]);
            Response::redirect('/login', 'error', 'Credenciales inválidas o usuario inactivo.');
        }

        RateLimit::clear($rlKey);
        AuditService::log('auth.login', 'users', Auth::id(), ['username' => $username]);
        Response::redirect('/', 'success', 'Bienvenido, ' . Auth::user()['name']);
    }

    public function logout(Request $request): void
    {
        AuditService::log('auth.logout', 'users', Auth::id());
        Auth::logout();
        Response::redirect('/login', 'success', 'Sesión cerrada correctamente.');
    }

    public function profile(Request $request): void
    {
        $user = Database::fetch(
            'SELECT id, name, username, email, role, max_discount_pct, created_at FROM users WHERE id = :id',
            ['id' => (int) Auth::id()]
        );
        Response::view('auth/profile', [
            'title'   => 'Mi Perfil',
            'profile' => $user ?: Auth::user(),
        ]);
    }

    public function updatePassword(Request $request): void
    {
        $userId = (int) Auth::id();
        $current = (string) $request->input('current_password', '');
        $newPass = (string) $request->input('new_password', '');
        $confirm = (string) $request->input('confirm_password', '');

        if ($current === '' || $newPass === '') {
            Response::redirect('/profile', 'error', 'Debes completar tu contraseña actual y la nueva contraseña.');
        }
        if (strlen($newPass) < 6) {
            Response::redirect('/profile', 'error', 'La nueva contraseña debe tener al menos 6 caracteres.');
        }
        if ($newPass !== $confirm) {
            Response::redirect('/profile', 'error', 'La confirmación de la nueva contraseña no coincide.');
        }

        $row = Database::fetch('SELECT password_hash FROM users WHERE id = :id', ['id' => $userId]);
        if (!$row || !password_verify($current, (string) $row['password_hash'])) {
            Response::redirect('/profile', 'error', 'La contraseña actual ingresada es incorrecta.');
        }

        Database::update('users', [
            'password_hash' => password_hash($newPass, PASSWORD_BCRYPT),
        ], 'id = :id', ['id' => $userId]);

        session_regenerate_id(true);
        AuditService::log('auth.password_change', 'users', $userId);
        Response::redirect('/profile', 'success', 'Tu contraseña ha sido actualizada correctamente.');
    }
}
