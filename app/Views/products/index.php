<?php
declare(strict_types=1);
use Core\Auth;
use Core\Csrf;

$canManage = Auth::hasRole(['admin', 'supervisor']);
?>
<div class="grid <?= $canManage ? 'grid-split-aside' : '' ?>">
  <div class="card">
    <form method="GET" action="/products" class="flex gap-2 mb-2">
      <input type="text" name="q" class="input" value="<?= e($q) ?>" placeholder="Buscar por concepto o código TUPA...">
      <select name="category_id" style="max-width:230px;">
        <option value="0">Todas las categorías</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= $catId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-primary">Buscar</button>
    </form>

    <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Código</th>
          <th>Concepto TUPA</th>
          <th>Categoría</th>
          <th class="text-right">Tarifa</th>
          <th>Estado</th>
          <?php if ($canManage): ?><th class="text-right">Gestionar</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): ?>
          <tr>
            <td><code><?= e($p['sku']) ?></code></td>
            <td>
              <strong><?= e($p['name']) ?></strong>
              <br><small style="color:#64748b;">Unidad: <?= e($p['unit']) ?> · IGV: <?= number_format((float) $p['tax_rate'], 0) ?>%</small>
            </td>
            <td><?= e($p['category_name'] ?? '-') ?></td>
            <td class="text-right">
              <strong><?= (float) $p['sale_price'] > 0 ? money($p['sale_price']) : 'Monto libre' ?></strong>
            </td>
            <td>
              <?= $p['active'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>' ?>
            </td>
            <?php if ($canManage): ?>
              <td class="text-right" style="white-space:nowrap;">
                <button type="button" class="btn btn-sm btn-outline"
                  onclick='openEditTupa(<?= json_encode([
                    "id" => (int) $p["id"],
                    "sku" => $p["sku"],
                    "name" => $p["name"],
                    "category_id" => (int) ($p["category_id"] ?? 0),
                    "unit" => $p["unit"],
                    "sale_price" => (float) $p["sale_price"],
                    "tax_rate" => (float) $p["tax_rate"],
                    "active" => (int) $p["active"],
                  ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                  <i class="fa-solid fa-pen-to-square"></i> Editar
                </button>
                <form method="POST" action="/products/<?= (int) $p['id'] ?>/toggle" style="display:inline;">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-outline" title="<?= $p['active'] ? 'Desactivar' : 'Activar' ?>">
                    <i class="fa-solid <?= $p['active'] ? 'fa-pause' : 'fa-play' ?>"></i>
                  </button>
                </form>
                <form method="POST" action="/products/<?= (int) $p['id'] ?>/delete" style="display:inline;" data-confirm="<?= e('¿Eliminar el concepto TUPA ' . $p['sku'] . '?') ?>">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-danger" title="Eliminar" aria-label="Eliminar concepto TUPA"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>

    <?php
      $fromIdx = $totalItems > 0 ? (($page - 1) * $perPage) + 1 : 0;
      $toIdx = min($totalItems, $page * $perPage);
      $pageUrl = static function (int $p) use ($q, $catId): string {
          return '/products?' . http_build_query(['q' => $q, 'category_id' => $catId, 'page' => $p]);
      };
    ?>
    <div class="flex items-center justify-between mt-3" style="flex-wrap:wrap;gap:10px;">
      <div style="font-size:12px;color:#64748b;">
        Mostrando <strong><?= $fromIdx ?>–<?= $toIdx ?></strong> de <strong><?= $totalItems ?></strong> conceptos TUPA
      </div>
      <?php if ($totalPages > 1): ?>
        <div class="flex gap-2" style="flex-wrap:wrap;">
          <?php if ($page > 1): ?>
            <a href="<?= e($pageUrl($page - 1)) ?>" class="btn btn-sm btn-outline"><i class="fa-solid fa-chevron-left"></i> Anterior</a>
          <?php endif; ?>
          <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a href="<?= e($pageUrl($i)) ?>" class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-outline' ?>"><?= $i ?></a>
          <?php endfor; ?>
          <?php if ($page < $totalPages): ?>
            <a href="<?= e($pageUrl($page + 1)) ?>" class="btn btn-sm btn-outline">Siguiente <i class="fa-solid fa-chevron-right"></i></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($canManage): ?>
    <div class="grid" style="gap:14px;">
      <div class="card">
        <h3>Nuevo Concepto TUPA</h3>
        <form method="POST" action="/products">
          <?= Csrf::field() ?>
          <div class="form-row"><label>Descripción del Concepto</label><input type="text" name="name" class="input" required placeholder="Ej. Constancia de Egresado"></div>
          <div class="grid grid-2">
            <div class="form-row"><label>Código TUPA</label><input type="text" name="sku" class="input" required placeholder="996-35"></div>
            <div class="form-row"><label>Tarifa (S/)</label><input type="number" name="sale_price" class="input" step="0.01" min="0" required></div>
          </div>
          <div class="grid grid-2">
            <div class="form-row">
              <label>Categoría</label>
              <select name="category_id">
                <option value="0">Sin categoría</option>
                <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-row"><label>Unidad</label><input type="text" name="unit" class="input" value="TRAM"></div>
          </div>
          <div class="form-row"><label>IGV % (0% educación)</label><input type="number" name="tax_rate" class="input" step="1" min="0" value="0"></div>
          <button type="submit" class="btn btn-primary" style="width:100%;">Guardar Concepto</button>
        </form>
      </div>

      <div class="card">
        <h3>Categorías TUPA</h3>
        <form method="POST" action="/categories">
          <?= Csrf::field() ?>
          <div class="form-row"><label>Nombre</label><input type="text" name="name" class="input" required placeholder="Ej. 998 - Otros Ingresos"></div>
          <div class="form-row"><label>Partida / Descripción (opcional)</label><input type="text" name="description" class="input" placeholder="Ej. Partida 1.3.2.3"></div>
          <button type="submit" class="btn btn-outline" style="width:100%;"><i class="fa-solid fa-plus"></i> Crear Categoría</button>
        </form>

        <div style="margin-top:14px;border-top:1px solid rgba(15,23,42,.08);padding-top:10px;max-height:260px;overflow-y:auto;">
          <?php foreach ($categories as $c): ?>
            <div class="flex items-center justify-between" style="padding:6px 0;border-bottom:1px solid rgba(15,23,42,.05);gap:8px;">
              <div style="min-width:0;">
                <div style="font-size:0.8rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($c['name']) ?></div>
                <div style="font-size:0.7rem;color:#6e6e73;">
                  <?= (int) ($c['products_count'] ?? 0) ?> concepto(s)<?= !empty($c['description']) ? ' · ' . e($c['description']) : '' ?>
                </div>
              </div>
              <div style="white-space:nowrap;display:flex;gap:4px;">
                <button type="button" class="btn btn-sm btn-outline" title="Editar categoría"
                  onclick='openEditCat(<?= json_encode([
                    "id" => (int) $c["id"],
                    "name" => $c["name"],
                    "description" => (string) ($c["description"] ?? ""),
                  ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                  <i class="fa-solid fa-pen"></i>
                </button>
                <?php if ((int) ($c['products_count'] ?? 0) === 0): ?>
                  <form method="POST" action="/categories/<?= (int) $c['id'] ?>/delete" style="display:inline;" data-confirm="¿Eliminar esta categoría TUPA?">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-danger" title="Eliminar categoría" aria-label="Eliminar categoría"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Modal Editar Concepto TUPA -->
    <div id="edit-tupa-modal" class="modal-backdrop">
      <div class="modal-box">
        <div class="flex items-center justify-between mb-2">
          <h3 style="margin:0;">Editar Concepto TUPA</h3>
          <button type="button" class="btn btn-sm btn-outline" onclick="closeEditTupa()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="/products">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" id="edit-id">
          <input type="hidden" name="active" id="edit-active" value="1">
          <div class="form-row">
            <label>Descripción del Concepto</label>
            <input type="text" name="name" id="edit-name" class="input" required>
          </div>
          <div class="grid grid-2">
            <div class="form-row">
              <label>Código TUPA</label>
              <input type="text" name="sku" id="edit-sku" class="input" required>
            </div>
            <div class="form-row">
              <label>Tarifa (S/) · 0 = Monto libre</label>
              <input type="number" name="sale_price" id="edit-price" class="input" step="0.01" min="0" required>
            </div>
          </div>
          <div class="grid grid-2">
            <div class="form-row">
              <label>Categoría</label>
              <select name="category_id" id="edit-category">
                <option value="0">Sin categoría</option>
                <?php foreach ($categories as $c): ?>
                  <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-row">
              <label>Unidad</label>
              <input type="text" name="unit" id="edit-unit" class="input" required>
            </div>
          </div>
          <div class="form-row">
            <label>IGV (%)</label>
            <input type="number" name="tax_rate" id="edit-tax" class="input" step="1" min="0" required>
          </div>
          <div class="flex gap-2 mt-3">
            <button type="button" class="btn btn-outline" onclick="closeEditTupa()" style="flex:1;">Cancelar</button>
            <button type="submit" class="btn btn-primary" style="flex:2;"><i class="fa-solid fa-floppy-disk"></i> Guardar Cambios</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Editar Categoría TUPA -->
    <div id="edit-cat-modal" class="modal-backdrop">
      <div class="modal-box" style="max-width:440px;">
        <div class="flex items-center justify-between mb-2">
          <h3 style="margin:0;">Editar Categoría TUPA</h3>
          <button type="button" class="btn btn-sm btn-outline" onclick="closeEditCat()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="/categories">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" id="edit-cat-id">
          <div class="form-row">
            <label>Nombre de Categoría</label>
            <input type="text" name="name" id="edit-cat-name" class="input" required>
          </div>
          <div class="form-row">
            <label>Partida / Descripción (opcional)</label>
            <input type="text" name="description" id="edit-cat-desc" class="input">
          </div>
          <div class="flex gap-2 mt-3">
            <button type="button" class="btn btn-outline" onclick="closeEditCat()" style="flex:1;">Cancelar</button>
            <button type="submit" class="btn btn-primary" style="flex:2;"><i class="fa-solid fa-floppy-disk"></i> Guardar</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      function openEditTupa(item) {
        document.getElementById('edit-id').value = item.id;
        document.getElementById('edit-sku').value = item.sku;
        document.getElementById('edit-name').value = item.name;
        document.getElementById('edit-category').value = item.category_id;
        document.getElementById('edit-unit').value = item.unit;
        document.getElementById('edit-price').value = Number(item.sale_price).toFixed(2);
        document.getElementById('edit-tax').value = item.tax_rate;
        document.getElementById('edit-active').value = item.active;
        document.getElementById('edit-tupa-modal').classList.add('open');
      }
      function closeEditTupa() {
        document.getElementById('edit-tupa-modal').classList.remove('open');
      }
      function openEditCat(cat) {
        document.getElementById('edit-cat-id').value = cat.id;
        document.getElementById('edit-cat-name').value = cat.name;
        document.getElementById('edit-cat-desc').value = cat.description || '';
        document.getElementById('edit-cat-modal').classList.add('open');
      }
      function closeEditCat() {
        document.getElementById('edit-cat-modal').classList.remove('open');
      }
    </script>
  <?php endif; ?>
</div>
