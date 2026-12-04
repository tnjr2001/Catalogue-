<?php
function page_head(string $title, ?array $u = null, string $active = ''): void { ?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="assets/style.css">
<script defer src="assets/app.js"></script>
</head>
<body>
<?php if ($u): ?>
<header class="top">
  <a class="logo" href="<?= url('home') ?>">كتالوغ منتجاتنا</a>
  <nav>
  <?php $links = $u['role'] === 'admin'
        ? ['products' => 'المنتجات', 'brands' => 'العلامات', 'categories' => 'الأقسام', 'customers' => 'العملاء']
        : ['home' => 'الرئيسية', 'catalog' => 'كل المنتجات'];
  foreach ($links as $k => $label): ?>
    <a class="<?= $active === $k ? 'on' : '' ?>" href="<?= url($k) ?>"><?= $label ?></a>
  <?php endforeach; ?>
  </nav>
  <div class="me">
    <a href="<?= url('password') ?>">كلمة السر</a>
    <form method="post" action="<?= url('logout') ?>"><?= csrf() ?><button class="link">خروج</button></form>
  </div>
</header>
<?php endif; ?>
<main>
<?php if (!empty($_SESSION['flash'])): [$m, $t] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
  <p class="flash <?= e($t) ?>"><?= e($m) ?></p>
<?php endif;
}
function page_foot(): void { echo '</main></body></html>'; }

function view_login(string $err): void {
    page_head('تسجيل الدخول'); ?>
<form method="post" class="box narrow">
  <h1>كتالوغ منتجاتنا</h1>
  <?php if ($err): ?><p class="flash err"><?= e($err) ?></p><?php endif; ?>
  <?= csrf() ?>
  <label>اسم المستخدم<input name="username" required autofocus autocomplete="username" dir="ltr"></label>
  <label>كلمة السر<input type="password" name="password" required autocomplete="current-password" dir="ltr"></label>
  <button class="btn">دخول</button>
</form>
<?php page_foot();
}
function view_password(array $u, string $err): void {
    page_head('تغيير كلمة السر', $u['must_change'] ? null : $u); ?>
<form method="post" action="<?= url('password') ?>" class="box narrow">
  <h1>تغيير كلمة السر</h1>
  <?php if ($u['must_change']): ?><p>هذا أول دخول، اختر كلمة سر خاصة بك.</p><?php endif; ?>
  <?php if ($err): ?><p class="flash err"><?= e($err) ?></p><?php endif; ?>
  <?= csrf() ?>
  <label>كلمة السر الحالية<input type="password" name="old" required dir="ltr"></label>
  <label>كلمة السر الجديدة<input type="password" name="new" required minlength="8" dir="ltr"></label>
  <label>أعد كتابتها<input type="password" name="again" required minlength="8" dir="ltr"></label>
  <button class="btn">حفظ</button>
</form>
<?php page_foot();
}
