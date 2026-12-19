<?php

declare(strict_types=1);

$siteName = 'Private Jet Executive';
$pageTitle = $pageTitle ?? $siteName;
$metaDescription = $metaDescription ?? 'Private charter solutions from Indonesia to destinations worldwide.';
$canonicalPath = $canonicalPath ?? '/';
// The file's change time in the URL makes browsers fetch a new copy after every deploy.
$assetVersion = static fn (string $file): string => (string) @filemtime(dirname(__DIR__, 2) . '/public/assets/' . $file);
$appUrl = rtrim((string) (\App\Core\Environment::get('APP_URL', 'https://privatejetexecutive.com')), '/');
$canonicalUrl = $appUrl . ($canonicalPath === '/' ? '/' : $canonicalPath);
$socialImageUrl = $appUrl . '/assets/images/hero-private-jet-sunrise.png';
$structuredData = \App\Core\StructuredData::forPage($appUrl, $canonicalUrl, $canonicalPath, $pageTitle, $metaDescription);
$isAdminPage = $canonicalPath === '/admin/invoices';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="robots" content="<?= $isAdminPage ? 'noindex,nofollow,noarchive' : 'index,follow' ?>">
    <link rel="canonical" href="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" href="/assets/images/favicon.ico" sizes="any">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= $siteName ?>">
    <meta property="og:title" content="<?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | <?= $siteName ?>">
    <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php if (!$isAdminPage): ?>
    <meta property="og:image" content="<?= htmlspecialchars($socialImageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:secure_url" content="<?= htmlspecialchars($socialImageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1916">
    <meta property="og:image:height" content="821">
    <meta property="og:image:alt" content="Private Jet Executive private jet at sunrise">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= htmlspecialchars($socialImageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if (!$isAdminPage): ?><script type="application/ld+json"><?= json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script><?php endif; ?>
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | <?= $siteName ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=Manrope:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/main.css?v=<?= $assetVersion('css/main.css') ?>">
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <?php require dirname(__DIR__) . '/partials/header.php'; ?>
    <main id="main-content" tabindex="-1"><?= $content ?></main>
    <?php require dirname(__DIR__) . '/partials/footer.php'; ?>
    <script src="/assets/js/main.js?v=<?= $assetVersion('js/main.js') ?>" defer></script>
</body>
</html>
