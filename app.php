<?php
$baseDir = dirname(__FILE__);
require_once $baseDir . '/config.php';
require_once $baseDir . '/compat.php';
date_default_timezone_set('Asia/Jakarta');
ini_set('display_errors', '0');
ini_set('default_charset', 'UTF-8');
if (!headers_sent()) {
  ini_set('session.gc_maxlifetime', '1800');
  ini_set('session.cookie_httponly', '1');
  ini_set('session.use_only_cookies', '1');
  if (version_compare(PHP_VERSION, '5.5.2', '>=')) {
    ini_set('session.use_strict_mode', '1');
  }
  if (version_compare(PHP_VERSION, '7.3.0', '>=')) {
    ini_set('session.cookie_samesite', 'Strict');
  }
  $httpsVal = isset($_SERVER['HTTPS']) ? strtolower((string)$_SERVER['HTTPS']) : '';
  $fwdProto = isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) : '';
  $isHttps = ($httpsVal !== '' && $httpsVal !== 'off') || ($fwdProto === 'https');
  if ($isHttps) ini_set('session.cookie_secure', '1');
}
if (function_exists('session_status')) {
  if (session_status() === PHP_SESSION_NONE) session_start();
} elseif (!session_id()) {
  session_start();
}
if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');

function potong($s, $a, $n) {
  $s = (string)$s;
  return function_exists('mb_substr') ? mb_substr($s, $a, $n, 'UTF-8') : substr($s, $a, $n);
}
function out($data = null) {
  if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
  echo json_aman($data !== null ? $data : new stdClass());
  exit;
}
function fail($code, $msg) { set_status_http($code); out(array('error' => $msg)); }
function connect_db() {
  $opts = array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  );
  $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=lke_ampuh;charset=utf8mb4';
  try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
  } catch (PDOException $e) {
    if (strtolower(DB_HOST) === 'localhost' && strpos($e->getMessage(), '[2002]') !== false) {
      try {
        $pdo = new PDO('mysql:host=127.0.0.1;port=' . DB_PORT . ';dbname=lke_ampuh;charset=utf8mb4', DB_USER, DB_PASS, $opts);
      } catch (PDOException $e2) {
        throw $e;
      }
    } else {
      throw $e;
    }
  }
  // Pada PHP < 5.3.6 parameter charset pada DSN diabaikan oleh PDO MySQL
  if (version_compare(PHP_VERSION, '5.3.6', '<')) {
    try {
      $pdo->exec('SET NAMES utf8mb4');
    } catch (PDOException $e) {
      $pdo->exec('SET NAMES utf8');
    }
  }
  return $pdo;
}
function lke_handle_error($e) {
  global $db;
  if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
    try { $db->rollBack(); } catch (Exception $ig) {}
  }
  $detail = $e->getMessage() . ' (' . basename($e->getFile()) . ' baris ' . $e->getLine() . ', PHP ' . PHP_VERSION . ')';
  error_log('[LKE_AMPUH] ' . $detail);
  fail(500, lokal() ? 'Kesalahan server: ' . $detail : 'Kesalahan server');
}
function q($sql, $p = array()) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s; }
function rows($sql, $p = array()) { return q($sql, $p)->fetchAll(); }
function row($sql, $p = array()) { return q($sql, $p)->fetch(); }
function admin() {
  if (empty($_SESSION['id'])) fail(401, 'Silakan login sebagai admin');
  if (!empty($_SESSION['wajib'])) fail(403, 'Ganti password awal dulu di Pengaturan Admin');
}
function hashBaru($p) {
  if (!is_string($p) || strlen($p) < 8) fail(400, 'Password minimal 8 karakter');
  return password_hash($p, PASSWORD_DEFAULT);
}
function sinkronLokasiSub($subId, $lokasiNama) {
  global $db;
  q('DELETE FROM sub_lokasi WHERE sub_id=?', array($subId));
  $nama = trim((string)$lokasiNama);
  if ($nama === '') return;
  $parts = preg_split('/\s*(?:&|,|\+|;|\bdan\b)\s*/i', $nama);
  if (!is_array($parts)) return;
  foreach ($parts as $part) {
    $part = trim((string)$part);
    if ($part === '') continue;
    $lok = row('SELECT id FROM lokasi_asesmen WHERE nama=? LIMIT 1', array($part));
    if (!$lok) {
      q('INSERT INTO lokasi_asesmen (nama) VALUES (?)', array(potong($part, 0, 200)));
      $lokId = (int)$db->lastInsertId();
    } else {
      $lokId = (int)$lok['id'];
    }
    q('INSERT IGNORE INTO sub_lokasi (sub_id, lokasi_id) VALUES (?,?)', array($subId, $lokId));
  }
}

try {
  $db = connect_db();
  q("SET time_zone = '+07:00'");
  if (!row('SELECT id FROM users LIMIT 1')) {
    q("INSERT INTO users (username,password_hash,nama,is_utama) VALUES ('admin',?,'Administrator PN Kediri',1)", array(hashBaru(ADMIN_PASSWORD)));
  }

  $method = (string)ambil($_SERVER, 'REQUEST_METHOD', 'GET');
  $r = explode('/', (string)ambil($_GET, 'r', ''));
  $ip = normalisasi_ip(ambil($_SERVER, 'REMOTE_ADDR', ''));
  if (KODE_AKSES !== '' && !hash_equals((string)KODE_AKSES, (string)ambil($_SERVER, 'HTTP_X_KODE', ''))) fail(403, 'KODE');
  $contentType = (string)ambil($_SERVER, 'CONTENT_TYPE', ambil($_SERVER, 'HTTP_CONTENT_TYPE', ''));
  if (!in_array($method, array('GET', 'HEAD', 'DELETE', 'OPTIONS'), true) && stripos($contentType, 'application/json') !== 0) {
    fail(415, 'Format tidak didukung');
  }
  $raw = file_get_contents('php://input');
  $in = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : array();
  if (!is_array($in)) $in = array();

  if (!empty($_SESSION['id'])) {
    if (!isset($_SESSION['exp']) || time() > $_SESSION['exp'] || !row('SELECT id FROM users WHERE id=?', array($_SESSION['id']))) {
      $_SESSION = array();
    } elseif ($method !== 'GET') {
      $_SESSION['exp'] = time() + 1800;
    }
  }
  $uid = ambil($_SESSION, 'id', null);

  if ($r[0] === 'login') {
    $cnt = row("SELECT COUNT(*) n FROM audit_log WHERE aksi='login_gagal' AND ip=? AND created_at > NOW() - INTERVAL 1 MINUTE", array($ip));
    if ($cnt && (int)$cnt['n'] >= 5) fail(429, 'Terlalu banyak percobaan, tunggu 1 menit');
    $u = row('SELECT * FROM users WHERE username=?', array((string)ambil($in, 'username', '')));
    if (!$u || !password_verify((string)ambil($in, 'password', ''), (string)$u['password_hash'])) {
      q("INSERT INTO audit_log (aksi,ip) VALUES ('login_gagal',?)", array($ip));
      fail(401, 'Username atau password salah');
    }
    session_regenerate_id(true);
    $_SESSION = array(
      'id' => $u['id'],
      'nama' => $u['nama'],
      'wajib' => (bool)$u['wajib_ganti_password'],
      'exp' => time() + 1800,
    );
    out();
  }
  if ($r[0] === 'logout') { $_SESSION = array(); session_destroy(); out(); }

  if ($r[0] === 'data') {
    $periode = rows('SELECT * FROM periode ORDER BY tahun DESC, semester DESC');
    $p = null;
    $reqP = ambil($_GET, 'periode', '');
    foreach ($periode as $x) if ($reqP !== '' && $x['id'] == $reqP) $p = $x['id'];
    foreach ($periode as $x) if (!$p && $x['is_aktif']) $p = $x['id'];
    if (!$p && !empty($periode)) $p = $periode[0]['id'];
    $p = $p ? $p : 0;

    $sid = substr((string)ambil($_GET, 'sid', ''), 0, 36);
    if ($sid !== '') q('REPLACE INTO sesi_online VALUES (?,?,?,NOW())', array($sid, $uid, substr((string)ambil($_GET, 'hal', ''), 0, 100)));

    $subs = rows(
      "SELECT s.id, s.indikator_id, s.urutan, s.uraian, i.nomor, i.judul, i.kriteria_id, k.nama kriteria,
        (SELECT GROUP_CONCAT(l.nama SEPARATOR ' & ') FROM sub_lokasi x JOIN lokasi_asesmen l ON l.id=x.lokasi_id WHERE x.sub_id=s.id) lokasi,
        IFNULL(n.status,'belum') status, n.link_dokumen link, n.catatan_pengguna catatan, n.catatan_admin,
        (SELECT pelaku FROM riwayat_catatan h WHERE h.penilaian_id=n.id ORDER BY h.id DESC LIMIT 1) terakhir
      FROM sub_kelengkapan s JOIN indikator i ON i.id=s.indikator_id JOIN kriteria k ON k.id=i.kriteria_id
      LEFT JOIN penilaian n ON n.sub_id=s.id AND n.periode_id=?
      WHERE s.deleted_at IS NULL AND i.deleted_at IS NULL ORDER BY i.nomor, s.urutan",
      array($p)
    );
    out(array(
      'me' => $uid ? array('nama' => ambil($_SESSION, 'nama', ''), 'wajib' => !empty($_SESSION['wajib'])) : null,
      'periode' => $periode,
      'p' => $p,
      'subs' => $subs,
      'kriteria' => rows('SELECT id, nama FROM kriteria ORDER BY id'),
      'lokasi' => rows('SELECT id, nama FROM lokasi_asesmen ORDER BY nama'),
      'riwayat' => rows('SELECT n.sub_id, h.pelaku, h.isi, h.created_at FROM riwayat_catatan h JOIN penilaian n ON n.id=h.penilaian_id WHERE n.periode_id=? ORDER BY h.id', array($p)),
      'online' => rows("SELECT IFNULL(u.nama,'Pengguna') nama, s.halaman FROM sesi_online s LEFT JOIN users u ON u.id=s.user_id WHERE s.last_seen > NOW() - INTERVAL 90 SECOND"),
      'users' => $uid ? rows('SELECT id, username, is_utama FROM users') : array(),
    ));
  }

  // CRUD Pertanyaan Induk (indikator)
  if ($r[0] === 'indikator') {
    admin();
    $nomorParam = (int)ambil($r, 1, 0);
    if ($method === 'POST' && !$nomorParam) {
      $nomor = (int)ambil($in, 'nomor', 0);
      $kriteriaId = (int)ambil($in, 'kriteria_id', 0);
      $judul = potong(trim((string)ambil($in, 'judul', '')), 0, 1000);
      $uraianAwal = potong(trim((string)ambil($in, 'uraian_awal', '')), 0, 1000);
      $lokasi = potong(trim((string)ambil($in, 'lokasi', '')), 0, 300);
      if ($nomor <= 0) fail(400, 'Nomor pertanyaan wajib diisi');
      if ($judul === '') fail(400, 'Judul pertanyaan wajib diisi');
      if (!$kriteriaId) {
        $kFirst = row('SELECT id FROM kriteria ORDER BY id LIMIT 1');
        $kriteriaId = $kFirst ? (int)$kFirst['id'] : 0;
      }
      if (!$kriteriaId || !row('SELECT id FROM kriteria WHERE id=?', array($kriteriaId))) fail(400, 'Kriteria tidak valid');
      if (row('SELECT id FROM indikator WHERE nomor=? AND deleted_at IS NULL', array($nomor))) fail(409, "Pertanyaan nomor $nomor sudah ada");

      $db->beginTransaction();
      q('INSERT INTO indikator (nomor, kriteria_id, judul) VALUES (?,?,?)', array($nomor, $kriteriaId, $judul));
      $indId = (int)$db->lastInsertId();
      if ($uraianAwal !== '') {
        q('INSERT INTO sub_kelengkapan (indikator_id, urutan, uraian) VALUES (?,?,?)', array($indId, 1, $uraianAwal));
        $subId = (int)$db->lastInsertId();
        sinkronLokasiSub($subId, $lokasi);
      }
      q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, 'tambah_indikator', "nomor $nomor", $ip));
      $db->commit();
      out(array('ok' => true, 'id' => $indId));
    }
    if (in_array($method, array('PUT', 'PATCH', 'POST'), true) && $nomorParam) {
      $judul = potong(trim((string)ambil($in, 'judul', '')), 0, 1000);
      $kriteriaId = (int)ambil($in, 'kriteria_id', 0);
      $nomorBaru = (int)ambil($in, 'nomor', $nomorParam);
      if ($judul === '') fail(400, 'Judul pertanyaan wajib diisi');
      if ($nomorBaru <= 0) fail(400, 'Nomor pertanyaan tidak valid');
      $ind = row('SELECT * FROM indikator WHERE nomor=? AND deleted_at IS NULL', array($nomorParam));
      if (!$ind) fail(404, 'Pertanyaan tidak ditemukan');
      if ($nomorBaru !== $nomorParam && row('SELECT id FROM indikator WHERE nomor=? AND deleted_at IS NULL', array($nomorBaru))) {
        fail(409, "Nomor $nomorBaru sudah digunakan");
      }

      $db->beginTransaction();
      if ($kriteriaId && row('SELECT id FROM kriteria WHERE id=?', array($kriteriaId))) {
        q('UPDATE indikator SET nomor=?, kriteria_id=?, judul=? WHERE id=?', array($nomorBaru, $kriteriaId, $judul, $ind['id']));
      } else {
        q('UPDATE indikator SET nomor=?, judul=? WHERE id=?', array($nomorBaru, $judul, $ind['id']));
      }
      q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, 'edit_indikator', "nomor $nomorParam -> $nomorBaru", $ip));
      $db->commit();
      out(array('ok' => true));
    }
    if ($method === 'DELETE' && $nomorParam) {
      $ind = row('SELECT id FROM indikator WHERE nomor=? AND deleted_at IS NULL', array($nomorParam));
      if (!$ind) fail(404, 'Pertanyaan tidak ditemukan');
      $db->beginTransaction();
      q('UPDATE sub_kelengkapan SET deleted_at=NOW() WHERE indikator_id=? AND deleted_at IS NULL', array($ind['id']));
      q('UPDATE indikator SET deleted_at=NOW() WHERE id=?', array($ind['id']));
      q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, 'hapus_indikator', "nomor $nomorParam", $ip));
      $db->commit();
      out(array('ok' => true));
    }
    fail(405, 'Metode tidak diizinkan');
  }

  // CRUD Sub-Kelengkapan & Aksi Penilaian
  if ($r[0] === 'sub') {
    $subId = (int)ambil($r, 1, 0);

    if ($method === 'POST' && !$subId) {
      admin();
      $nomor = (int)ambil($in, 'nomor', 0);
      $indId = (int)ambil($in, 'indikator_id', 0);
      $uraian = potong(trim((string)ambil($in, 'uraian', '')), 0, 1000);
      $lokasi = potong(trim((string)ambil($in, 'lokasi', '')), 0, 300);
      if ($uraian === '') fail(400, 'Uraian kelengkapan wajib diisi');
      $ind = $indId
        ? row('SELECT id, nomor FROM indikator WHERE id=? AND deleted_at IS NULL', array($indId))
        : row('SELECT id, nomor FROM indikator WHERE nomor=? AND deleted_at IS NULL', array($nomor));
      if (!$ind) fail(404, 'Pertanyaan induk tidak ditemukan');

      $urutan = (int)ambil($in, 'urutan', 0);
      if ($urutan <= 0) {
        $max = row('SELECT IFNULL(MAX(urutan),0) m FROM sub_kelengkapan WHERE indikator_id=? AND deleted_at IS NULL', array($ind['id']));
        $urutan = ((int)$max['m']) + 1;
      }

      $db->beginTransaction();
      q('INSERT INTO sub_kelengkapan (indikator_id, urutan, uraian) VALUES (?,?,?)', array($ind['id'], $urutan, $uraian));
      $newId = (int)$db->lastInsertId();
      sinkronLokasiSub($newId, $lokasi);
      q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, 'tambah_kelengkapan', "indikator {$ind['nomor']}.$urutan", $ip));
      $db->commit();
      out(array('ok' => true, 'id' => $newId));
    }

    if (in_array($method, array('PUT', 'PATCH'), true) && $subId) {
      admin();
      $sub = row('SELECT * FROM sub_kelengkapan WHERE id=? AND deleted_at IS NULL', array($subId));
      if (!$sub) fail(404, 'Kelengkapan tidak ditemukan');
      $uraian = potong(trim((string)ambil($in, 'uraian', '')), 0, 1000);
      $urutan = (int)ambil($in, 'urutan', $sub['urutan']);
      $lokasi = potong(trim((string)ambil($in, 'lokasi', '')), 0, 300);
      if ($uraian === '') fail(400, 'Uraian kelengkapan wajib diisi');
      if ($urutan <= 0) fail(400, 'Nomor urutan tidak valid');

      $db->beginTransaction();
      q('UPDATE sub_kelengkapan SET urutan=?, uraian=? WHERE id=?', array($urutan, $uraian, $subId));
      sinkronLokasiSub($subId, $lokasi);
      q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, 'edit_kelengkapan', "sub $subId", $ip));
      $db->commit();
      out(array('ok' => true));
    }

    if ($method === 'DELETE' && $subId) {
      admin();
      $sub = row('SELECT id FROM sub_kelengkapan WHERE id=? AND deleted_at IS NULL', array($subId));
      if (!$sub) fail(404, 'Kelengkapan tidak ditemukan');
      $db->beginTransaction();
      q('UPDATE sub_kelengkapan SET deleted_at=NOW() WHERE id=?', array($subId));
      q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, 'hapus_kelengkapan', "sub $subId", $ip));
      $db->commit();
      out(array('ok' => true));
    }

    if ($method === 'POST' && $subId) {
      $per = (int)ambil($in, 'periode', 0);
      $aksi = ambil($in, 'aksi', '');
      $nilai = potong(trim((string)ambil($in, 'nilai', '')), 0, 2000);
      if (!in_array($aksi, array('centang','catatan','admin','link','verifikasi','tolak'), true)) fail(400, 'Aksi tidak dikenal');
      if (!in_array($aksi, array('centang','catatan'), true)) admin();
      if ($aksi === 'link' && $nilai !== '' && !preg_match('#^https://\S{1,990}$#', $nilai)) fail(400, 'Link harus diawali https://');
      if ($aksi === 'tolak' && $nilai === '') fail(400, 'Alasan wajib diisi');

      $db->beginTransaction();
      q('INSERT IGNORE INTO penilaian (periode_id, sub_id) VALUES (?,?)', array($per, $subId));
      $n = row('SELECT * FROM penilaian WHERE periode_id=? AND sub_id=? FOR UPDATE', array($per, $subId));
      if (!$n) fail(404, 'Data tidak ditemukan');

      $teks = $nilai !== '' ? $nilai : null;
      if ($aksi === 'centang') {
        if ($n['status'] === 'terverifikasi') fail(409, 'Sudah diverifikasi admin');
        q('UPDATE penilaian SET status=?, ditandai_at=NOW() WHERE id=?', array($nilai === '1' ? 'menunggu' : 'belum', $n['id']));
      } elseif ($aksi === 'catatan') {
        q('UPDATE penilaian SET catatan_pengguna=? WHERE id=?', array($teks, $n['id']));
        q('INSERT INTO riwayat_catatan (penilaian_id,pelaku,aksi,isi) VALUES (?,?,?,?)', array($n['id'], 'pengguna', $teks === null ? 'dihapus' : ($n['catatan_pengguna'] ? 'diubah' : 'ditambah'), $teks !== null ? $teks : '(dihapus)'));
      } elseif ($aksi === 'admin') {
        q('UPDATE penilaian SET catatan_admin=? WHERE id=?', array($teks, $n['id']));
        q('INSERT INTO riwayat_catatan (penilaian_id,pelaku,aksi,isi) VALUES (?,?,?,?)', array($n['id'], 'admin', 'dijawab', $teks !== null ? $teks : '(dihapus)'));
      } elseif ($aksi === 'link') {
        q('UPDATE penilaian SET link_dokumen=? WHERE id=?', array($teks, $n['id']));
      } elseif ($aksi === 'verifikasi') {
        q("UPDATE penilaian SET status='terverifikasi', verified_by=?, verified_at=NOW() WHERE id=?", array($uid, $n['id']));
      } else {
        q("UPDATE penilaian SET status='belum', catatan_admin=?, verified_by=NULL, verified_at=NULL WHERE id=?", array($nilai, $n['id']));
        q('INSERT INTO riwayat_catatan (penilaian_id,pelaku,aksi,isi) VALUES (?,?,?,?)', array($n['id'], 'admin', 'dijawab', "Ditolak: $nilai"));
      }
      if ($uid) q('INSERT INTO audit_log (user_id,aksi,detail,ip) VALUES (?,?,?,?)', array($uid, $aksi, "sub $subId, periode $per", $ip));
      $db->commit();
      out();
    }
  }

  if ($r[0] === 'periode' && $method === 'POST') {
    admin();
    if (!empty($in['aktif'])) {
      q('UPDATE periode SET is_aktif = (id=?)', array((int)$in['aktif']));
    } else {
      $t = (int)ambil($in, 'tahun', 0);
      $s = (int)ambil($in, 'semester', 0);
      if ($t < 2020 || $t > 2100 || !in_array($s, array(1, 2), true)) fail(400, 'Tahun atau periode tidak valid');
      q('INSERT IGNORE INTO periode (tahun,semester) VALUES (?,?)', array($t, $s));
    }
    out();
  }
  if ($r[0] === 'password' && $method === 'POST') {
    if (!$uid) fail(401, 'Silakan login');
    q('UPDATE users SET password_hash=?, wajib_ganti_password=0 WHERE id=?', array(hashBaru(ambil($in, 'password', '')), $uid));
    $_SESSION['wajib'] = false;
    out();
  }
  if ($r[0] === 'users') {
    admin();
    if ($method === 'POST') {
      $u = trim((string)ambil($in, 'username', ''));
      if (!preg_match('/^\w{3,50}$/', $u)) fail(400, 'Username 3-50 huruf/angka');
      if (row('SELECT id FROM users WHERE username=?', array($u))) fail(409, 'Username sudah dipakai');
      q('INSERT INTO users (username,password_hash,nama) VALUES (?,?,?)', array($u, hashBaru(ambil($in, 'password', '')), $u));
    } elseif ($method === 'DELETE') {
      $id = (int)ambil($r, 1, 0);
      if (row('SELECT id FROM users WHERE id=? AND is_utama=0', array($id))) {
        q('UPDATE audit_log SET user_id=NULL WHERE user_id=?', array($id));
        q('UPDATE penilaian SET verified_by=NULL WHERE verified_by=?', array($id));
        q('DELETE FROM sesi_online WHERE user_id=?', array($id));
        q('DELETE FROM users WHERE id=?', array($id));
      }
    }
    out();
  }
  fail(404, 'Tidak ditemukan');
} catch (Throwable $e) {
  lke_handle_error($e);
} catch (Exception $e) {
  lke_handle_error($e);
}