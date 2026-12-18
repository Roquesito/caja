<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use App\Services\XlsxService;
use Core\Database;
use Core\Request;
use Core\Response;
use PDOException;
use Throwable;

final class CustomerController
{
    public function index(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        $page = max(1, (int) $request->input('page', 1));
        $perPage = 15;

        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(name LIKE :q1 OR document_number LIKE :q2 OR student_code LIKE :q3 OR program_name LIKE :q4)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $totalItems = (int) Database::fetchValue("SELECT COUNT(*) FROM customers WHERE {$whereSql}", $params);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $customers = Database::fetchAll(
            "SELECT * FROM customers WHERE {$whereSql} ORDER BY name ASC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        $programs = Database::fetchAll('SELECT id, code, name FROM study_programs WHERE active = 1 ORDER BY name ASC');

        Response::view('customers/index', [
            'title'      => 'Padrón de Estudiantes',
            'customers'  => $customers,
            'programs'   => $programs,
            'q'          => $q,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalItems' => $totalItems,
            'totalPages' => $totalPages,
        ]);
    }

    public function store(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            Response::redirect('/customers', 'error', 'Los apellidos y nombres del estudiante son obligatorios.');
        }

        $docType = strtoupper(trim((string) $request->input('document_type', 'DNI')));
        if (!in_array($docType, ['DNI', 'RUC', 'CE', 'PASAPORTE'], true)) {
            $docType = 'DNI';
        }
        $docNum = mb_substr(trim((string) $request->input('document_number', '')), 0, 30);
        $data = [
            'document_type'   => $docType,
            'document_number' => $docNum !== '' ? $docNum : null,
            'name'            => mb_substr($name, 0, 160),
            'student_code'    => trim((string) $request->input('student_code', '')) ?: null,
            'program_name'    => trim((string) $request->input('program_name', '')) ?: null,
            'semester'        => trim((string) $request->input('semester', '')) ?: null,
            'shift'           => trim((string) $request->input('shift', '')) ?: null,
            'phone'           => trim((string) $request->input('phone', '')) ?: null,
            'email'           => trim((string) $request->input('email', '')) ?: null,
            'address'         => trim((string) $request->input('address', '')) ?: null,
            'credit_limit'    => 0,
        ];

        try {
            if ($id > 0) {
                Database::update('customers', $data, 'id = :id', ['id' => $id]);
                AuditService::log('student.update', 'customers', $id, ['name' => $name]);
                Response::redirect('/customers', 'success', 'Datos del estudiante actualizados.');
            } else {
                $newId = Database::insert('customers', $data);
                AuditService::log('student.create', 'customers', $newId, ['name' => $name]);
                Response::redirect('/customers', 'success', 'Estudiante registrado correctamente.');
            }
        } catch (PDOException $e) {
            Response::redirect('/customers', 'error', 'Ya existe un estudiante registrado con ese N° de documento.');
        }
    }

    public function toggle(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/customers', 'error', 'Estudiante inválido.');
        }
        Database::query('UPDATE customers SET active = IF(active = 1, 0, 1) WHERE id = :id', ['id' => $id]);
        AuditService::log('student.toggle', 'customers', $id);
        Response::redirect('/customers', 'success', 'Estado del estudiante actualizado.');
    }

    public function delete(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/customers', 'error', 'Estudiante inválido.');
        }
        $hasSales = (int) Database::fetchValue('SELECT COUNT(*) FROM sales WHERE customer_id = :id', ['id' => $id]);
        if ($hasSales > 0) {
            Response::redirect('/customers', 'error', 'No se puede eliminar porque tiene recibos emitidos. Usa "Desactivar" en su lugar.');
        }
        Database::query('DELETE FROM customers WHERE id = :id', ['id' => $id]);
        AuditService::log('student.delete', 'customers', $id);
        Response::redirect('/customers', 'success', 'Estudiante eliminado.');
    }

    /**
     * Devuelve el historial de recibos emitidos a un estudiante (para verificación / constancia de no adeudar).
     */
    public function receipts(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $student = Database::fetch('SELECT id, name, document_number, student_code, program_name, semester FROM customers WHERE id = :id', ['id' => $id]);
        if (!$student) {
            Response::json(['ok' => false, 'error' => 'Estudiante no encontrado'], 404);
            return;
        }
        $doc = trim((string) ($student['document_number'] ?? ''));
        if ($doc !== '') {
            $rows = Database::fetchAll(
                "SELECT s.id, s.ticket_number, s.academic_period, s.status, s.total, s.created_at,
                        (SELECT GROUP_CONCAT(CONCAT(si.quantity, 'x ', si.product_name) SEPARATOR '; ') FROM sale_items si WHERE si.sale_id = s.id) AS concepts
                 FROM sales s
                 WHERE s.customer_id = :cid OR (s.payer_doc IS NOT NULL AND s.payer_doc <> '' AND s.payer_doc = :doc)
                 ORDER BY s.id DESC LIMIT 50",
                ['cid' => $id, 'doc' => $doc]
            );
        } else {
            $rows = Database::fetchAll(
                "SELECT s.id, s.ticket_number, s.academic_period, s.status, s.total, s.created_at,
                        (SELECT GROUP_CONCAT(CONCAT(si.quantity, 'x ', si.product_name) SEPARATOR '; ') FROM sale_items si WHERE si.sale_id = s.id) AS concepts
                 FROM sales s
                 WHERE s.customer_id = :cid
                 ORDER BY s.id DESC LIMIT 50",
                ['cid' => $id]
            );
        }
        foreach ($rows as &$r) {
            $r['created_at_fmt'] = fmt_datetime($r['created_at'] ?? null);
        }
        unset($r);
        Response::json(['ok' => true, 'student' => $student, 'receipts' => $rows]);
    }

    /**
     * Importación masiva de estudiantes exclusivamente desde Excel (.xlsx).
     * Columnas: DNI, Apellidos y Nombres, Codigo, Programa de Estudios, Ciclo, Turno, Telefono, Correo.
     */
    public function importExcel(Request $request): void
    {
        $file = $request->file('excel_file');
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::redirect('/customers', 'error', 'Selecciona un archivo Excel (.xlsx) válido.');
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            Response::redirect('/customers', 'error', 'Formato no permitido. Solo se aceptan archivos de Excel (.xlsx).');
        }
        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            Response::redirect('/customers', 'error', 'El archivo Excel supera el límite de 5 MB.');
        }

        try {
            $rows = XlsxService::readRows((string) $file['tmp_name']);
        } catch (Throwable $e) {
            Response::redirect('/customers', 'error', $e->getMessage());
            return;
        }

        if (count($rows) < 2) {
            Response::redirect('/customers', 'error', 'El archivo Excel debe incluir la fila de encabezados y al menos un estudiante.');
        }

        $imported = 0;
        $updated = 0;

        try {
            Database::transaction(static function () use ($rows, &$imported, &$updated): void {
                for ($i = 1; $i < count($rows); $i++) {
                    $cols = $rows[$i];
                    $rawDni = trim((string) ($cols[0] ?? ''));
                    if ($rawDni !== '' && is_numeric($rawDni) && str_contains(strtoupper($rawDni), 'E')) {
                        $rawDni = number_format((float) $rawDni, 0, '', '');
                    } elseif (preg_match('/^\d+\.0+$/', $rawDni)) {
                        $rawDni = explode('.', $rawDni)[0];
                    }
                    $dni  = mb_substr($rawDni, 0, 30);
                    $name = mb_substr(trim((string) ($cols[1] ?? '')), 0, 160);
                    if ($name === '') {
                        continue;
                    }
                    $data = [
                        'document_type'   => strlen($dni) === 11 ? 'RUC' : 'DNI',
                        'document_number' => $dni !== '' ? $dni : null,
                        'name'            => $name,
                        'student_code'    => mb_substr(trim((string) ($cols[2] ?? '')), 0, 40) ?: null,
                        'program_name'    => mb_substr(trim((string) ($cols[3] ?? '')), 0, 140) ?: null,
                        'semester'        => mb_substr(trim((string) ($cols[4] ?? '')), 0, 30) ?: null,
                        'shift'           => mb_substr(trim((string) ($cols[5] ?? '')), 0, 30) ?: null,
                        'phone'           => mb_substr(trim((string) ($cols[6] ?? '')), 0, 40) ?: null,
                        'email'           => mb_substr(trim((string) ($cols[7] ?? '')), 0, 160) ?: null,
                        'credit_limit'    => 0,
                        'active'          => 1,
                    ];
                    $existing = $dni !== ''
                        ? Database::fetch('SELECT id FROM customers WHERE document_number = :d LIMIT 1', ['d' => $dni])
                        : null;
                    if ($existing) {
                        Database::update('customers', $data, 'id = :id', ['id' => $existing['id']]);
                        $updated++;
                    } else {
                        Database::insert('customers', $data);
                        $imported++;
                    }
                }
            });
        } catch (Throwable $e) {
            Response::redirect('/customers', 'error', 'Error al importar el archivo Excel: verifica el formato de las columnas y que no existan datos inválidos.');
            return;
        }

        AuditService::log('student.import_excel', 'customers', null, ['imported' => $imported, 'updated' => $updated]);
        Response::redirect('/customers', 'success', "Importación Excel completada: {$imported} nuevos, {$updated} actualizados.");
    }

    public function sampleExcel(Request $request): void
    {
        XlsxService::download(
            'plantilla_estudiantes.xlsx',
            ['DNI', 'Apellidos y Nombres', 'Codigo', 'Programa de Estudios', 'Ciclo', 'Turno', 'Telefono', 'Correo'],
            [
                ['71234567', 'García López, María Elena', '2026-ENF-101', 'Enfermería Técnica', 'I Ciclo', 'Mañana', '987654321', 'maria@ejemplo.pe'],
                ['72345678', 'Ríos Paredes, Luis Miguel', '2026-AGR-102', 'Producción Agropecuaria', 'III Ciclo', 'Tarde', '912345678', 'luis@ejemplo.pe'],
            ],
            'Estudiantes'
        );
    }
}
