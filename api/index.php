<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

/* ---------- CORS & sesi ---------- */
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$cross  = $origin !== '' && in_array($origin, ALLOWED_ORIGINS, true);
if ($cross) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true,
    'samesite' => $cross ? 'None' : 'Lax',
    'secure'   => $cross || !empty($_SERVER['HTTPS']),
]);
session_start();

/* ---------- helper ---------- */
function out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $code = 400): void { out(['error' => $msg], $code); }

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st;
}
function body(): array {
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) fail('Content-Type harus application/json.', 415);
    $j = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($j) ? $j : [];
}
function str($v, int $max): string { return mb_substr(trim((string)($v ?? '')), 0, $max); }
function isDup(PDOException $e): bool { return ($e->errorInfo[1] ?? 0) === 1062; }

function me(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT * FROM users WHERE id=?', [$_SESSION['uid']])->fetch() ?: null;
            if (!$u || !(int)$u['aktif']) { $_SESSION = []; session_destroy(); $u = null; }
        }
    }
    return $u;
}
function needLogin(): array { $u = me(); if (!$u) fail('Silakan masuk dulu.', 401); return $u; }
function needRole(string $role): array {
    $u = needLogin();
    if ($u['role'] !== $role) fail('Akses ditolak.', 403);
    return $u;
}

/* ---------- bentuk data sesuai yang dipakai app.js ---------- */
function mUser(array $u): array {
    return ['nama' => $u['nama'], 'user' => $u['username'], 'email' => $u['email'],
            'role' => $u['role'], 'on' => (bool)$u['aktif'], 'tgl' => $u['joined']];
}
function mBook(array $b): array {
    return ['id' => (int)$b['id'], 't' => $b['title'], 'a' => $b['author'], 'y' => (int)$b['year'],
            'c' => $b['cat'], 'j' => $b['type'], 's' => (int)$b['stock'], 'r' => (float)$b['rating']];
}
function mLoan(array $l): array {
    $x = ['id' => (int)$l['id'], 'u' => $l['email'], 'n' => $l['nama'], 'b' => (int)($l['book_id'] ?? 0),
          'd' => $l['loan_date'], 'due' => $l['due_date'], 'st' => $l['status']];
    if ($l['return_date']) $x['k'] = $l['return_date'];
    return $x;
}

function createUser(array $v, bool $byAdmin): void {
    $nama = str($v['nama'] ?? '', 100);
    $user = strtolower(str($v['user'] ?? '', 30));
    $mail = strtolower(str($v['email'] ?? '', 120));
    $pw   = (string)($v['pw'] ?? '');
    $role = ($v['role'] ?? 'peminjam') === 'pengelola' ? 'pengelola' : 'peminjam';

    if ($nama === '') fail('Nama wajib diisi.');
    if (!preg_match('/^[a-z0-9_.-]{3,30}$/', $user)) fail('Username 3-30 karakter (huruf kecil, angka, titik, strip, garis bawah).');
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) fail('Format email tidak valid.');
    if (strlen($pw) < 6) fail('Kata sandi minimal 6 karakter.');
    if ($role === 'pengelola' && !$byAdmin && !ALLOW_ADMIN_SIGNUP) fail('Pendaftaran pengelola ditutup.', 403);

    try {
        q('INSERT INTO users (nama,username,email,password_hash,role,aktif,joined) VALUES (?,?,?,?,?,1,?)',
          [$nama, $user, $mail, password_hash($pw, PASSWORD_DEFAULT), $role, date('Y-m-d')]);
    } catch (PDOException $e) {
        if (isDup($e)) fail('Email atau username sudah terdaftar.', 409);
        throw $e;
    }
}

function validDate(string $d): bool {
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

/* ---------- routing ---------- */
$r = $_GET['r'] ?? '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($r !== 'state' && !$isPost) fail('Gunakan POST.', 405);

try {
    switch ($r) {

    case 'state': {
        $u = needLogin();
        $admin = $u['role'] === 'pengelola';
        $cats  = array_column(q('SELECT name FROM categories ORDER BY id')->fetchAll(), 'name');
        $books = array_map('mBook', q('SELECT b.*, c.name AS cat FROM books b JOIN categories c ON c.id=b.category_id ORDER BY b.id')->fetchAll());
        $sql = 'SELECT l.*, u.email, u.nama FROM loans l JOIN users u ON u.id=l.user_id'
             . ($admin ? '' : ' WHERE l.user_id=?') . ' ORDER BY l.id';
        $loans = array_map('mLoan', q($sql, $admin ? [] : [$u['id']])->fetchAll());
        $wish  = array_map('intval', array_column(q('SELECT book_id FROM wishlist WHERE user_id=? ORDER BY book_id', [$u['id']])->fetchAll(), 'book_id'));
        $users = $admin ? array_map('mUser', q('SELECT * FROM users ORDER BY id')->fetchAll()) : [];
        out(['me' => mUser($u), 'cats' => $cats, 'books' => $books, 'loans' => $loans, 'wish' => $wish, 'users' => $users]);
    }

    case 'register': {
        $v = body();
        $cur = me();
        createUser($v, $cur && $cur['role'] === 'pengelola');
        out(['ok' => true], 201);
    }

    case 'login': {
        $v  = body();
        $id = strtolower(str($v['id'] ?? '', 120));
        $u  = q('SELECT * FROM users WHERE email=? OR username=? LIMIT 1', [$id, $id])->fetch();
        if (!$u || !password_verify((string)($v['pw'] ?? ''), $u['password_hash'])) {
            usleep(300000); // sedikit memperlambat tebak-tebakan sandi
            fail('Email/username atau kata sandi salah.', 401);
        }
        if (!(int)$u['aktif']) fail('Akun kamu nonaktif. Hubungi pengelola.', 403);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        out(['user' => mUser($u)]);
    }

    case 'logout': {
        $_SESSION = [];
        session_destroy();
        out(['ok' => true]);
    }

    case 'user_create': {
        needRole('pengelola');
        createUser(body(), true);
        out(['ok' => true], 201);
    }

    case 'user_toggle': {
        $a = needRole('pengelola');
        $email = strtolower(str(body()['email'] ?? '', 120));
        if ($email === strtolower($a['email'])) fail('Tidak bisa menonaktifkan akun sendiri.');
        $n = q('UPDATE users SET aktif = 1 - aktif WHERE email=?', [$email])->rowCount();
        if (!$n) fail('Pengguna tidak ditemukan.', 404);
        out(['ok' => true]);
    }

    case 'wish_toggle': {
        $u  = needRole('peminjam');
        $id = (int)(body()['book_id'] ?? 0);
        if (!q('SELECT 1 FROM books WHERE id=?', [$id])->fetch()) fail('Buku tidak ditemukan.', 404);
        $del = q('DELETE FROM wishlist WHERE user_id=? AND book_id=?', [$u['id'], $id])->rowCount();
        if (!$del) q('INSERT IGNORE INTO wishlist (user_id,book_id) VALUES (?,?)', [$u['id'], $id]);
        out(['ok' => true]);
    }

    case 'loan_create': {
        $u = needRole('peminjam');
        $v = body();
        $bid = (int)($v['book_id'] ?? 0);
        $d   = str($v['date'] ?? '', 10);
        if (!validDate($d)) fail('Tanggal pinjam tidak valid.');
        if ($d < date('Y-m-d', strtotime('-1 day'))) fail('Tanggal pinjam tidak boleh di masa lalu.');

        $pdo = db();
        $pdo->beginTransaction();
        $b = q('SELECT stock FROM books WHERE id=? FOR UPDATE', [$bid])->fetch();
        if (!$b) { $pdo->rollBack(); fail('Buku tidak ditemukan.', 404); }
        if ((int)$b['stock'] < 1) { $pdo->rollBack(); fail('Stok habis.'); }
        if (q("SELECT 1 FROM loans WHERE user_id=? AND book_id=? AND status IN ('Menunggu','Dipinjam')", [$u['id'], $bid])->fetch()) {
            $pdo->rollBack();
            fail('Kamu masih punya peminjaman aktif untuk buku ini.', 409);
        }
        $due = date('Y-m-d', strtotime($d . ' +14 days'));
        q("INSERT INTO loans (user_id,book_id,loan_date,due_date,status) VALUES (?,?,?,?,'Menunggu')", [$u['id'], $bid, $d, $due]);
        $pdo->commit();
        out(['ok' => true], 201);
    }

    case 'loan_status': {
        needRole('pengelola');
        $v   = body();
        $id  = (int)($v['id'] ?? 0);
        $new = (string)($v['status'] ?? '');
        if (!in_array($new, ['Dipinjam', 'Selesai'], true)) fail('Status tidak valid.');

        $pdo = db();
        $pdo->beginTransaction();
        $l = q('SELECT * FROM loans WHERE id=? FOR UPDATE', [$id])->fetch();
        if (!$l) { $pdo->rollBack(); fail('Peminjaman tidak ditemukan.', 404); }

        if ($l['status'] === 'Menunggu' && $new === 'Dipinjam') {
            $b = $l['book_id'] ? q('SELECT stock FROM books WHERE id=? FOR UPDATE', [$l['book_id']])->fetch() : null;
            if (!$b || (int)$b['stock'] < 1) { $pdo->rollBack(); fail('Stok habis.'); }
            q('UPDATE books SET stock = stock - 1 WHERE id=?', [$l['book_id']]);
            q("UPDATE loans SET status='Dipinjam' WHERE id=?", [$id]);
        } elseif ($l['status'] === 'Dipinjam' && $new === 'Selesai') {
            if ($l['book_id']) q('UPDATE books SET stock = stock + 1 WHERE id=?', [$l['book_id']]);
            q("UPDATE loans SET status='Selesai', return_date=? WHERE id=?", [date('Y-m-d'), $id]);
        } else {
            $pdo->rollBack();
            fail('Perubahan status tidak valid.');
        }
        $pdo->commit();
        out(['ok' => true]);
    }

    case 'book_save': {
        needRole('pengelola');
        $v  = body();
        $id = (int)($v['id'] ?? 0);
        $t  = str($v['t'] ?? '', 200);
        $a  = str($v['a'] ?? '', 120);
        $y  = (int)($v['y'] ?? 0);
        $s  = (int)($v['s'] ?? -1);
        $j  = $v['j'] ?? '';
        if ($t === '' || $a === '') fail('Judul dan penulis wajib diisi.');
        if ($y < 1000 || $y > (int)date('Y') + 1) fail('Tahun tidak valid.');
        if ($s < 0 || $s > 100000) fail('Stok tidak valid.');
        if (!in_array($j, ['Novel', 'Komik'], true)) fail('Jenis harus Novel atau Komik.');
        $c = q('SELECT id FROM categories WHERE name=?', [str($v['c'] ?? '', 50)])->fetch();
        if (!$c) fail('Kategori tidak ditemukan.');

        if ($id) {
            $n = q('UPDATE books SET title=?,author=?,year=?,category_id=?,type=?,stock=? WHERE id=?',
                   [$t, $a, $y, $c['id'], $j, $s, $id])->rowCount();
            if (!$n && !q('SELECT 1 FROM books WHERE id=?', [$id])->fetch()) fail('Buku tidak ditemukan.', 404);
        } else {
            q('INSERT INTO books (title,author,year,category_id,type,stock) VALUES (?,?,?,?,?,?)',
              [$t, $a, $y, $c['id'], $j, $s]);
        }
        out(['ok' => true]);
    }

    case 'book_delete': {
        needRole('pengelola');
        $id = (int)(body()['id'] ?? 0);
        if (q('SELECT 1 FROM loans WHERE book_id=? AND status IN (\'Menunggu\',\'Dipinjam\')', [$id])->fetch())
            fail('Buku masih dipinjam / menunggu persetujuan, tidak bisa dihapus.', 409);
        q('DELETE FROM books WHERE id=?', [$id]);
        out(['ok' => true]);
    }

    case 'cat_save': {
        needRole('pengelola');
        $v   = body();
        $new = str($v['name'] ?? '', 50);
        $old = str($v['old'] ?? '', 50);
        if ($new === '') fail('Nama kategori wajib diisi.');
        try {
            if ($old !== '') q('UPDATE categories SET name=? WHERE name=?', [$new, $old]);
            else             q('INSERT INTO categories (name) VALUES (?)', [$new]);
        } catch (PDOException $e) {
            if (isDup($e)) fail('Kategori sudah ada.', 409);
            throw $e;
        }
        out(['ok' => true]);
    }

    case 'cat_delete': {
        needRole('pengelola');
        $name = str(body()['name'] ?? '', 50);
        $c = q('SELECT id FROM categories WHERE name=?', [$name])->fetch();
        if (!$c) fail('Kategori tidak ditemukan.', 404);
        $n = (int)q('SELECT COUNT(*) AS n FROM books WHERE category_id=?', [$c['id']])->fetch()['n'];
        if ($n > 0) fail("Kategori masih dipakai $n buku. Pindahkan bukunya dulu.", 409);
        q('DELETE FROM categories WHERE id=?', [$c['id']]);
        out(['ok' => true]);
    }

    default:
        fail('Endpoint tidak ditemukan.', 404);
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Buku.in DB error: ' . $e->getMessage());
    fail('Terjadi kesalahan pada server.', 500);
}
