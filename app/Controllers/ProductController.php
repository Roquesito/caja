<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use Core\Database;
use Core\Request;
use Core\Response;
use PDOException;

final class ProductController
{
    public function index(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        $catId = (int) $request->input('category_id', 0);

        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        if ($catId > 0) {
            $where[] = 'p.category_id = :cid';
            $params['cid'] = $catId;
        }

        $page = max(1, (int) $request->input('page', 1));
        $perPage = 15;
        $whereSql = implode(' AND ', $where);

        $totalItems = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM products p WHERE {$whereSql}",
            $params
        );
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $products = Database::fetchAll(
            "SELECT p.*, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE {$whereSql}
             ORDER BY p.category_id ASC, p.sku ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        $categories = Database::fetchAll(
            'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products_count
             FROM categories c
             WHERE c.active = 1
             ORDER BY c.id ASC'
        );

        Response::view('products/index', [
            'title'      => 'Conceptos de Pago (TUPA)',
            'products'   => $products,
            'categories' => $categories,
            'q'          => $q,
            'catId'      => $catId,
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
        $sku = strtoupper(trim((string) $request->input('sku', '')));
        if ($name === '' || $sku === '') {
            Response::redirect('/products', 'error', 'Descripción y código TUPA son obligatorios.');
        }

        $data = [
            'category_id' => ((int) $request->input('category_id', 0)) ?: null,
            'sku'         => $sku,
            'name'        => $name,
            'unit'        => strtoupper(trim((string) $request->input('unit', 'TRAM'))),
            'sale_price'  => max(0, (float) $request->input('sale_price', 0)),
            'tax_rate'    => max(0, (float) $request->input('tax_rate', app_config('tax_rate', 0))),
            'is_service'  => 1,
            'min_stock'   => 0,
            'active'      => $request->input('active', '1') ? 1 : 0,
        ];

        try {
            if ($id > 0) {
                Database::update('products', $data, 'id = :id', ['id' => $id]);
                AuditService::log('product.update', 'products', $id, ['sku' => $sku, 'sale_price' => $data['sale_price']]);
                Response::redirect('/products', 'success', 'Concepto TUPA actualizado.');
            } else {
                $data['stock'] = max(0, (float) $request->input('stock', 0));
                $newId = Database::insert('products', $data);
                AuditService::log('product.create', 'products', $newId, ['sku' => $sku]);
                Response::redirect('/products', 'success', 'Concepto TUPA creado correctamente.');
            }
        } catch (PDOException $e) {
            Response::redirect('/products', 'error', 'Error al guardar concepto TUPA (verifica que el código TUPA no esté repetido).');
        }
    }

    public function toggle(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/products', 'error', 'Concepto inválido.');
        }
        Database::query('UPDATE products SET active = IF(active = 1, 0, 1) WHERE id = :id', ['id' => $id]);
        AuditService::log('product.toggle', 'products', $id);
        Response::redirect('/products', 'success', 'Estado del concepto TUPA actualizado.');
    }

    public function delete(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/products', 'error', 'Concepto inválido.');
        }
        $used = (int) Database::fetchValue('SELECT COUNT(*) FROM sale_items WHERE product_id = :id', ['id' => $id]);
        if ($used > 0) {
            Response::redirect('/products', 'error', 'No se puede eliminar porque ya tiene recibos emitidos. Usa "Desactivar" en su lugar.');
        }
        Database::query('DELETE FROM products WHERE id = :id', ['id' => $id]);
        AuditService::log('product.delete', 'products', $id);
        Response::redirect('/products', 'success', 'Concepto TUPA eliminado.');
    }

    public function storeCategory(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $name = trim((string) $request->input('name', ''));
        $description = trim((string) $request->input('description', ''));
        if ($name === '') {
            Response::redirect('/products', 'error', 'El nombre de categoría es obligatorio.');
        }
        try {
            if ($id > 0) {
                Database::update('categories', [
                    'name'        => $name,
                    'description' => $description !== '' ? $description : null,
                ], 'id = :id', ['id' => $id]);
                AuditService::log('category.update', 'categories', $id, ['name' => $name]);
                Response::redirect('/products', 'success', 'Categoría TUPA actualizada.');
            } else {
                $newId = Database::insert('categories', [
                    'name'        => $name,
                    'description' => $description !== '' ? $description : null,
                ]);
                AuditService::log('category.create', 'categories', $newId, ['name' => $name]);
                Response::redirect('/products', 'success', 'Categoría TUPA creada.');
            }
        } catch (PDOException $e) {
            Response::redirect('/products', 'error', 'Ya existe una categoría con ese nombre.');
        }
    }

    public function deleteCategory(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            Response::redirect('/products', 'error', 'Categoría inválida.');
        }
        $used = (int) Database::fetchValue('SELECT COUNT(*) FROM products WHERE category_id = :id', ['id' => $id]);
        if ($used > 0) {
            Response::redirect('/products', 'error', "No se puede eliminar: tiene {$used} concepto(s) TUPA asociados.");
        }
        Database::query('DELETE FROM categories WHERE id = :id', ['id' => $id]);
        AuditService::log('category.delete', 'categories', $id);
        Response::redirect('/products', 'success', 'Categoría TUPA eliminada.');
    }
}
