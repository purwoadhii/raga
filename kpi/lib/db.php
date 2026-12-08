<?php
/**
 * Koneksi database dan pengaturan aplikasi.
 */

require_once __DIR__ . '/i18n.php';

define('KPI_ROOT', dirname(__DIR__));
define('KPI_CONFIG_FILE', KPI_ROOT . '/config.php');

function kpi_is_installed(): bool
{
    return is_file(KPI_CONFIG_FILE);
}

function kpi_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        if (!kpi_is_installed()) {
            throw new RuntimeException('Aplikasi belum dipasang. Buka install.php terlebih dahulu.');
        }
        $cfg = require KPI_CONFIG_FILE;
        if (!is_array($cfg)) {
            throw new RuntimeException('File config.php tidak valid.');
        }
    }
    return $cfg;
}

function kpi_dsn(array $cfg): string
{
    $host = $cfg['db_host'] ?? 'localhost';
    $port = (int)($cfg['db_port'] ?? 3306);
    $name = $cfg['db_name'] ?? '';
    return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
}

function kpi_connect(array $cfg): PDO
{
    $pdo = new PDO(kpi_dsn($cfg), $cfg['db_user'] ?? '', $cfg['db_pass'] ?? '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = kpi_connect(kpi_config());
    }
    return $pdo;
}

/* ---------- Pengaturan aplikasi ---------- */

function kpi_settings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache === null || $fresh) {
        $cache = [];
        foreach (db()->query('SELECT skey, svalue FROM settings') as $row) {
            $cache[$row['skey']] = $row['svalue'];
        }
    }
    return $cache;
}

function kpi_setting(string $key, $default = null)
{
    $all = kpi_settings();
    return array_key_exists($key, $all) ? $all[$key] : $default;
}

function kpi_set_setting(string $key, $value): void
{
    $st = db()->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)');
    $st->execute([$key, (string)$value]);
    kpi_settings(true);
}

/** Versi skema terbaru. Pemasangan baru langsung memakai versi ini. */
const KPI_SCHEMA_VERSION = 5;

/**
 * Perubahan tabel untuk pemasangan lama, dijalankan sekali saat halaman dibuka.
 * Versi skema disimpan di settings (schema_version).
 *   2: kolom users.role (role anggota yang diatur sysAdmin).
 *   3: kolom users.role_scope (divisi atau unit yang dikelola Pengelola KPI).
 *   4: tabel Strategy Map (objectives, objective_links, objective_kpis). Pemasangan dengan
 *      data contoh langsung mendapat contoh sasaran strategis.
 *   5: tabel inisiatif (initiatives, initiative_kpis), juga dengan contoh untuk data contoh.
 */
function kpi_migrate(): void
{
    if ((int)kpi_setting('schema_version', '1') >= KPI_SCHEMA_VERSION) {
        return;
    }
    kpi_add_column('users', 'role', "VARCHAR(12) NOT NULL DEFAULT 'anggota' AFTER level");
    kpi_add_column('users', 'role_scope', 'INT UNSIGNED NULL AFTER role');
    require_once __DIR__ . '/schema.php';
    require_once __DIR__ . '/demo.php';
    $hadStrategy = (bool)db()->query("SHOW TABLES LIKE 'objectives'")->fetch();
    foreach (kpi_strategy_table_sql() as $sql) {
        db()->exec($sql);
    }
    if (!$hadStrategy && kpi_setting('demo_mode', '0') === '1') {
        kpi_seed_strategy(db());
    }
    $hadIni = (bool)db()->query("SHOW TABLES LIKE 'initiatives'")->fetch();
    foreach (kpi_initiative_table_sql() as $sql) {
        db()->exec($sql);
    }
    if (!$hadIni && kpi_setting('demo_mode', '0') === '1') {
        kpi_seed_initiatives(db(), (int)kpi_setting('year', (int)date('Y')));
    }
    kpi_set_setting('schema_version', (string)KPI_SCHEMA_VERSION);
}

function kpi_add_column(string $table, string $column, string $definition): void
{
    $db  = db();
    $has = fn() => (bool)$db->query("SHOW COLUMNS FROM `$table` LIKE " . $db->quote($column))->fetch();
    if ($has()) {
        return;
    }
    try {
        $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    } catch (Throwable $e) {
        // Permintaan lain mungkin sudah menambahkannya pada saat yang sama.
        if (!$has()) {
            throw $e;
        }
    }
}

/** Pesan pemeliharaan bila aplikasi sedang ditutup sementara, selain itu null. */
function kpi_maintenance_message(): ?string
{
    if (kpi_setting('maintenance', '0') !== '1') {
        return null;
    }
    $msg = trim((string)kpi_setting('maintenance_msg', ''));
    return $msg !== '' ? $msg : kpi_t('Aplikasi sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.');
}

function kpi_log(?string $userId, string $action, string $detail = ''): void
{
    try {
        $st = db()->prepare('INSERT INTO activity (user_id, action, detail) VALUES (?, ?, ?)');
        $st->execute([$userId !== null ? (int)$userId : null, $action, mb_substr($detail, 0, 500)]);
    } catch (Throwable $e) {
        // Pencatatan aktivitas tidak boleh menggagalkan aksi utama.
    }
}
