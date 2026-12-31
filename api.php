<?php
// Pembungkus lintas versi PHP (PHP 5.3+ sampai PHP 8.4+):
// semua error PHP dikirim sebagai JSON yang bisa dibaca
ini_set('display_errors', '0');
ini_set('default_charset', 'UTF-8');
ob_start();

function lapor($pesan) {
  error_log('[LKE_AMPUH] ' . $pesan);
  while (ob_get_level() > 0 && @ob_end_clean()) {}
  if (function_exists('set_status_http')) {
    set_status_http(500);
  } elseif (!headers_sent()) {
    if (function_exists('http_response_code')) {
      http_response_code(500);
    } else {
      header('HTTP/1.1 500 Internal Server Error', true, 500);
    }
  }
  if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
  $bisaDetail = function_exists('lokal')
    ? lokal()
    : (isset($_SERVER['REMOTE_ADDR']) && in_array($_SERVER['REMOTE_ADDR'], array('127.0.0.1', '::1'), true));
  $payload = array('error' => $bisaDetail ? $pesan : 'Kesalahan server');
  echo function_exists('json_aman') ? json_aman($payload) : json_encode($payload);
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