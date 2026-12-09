<?php
/**
 * Seluruh aksi API aplikasi KPI.
 */

/**
 * Galat yang ditampilkan ke pengguna. Pesan ditulis dalam bahasa Indonesia dan diterjemahkan
 * ke bahasa pilihan pengguna (lib/i18n.php); {0}, {1}, ... diisi dari $args.
 */
class KpiApiError extends RuntimeException
{
    public int $status;

    public function __construct(string $message, int $status = 400, array $args = [])
    {
        parent::__construct(function_exists('kpi_t') ? kpi_t($message, ...$args) : $message);
        $this->status = $status;
    }
}

/* ---------- Pembaca masukan ---------- */

function in_str(array $in, string $key, int $max = 255, string $default = ''): string
{
    $v = $in[$key] ?? $default;
    if (is_numeric($v)) {
        $v = (string)$v;
    }
    if (!is_string($v)) {
        throw new KpiApiError('Isian "{0}" tidak valid.', 400, [$key]);
    }
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v));
    return mb_substr($v, 0, $max);
}

function in_num(array $in, string $key, ?float $default = null): ?float
{
    $v = $in[$key] ?? null;
    if ($v === null || $v === '') {
        return $default;
    }
    if (is_string($v)) {
        $v = str_replace(',', '.', trim($v));
    }
    if (!is_numeric($v)) {
        throw new KpiApiError('Isian "{0}" harus berupa angka.', 400, [$key]);
    }
    return (float)$v;
}

function in_id(array $in, string $key, bool $required = true): ?int
{
    $v = $in[$key] ?? null;
    if ($v === null || $v === '' || $v === '0') {
        if ($required) {
            throw new KpiApiError('Isian "{0}" wajib diisi.', 400, [$key]);
        }
        return null;
    }
    if (!is_numeric($v)) {
        throw new KpiApiError('Isian "{0}" tidak valid.', 400, [$key]);
    }
    return (int)$v;
}

/** Daftar id (angka positif, tanpa kembar) dari isian berupa array. */
function in_ids(array $in, string $key, int $max = 500): array
{
    $v = $in[$key] ?? [];
    if (!is_array($v) || count($v) > $max) {
        throw new KpiApiError('Isian "{0}" tidak valid.', 400, [$key]);
    }
    $out = [];
    foreach ($v as $x) {
        if (!is_numeric($x) || (int)$x <= 0) {
            throw new KpiApiError('Isian "{0}" tidak valid.', 400, [$key]);
        }
        $out[(int)$x] = true;
    }
    return array_keys($out);
}

/** Perspektif Balanced Scorecard, dari atas ke bawah seperti di Strategy Map. */
const KPI_PERSPECTIVES = ['fin', 'cus', 'ops', 'lrn'];

function kpi_username_slug(string $raw): string
{
    $s = mb_strtolower(trim($raw));
    $s = strtr($s, ['á'=>'a','à'=>'a','ä'=>'a','é'=>'e','è'=>'e','ë'=>'e','í'=>'i','ì'=>'i','ó'=>'o','ò'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
    $s = preg_replace('/[^a-z0-9]+/', '.', $s);
    return trim((string)$s, '.');
}

function kpi_year(): int
{
    return (int)kpi_setting('year', (int)date('Y'));
}

/** Polaritas KPI: positif (max), negatif (min), stabil / tepat target (stab), ya/tidak (bin). */
const KPI_POLARITIES = ['max', 'min', 'stab', 'bin'];
/** Ambang bawaan kategori Melampaui, Memenuhi, dan Perlu Perhatian (persen capaian). */
const KPI_THRESHOLDS_DEFAULT = [100, 90, 75];
/** Rumus KPI negatif: (Target / Realisasi) x 100, atau (2 - Realisasi / Target) x 100. */
const KPI_MIN_FORMULAS = ['inverse', 'diff'];

/**
 * Aturan penilaian dari sysAdmin > Penilaian KPI: ambang kategori (th), rumus KPI negatif (fMin),
 * toleransi KPI stabil dalam persen (stabTol), dan batas bawah capaian (floor). Batas atas = setting cap.
 */
function kpi_scoring(): array
{
    $th = [(int)kpi_setting('th_r1', KPI_THRESHOLDS_DEFAULT[0]), (int)kpi_setting('th_r2', KPI_THRESHOLDS_DEFAULT[1]),
           (int)kpi_setting('th_r3', KPI_THRESHOLDS_DEFAULT[2])];
    if (!($th[0] > $th[1] && $th[1] > $th[2] && $th[2] >= 1)) {
        $th = KPI_THRESHOLDS_DEFAULT;
    }
    $fMin = (string)kpi_setting('f_min', 'inverse');
    return [
        'th'      => $th,
        'fMin'    => in_array($fMin, KPI_MIN_FORMULAS, true) ? $fMin : 'inverse',
        'stabTol' => max(0.0, min(50.0, (float)kpi_setting('stab_tol', 5))),
        'floor'   => max(0.0, min(90.0, (float)kpi_setting('floor', 0))),
    ];
}

/** Menyimpan ambang kategori capaian (bilangan bulat, berurutan, tidak di atas batas capaian). */
function kpi_scoring_save_thresholds(array $in): void
{
    $t = [in_num($in, 'th_r1'), in_num($in, 'th_r2'), in_num($in, 'th_r3')];
    foreach ($t as $v) {
        if ($v === null || $v != floor($v)) {
            throw new KpiApiError('Ambang batas harus bilangan bulat.');
        }
    }
    [$a, $b, $c] = array_map('intval', $t);
    if (!($a > $b && $b > $c && $c >= 1)) {
        throw new KpiApiError('Ambang batas harus berurutan: Melampaui lebih besar dari Memenuhi, Memenuhi lebih besar dari Perlu Perhatian, dan semuanya di atas 0.');
    }
    $cap = (float)kpi_setting('cap', 120);
    if ($a > $cap) {
        throw new KpiApiError('Ambang Melampaui tidak boleh di atas batas capaian maksimum ({0}%).', 400, [kpi_num($cap)]);
    }
    kpi_set_setting('th_r1', $a);
    kpi_set_setting('th_r2', $b);
    kpi_set_setting('th_r3', $c);
}

/** Menyimpan rumus KPI negatif, toleransi KPI stabil, dan batas atas / bawah capaian. */
function kpi_scoring_save_formula(array $in): void
{
    $fMin = in_str($in, 'f_min', 8);
    if (!in_array($fMin, KPI_MIN_FORMULAS, true)) {
        throw new KpiApiError('Rumus tidak valid.');
    }
    $tol = in_num($in, 'stab_tol');
    if ($tol === null || $tol < 0 || $tol > 50) {
        throw new KpiApiError('Toleransi KPI stabil harus antara 0 dan 50 persen.');
    }
    $cap = in_num($in, 'cap');
    if ($cap === null || $cap < 100 || $cap > 200) {
        throw new KpiApiError('Batas capaian harus antara 100 dan 200 persen.');
    }
    $floor = in_num($in, 'floor');
    if ($floor === null || $floor < 0 || $floor > 90) {
        throw new KpiApiError('Batas bawah capaian harus antara 0 dan 90 persen.');
    }
    $th1 = kpi_scoring()['th'][0];
    if ($cap < $th1) {
        throw new KpiApiError('Batas capaian maksimum tidak boleh di bawah ambang Melampaui ({0}%).', 400, [kpi_num($th1)]);
    }
    kpi_set_setting('f_min', $fMin);
    kpi_set_setting('stab_tol', round($tol, 2));
    kpi_set_setting('cap', $cap);
    kpi_set_setting('floor', round($floor, 2));
}

/* ---------- Pengambilan data ---------- */

function kpi_public_user(array $u, bool $withUsername): array
{
    $out = [
        'id'       => (string)$u['id'],
        'name'     => $u['name'],
        'title'    => $u['title'],
        'level'    => $u['level'],
        'role'     => kpi_role($u),
        'parentId' => $u['parent_id'] !== null ? (string)$u['parent_id'] : null,
        'dept'     => $u['dept'],
    ];
    if ($withUsername) {
        $out['username'] = $u['username'];
    }
    return $out;
}

function kpi_public_kpi(array $k, bool $full = true): array
{
    $out = [
        'id'       => (string)$k['id'],
        'ownerId'  => (string)$k['owner_id'],
        'name'     => $k['name'],
        'parentId' => $k['parent_id'] !== null ? (string)$k['parent_id'] : null,
    ];
    if ($full) {
        $out += [
            'persp'    => $k['persp'],
            'unit'     => $k['unit'],
            'target'   => (float)$k['target'],
            'polarity' => $k['polarity'],
            'weight'   => (float)$k['weight'],
            'rollup'   => $k['rollup'],
            'desc'     => (string)($k['descr'] ?? ''),
        ];
    } else {
        $out['stub'] = true;
    }
    return $out;
}

/**
 * Strategy Map untuk satu pengguna. Semua anggota melihat sasaran strategis, panah sebab-akibat,
 * inisiatif, dan nama KPI yang terhubung; angka capaian hanya terlihat untuk KPI dalam cakupannya
 * ($visible = id KPI lengkap di bootstrap). "reach" = KPI dalam cakupan itu yang terhubung langsung,
 * atau yang diturunkan (bertingkat) dari KPI yang terhubung, supaya anggota tahu KPI mana miliknya
 * yang ikut mendukung. Inisiatif mendukung sasaran bila salah satu KPI-nya adalah KPI pengukur
 * sasaran itu atau turunannya ("objIds").
 */
function kpi_strategy(array $visible): array
{
    $db   = db();
    $kids = [];
    foreach ($db->query('SELECT id, parent_id FROM kpis WHERE parent_id IS NOT NULL')->fetchAll() as $k) {
        $kids[(int)$k['parent_id']][] = (int)$k['id'];
    }
    // Semua KPI yang terhubung atau diturunkan dari KPI di $start.
    $walk = function (array $start) use ($kids): array {
        $seen  = [];
        $stack = $start;
        while ($stack) {
            $k = array_pop($stack);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            foreach ($kids[$k] ?? [] as $c) {
                $stack[] = $c;
            }
        }
        return $seen;
    };
    $reachOf = fn(array $all) => array_values(array_map('strval', array_keys(array_intersect_key($all, $visible))));
    $kpiRef  = fn($r) => ['id' => (string)$r['id'], 'name' => $r['name'], 'ownerId' => (string)$r['owner_id']];

    $objs  = $db->query('SELECT * FROM objectives ORDER BY sort_order, id')->fetchAll();
    $links = $db->query('SELECT cause_id, effect_id FROM objective_links ORDER BY cause_id, effect_id')->fetchAll();
    $byObj = [];
    foreach ($db->query('SELECT ok.objective_id, k.id, k.name, k.owner_id FROM objective_kpis ok
        JOIN kpis k ON k.id = ok.kpi_id ORDER BY k.owner_id, k.sort_order, k.id')->fetchAll() as $r) {
        $byObj[(int)$r['objective_id']][] = $r;
    }
    $out  = [];
    $full = [];
    foreach ($objs as $o) {
        $list = $byObj[(int)$o['id']] ?? [];
        $all  = $walk(array_map(fn($r) => (int)$r['id'], $list));
        $full[(string)$o['id']] = $all;
        $out[] = [
            'id'    => (string)$o['id'],
            'persp' => $o['persp'],
            'name'  => $o['name'],
            'desc'  => (string)($o['descr'] ?? ''),
            'kpis'  => array_map($kpiRef, $list),
            'reach' => $reachOf($all),
        ];
    }

    $inis  = $db->query('SELECT * FROM initiatives ORDER BY (end_date IS NULL), end_date, id')->fetchAll();
    $byIni = [];
    foreach ($db->query('SELECT ik.initiative_id, k.id, k.name, k.owner_id FROM initiative_kpis ik
        JOIN kpis k ON k.id = ik.kpi_id ORDER BY k.owner_id, k.sort_order, k.id')->fetchAll() as $r) {
        $byIni[(int)$r['initiative_id']][] = $r;
    }
    $iout = [];
    foreach ($inis as $i) {
        $list = $byIni[(int)$i['id']] ?? [];
        $ids  = array_map(fn($r) => (int)$r['id'], $list);
        $objIds = [];
        foreach ($full as $oid => $all) {
            foreach ($ids as $k) {
                if (isset($all[$k])) {
                    $objIds[] = (string)$oid;
                    break;
                }
            }
        }
        $iout[] = [
            'id'        => (string)$i['id'],
            'name'      => $i['name'],
            'desc'      => (string)($i['descr'] ?? ''),
            'ownerId'   => $i['owner_id'] === null ? null : (string)$i['owner_id'],
            'start'     => $i['start_date'],
            'end'       => $i['end_date'],
            'status'    => $i['status'],
            'progress'  => (int)$i['progress'],
            'budget'    => $i['budget'] === null ? null : (float)$i['budget'],
            'note'      => (string)($i['note'] ?? ''),
            'updatedAt' => substr((string)$i['updated_at'], 0, 10),
            'updatedBy' => $i['updated_by'] === null ? null : (string)$i['updated_by'],
            'kpis'      => array_map($kpiRef, $list),
            'reach'     => $reachOf($walk($ids)),
            'objIds'    => $objIds,
        ];
    }

    return [
        'objectives'  => $out,
        'links'       => array_map(fn($l) => [(string)$l['cause_id'], (string)$l['effect_id']], $links),
        'initiatives' => $iout,
    ];
}

/** Inisiatif yang ada, atau galat 404. */
function kpi_initiative(int $id): array
{
    $st = db()->prepare('SELECT * FROM initiatives WHERE id = ?');
    $st->execute([$id]);
    $i = $st->fetch();
    if (!$i) {
        throw new KpiApiError('Inisiatif tidak ditemukan.', 404);
    }
    return $i;
}

/** Tanggal YYYY-MM-DD dari isian, atau null bila kosong. */
function in_date(array $in, string $key): ?string
{
    $v = trim(in_str($in, $key, 10));
    if ($v === '') {
        return null;
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new KpiApiError('Tanggal tidak valid.');
    }
    return $v;
}

const KPI_INI_STATUS = ['plan', 'run', 'hold', 'done'];

/** Status dan progres inisiatif dari isian (Selesai selalu 100%). */
function in_ini_progress(array $in): array
{
    $status = in_str($in, 'status', 8, 'plan');
    if (!in_array($status, KPI_INI_STATUS, true)) {
        throw new KpiApiError('Status tidak valid.');
    }
    $p = in_num($in, 'progress', 0.0);
    if ($p === null || $p < 0 || $p > 100) {
        throw new KpiApiError('Progres harus 0 sampai 100.');
    }
    return [$status, $status === 'done' ? 100 : (int)round($p)];
}

/** Sasaran strategis yang ada, atau galat 404. */
function kpi_objective(int $id): array
{
    $st = db()->prepare('SELECT * FROM objectives WHERE id = ?');
    $st->execute([$id]);
    $o = $st->fetch();
    if (!$o) {
        throw new KpiApiError('Sasaran tidak ditemukan.', 404);
    }
    return $o;
}

/** Memastikan semua id ada di tabel; selain itu galat 404 dengan pesan yang diberikan. */
function kpi_require_ids(string $table, array $ids, string $message): void
{
    if (!$ids) {
        return;
    }
    $place = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT COUNT(*) FROM `$table` WHERE id IN ($place)");
    $st->execute($ids);
    if ((int)$st->fetchColumn() !== count($ids)) {
        throw new KpiApiError($message, 404);
    }
}

/**
 * Data lengkap untuk satu pengguna: struktur organisasi penuh,
 * tetapi KPI dan realisasi hanya untuk dirinya dan bawahannya.
 */
function kpi_bootstrap(array $viewer): array
{
    $db      = db();
    $all     = kpi_all_users(true);
    $scope   = kpi_scope_ids($viewer);
    $year    = kpi_year();
    $manager = kpi_is_manager($viewer);
    // Username hanya untuk tim sendiri, atau semua bila boleh mengatur anggota.
    $own     = array_merge([(int)$viewer['id']], kpi_descendant_ids((int)$viewer['id']));

    $users = [];
    foreach ($all as $id => $u) {
        $users[] = kpi_public_user($u, $manager || in_array((int)$id, $own, true));
    }

    $place = implode(',', array_fill(0, count($scope), '?'));
    $st = $db->prepare("SELECT * FROM kpis WHERE owner_id IN ($place) ORDER BY owner_id, sort_order, id");
    $st->execute($scope);
    $rows = $st->fetchAll();

    $kpis   = [];
    $ids    = [];
    $parents = [];
    foreach ($rows as $r) {
        $kpis[] = kpi_public_kpi($r);
        $ids[(int)$r['id']] = true;
        if ($r['parent_id'] !== null) {
            $parents[(int)$r['parent_id']] = true;
        }
    }
    $fullIds = $ids;
    // KPI atasan yang hanya dipakai sebagai keterangan "mendukung ..."
    $missing = array_diff(array_keys($parents), array_keys($ids));
    if ($missing) {
        $place2 = implode(',', array_fill(0, count($missing), '?'));
        $st2 = $db->prepare("SELECT id, owner_id, name, parent_id FROM kpis WHERE id IN ($place2)");
        $st2->execute(array_values($missing));
        foreach ($st2->fetchAll() as $r) {
            $kpis[] = kpi_public_kpi($r, false);
            $ids[(int)$r['id']] = true;
        }
    }

    // Pengelola KPI: nama KPI atasan kepala wilayahnya, untuk pilihan "diturunkan dari KPI atasan".
    $area = kpi_role_area($viewer);
    $up   = $area !== null && $all[$area]['parent_id'] !== null ? (int)$all[$area]['parent_id'] : null;
    $extra = [];
    if ($up !== null && !in_array($up, $scope, true)) {
        $st4 = $db->prepare('SELECT id, owner_id, name, parent_id FROM kpis WHERE owner_id = ? ORDER BY sort_order, id');
        $st4->execute([$up]);
        foreach ($st4->fetchAll() as $r) {
            if (!isset($ids[(int)$r['id']])) {
                $extra[] = kpi_public_kpi($r, false);
            }
        }
    }

    $actuals = new stdClass();
    if ($ids) {
        $place3 = implode(',', array_fill(0, count($ids), '?'));
        // Semua tahun, supaya periode bisa dipilih bebas (juga melewati pergantian tahun).
        $st3 = $db->prepare("SELECT a.* FROM actuals a WHERE a.kpi_id IN ($place3)");
        $st3->execute(array_keys($ids));
        foreach ($st3->fetchAll() as $r) {
            $kid = (string)$r['kpi_id'];
            if (!isset($actuals->$kid)) {
                $actuals->$kid = new stdClass();
            }
            // Kunci = bulan mutlak: tahun × 12 + bulan (0 = Januari).
            $mo = (string)((int)$r['yr'] * 12 + (int)$r['mo']);
            $actuals->$kid->$mo = [
                'v'      => $r['val'] === null ? null : (float)$r['val'],
                'status' => $r['status'],
                'note'   => $r['note'],
                'at'     => substr((string)$r['updated_at'], 0, 10),
            ];
        }
    }

    return [
        'meId'      => (string)$viewer['id'],
        // Divisi atau unit yang dikelola Pengelola KPI (id kepalanya), selain itu null.
        'areaId'    => ($area = kpi_role_area($viewer)) !== null ? (string)$area : null,
        'company'   => (string)kpi_setting('company', 'Perusahaan'),
        'cap'       => (float)kpi_setting('cap', 120),
        // Ambang kategori, rumus KPI negatif, toleransi KPI stabil, batas bawah (sysAdmin > Penilaian KPI).
        'scoring'   => kpi_scoring(),
        'year'      => $year,
        'demoMode'  => kpi_setting('demo_mode', '0') === '1',
        'users'     => $users,
        'kpis'      => array_merge($kpis, $extra),
        'actuals'   => $actuals,
        'vision'    => (string)kpi_setting('vision', ''),
        'strategy'  => kpi_strategy($fullIds),
    ];
}

/* ---------- Aksi ---------- */

/* ---------- Kelola anggota (dipakai API dan halaman admin) ---------- */

/**
 * Satu password yang sama untuk semua akun anggota (dari sysAdmin > Anggota).
 * Akun contoh di halaman masuk ikut memakai password baru. Mengembalikan jumlah akun.
 */
function kpi_user_password_all(string $pass): int
{
    $db = db();
    $db->prepare('UPDATE users SET password_hash = ?')->execute([password_hash($pass, PASSWORD_DEFAULT)]);
    $list = json_decode((string)kpi_setting('demo_accounts', '[]'), true);
    if (is_array($list) && $list) {
        foreach ($list as &$a) {
            if (is_array($a) && isset($a['password'])) {
                $a['password'] = $pass;
            }
        }
        unset($a);
        kpi_set_setting('demo_accounts', json_encode($list, JSON_UNESCAPED_UNICODE));
    }
    return (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

/**
 * Menambah atau mengubah anggota. Mengembalikan [id, username].
 * $withRole: role ikut disimpan (hanya dari halaman sysAdmin); bila isian role tidak
 * dikirim, role yang lama tetap. Role CEO tidak diubah karena CEO sudah punya semua hak.
 */
function kpi_user_save(array $in, bool $withRole = false): array
{
    $db    = db();
    $id    = in_id($in, 'id', false);
    $name  = in_str($in, 'name', 120);
    $title = in_str($in, 'title', 120);
    $dept  = in_str($in, 'dept', 120);
    $pass  = (string)($in['password'] ?? '');
    if ($name === '') {
        throw new KpiApiError('Nama wajib diisi.');
    }
    $username = kpi_username_slug(in_str($in, 'username', 64) ?: $name);
    if ($username === '') {
        throw new KpiApiError('Username wajib diisi dengan huruf atau angka.');
    }
    $chk = $db->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
    $chk->execute([$username, $id ?: 0]);
    if ($chk->fetchColumn()) {
        throw new KpiApiError('Username "{0}" sudah dipakai. Gunakan username lain.', 400, [$username]);
    }
    $users = kpi_all_users();
    $role  = null;
    $scope = null;
    if ($withRole && array_key_exists('role', $in) && $in['role'] !== null) {
        $role = (string)$in['role'];
        if (!isset(KPI_ROLES[$role])) {
            throw new KpiApiError('Role tidak dikenal.');
        }
        // Pengelola KPI: divisi atau unit yang dikelola. Kosong berarti divisinya sendiri.
        $raw = trim((string)($in['roleScope'] ?? ''));
        if ($role === 'pengelola' && $raw !== '') {
            $scope = ctype_digit($raw) ? (int)$raw : 0;
            if (!kpi_area_valid($scope)) {
                throw new KpiApiError('Divisi atau unit yang dikelola tidak ditemukan.');
            }
        }
    }

    if ($id) {
        if (!isset($users[$id])) {
            throw new KpiApiError('Anggota tidak ditemukan.', 404);
        }
        $cur      = $users[$id];
        $parentId = in_id($in, 'parentId', false);
        if ($parentId !== null && $cur['parent_id'] !== null && $parentId !== (int)$cur['parent_id']) {
            if (!isset($users[$parentId])) {
                throw new KpiApiError('Atasan tidak ditemukan.', 404);
            }
            if ($users[$parentId]['level'] !== $users[(int)$cur['parent_id']]['level']) {
                throw new KpiApiError('Atasan baru harus berada di level yang sama dengan atasan sebelumnya.');
            }
            if ($parentId === $id || kpi_is_ancestor($id, $parentId)) {
                throw new KpiApiError('Atasan tidak boleh berasal dari bawahannya sendiri.');
            }
            // KPI yang terhubung ke atasan lama dilepas.
            $db->prepare('UPDATE kpis SET parent_id = NULL WHERE owner_id = ?')->execute([$id]);
            $db->prepare('UPDATE users SET parent_id = ? WHERE id = ?')->execute([$parentId, $id]);
        }
        $up = $db->prepare('UPDATE users SET name=?, title=?, dept=?, username=? WHERE id=?');
        $up->execute([$name, $title, $dept, $username, $id]);
        if ($role !== null && $cur['level'] !== 'ceo') {
            $db->prepare('UPDATE users SET role = ?, role_scope = ? WHERE id = ?')->execute([$role, $scope, $id]);
        }
        if ($pass !== '') {
            if (mb_strlen($pass) < 4) {
                throw new KpiApiError('Password minimal 4 karakter.');
            }
            $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
               ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        }
    } else {
        $parentId = in_id($in, 'parentId');
        if (!isset($users[$parentId])) {
            throw new KpiApiError('Pilih atasan terlebih dahulu.');
        }
        $level = KPI_CHILD_LEVEL[$users[$parentId]['level']] ?? null;
        if ($level === null) {
            throw new KpiApiError('Staff tidak dapat memiliki bawahan.');
        }
        if (mb_strlen($pass) < 4) {
            throw new KpiApiError('Password minimal 4 karakter.');
        }
        $up = $db->prepare('INSERT INTO users (name, title, level, role, role_scope, parent_id, dept, username, password_hash) VALUES (?,?,?,?,?,?,?,?,?)');
        $up->execute([
            $name,
            $title ?: ucfirst($level),
            $level,
            $role ?? 'anggota',
            $scope,
            $parentId,
            $dept ?: $users[$parentId]['dept'],
            $username,
            password_hash($pass, PASSWORD_DEFAULT),
        ]);
        $id = (int)$db->lastInsertId();
    }
    kpi_all_users(true);
    return [$id, $username];
}

/** Menghapus anggota yang tidak punya bawahan. */
function kpi_user_delete(int $id): void
{
    $users = kpi_all_users();
    if (!isset($users[$id])) {
        throw new KpiApiError('Anggota tidak ditemukan.', 404);
    }
    foreach ($users as $u) {
        if ((int)($u['parent_id'] ?? 0) === $id) {
            throw new KpiApiError('Pindahkan dulu bawahannya ke atasan lain sebelum menghapus.');
        }
    }
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    // Pengelola KPI yang mengelola wilayah orang ini kembali ke divisinya sendiri.
    db()->prepare('UPDATE users SET role_scope = NULL WHERE role_scope = ?')->execute([$id]);
    kpi_all_users(true);
}

function kpi_handle(string $action, array $in): array
{
    switch ($action) {

        case 'login': {
            $user = kpi_login(in_str($in, 'username', 64), (string)($in['password'] ?? ''));
            return ['data' => kpi_bootstrap($user), 'csrf' => kpi_csrf_token()];
        }

        case 'logout': {
            $u = kpi_current_user();
            if ($u) {
                kpi_log((string)$u['id'], 'logout', $u['username']);
            }
            kpi_logout();
            // Sesi baru untuk halaman masuk, supaya bisa langsung masuk lagi (dengan akun lain) tanpa memuat ulang halaman.
            session_id(session_create_id());
            kpi_session_start();
            return ['ok' => true, 'csrf' => kpi_csrf_token()];
        }

        case 'bootstrap': {
            return ['data' => kpi_bootstrap(kpi_require_user())];
        }

        case 'save_actuals': {
            $me    = kpi_require_user();
            $year  = (int)(in_num($in, 'year', kpi_year()));
            $month = (int)(in_num($in, 'month', 0));
            $mode  = in_str($in, 'mode', 12);
            if ($year < 2000 || $year > 2100) {
                throw new KpiApiError('Tahun tidak valid.');
            }
            if ($month < 0 || $month > 11) {
                throw new KpiApiError('Bulan tidak valid.');
            }
            if (!in_array($mode, ['draft', 'submitted'], true)) {
                throw new KpiApiError('Mode penyimpanan tidak valid.');
            }
            $items = $in['items'] ?? [];
            if (!is_array($items)) {
                throw new KpiApiError('Daftar realisasi tidak valid.');
            }
            $isCeo    = $me['level'] === 'ceo';
            $status   = $isCeo ? 'approved' : $mode;
            $db       = db();
            $saved    = 0;

            $db->beginTransaction();
            try {
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $kid = in_id($item, 'kpiId');
                    $st  = $db->prepare('SELECT * FROM kpis WHERE id = ?');
                    $st->execute([$kid]);
                    $kpi = $st->fetch();
                    if (!$kpi || (int)$kpi['owner_id'] !== (int)$me['id']) {
                        throw new KpiApiError('Anda hanya dapat mengisi realisasi KPI milik sendiri.', 403);
                    }
                    if ($kpi['rollup'] !== 'manual') {
                        continue; // dihitung otomatis dari KPI turunan
                    }
                    $cur = $db->prepare('SELECT * FROM actuals WHERE kpi_id = ? AND yr = ? AND mo = ?');
                    $cur->execute([$kid, $year, $month]);
                    $exist = $cur->fetch();
                    if ($exist && $exist['status'] === 'approved' && !$isCeo) {
                        continue; // sudah disetujui, tidak bisa diubah sendiri
                    }
                    $val = array_key_exists('value', $item) ? in_num($item, 'value', null) : null;
                    if ($val === null) {
                        if ($exist) {
                            $del = $db->prepare('DELETE FROM actuals WHERE id = ?');
                            $del->execute([$exist['id']]);
                        }
                        continue;
                    }
                    if ($val < 0) {
                        throw new KpiApiError('Realisasi tidak boleh bernilai negatif.');
                    }
                    $up = $db->prepare('INSERT INTO actuals (kpi_id, yr, mo, val, status, note, submitted_by, approved_by)
                        VALUES (?, ?, ?, ?, ?, "", ?, ?)
                        ON DUPLICATE KEY UPDATE val = VALUES(val), status = VALUES(status), note = "",
                            submitted_by = VALUES(submitted_by), approved_by = VALUES(approved_by)');
                    $up->execute([$kid, $year, $month, $val, $status, (int)$me['id'], $isCeo ? (int)$me['id'] : null]);
                    $saved++;
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
            kpi_log((string)$me['id'], 'save_actuals', "tahun=$year bulan=$month status=$status jumlah=$saved");
            return ['data' => kpi_bootstrap($me), 'saved' => $saved];
        }

        case 'approve':
        case 'reject': {
            $me    = kpi_require_user();
            $kid   = in_id($in, 'kpiId');
            $month = (int)(in_num($in, 'month', -1));
            $year  = (int)(in_num($in, 'year', kpi_year()));
            $st = db()->prepare('SELECT * FROM kpis WHERE id = ?');
            $st->execute([$kid]);
            $kpi = $st->fetch();
            if (!$kpi) {
                throw new KpiApiError('KPI tidak ditemukan.', 404);
            }
            if (!kpi_can_approve($me, (int)$kpi['owner_id'])) {
                throw new KpiApiError('Anda hanya dapat menyetujui realisasi bawahan langsung Anda.', 403);
            }
            $cur = db()->prepare('SELECT * FROM actuals WHERE kpi_id = ? AND yr = ? AND mo = ?');
            $cur->execute([$kid, $year, $month]);
            $row = $cur->fetch();
            if (!$row || $row['status'] !== 'submitted') {
                throw new KpiApiError('Realisasi ini tidak sedang menunggu persetujuan.');
            }
            if ($action === 'approve') {
                $up = db()->prepare('UPDATE actuals SET status = "approved", note = "", approved_by = ? WHERE id = ?');
                $up->execute([(int)$me['id'], $row['id']]);
            } else {
                $note = in_str($in, 'note', 500) ?: kpi_t('Mohon diperiksa kembali.');
                $up = db()->prepare('UPDATE actuals SET status = "rejected", note = ?, approved_by = ? WHERE id = ?');
                $up->execute([$note, (int)$me['id'], $row['id']]);
            }
            kpi_log((string)$me['id'], $action, "kpi=$kid tahun=$year bulan=$month");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'approve_all': {
            $me  = kpi_require_user();
            $uid = in_id($in, 'userId');
            if (!kpi_can_approve($me, $uid)) {
                throw new KpiApiError('Anda hanya dapat menyetujui realisasi bawahan langsung Anda.', 403);
            }
            $up = db()->prepare('UPDATE actuals a JOIN kpis k ON k.id = a.kpi_id
                SET a.status = "approved", a.note = "", a.approved_by = ?
                WHERE k.owner_id = ? AND a.status = "submitted"');
            $up->execute([(int)$me['id'], $uid]);
            kpi_log((string)$me['id'], 'approve_all', "user=$uid jumlah=" . $up->rowCount());
            return ['data' => kpi_bootstrap($me), 'saved' => $up->rowCount()];
        }

        case 'kpi_save': {
            $me  = kpi_require_user();
            $id  = in_id($in, 'id', false);
            $db  = db();
            if ($id) {
                $st = $db->prepare('SELECT * FROM kpis WHERE id = ?');
                $st->execute([$id]);
                $cur = $st->fetch();
                if (!$cur) {
                    throw new KpiApiError('KPI tidak ditemukan.', 404);
                }
                $ownerId = (int)$cur['owner_id'];
            } else {
                $ownerId = in_id($in, 'ownerId');
            }
            if (!kpi_can_define($me, $ownerId)) {
                throw new KpiApiError('Anda tidak berhak mengubah KPI pengguna ini.', 403);
            }
            $users = kpi_all_users();
            if (!isset($users[$ownerId])) {
                throw new KpiApiError('Pemilik KPI tidak ditemukan.', 404);
            }

            $name   = in_str($in, 'name', 160);
            $target = in_num($in, 'target');
            $weight = in_num($in, 'weight', 0);
            $rollup = in_str($in, 'rollup', 8) ?: 'manual';
            $persp  = in_str($in, 'persp', 10) ?: 'fin';
            $pol    = in_str($in, 'polarity', 4) ?: 'max';
            if ($name === '') {
                throw new KpiApiError('Nama KPI wajib diisi.');
            }
            if ($target === null || $target <= 0) {
                throw new KpiApiError('Target harus angka lebih dari 0.');
            }
            if ($weight === null || $weight < 0 || $weight > 100) {
                throw new KpiApiError('Bobot harus antara 0 dan 100.');
            }
            if (!in_array($rollup, ['manual', 'sum', 'avg'], true)) {
                throw new KpiApiError('Cara pengisian realisasi tidak valid.');
            }
            if (!in_array($pol, KPI_POLARITIES, true)) {
                throw new KpiApiError('Arah penilaian tidak valid.');
            }
            if (!array_key_exists($persp, ['fin' => 1, 'cus' => 1, 'ops' => 1, 'lrn' => 1])) {
                throw new KpiApiError('Perspektif tidak valid.');
            }

            // KPI induk harus milik atasan langsung pemilik KPI ini.
            $parentId = in_id($in, 'parentId', false);
            if ($parentId !== null) {
                $supId = (int)($users[$ownerId]['parent_id'] ?? 0);
                $st = $db->prepare('SELECT owner_id FROM kpis WHERE id = ?');
                $st->execute([$parentId]);
                $powner = $st->fetchColumn();
                if ($powner === false || (int)$powner !== $supId) {
                    throw new KpiApiError('KPI induk harus milik atasan langsung pemilik KPI ini.');
                }
                if ($id && $parentId === $id) {
                    throw new KpiApiError('KPI tidak boleh menjadi induk dirinya sendiri.');
                }
            }

            $unit = in_str($in, 'unit', 40) ?: '-';
            $desc = in_str($in, 'desc', 2000);

            if ($id) {
                $up = $db->prepare('UPDATE kpis SET name=?, persp=?, unit=?, target=?, polarity=?, weight=?, parent_id=?, rollup=?, descr=? WHERE id=?');
                $up->execute([$name, $persp, $unit, $target, $pol, $weight, $parentId, $rollup, $desc, $id]);
            } else {
                $ord = (int)$db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM kpis WHERE owner_id = ' . (int)$ownerId)->fetchColumn();
                $up = $db->prepare('INSERT INTO kpis (owner_id, name, persp, unit, target, polarity, weight, parent_id, rollup, descr, sort_order)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $up->execute([$ownerId, $name, $persp, $unit, $target, $pol, $weight, $parentId, $rollup, $desc, $ord]);
                $id = (int)$db->lastInsertId();
            }
            kpi_log((string)$me['id'], 'kpi_save', "kpi=$id owner=$ownerId");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'kpi_delete': {
            $me = kpi_require_user();
            $id = in_id($in, 'id');
            $st = db()->prepare('SELECT * FROM kpis WHERE id = ?');
            $st->execute([$id]);
            $kpi = $st->fetch();
            if (!$kpi) {
                throw new KpiApiError('KPI tidak ditemukan.', 404);
            }
            if (!kpi_can_define($me, (int)$kpi['owner_id'])) {
                throw new KpiApiError('Anda tidak berhak menghapus KPI ini.', 403);
            }
            $del = db()->prepare('DELETE FROM kpis WHERE id = ?');
            $del->execute([$id]);
            kpi_log((string)$me['id'], 'kpi_delete', "kpi=$id");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'user_save': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $target = in_id($in, 'id', false);
            $users  = kpi_all_users();
            if ($target && isset($users[$target]) && $users[$target]['level'] === 'ceo' && $me['level'] !== 'ceo') {
                throw new KpiApiError('Data CEO hanya bisa diubah oleh CEO sendiri.', 403);
            }
            [$id, $username] = kpi_user_save($in);
            kpi_log((string)$me['id'], 'user_save', "user=$id username=$username");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'user_delete': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $id = in_id($in, 'id');
            if ($id === (int)$me['id']) {
                throw new KpiApiError('Anda tidak dapat menghapus akun Anda sendiri.');
            }
            kpi_user_delete($id);
            kpi_log((string)$me['id'], 'user_delete', "user=$id");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'change_password': {
            $me  = kpi_require_user();
            $old = (string)($in['current'] ?? '');
            $new = (string)($in['password'] ?? '');
            if (!password_verify($old, $me['password_hash'])) {
                throw new KpiApiError('Password lama tidak cocok.');
            }
            if (mb_strlen($new) < 4) {
                throw new KpiApiError('Password baru minimal 4 karakter.');
            }
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), (int)$me['id']]);
            kpi_log((string)$me['id'], 'change_password', '');
            return ['ok' => true];
        }

        case 'settings_save': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $company = in_str($in, 'company', 120);
            $cap     = in_num($in, 'cap', 120);
            $year    = (int)in_num($in, 'year', kpi_year());
            $th1     = kpi_scoring()['th'][0];
            if ($cap !== null && $cap >= 100 && $cap <= 200 && $cap < $th1) {
                throw new KpiApiError('Batas capaian maksimum tidak boleh di bawah ambang Melampaui ({0}%).', 400, [kpi_num($th1)]);
            }
            if ($company !== '') {
                kpi_set_setting('company', $company);
            }
            if ($cap !== null && $cap >= 100 && $cap <= 200) {
                kpi_set_setting('cap', $cap);
            }
            if ($year >= 2000 && $year <= 2100) {
                kpi_set_setting('year', $year);
            }
            if (array_key_exists('demoMode', $in)) {
                kpi_set_setting('demo_mode', !empty($in['demoMode']) ? '1' : '0');
            }
            kpi_log((string)$me['id'], 'settings_save', '');
            return ['data' => kpi_bootstrap($me)];
        }

        /* ---- Strategy Map: hanya CEO dan Superuser yang boleh mengubah ---- */

        case 'obj_save': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $db    = db();
            $id    = in_id($in, 'id', false);
            $name  = in_str($in, 'name', 160);
            $persp = in_str($in, 'persp', 10);
            $desc  = in_str($in, 'desc', 1000);
            if ($name === '') {
                throw new KpiApiError('Nama sasaran wajib diisi.');
            }
            if (!in_array($persp, KPI_PERSPECTIVES, true)) {
                throw new KpiApiError('Perspektif tidak valid.');
            }
            $cur     = $id ? kpi_objective($id) : null;
            $kpiIds  = in_ids($in, 'kpiIds');
            $causes  = array_values(array_diff(in_ids($in, 'causeIds'), [$id]));
            $effects = array_values(array_diff(in_ids($in, 'effectIds'), [$id]));
            if (array_intersect($causes, $effects)) {
                throw new KpiApiError('Satu sasaran tidak boleh sekaligus mendukung dan didukung oleh sasaran ini.');
            }
            kpi_require_ids('objectives', array_merge($causes, $effects), 'Sasaran tidak ditemukan.');
            kpi_require_ids('kpis', $kpiIds, 'KPI tidak ditemukan.');

            $db->beginTransaction();
            try {
                $last = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM objectives WHERE persp = ?');
                if ($cur) {
                    // Pindah perspektif: taruh di ujung baris yang baru.
                    $ord = (int)$cur['sort_order'];
                    if ($cur['persp'] !== $persp) {
                        $last->execute([$persp]);
                        $ord = (int)$last->fetchColumn();
                    }
                    $db->prepare('UPDATE objectives SET persp = ?, name = ?, descr = ?, sort_order = ? WHERE id = ?')
                       ->execute([$persp, $name, $desc, $ord, $id]);
                } else {
                    $last->execute([$persp]);
                    $db->prepare('INSERT INTO objectives (persp, name, descr, sort_order) VALUES (?,?,?,?)')
                       ->execute([$persp, $name, $desc, (int)$last->fetchColumn()]);
                    $id = (int)$db->lastInsertId();
                }
                $db->prepare('DELETE FROM objective_kpis WHERE objective_id = ?')->execute([$id]);
                $ins = $db->prepare('INSERT INTO objective_kpis (objective_id, kpi_id) VALUES (?, ?)');
                foreach ($kpiIds as $k) {
                    $ins->execute([$id, $k]);
                }
                $db->prepare('DELETE FROM objective_links WHERE cause_id = ? OR effect_id = ?')->execute([$id, $id]);
                $ins = $db->prepare('INSERT INTO objective_links (cause_id, effect_id) VALUES (?, ?)');
                foreach ($causes as $c) {
                    $ins->execute([$c, $id]);
                }
                foreach ($effects as $e) {
                    $ins->execute([$id, $e]);
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
            kpi_log((string)$me['id'], 'obj_save', "objective=$id");
            return ['data' => kpi_bootstrap($me), 'id' => (string)$id];
        }

        case 'obj_delete': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $id = in_id($in, 'id');
            kpi_objective($id);
            db()->prepare('DELETE FROM objectives WHERE id = ?')->execute([$id]);
            kpi_log((string)$me['id'], 'obj_delete', "objective=$id");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'obj_move': {
            // Menggeser sasaran satu langkah ke kiri (dir -1) atau ke kanan (dir 1) dalam perspektifnya.
            $me = kpi_require_user();
            kpi_require_manager($me);
            $id  = in_id($in, 'id');
            $dir = (int)in_num($in, 'dir', 0);
            $o   = kpi_objective($id);
            $st  = db()->prepare('SELECT id FROM objectives WHERE persp = ? ORDER BY sort_order, id');
            $st->execute([$o['persp']]);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            $i   = array_search($id, $ids, true);
            $j   = $i + ($dir < 0 ? -1 : 1);
            if ($dir !== 0 && $j >= 0 && $j < count($ids)) {
                [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
                $up = db()->prepare('UPDATE objectives SET sort_order = ? WHERE id = ?');
                foreach ($ids as $n => $oid) {
                    $up->execute([$n + 1, $oid]);
                }
            }
            return ['data' => kpi_bootstrap($me)];
        }

        case 'vision_save': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            kpi_set_setting('vision', in_str($in, 'vision', 300));
            kpi_log((string)$me['id'], 'vision_save', '');
            return ['data' => kpi_bootstrap($me)];
        }

        case 'ini_save': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $db    = db();
            $id    = in_id($in, 'id', false);
            $name  = in_str($in, 'name', 160);
            $desc  = in_str($in, 'desc', 1000);
            $owner = in_id($in, 'ownerId', false);
            $start = in_date($in, 'start');
            $end   = in_date($in, 'end');
            [$status, $progress] = in_ini_progress($in);
            $budget = in_num($in, 'budget');
            if ($name === '') {
                throw new KpiApiError('Nama inisiatif wajib diisi.');
            }
            if ($start !== null && $end !== null && $end < $start) {
                throw new KpiApiError('Tanggal selesai tidak boleh sebelum tanggal mulai.');
            }
            if ($budget !== null && ($budget < 0 || $budget > 1e15)) {
                throw new KpiApiError('Anggaran tidak valid.');
            }
            if ($owner !== null) {
                kpi_require_ids('users', [$owner], 'Anggota tidak ditemukan.');
            }
            $kpiIds = in_ids($in, 'kpiIds');
            kpi_require_ids('kpis', $kpiIds, 'KPI tidak ditemukan.');
            if ($id) {
                kpi_initiative($id);
            }
            $db->beginTransaction();
            try {
                $vals = [$name, $desc, $owner, $start, $end, $status, $progress, $budget, (int)$me['id']];
                if ($id) {
                    $db->prepare('UPDATE initiatives SET name = ?, descr = ?, owner_id = ?, start_date = ?, end_date = ?, status = ?,
                        progress = ?, budget = ?, updated_by = ? WHERE id = ?')->execute(array_merge($vals, [$id]));
                } else {
                    $db->prepare('INSERT INTO initiatives (name, descr, owner_id, start_date, end_date, status, progress, budget, updated_by)
                        VALUES (?,?,?,?,?,?,?,?,?)')->execute($vals);
                    $id = (int)$db->lastInsertId();
                }
                $db->prepare('DELETE FROM initiative_kpis WHERE initiative_id = ?')->execute([$id]);
                $ins = $db->prepare('INSERT INTO initiative_kpis (initiative_id, kpi_id) VALUES (?, ?)');
                foreach ($kpiIds as $k) {
                    $ins->execute([$id, $k]);
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
            kpi_log((string)$me['id'], 'ini_save', "initiative=$id");
            return ['data' => kpi_bootstrap($me), 'id' => (string)$id];
        }

        case 'ini_progress': {
            // PIC (atau CEO / Superuser) memperbarui status, progres, dan catatan.
            $me = kpi_require_user();
            $id = in_id($in, 'id');
            $i  = kpi_initiative($id);
            if (!kpi_is_manager($me) && (int)($i['owner_id'] ?? 0) !== (int)$me['id']) {
                throw new KpiApiError('Hanya PIC inisiatif, CEO, atau Superuser yang bisa memperbarui progres.', 403);
            }
            [$status, $progress] = in_ini_progress($in);
            db()->prepare('UPDATE initiatives SET status = ?, progress = ?, note = ?, updated_by = ? WHERE id = ?')
                ->execute([$status, $progress, in_str($in, 'note', 1000), (int)$me['id'], $id]);
            kpi_log((string)$me['id'], 'ini_progress', "initiative=$id progress=$progress");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'ini_delete': {
            $me = kpi_require_user();
            kpi_require_manager($me);
            $id = in_id($in, 'id');
            kpi_initiative($id);
            db()->prepare('DELETE FROM initiatives WHERE id = ?')->execute([$id]);
            kpi_log((string)$me['id'], 'ini_delete', "initiative=$id");
            return ['data' => kpi_bootstrap($me)];
        }

        case 'export': {
            $me = kpi_require_user();
            return ['data' => kpi_bootstrap($me), 'exportedAt' => date('c')];
        }
    }

    throw new KpiApiError('Aksi tidak dikenal.', 404);
}
