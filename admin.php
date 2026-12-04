<?php
// لوحة التحكم
function admin_route(array $u, string $p, bool $isPost): void {
    if ($p === 'home') $p = 'products';
    $id = (int)($_GET['id'] ?? 0);
    try {
        switch ($p) {
            case 'brands': case 'categories': admin_groups($u, $p, $id, $isPost); break;
            case 'products': admin_products($u); break;
            case 'product': admin_product($u, $id, $isPost); break;
            case 'customers': admin_customers($u); break;
            case 'customer': admin_customer($u, $id, $isPost); break;
            case 'access': admin_access($u, $id, $isPost); break;
            case 'delete': if ($isPost) admin_delete(); go('products');
            default: go('products');
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) throw $ex;
        flash($ex->getMessage(), 'err'); go($p, $id ? ['id' => $id] : []);
    }
}

function delete_button(string $type, int $id, string $name): void { ?>
<form method="post" action="<?= url('delete') ?>" data-confirm="حذف «<?= e($name) ?>» نهائيا؟">
  <?= csrf() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="id" value="<?= $id ?>">
  <button class="link danger">حذف</button>
</form>
<?php }

function admin_delete(): void {
    $type = post('type'); $id = (int)post('id');
    if ($type === 'customer') {
        q("DELETE FROM users WHERE id=? AND role='customer'", [$id]); flash('تم حذف العميل.'); go('customers');
    }
    $tables = ['brand' => ['brands', 'brands'], 'category' => ['categories', 'categories'], 'product' => ['products', 'products']];
    if (!isset($tables[$type])) go('products');
    [$table, $back] = $tables[$type];
    if ($type === 'brand' && q('SELECT COUNT(*) FROM products WHERE brand_id=?', [$id])->fetchColumn()) {
        flash('لا يمكن حذف علامة بها منتجات. انقل منتجاتها أو احذفها أولا.', 'err'); go('brands');
    }
    $img = q("SELECT image FROM $table WHERE id=?", [$id])->fetchColumn();
    q("DELETE FROM $table WHERE id=?", [$id]);
    delete_image($img ?: null);
    flash('تم الحذف.'); go($back);
}

// العلامات والأقسام لهما نفس الشكل: اسم + صورة
function admin_groups(array $u, string $table, int $id, bool $isPost): void {
    $brand = $table === 'brands';
    $one = $brand ? 'علامة' : 'قسم';
    $row = $id ? q("SELECT * FROM $table WHERE id=?", [$id])->fetch() : null;
    if ($isPost) {
        $name = post('name');
        if ($name === '') throw new RuntimeException('اكتب الاسم.');
        $img = save_image('image');
        if ($row) {
            q("UPDATE $table SET name=?, image=? WHERE id=?", [$name, $img ?? $row['image'], $row['id']]);
            if ($img) delete_image($row['image']);
        } else {
            if (!$img) throw new RuntimeException('أضف الصورة.');
            q("INSERT INTO $table(name,image) VALUES(?,?)", [$name, $img]);
        }
        flash('تم الحفظ.'); go($table);
    }
    $count = $brand ? '(SELECT COUNT(*) FROM products WHERE brand_id=g.id)' : '(SELECT COUNT(*) FROM product_category WHERE category_id=g.id)';
    $list = q("SELECT g.*, $count AS n FROM $table g ORDER BY g.name")->fetchAll();
    page_head($brand ? 'العلامات' : 'الأقسام', $u, $table); ?>
<h1><?= $brand ? 'العلامات' : 'الأقسام' ?></h1>
<form method="post" enctype="multipart/form-data" action="<?= url($table, $row ? ['id' => $row['id']] : []) ?>" class="box row">
  <?= csrf() ?>
  <label>اسم ال<?= $one ?><input name="name" required value="<?= e($row['name'] ?? '') ?>"></label>
  <label>الصورة<?= $row ? ' (اتركها فارغة للإبقاء)' : '' ?><input type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= $row ? '' : 'required' ?>></label>
  <button class="btn"><?= $row ? 'حفظ التعديل' : 'إضافة' ?></button>
  <?php if ($row): ?><a href="<?= url($table) ?>">إلغاء</a><?php endif; ?>
</form>
<div class="grid">
<?php foreach ($list as $g): ?>
  <article class="card">
    <div class="pic"><?= img_tag($g['image'], $g['name']) ?></div>
    <h3><?= e($g['name']) ?></h3>
    <p class="muted">عدد المنتجات: <?= (int)$g['n'] ?></p>
    <div class="actions"><a href="<?= url($table, ['id' => $g['id']]) ?>">تعديل</a><?php delete_button($brand ? 'brand' : 'category', (int)$g['id'], $g['name']); ?></div>
  </article>
<?php endforeach; ?>
</div>
<?php if (!$list): ?><p class="empty">لا يوجد شيء بعد. أضف أول <?= $one ?> من الأعلى.</p><?php endif;
    page_foot();
}

function admin_products(array $u): void {
    $list = fetch_products();
    page_head('المنتجات', $u, 'products'); ?>
<div class="title"><h1>المنتجات (<?= count($list) ?>)</h1><a class="btn" href="<?= url('product') ?>">+ منتج جديد</a></div>
<?php filter_bar($list); ?>
<div class="grid">
<?php foreach ($list as $pr): ?>
  <article class="card" <?= filter_attrs($pr) ?>>
    <?php product_body($pr); ?>
    <div class="actions"><a href="<?= url('product', ['id' => $pr['id']]) ?>">تعديل</a><?php delete_button('product', (int)$pr['id'], $pr['name']); ?></div>
  </article>
<?php endforeach; ?>
</div>
<?php if (!$list): ?><p class="empty">لا توجد منتجات. ابدأ بإضافة العلامات والأقسام ثم المنتجات.</p><?php endif;
    page_foot();
}

function admin_product(array $u, int $id, bool $isPost): void {
    $brands = q('SELECT * FROM brands ORDER BY name')->fetchAll();
    $cats = q('SELECT * FROM categories ORDER BY name')->fetchAll();
    if (!$brands) { flash('أضف علامة أولا قبل إضافة المنتجات.', 'err'); go('brands'); }
    $row = $id ? q('SELECT * FROM products WHERE id=?', [$id])->fetch() : null;
    if ($id && !$row) go('products');
    $selected = $row ? q('SELECT category_id FROM product_category WHERE product_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN) : [];
    if ($isPost) {
        $name = post('name'); $qty = (int)post('carton_qty'); $brand = (int)post('brand_id');
        $chosen = ids('categories');
        if ($name === '' || $qty < 1) throw new RuntimeException('اكتب اسم المنتج والكمية في الكرتون.');
        if (!q('SELECT 1 FROM brands WHERE id=?', [$brand])->fetch()) throw new RuntimeException('اختر العلامة.');
        $img = save_image('image');
        if (!$row && !$img) throw new RuntimeException('أضف صورة المنتج.');
        db()->beginTransaction();
        if ($row) {
            q('UPDATE products SET name=?, image=?, carton_qty=?, brand_id=? WHERE id=?', [$name, $img ?? $row['image'], $qty, $brand, $id]);
            $pid = $id;
        } else {
            q('INSERT INTO products(name,image,carton_qty,brand_id) VALUES(?,?,?,?)', [$name, $img, $qty, $brand]);
            $pid = (int)db()->lastInsertId();
        }
        q('DELETE FROM product_category WHERE product_id=?', [$pid]);
        foreach ($chosen as $c) q('INSERT INTO product_category SELECT ?, id FROM categories WHERE id=?', [$pid, $c]);
        db()->commit();
        if ($row && $img) delete_image($row['image']);
        flash('تم حفظ المنتج. حدد من يراه من صفحة العملاء.');
        go($row ? 'products' : 'product');
    }
    page_head($row ? 'تعديل منتج' : 'منتج جديد', $u, 'products'); ?>
<form method="post" enctype="multipart/form-data" class="box form">
  <h1><?= $row ? 'تعديل منتج' : 'منتج جديد' ?></h1>
  <?= csrf() ?>
  <label>اسم المنتج<input name="name" required value="<?= e($row['name'] ?? '') ?>"></label>
  <label>الكمية في الكرتون<input type="number" name="carton_qty" min="1" required inputmode="numeric" value="<?= e($row['carton_qty'] ?? '') ?>"></label>
  <label>العلامة (واحدة فقط)
    <select name="brand_id" required><option value="">اختر العلامة</option>
    <?php foreach ($brands as $b): ?><option value="<?= $b['id'] ?>" <?= ($row['brand_id'] ?? 0) == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
    </select></label>
  <fieldset><legend>الأقسام (يمكنك اختيار عدة أقسام)</legend>
    <?php foreach ($cats as $c): ?><label class="check"><input type="checkbox" name="categories[]" value="<?= $c['id'] ?>" <?= in_array($c['id'], $selected) ? 'checked' : '' ?>> <?= e($c['name']) ?></label><?php endforeach; ?>
    <?php if (!$cats): ?><span class="muted">لا توجد أقسام بعد.</span><?php endif; ?>
  </fieldset>
  <label>صورة المنتج<?= $row ? ' (اتركها فارغة للإبقاء)' : '' ?><input type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= $row ? '' : 'required' ?>></label>
  <?php if ($row): ?><div class="pic small"><?= img_tag($row['image'], $row['name']) ?></div><?php endif; ?>
  <div class="actions"><button class="btn">حفظ</button><a href="<?= url('products') ?>">رجوع</a></div>
</form>
<?php page_foot();
}

function admin_customers(array $u): void {
    $list = q("SELECT u.*, (SELECT COUNT(*) FROM user_product WHERE user_id=u.id) AS n FROM users u WHERE role='customer' ORDER BY name")->fetchAll();
    page_head('العملاء', $u, 'customers'); ?>
<div class="title"><h1>العملاء</h1><a class="btn" href="<?= url('customer') ?>">+ حساب جديد</a></div>
<?php if ($list): ?>
<div class="box scroll"><table>
  <tr><th>الاسم</th><th>اسم المستخدم</th><th>الحالة</th><th>المنتجات الظاهرة له</th><th></th></tr>
  <?php foreach ($list as $c): ?>
  <tr>
    <td><?= e($c['name']) ?></td><td dir="ltr"><?= e($c['username']) ?></td>
    <td><?= $c['active'] ? 'مفعل' : '<span class="danger">موقوف</span>' ?></td>
    <td><a class="btn light" href="<?= url('access', ['id' => $c['id']]) ?>">تحديد المنتجات (<?= (int)$c['n'] ?>)</a></td>
    <td><div class="actions"><a href="<?= url('customer', ['id' => $c['id']]) ?>">تعديل</a><?php delete_button('customer', (int)$c['id'], $c['name']); ?></div></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php else: ?><p class="empty">لا يوجد عملاء بعد.</p><?php endif;
    page_foot();
}

function admin_customer(array $u, int $id, bool $isPost): void {
    $row = $id ? q("SELECT * FROM users WHERE id=? AND role='customer'", [$id])->fetch() : null;
    if ($id && !$row) go('customers');
    if ($isPost) {
        $name = post('name'); $login = post('username'); $pass = (string)($_POST['password'] ?? '');
        $active = isset($_POST['active']) ? 1 : 0;
        if ($name === '' || $login === '') throw new RuntimeException('اكتب الاسم واسم المستخدم.');
        if ((!$row || $pass !== '') && strlen($pass) < 6) throw new RuntimeException('كلمة السر: 6 أحرف على الأقل.');
        if (q('SELECT 1 FROM users WHERE username=? AND id<>?', [$login, $id])->fetch()) throw new RuntimeException('اسم المستخدم مستعمل.');
        if ($row) {
            q('UPDATE users SET name=?, username=?, active=?, pass=? WHERE id=?',
              [$name, $login, $active, $pass !== '' ? password_hash($pass, PASSWORD_DEFAULT) : $row['pass'], $id]);
            flash('تم الحفظ.'); go('customers');
        }
        q('INSERT INTO users(name,username,pass,active) VALUES(?,?,?,?)', [$name, $login, password_hash($pass, PASSWORD_DEFAULT), $active]);
        flash('تم إنشاء الحساب. حدد الآن المنتجات التي يراها.');
        go('access', ['id' => (int)db()->lastInsertId()]);
    }
    page_head($row ? 'تعديل حساب' : 'حساب جديد', $u, 'customers'); ?>
<form method="post" class="box form">
  <h1><?= $row ? 'تعديل حساب' : 'حساب عميل جديد' ?></h1>
  <?= csrf() ?>
  <label>اسم العميل<input name="name" required value="<?= e($row['name'] ?? '') ?>"></label>
  <label>اسم المستخدم<input name="username" required dir="ltr" autocomplete="off" value="<?= e($row['username'] ?? '') ?>"></label>
  <label>كلمة السر<?= $row ? ' (اتركها فارغة للإبقاء)' : '' ?><input type="text" name="password" dir="ltr" autocomplete="off" minlength="6" <?= $row ? '' : 'required' ?>></label>
  <label class="check"><input type="checkbox" name="active" <?= !$row || $row['active'] ? 'checked' : '' ?>> الحساب مفعل</label>
  <div class="actions"><button class="btn">حفظ</button><a href="<?= url('customers') ?>">رجوع</a></div>
</form>
<?php page_foot();
}

// تحديد المنتجات التي تظهر لعميل
function admin_access(array $u, int $id, bool $isPost): void {
    $c = q("SELECT * FROM users WHERE id=? AND role='customer'", [$id])->fetch();
    if (!$c) go('customers');
    if ($isPost) {
        db()->beginTransaction();
        q('DELETE FROM user_product WHERE user_id=?', [$id]);
        // القائمة تصل في حقل واحد حتى لا تتأثر بحد max_input_vars مع المنتجات الكثيرة
        $chosen = array_unique(array_filter(array_map('intval', explode(',', post('selected')))));
        foreach ($chosen as $pid) q('INSERT INTO user_product SELECT ?, id FROM products WHERE id=?', [$id, $pid]);
        db()->commit();
        flash('تم حفظ منتجات العميل «' . $c['name'] . '».'); go('customers');
    }
    $list = fetch_products();
    $have = array_flip(q('SELECT product_id FROM user_product WHERE user_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN));
    page_head('منتجات العميل', $u, 'customers'); ?>
<h1>المنتجات التي تظهر للعميل: <?= e($c['name']) ?></h1>
<p class="muted">ضع علامة على المنتجات التي يراها. غير المحددة لا تظهر له.</p>
<?php filter_bar($list); ?>
<form method="post" id="access">
  <?= csrf() ?><input type="hidden" name="selected" value="<?= e(implode(',', array_keys($have))) ?>">
  <div class="savebar">
    <button type="button" class="btn light" data-all="1">تحديد المعروضة</button>
    <button type="button" class="btn light" data-all="0">إلغاء المعروضة</button>
    <span>المحدد: <b id="count"><?= count($have) ?></b></span>
    <button class="btn" disabled>حفظ</button>
  </div>
  <div class="grid">
  <?php foreach ($list as $pr): ?>
    <label class="card pick" <?= filter_attrs($pr) ?>>
      <input type="checkbox" value="<?= $pr['id'] ?>" <?= isset($have[$pr['id']]) ? 'checked' : '' ?>>
      <?php product_body($pr); ?>
    </label>
  <?php endforeach; ?>
  </div>
</form>
<?php page_foot();
}
