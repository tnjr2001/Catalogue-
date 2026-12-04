<?php
// جلب المنتجات وعرضها + واجهة العميل

/** كل المنتجات، أو منتجات عميل محدد فقط عند تمرير رقمه */
function fetch_products(?int $userId = null): array {
    $where = $userId === null ? '' : 'JOIN user_product up ON up.product_id=p.id AND up.user_id=?';
    $args = $userId === null ? [] : [$userId];
    $rows = q("SELECT p.*, b.name AS brand FROM products p JOIN brands b ON b.id=p.brand_id $where ORDER BY b.name, p.name", $args)->fetchAll();
    $cats = [];
    foreach (q('SELECT pc.product_id, c.id, c.name FROM product_category pc JOIN categories c ON c.id=pc.category_id ORDER BY c.name') as $r)
        $cats[$r['product_id']][(int)$r['id']] = $r['name'];
    foreach ($rows as &$r) $r['cats'] = $cats[$r['id']] ?? [];
    return $rows;
}

function customer_can_see_image(int $userId, string $file): bool {
    return (bool)q('SELECT 1 FROM user_product up JOIN products p ON p.id=up.product_id
        JOIN brands b ON b.id=p.brand_id
        LEFT JOIN product_category pc ON pc.product_id=p.id LEFT JOIN categories c ON c.id=pc.category_id
        WHERE up.user_id=? AND (p.image=? OR b.image=? OR c.image=?) LIMIT 1', [$userId, $file, $file, $file])->fetch();
}

function product_body(array $p): void { ?>
<div class="pic"><?= img_tag($p['image'], $p['name']) ?></div>
<h3><?= e($p['name']) ?></h3>
<p class="muted"><?= e($p['brand']) ?></p>
<p class="qty">في الكرتون: <b><?= (int)$p['carton_qty'] ?></b></p>
<?php }

function filter_attrs(array $p): string {
    return 'data-item data-name="' . e($p['name'] . ' ' . $p['brand']) . '" data-brand="' . (int)$p['brand_id']
         . '" data-cats="' . e(implode(',', array_keys($p['cats']))) . '"';
}

function filter_bar(array $list, int $brand = 0, int $cat = 0): void {
    $brands = []; $cats = [];
    foreach ($list as $p) { $brands[(int)$p['brand_id']] = $p['brand']; $cats += $p['cats']; }
    asort($brands); asort($cats); ?>
<div class="filters">
  <input type="search" id="f-q" placeholder="ابحث باسم المنتج…" aria-label="بحث">
  <select id="f-cat" aria-label="القسم"><option value="">كل الأقسام</option>
    <?php foreach ($cats as $i => $n): ?><option value="<?= $i ?>" <?= $i === $cat ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
  <select id="f-brand" aria-label="العلامة"><option value="">كل العلامات</option>
    <?php foreach ($brands as $i => $n): ?><option value="<?= $i ?>" <?= $i === $brand ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
</div>
<p class="empty" id="nothing" hidden>لا توجد نتائج.</p>
<?php }

function customer_route(array $u, string $p): void {
    $list = fetch_products((int)$u['id']);
    if ($p === 'catalog') {
        page_head('المنتجات', $u, 'catalog'); ?>
<h1>المنتجات</h1>
<?php filter_bar($list, (int)($_GET['brand'] ?? 0), (int)($_GET['cat'] ?? 0)); ?>
<div class="grid">
<?php foreach ($list as $pr): ?><article class="card" <?= filter_attrs($pr) ?>><?php product_body($pr); ?></article><?php endforeach; ?>
</div>
<?php page_foot(); return;
    }
    // الرئيسية: فقط الأقسام والعلامات التي فيها منتجات مسموحة لهذا العميل
    $catIds = []; $brandIds = [];
    foreach ($list as $pr) { $brandIds[(int)$pr['brand_id']] = true; foreach ($pr['cats'] as $i => $n) $catIds[$i] = true; }
    page_head('الرئيسية', $u, 'home'); ?>
<h1>مرحبا <?= e($u['name']) ?></h1>
<?php if (!$list): ?><p class="empty">لا توجد منتجات متاحة لك حاليا.</p><?php endif;
    foreach ([['الأقسام', 'categories', $catIds, 'cat'], ['العلامات', 'brands', $brandIds, 'brand']] as [$title, $table, $allowed, $param]) {
        if (!$allowed) continue;
        echo '<h2>' . $title . '</h2><div class="grid tiles">';
        foreach (q("SELECT * FROM $table ORDER BY name") as $g) {
            if (empty($allowed[(int)$g['id']])) continue;
            echo '<a class="card" href="' . e(url('catalog', [$param => $g['id']])) . '"><div class="pic">' . img_tag($g['image'], $g['name'])
               . '</div><h3>' . e($g['name']) . '</h3></a>';
        }
        echo '</div>';
    }
    page_foot();
}
