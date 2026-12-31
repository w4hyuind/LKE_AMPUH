<?php
// Pembungkus lintas versi PHP (PHP 5.3+ sampai PHP 8.4+):
// semua error PHP dikirim sebagai JSON yang bisa dibaca
ini_set('display_errors', '0');
ini_set('default_charset', 'UTF-8');
if (ob_get_level() === 0) {
  ob_start();
}

function lke_json_error_payload($pesan) {
  if (function_exists('json_aman')) {
    return json_aman(array('error' => $pesan));
  }
  $flags = defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0;
  $encoded = json_encode(array('error' => $pesan), $flags);
  return $encoded !== false ? $encoded : '{"error":"Kesalahan server"}';
}

function lapor($pesan) {
  error_log('[LKE_AMPUH] ' . $pesan);
  while (ob_get_level() > 0) {
    if (!@ob_end_clean()) break;
  }
  if (!headers_sent()) {
    if (function_exists('set_status_http')) {
      set_status_http(500);
    } elseif (function_exists('http_response_code')) {
      http_response_code(500);
    } else {
      header('HTTP/1.1 500 Internal Server Error', true, 500);
    }
    header('Content-Type: application/json; charset=utf-8');
  }
  $bisaDetail = function_exists('lokal')
    ? lokal()
    : (isset($_SERVER['REMOTE_ADDR']) && in_array($_SERVER['REMOTE_ADDR'], array('127.0.0.1', '::1'), true));
  echo lke_json_error_payload($bisaDetail ? $pesan : 'Kesalahan server');
  exit;
}

function lke_shutdown_handler() {
  $e = error_get_last();
  if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR, E_RECOVERABLE_ERROR, E_USER_ERROR), true)) {
    lapor($e['message'] . ' (' . basename($e['file']) . ' baris ' . $e['line'] . ', PHP ' . PHP_VERSION . ')');
  }
}

register_shutdown_function('lke_shutdown_handler');

$baseDir = dirname(__FILE__);
require_once $baseDir . '/compat.php';

try {
  require $baseDir . '/app.php';
} catch (Throwable $e) {
  lapor($e->getMessage() . ' (' . basename($e->getFile()) . ' baris ' . $e->getLine() . ', PHP ' . PHP_VERSION . ')');
} catch (Exception $e) {
  lapor($e->getMessage() . ' (' . basename($e->getFile()) . ' baris ' . $e->getLine() . ', PHP ' . PHP_VERSION . ')');
}
```[cite: 2, 4]

---

### 2. `app.php` (bersihkan output buffer di `out()` & `fail()`)
Ganti bagian `out()` dan `fail()` di `app.php` dengan ini:
```php
function out($data = null) {
  while (ob_get_level() > 0) {
    if (!@ob_end_clean()) break;
  }
  if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
  }
  echo json_aman($data !== null ? $data : new stdClass());
  exit;
}

function fail($code, $msg) {
  while (ob_get_level() > 0) {
    if (!@ob_end_clean()) break;
  }
  set_status_http($code);
  out(array('error' => $msg));
}
```[cite: 3, 4]

---

### 3. `index.html` (perbaiki `api()` agar tidak memunculkan potongan kode di alert)
Ganti fungsi `api()` di `index.html` dengan ini:
```javascript
async function api(url,body,method){
  const r=await fetch('api.php?r='+url.replace('?','&'),{
    method:method||(body?'POST':'GET'),
    credentials:'same-origin',
    headers:{'content-type':'application/json','x-kode':getKode()},
    body:body?JSON.stringify(body):undefined
  });
  const t=await r.text();let j;
  try{j=JSON.parse(t)}catch(e){
    const clean=t.replace(/<script[\s\S]*?<\/script>/gi,'').replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim();
    throw Error('Respons server bukan JSON valid (HTTP '+r.status+'): '+(clean.slice(0,220)||'Kosong'));
  }
  if(j.error==='KODE'){const k=prompt('Kode akses pegawai:');if(k){setKode(k);return api(url,body,method)}}
  if(!r.ok)throw Error(j.error||('Kesalahan server (HTTP '+r.status+')'));return j;
}
```[cite: 1, 6]

---

### Langkah cek cepat jika masih muncul
* Buka **DevTools -> Network -> klik request `api.php`** lalu cek tab **Response** (bukan hanya alert) untuk melihat baris/pesan asli dari PHP atau MySQL.
* Jika di-host di GitHub Pages (`w4hyuind.github.io`), ingat GitHub Pages **tidak mengeksekusi PHP**—backend `api.php` harus mengarah ke server PHP/MySQL yang aktif (atau pastikan `config.php` tidak memiliki BOM/spasi di awal).[cite: 1, 3, 5, 6]
