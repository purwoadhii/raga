<?php
/**
 * Halaman utama aplikasi KPI.
 * Seluruh tampilan dijalankan di browser (assets/app.js) dan mengambil data lewat api.php.
 */

declare(strict_types=1);

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/handlers.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/ui.php';

if (!kpi_is_installed()) {
    header('Location: install.php');
    exit;
}

try {
    kpi_migrate();
    $maintenance = kpi_maintenance_message();
    if ($maintenance !== null) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        header('Retry-After: 600');
        header('Cache-Control: no-store');
        $title = htmlspecialchars(kpi_t('Sedang dalam pemeliharaan'), ENT_QUOTES);
        echo '<!doctype html><html lang="' . kpi_lang_html() . '" dir="' . kpi_lang_dir() . '"><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<meta name="robots" content="noindex, nofollow"><title>' . $title . '</title>'
           . '<style>:root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-items:center;'
           . 'font:16px/1.6 system-ui,sans-serif;background:#F3F4F8;color:#151A2E;padding:24px;box-sizing:border-box}'
           . '@media (prefers-color-scheme:dark){body{background:#0E1120;color:#E7E9F3}div{background:#161A2C!important;border-color:#2B3150!important}}'
           . 'div{max-width:480px;background:#fff;border:1px solid #DCE0EB;border-radius:14px;padding:28px;text-align:center}'
           . 'img{width:56px;height:56px}h1{font-size:21px;margin:12px 0 8px}p{margin:0;opacity:.8}</style>'
           . '<div><img src="' . htmlspecialchars(kpi_ui_logo(), ENT_QUOTES) . '" alt=""><h1>' . $title . '</h1><p>'
           . htmlspecialchars($maintenance, ENT_QUOTES) . '</p></div></html>';
        exit;
    }

    kpi_session_start();
    $me   = kpi_current_user();
    $boot = $me ? kpi_bootstrap($me) : null;
    $company  = (string)kpi_setting('company', 'Perusahaan');
    $demo     = kpi_setting('demo_mode', '0') === '1';
    $demoList = $demo ? json_decode((string)kpi_setting('demo_accounts', '[]'), true) : [];
    $ui       = kpi_ui_boot();
    $uiCss    = kpi_ui_css();
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="' . kpi_lang_html() . '" dir="' . kpi_lang_dir() . '"><meta charset="utf-8"><title>'
       . htmlspecialchars(kpi_t('Gagal terhubung'), ENT_QUOTES) . '</title>'
       . '<div style="font:16px/1.6 system-ui;max-width:640px;margin:60px auto;padding:0 20px">'
       . '<h1 style="font-size:22px">' . htmlspecialchars(kpi_t('Aplikasi tidak dapat terhubung ke database'), ENT_QUOTES) . '</h1>'
       . '<p>' . str_replace('{0}', '<code>config.php</code>', htmlspecialchars(kpi_t('Periksa kembali data koneksi di file {0}, lalu muat ulang halaman ini.'), ENT_QUOTES)) . '</p>'
       . '<p style="color:#666;font-size:14px">' . htmlspecialchars(kpi_t('Detail teknis dicatat di log error server.'), ENT_QUOTES) . '</p></div></html>';
    error_log('[KPI] ' . $e->getMessage());
    exit;
}

$csrf = kpi_csrf_token();
$ver  = (string)@filemtime(__DIR__ . '/assets/app.js');
$ver18n = (string)@filemtime(__DIR__ . '/assets/i18n.js');
$verPdf = (string)@filemtime(__DIR__ . '/assets/pdf.js');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
?>
<!doctype html>
<html lang="<?= kpi_lang_html() ?>" dir="<?= kpi_lang_dir() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Key Performance Indicator<?= $company !== '' ? ' · ' . htmlspecialchars($company, ENT_QUOTES) : '' ?></title>
<link rel="icon" href="<?= htmlspecialchars($ui['logo'], ENT_QUOTES) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Sora:wght@600;700&display=swap">
<script>(function(){try{var m=localStorage.getItem('kpi-app-theme');if(m==='light'||m==='dark')document.documentElement.setAttribute('data-theme',m)}catch(e){}})();</script>
<link rel="stylesheet" href="assets/app.css?v=<?= htmlspecialchars($ver, ENT_QUOTES) ?>">
<?php if ($uiCss !== ''): ?><style id="ui-theme"><?= $uiCss ?></style>
<?php endif; ?>
</head>
<body>
<div id="app"></div>
<div id="modal"></div>
<script>
window.__BOOT__ = {
  csrf: <?= json_encode($csrf) ?>,
  company: <?= json_encode($company, JSON_UNESCAPED_UNICODE) ?>,
  demoMode: <?= $demo ? 'true' : 'false' ?>,
  demoAccounts: <?= json_encode(is_array($demoList) ? $demoList : [], JSON_UNESCAPED_UNICODE) ?>,
  lang: <?= json_encode(kpi_lang()) ?>,
  langSet: <?= kpi_lang_cookie() !== null ? 'true' : 'false' ?>,
  ui: <?= json_encode($ui, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>,
  data: <?= $boot ? json_encode($boot, JSON_UNESCAPED_UNICODE) : 'null' ?>
};
</script>
<script src="assets/i18n.js?v=<?= htmlspecialchars($ver18n, ENT_QUOTES) ?>"></script>
<script src="assets/pdf.js?v=<?= htmlspecialchars($verPdf, ENT_QUOTES) ?>"></script>
<script src="assets/app.js?v=<?= htmlspecialchars($ver, ENT_QUOTES) ?>"></script>
</body>
</html>
