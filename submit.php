<?php
/*
 * Years Left (yearsleft.sthyr.in) — receives feedback and email sign-ups.
 * Saves them to CSV files in domains/sthyr.in/yearsleft-data (outside the website) and
 * emails a copy to the address below. Download the CSVs from Hostinger's File Manager.
 */
$NOTIFY_TO   = 'abhishek@sthyr.in';      // where notifications go ('' to switch off)
$NOTIFY_FROM = 'noreply@sthyr.in';       // must be an address on sthyr.in
$SALT        = 'yl-change-this-text-once'; // used only to anonymise IPs for rate limiting

date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }
function clean($s, $max) {
    $s = is_string($s) ? $s : '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    $s = trim(mb_substr($s, 0, $max));
    if ($s !== '' && strpos('=+-@', $s[0]) !== false) $s = "'" . $s; // stop spreadsheet formula injection
    return $s;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false, 'error' => 'Method not allowed']);
$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 10000) out(400, ['ok' => false, 'error' => 'Request too large']);
$d = json_decode($raw, true);
if (!is_array($d)) out(400, ['ok' => false, 'error' => 'Bad request']);
if (!empty($d['website'])) out(200, ['ok' => true]); // honeypot: silently ignore bots

// Keep data outside the website folders (domains/sthyr.in/yearsleft-data), so Git deploys
// never touch it and it can never be opened from the web. Falls back to ./data if needed.
$dir = dirname(__DIR__, 2) . '/yearsleft-data';
if (!is_dir($dir) && !@mkdir($dir, 0750, true)) $dir = __DIR__ . '/data';
if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
    @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    @file_put_contents($dir . '/index.html', '');
}
if (!is_writable($dir)) out(500, ['ok' => false, 'error' => 'Storage not available. Please try later.']);

// light rate limit per visitor and per form. The site sits behind Hostinger's CDN,
// so use the visitor's real address from the forwarding headers, not the CDN's.
$ip = '';
foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $h) {
    if (!empty($_SERVER[$h])) { $ip = trim(explode(',', $_SERVER[$h])[0]); break; }
}
$type = $d['type'] ?? '';
$ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200);
$rl = $dir . '/rl_' . substr(hash('sha256', $ip . '|' . $ua . '|' . $type . $SALT), 0, 16);
if (file_exists($rl) && time() - filemtime($rl) < 5) out(429, ['ok' => false, 'error' => 'Please wait a few seconds and try again.']);
function mark($rl) { @touch($rl); }   // only counted after a successful save

$when = date('Y-m-d H:i:s');

if ($type === 'feedback') {
    $rating  = (int)($d['rating'] ?? 0);
    if ($rating < 0 || $rating > 5) $rating = 0;
    $comment = clean($d['comment'] ?? '', 2000);
    $result  = clean($d['result'] ?? '', 200);
    if ($rating === 0 && $comment === '') out(400, ['ok' => false, 'error' => 'Add a rating or a few words first.']);
    $file = $dir . '/feedback.csv';
    $new = !file_exists($file);
    $fh = fopen($file, 'a');
    if (!$fh) out(500, ['ok' => false, 'error' => 'Could not save. Please try later.']);
    flock($fh, LOCK_EX);
    if ($new) fputcsv($fh, ['time', 'rating', 'feedback', 'result_summary']);
    fputcsv($fh, [$when, $rating ?: '', $comment, $result]);
    flock($fh, LOCK_UN); fclose($fh);
    mark($rl);
    if ($NOTIFY_TO) {
        $body = "New Years Left feedback\n\nRating: " . ($rating ?: 'none') . "/5\nFeedback: " . ($comment ?: '-') . "\nResult: " . ($result ?: 'not attached') . "\nTime: $when\n";
        @mail($NOTIFY_TO, 'Years Left: new feedback' . ($rating ? " ($rating/5)" : ''), $body, "From: Years Left <$NOTIFY_FROM>\r\nContent-Type: text/plain; charset=utf-8");
    }
    out(200, ['ok' => true]);
}

if ($type === 'subscribe') {
    $email = trim((string)($d['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 200) out(400, ['ok' => false, 'error' => 'Please enter a valid email address.']);
    if (empty($d['consent'])) out(400, ['ok' => false, 'error' => 'Please tick the consent box.']);
    $name = clean($d['name'] ?? '', 80);
    $file = $dir . '/subscribers.csv';
    $existing = file_exists($file) ? file_get_contents($file) : '';
    if (stripos($existing, ',' . $email . ',') !== false || stripos($existing, ',"' . $email . '",') !== false) out(200, ['ok' => true]);
    $new = !file_exists($file);
    $fh = fopen($file, 'a');
    if (!$fh) out(500, ['ok' => false, 'error' => 'Could not save. Please try later.']);
    flock($fh, LOCK_EX);
    if ($new) fputcsv($fh, ['time', 'email', 'first_name', 'consent']);
    fputcsv($fh, [$when, $email, $name, 'yes - new STHYR tools']);
    flock($fh, LOCK_UN); fclose($fh);
    mark($rl);
    if ($NOTIFY_TO) {
        @mail($NOTIFY_TO, 'Years Left: new sign-up', "New sign-up for STHYR tools\n\nEmail: $email\nName: " . ($name ?: '-') . "\nTime: $when\n", "From: Years Left <$NOTIFY_FROM>\r\nContent-Type: text/plain; charset=utf-8");
    }
    out(200, ['ok' => true]);
}

out(400, ['ok' => false, 'error' => 'Unknown request']);
