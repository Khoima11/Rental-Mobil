<?php
/**
 * Koneksi database (mysqli) + fungsi bantu query.
 * Semua query memakai prepared statement lewat fungsi di bawah.
 */
require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+07:00'");
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('<h3 style="font-family:sans-serif">Tidak bisa terhubung ke database.</h3>'
       . '<p style="font-family:sans-serif">Pastikan MySQL di XAMPP sudah berjalan dan database <b>' . DB_NAME
       . '</b> sudah di-import dari <code>database/rental_mobil.sql</code>. Pengaturan ada di <code>includes/config.php</code>.</p>');
}

/** Jalankan query dengan parameter. Tipe parameter ditebak otomatis (i/d/s). */
function db_query(string $sql, array $params = [])
{
    global $conn;
    $stmt = $conn->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        }
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

/** Ambil semua baris. */
function db_all(string $sql, array $params = []): array
{
    $res = db_query($sql, $params)->get_result();
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/** Ambil satu baris (atau null). */
function db_one(string $sql, array $params = []): ?array
{
    $res = db_query($sql, $params)->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    return $row ?: null;
}

/** Ambil satu nilai (kolom pertama baris pertama). */
function db_val(string $sql, array $params = [])
{
    $row = db_one($sql, $params);
    return $row ? array_values($row)[0] : null;
}

/** Jalankan INSERT/UPDATE/DELETE. Mengembalikan insert_id (jika ada) atau jumlah baris terpengaruh. */
function db_exec(string $sql, array $params = []): int
{
    global $conn;
    $stmt = db_query($sql, $params);
    return $conn->insert_id ?: $stmt->affected_rows;
}
