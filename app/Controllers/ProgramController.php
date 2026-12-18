<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use Core\Database;
use Core\Request;
use Core\Response;
use PDOException;

final class ProgramController
{
    public function index(Request $request): void
    {
        $programs = Database::fetchAll(
            'SELECT sp.*,
                    (SELECT COUNT(*) FROM customers c WHERE c.program_name = sp.name) AS students_count
             FROM study_programs sp
             ORDER BY sp.active DESC, sp.name ASC'
        );

        Response::view('programs/index', [
            'title'    => 'Programas de Estudios',
            'programs' => $programs,
        ]);
    }

    public function store(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $code = strtoupper(trim((string) $request->input('code', '')));
        $name = trim((string) $request->input('name', ''));
        $semesters = max(1, min(12, (int) $request->input('semesters', 6)));

        if ($code === '' || $name === '') {
            Response::redirect('/programs', 'error', 'El código y el nombre del programa son obligatorios.');
        }

        try {
            if ($id > 0) {
                $old = Database::fetch('SELECT name FROM study_programs WHERE id = :id', ['id' => $id]);
                Database::update('study_programs', [
                    'code'      => $code,
                    'name'      => $name,
                    'semesters' => $semesters,
                ], 'id = :id', ['id' => $id]);

                // Mantener sincronizado el nombre del programa en los estudiantes asociados
                if ($old && $old['name'] !== $name) {
                    Database::update('customers', ['program_name' => $name], 'program_name = :old', ['old' => $old['name']]);
                }

                AuditService::log('program.update', 'study_programs', $id, ['code' => $code, 'name' => $name]);
                Response::redirect('/programs', 'success', 'Programa de estudios actualizado.');
            } else {
                $newId = Database::insert('study_programs', [
                    'code'      => $code,
                    'name'      => $name,
                    'semesters' => $semesters,
                    'active'    => 1,
                ]);
                AuditService::log('program.create', 'study_programs', $newId, ['code' => $code, 'name' => $name]);
                Response::redirect('/programs', 'success', 'Programa de estudios creado correctamente.');
            }
        } catch (PDOException $e) {
            Response::redirect('/programs', 'error', 'Ya existe un programa de estudios con ese código o nombre.');
        }
    }

    public function toggle(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/programs', 'error', 'Programa inválido.');
        }
        Database::query('UPDATE study_programs SET active = IF(active = 1, 0, 1) WHERE id = :id', ['id' => $id]);
        AuditService::log('program.toggle', 'study_programs', $id);
        Response::redirect('/programs', 'success', 'Estado del programa actualizado.');
    }

    public function delete(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/programs', 'error', 'Programa inválido.');
        }
        $prog = Database::fetch('SELECT name FROM study_programs WHERE id = :id', ['id' => $id]);
        if (!$prog) {
            Response::redirect('/programs', 'error', 'Programa no encontrado.');
        }
        $used = (int) Database::fetchValue('SELECT COUNT(*) FROM customers WHERE program_name = :n', ['n' => $prog['name']]);
        if ($used > 0) {
            Response::redirect('/programs', 'error', 'No se puede eliminar porque tiene estudiantes registrados. Usa "Desactivar" en su lugar.');
        }
        Database::query('DELETE FROM study_programs WHERE id = :id', ['id' => $id]);
        AuditService::log('program.delete', 'study_programs', $id);
        Response::redirect('/programs', 'success', 'Programa de estudios eliminado.');
    }
}
