<?php
// Helper & polyfill lintas versi PHP (PHP 5.3+ sampai PHP 8.4+)
// Pada PHP 5.5+/5.6+/7.x/8.x, fungsi bawaan PHP dipakai otomatis.

if (!function_exists('ambil')) {
  function ambil($a, $k, $d) {
    return (is_array($a) && array_key_exists($k, $a)) ? $a[$k] : $d;
  }
}

if (!function_exists('hash_equals')) {
  function hash_equals($known_string, $user_string) {
    $known = (string)$known_string;
    $user = (string)$user_string;
    $lenKnown = strlen($known);
    $lenUser = strlen($user);
    if ($lenKnown !== $lenUser) return false;
    $diff = 0;
    for ($i = 0; $i < $lenKnown; $i++) {
      $diff |= ord($known[$i]) ^ ord($user[$i]);
    }
    return $diff === 0;
  }
}

if (!function_exists('password_hash')) {
  if (!defined('PASSWORD_BCRYPT')) define('PASSWORD_BCRYPT', 1);
  if (!defined('PASSWORD_DEFAULT')) define('PASSWORD_DEFAULT', PASSWORD_BCRYPT);
  function password_hash($password, $algo, $options = array()) {
    $password = (string)$password;
    $cost = (is_array($options) && isset($options['cost'])) ? (int)$options['cost'] : 10;
    if ($cost < 4) $cost = 4;
    if ($cost > 31) $cost = 31;
    $costStr = str_pad((string)$cost, 2, '0', STR_PAD_LEFT);
    $acak = function_exists('openssl_random_pseudo_bytes')
      ? openssl_random_pseudo_bytes(16)
      : sha1(uniqid(mt_rand(), true) . microtime(true), true);
    $salt = substr(strtr(base64_encode($acak), '+', '.'), 0, 22);
    $prefix = version_compare(PHP_VERSION, '5.3.7', '>=') ? '$2y$' : '$2a$';
    return crypt($password, $prefix . $costStr . '$' . $salt);
  }
}

if (!function_exists('password_verify')) {
  function password_verify($password, $hash) {
    $hash = (string)$hash;
    if ($hash === '') return false;
    $ret = crypt((string)$password, $hash);
    if (!is_string($ret) || strlen($ret) !== strlen($hash) || strlen($ret) <= 13) return false;
    return hash_equals($hash, $ret);
  }
}

if (!function_exists('normalisasi_ip')) {
  function normalisasi_ip($ip) {
    $ip = trim((string)$ip);
    if ($ip === '') return '';
    // Hapus zone ID IPv6 link-local (mis. fe80::1%eth0)
    $pos = strpos($ip, '%');
    if ($pos !== false) $ip = substr($ip, 0, $pos);
    // Ubah IPv4-mapped IPv6 (::ffff:192.168.1.5 / 0:0:0:0:0:ffff:192.168.1.5) menjadi IPv4 biasa
    if (preg_match('/^(?:0+:){5}ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) || preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
      return $m[1];
    }
    return $ip;
  }
}

if (!function_exists('is_private_or_local_ip')) {
  function is_private_or_local_ip($ip) {
    $ip = normalisasi_ip($ip);
    if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') return true;
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) return false;
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
      $long = ip2long($ip);
      if ($long !== false) {
        // CGNAT RFC 6598 (100.64.0.0/10, dipakai Tailscale / ZeroTier / VPN LAN)
        $u = (float)sprintf('%u', $long);
        $cgnatStart = (float)sprintf('%u', ip2long('100.64.0.0'));
        $cgnatEnd = (float)sprintf('%u', ip2long('100.127.255.255'));
        if ($u >= $cgnatStart && $u <= $cgnatEnd) return true;
      }
      return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
    // IPv6 eksplisit untuk kompatibilitas PHP lama (5.3/5.4/5.6)
    $low = strtolower($ip);
    if (preg_match('/^(?:fc|fd)[0-9a-f]{2}:/', $low)) return true; // ULA fc00::/7
    if (preg_match('/^fe[89ab][0-9a-f]?:/', $low)) return true;    // Link-local fe80::/10
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
  }
}

if (!function_exists('client_ip')) {
  function client_ip() {
    $remote = normalisasi_ip(ambil($_SERVER, 'REMOTE_ADDR', ''));
    // Hanya percaya X-Forwarded-For jika request datang dari loopback/proxy lokal/LAN
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) && ($remote === '' || is_private_or_local_ip($remote))) {
      $parts = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
      $fwd = normalisasi_ip($parts[0]);
      if ($fwd !== '' && filter_var($fwd, FILTER_VALIDATE_IP) !== false) return $fwd;
    }
    return $remote;
  }
}

if (!function_exists('lokal')) {
  function lokal() {
    // Izinkan detail error di localhost & jaringan LAN privat (192.168/10/172.16-31/100.64-127/IPv6 lokal)
    // Ubah ke false jika ingin menyembunyikan detail di seluruh LAN.
    return is_private_or_local_ip(client_ip());
  }
}

if (!function_exists('set_status_http')) {
  function set_status_http($code) {
    $code = (int)$code;
    if (headers_sent()) return;
    if (function_exists('http_response_code')) {
      http_response_code($code);
    } else {
      header('HTTP/1.1 ' . $code, true, $code);
    }
  }
}

if (!function_exists('utf8_aman')) {
  function utf8_aman($data) {
    if (is_array($data)) {
      $out = array();
      foreach ($data as $k => $v) $out[$k] = utf8_aman($v);
      return $out;
    }
    if (is_string($data)) {
      if (function_exists('mb_convert_encoding')) return mb_convert_encoding($data, 'UTF-8', 'UTF-8');
      if (function_exists('iconv')) {
        $conv = @iconv('UTF-8', 'UTF-8//IGNORE', $data);
        if ($conv !== false) return $conv;
      }
      return preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $data);
    }
    return $data;
  }
}

if (!function_exists('json_aman')) {
  function json_aman($data) {
    $flags = 0;
    if (defined('JSON_UNESCAPED_UNICODE')) $flags |= JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    $json = json_encode($data, $flags);
    $gagal = ($json === false) || (function_exists('json_last_error') && json_last_error() !== JSON_ERROR_NONE);
    if ($gagal) {
      $fallbackFlags = defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0;
      $json = json_encode(utf8_aman($data), $fallbackFlags);
      $gagal = ($json === false) || (function_exists('json_last_error') && json_last_error() !== JSON_ERROR_NONE);
      if ($gagal) {
        $msg = function_exists('json_last_error_msg') ? json_last_error_msg() : 'error encoding';
        error_log('[LKE_AMPUH] json_encode gagal: ' . $msg);
        return '{"error":"Kesalahan server"}';
      }
    }
    return $json;
  }
}