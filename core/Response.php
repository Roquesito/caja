<?php
declare(strict_types=1);

namespace Core;

final class Response
{
    public static function view(string $template, array $data = [], string $layout = 'layouts/app'): void
    {
        $viewsDir = dirname(__DIR__) . '/app/Views/';
        $viewFile = $viewsDir . $template . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            echo "Vista no encontrada: {$template}";
            return;
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $viewFile;
        $content = ob_get_clean();

        if ($layout !== '') {
            $layoutFile = $viewsDir . $layout . '.php';
            if (is_file($layoutFile)) {
                require $layoutFile;
                return;
            }
        }
        echo $content;
    }

    public static function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function redirect(string $path, ?string $flashType = null, ?string $flashMessage = null): void
    {
        if ($flashType !== null && $flashMessage !== null) {
            $_SESSION['flash'] = ['type' => $flashType, 'message' => $flashMessage];
        }
        header('Location: ' . $path);
        exit;
    }

    public static function csv(string $filename, array $headers, array $rows): void
    {
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'export.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $out = fopen('php://output', 'w');
        if ($out === false) {
            return;
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map('csv_safe', $headers));
        foreach ($rows as $row) {
            fputcsv($out, array_map('csv_safe', $row));
        }
        fclose($out);
    }
}
