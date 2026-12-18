<?php
declare(strict_types=1);

namespace App\Services;

use Core\Auth;
use Core\Database;

final class AuditService
{
    public static function log(string $action, string $entity, string|int|null $entityId = null, array $details = []): void
    {
        Database::insert('audit_logs', [
            'user_id'      => Auth::id(),
            'action'       => $action,
            'entity'       => $entity,
            'entity_id'    => $entityId !== null ? (string) $entityId : null,
            'details_json' => !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'ip_address'   => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        ]);
    }
}
