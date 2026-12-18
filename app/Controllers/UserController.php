<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use Core\Database;
use Core\Request;
use Core\Response;
use PDOException;

final class UserController
{
    public function index(Request $request): void
    {
        $users = Database::fetchAll('SELECT id, name, username, email, role, max_discount_pct, active, created_at FROM users ORDER BY id ASC');
        Response::view('users/index', [
            'title' => 'Usuarios y Roles',
            'users' => $users,
        ]);
    }

    public function store(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $name = trim((string) $request->input('name', ''));
        $username = strtolower(trim((string) $request->input('username', '')));
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $role = (string) $request->input('role', 'cajero');
        $pin = trim((string) $request->input('supervisor_pin', ''));
        $maxDisc = max(0, min(100, (float) $request->input('max_discount_pct', 5)));

        if ($name === '' || $email === '' || ($id === 0 && ($username === '' || strlen($password) < 6))) {
            Response::redirect('/users', 'error', 'Completa todos los campos obligatorios (contraseña mínimo 6 caracteres).');
        }
        if ($id > 0 && $password !== '' && strlen($password) < 6) {
            Response::redirect('/users', 'error', 'La nueva contraseña debe tener al menos 6 caracteres.');
        }
        if (!in_array($role, ['admin', 'supervisor', 'cajero', 'gerente'], true)) {
            $role = 'cajero';
        }

        try {
            if ($id > 0) {
                $data = [
                    'name'             => $name,
                    'email'            => $email,
                    'role'             => $id === 1 ? 'admin' : $role,
                    'max_discount_pct' => $maxDisc,
                ];
                if ($password !== '') {
                    $data['password_hash'] = password_hash($password, PASSWORD_BCRYPT);
                }
                if ($pin !== '') {
                    $data['supervisor_pin_hash'] = password_hash($pin, PASSWORD_BCRYPT);
                }
                Database::update('users', $data, 'id = :id', ['id' => $id]);
                AuditService::log('user.update', 'users', $id, ['role' => $data['role'], 'password_changed' => $password !== '']);
                Response::redirect('/users', 'success', 'Usuario actualizado correctamente.');
            } else {
                $newId = Database::insert('users', [
                    'name'                => $name,
                    'username'            => $username,
                    'email'               => $email,
                    'password_hash'       => password_hash($password, PASSWORD_BCRYPT),
                    'role'                => $role,
                    'supervisor_pin_hash' => $pin !== '' ? password_hash($pin, PASSWORD_BCRYPT) : null,
                    'max_discount_pct'    => $maxDisc,
                    'active'              => 1,
                ]);
                AuditService::log('user.create', 'users', $newId, ['username' => $username, 'role' => $role]);
                Response::redirect('/users', 'success', 'Usuario creado correctamente.');
            }
        } catch (PDOException $e) {
            Response::redirect('/users', 'error', 'El usuario o correo ya existe.');
        }
    }

    public function toggle(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 1) {
            Response::redirect('/users', 'error', 'No se puede desactivar el administrador principal.');
        }
        Database::query('UPDATE users SET active = IF(active = 1, 0, 1) WHERE id = :id', ['id' => $id]);
        AuditService::log('user.toggle', 'users', $id);
        Response::redirect('/users', 'success', 'Estado de usuario actualizado.');
    }
}
