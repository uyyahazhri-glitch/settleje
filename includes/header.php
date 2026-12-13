<?php
declare(strict_types=1);
require_once __DIR__ . '/session.php';
$pageTitle = $pageTitle ?? APP_NAME;
$bodyClass = $bodyClass ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/settleje-logo.svg')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
<?php foreach (($extraCss ?? []) as $css): ?>
  <link rel="stylesheet" href="<?= e(url($css)) ?>">
<?php endforeach; ?>
</head>
<body class="<?= e($bodyClass) ?>">
