<?php
/**
 * Mercy Flow — contact form receiver
 * ------------------------------------------------------------------
 * Designed to run on the existing 20i hosting (PHP 8), reached from the
 * GitHub Pages site at https://forms.mercy-flow.com/api/contact.php
 *
 * It does four things:
 *   1. Validates the submission (server-side, never trusting the browser).
 *   2. Drops obvious spam (honeypot, time trap, per-IP rate limit).
 *   3. Appends the submission to a JSON-lines file you own (data store).
 *   4. Emails a notification via your Stackmail mailbox (or PHP mail()).
 *
 * It answers both a normal <form> post (returns a thank-you page, so the
 * form still works with JavaScript disabled) and an AJAX post (returns JSON).
 */

declare(strict_types=1);

// ------------------------------------------------------------------
// Configuration — edit these, nothing else needs changing
// ------------------------------------------------------------------
const NOTIFY_TO      = 'hello@mercy-flow.com';   // where enquiries land
const NOTIFY_FROM    = 'hello@mercy-flow.com';   // the authenticated mailbox (keep the two the same)
const SITE_ORIGIN    = 'https://mercy-flow.com'; // only this site may post to us
const STORE_DIR      = __DIR__ . '/../data';     // submissions live here, outside the web root if possible
const RATE_LIMIT     = 5;                        // max submissions per IP per hour
const RATE_WINDOW    = 3600;

// Mail transport: 'smtp' (recommended, uses your 20i mailbox) or 'mail'
const MAIL_TRANSPORT = 'smtp';
const SMTP_HOST      = 'smtp.stackmail.com';
const SMTP_PORT      = 587;                      // 587 = STARTTLS, 465 = implicit TLS
const SMTP_USER      = 'hello@mercy-flow.com';   // the mailbox used to send
const SMTP_PASS      = 'SET_ME_IN_CONFIG';       // put the real password here for the live copy only — never commit it

// ------------------------------------------------------------------
// Small helpers
// ------------------------------------------------------------------
// Environment overrides let the same file run on staging or in a local test
// without editing the constants above.
$smtp = [
    'host' => getenv('MF_SMTP_HOST') ?: SMTP_HOST,
    'port' => (int)(getenv('MF_SMTP_PORT') ?: SMTP_PORT),
    'user' => getenv('MF_SMTP_USER') ?: SMTP_USER,
    'pass' => getenv('MF_SMTP_PASS') ?: SMTP_PASS,
];

function wants_json(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return str_contains($accept, 'application/json');
}

function respond(int $code, string $message, array $extra = []): never
{
    http_response_code($code);
    if (wants_json()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $code < 400, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        $safe  = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $title = $code < 400 ? 'Thank you' : 'Please check your message';
        $list  = '';
        if (!empty($extra['errors'])) {
            $list = '<ul>';
            foreach ($extra['errors'] as $error) {
                $list .= '<li>' . htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $list .= '</ul>';
            $list .= '<p><a href="' . SITE_ORIGIN . '/contact.html">Go back to the form</a></p>';
        }
        echo "<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\">"
           . "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">"
           . "<title>{$title} — Mercy Flow</title>"
           . "<style>body{font-family:system-ui,Arial,sans-serif;max-width:34rem;margin:4rem auto;padding:0 1.25rem;line-height:1.6;color:#111827}"
           . "a{color:#0f7680}li{margin-bottom:.4rem}</style></head><body>"
           . "<h1>{$title}</h1><p>{$safe}</p>{$list}"
           . "<p>If it is urgent, email us at <a href=\"mailto:" . NOTIFY_TO . "\">" . NOTIFY_TO . "</a>.</p>"
           . "<p><a href=\"" . SITE_ORIGIN . "/\">Return to Mercy Flow</a></p></body></html>";
    }
    exit;
}

function clean(string $key, int $max = 5000): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    return mb_substr($value, 0, $max);
}

/** Keep only the reasons the site actually offers. */
function valid_reason(string $reason): string
{
    $allowed = ['general', 'prayer', 'testimony', 'bible', 'events', 'prayerwarriors'];
    return in_array($reason, $allowed, true) ? $reason : 'general';
}

function rate_limit_exceeded(string $ip): bool
{
    if (!is_dir(STORE_DIR)) {
        @mkdir(STORE_DIR, 0750, true);
    }
    $file = STORE_DIR . '/rate.json';
    $now  = time();
    $data = [];
    if (is_file($file)) {
        $data = json_decode((string)file_get_contents($file), true) ?: [];
    }
    // drop stale entries
    foreach ($data as $key => $times) {
        $data[$key] = array_values(array_filter((array)$times, fn($t) => $t > $now - RATE_WINDOW));
        if (!$data[$key]) {
            unset($data[$key]);
        }
    }
    $data[$ip][] = $now;
    @file_put_contents($file, json_encode($data), LOCK_EX);
    return count($data[$ip]) > RATE_LIMIT;
}

// ------------------------------------------------------------------
// CORS — the site lives on GitHub Pages, this handler on 20i
// ------------------------------------------------------------------
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$originAllowed = ($origin === SITE_ORIGIN);
if ($originAllowed) {
    header('Access-Control-Allow-Origin: ' . SITE_ORIGIN);
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    if ($originAllowed) {
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept');
        header('Access-Control-Max-Age: 86400');
    }
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, 'Please submit the form from the Mercy Flow website.');
}

// ------------------------------------------------------------------
// Spam checks
// ------------------------------------------------------------------
// 1. Honeypot: a real person never fills the hidden "website" field.
if (clean('website') !== '') {
    respond(200, 'Thank you — your message has been received.'); // pretend success, drop quietly
}
// 2. Time trap: a genuine person takes more than three seconds to fill a form.
$elapsed = (int)($_POST['elapsed'] ?? 0);
if ($elapsed > 0 && $elapsed < 3) {
    respond(200, 'Thank you — your message has been received.');
}
// 3. Rate limit per IP.
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (rate_limit_exceeded($ip)) {
    respond(429, 'You have sent several messages already. Please email us directly if it is urgent.');
}

// ------------------------------------------------------------------
// Validation
// ------------------------------------------------------------------
$reason = valid_reason(clean('reason', 40));
$name   = clean('name', 120);
$email  = clean('email', 200);
$errors = [];

if (mb_strlen($name) < 2) {
    $errors['name'] = 'Please tell us your name.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter an email address we can reply to.';
}
if (clean('consent') === '') {
    $errors['consent'] = 'Please confirm we may store your message so we can reply.';
}

switch ($reason) {
    case 'prayer':
        $body = clean('prayer');
        if (mb_strlen($body) < 5) {
            $errors['prayer'] = 'Please tell us how we can pray.';
        }
        break;
    case 'testimony':
        $body = clean('testimony');
        if (mb_strlen($body) < 10) {
            $errors['testimony'] = 'Please tell us a little of what God has done.';
        }
        break;
    case 'bible':
        $body = clean('message');
        $address = clean('address', 600);
        $postcode = clean('postcode', 20);
        if (mb_strlen($address) < 10) {
            $errors['address'] = 'Please give a postal address we can send the Bible to.';
        }
        if ($postcode === '') {
            $errors['postcode'] = 'Please give your postcode.';
        }
        break;
    default:
        $body = clean('message');
        if (mb_strlen($body) < 5) {
            $errors['message'] = 'Please tell us how we can help.';
        }
}

if ($errors) {
    respond(422, 'Please check the highlighted fields.', ['errors' => $errors]);
}

// ------------------------------------------------------------------
// Record the submission
// ------------------------------------------------------------------
$entry = [
    'time'     => gmdate('c'),
    'reason'   => $reason,
    'name'     => $name,
    'email'    => $email,
    'body'     => $body,
    'address'  => $address ?? '',
    'postcode' => $postcode ?? '',
    'private'  => clean('private_prayer') !== '',
    'share'    => clean('share_testimony') !== '',
    'source'   => clean('source', 300),
    'ip'       => $ip,
];

if (!is_dir(STORE_DIR)) {
    @mkdir(STORE_DIR, 0750, true);
}
if (!is_file(STORE_DIR . '/.htaccess')) {
    @file_put_contents(STORE_DIR . '/.htaccess', "Require all denied\n");
}
$stored = @file_put_contents(
    STORE_DIR . '/submissions-' . gmdate('Y-m') . '.jsonl',
    json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
    FILE_APPEND | LOCK_EX
) !== false;

// ------------------------------------------------------------------
// Notify by email
// ------------------------------------------------------------------
function smtp_send(array $cfg, string $to, string $subject, string $text, string $replyTo): bool
{
    $host = $cfg['host'] . ':' . $cfg['port'];
    $ctx  = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp   = @stream_socket_client($host, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return false;
    }
    stream_set_timeout($fp, 15);
    $useTls = in_array($cfg['port'], [587, 465], true);

    // Strictly one write per command and one read per reply, so the
    // conversation cannot drift out of step.
    $write = function (string $line) use ($fp): void {
        fwrite($fp, $line . "\r\n");
    };
    $read = function () use ($fp): string {
        $line = fgets($fp, 4096);
        return $line === false ? '' : $line;
    };
    $expect = function (array $codes) use ($read): bool {
        $line = $read();
        return $line !== '' && in_array((int)substr($line, 0, 3), $codes, true);
    };
    /** Read a multi-line reply (203-… 203 …) to its final line. */
    $readMulti = function () use ($read): string {
        $out = '';
        while (($line = $read()) !== '') {
            $out .= $line;
            if (!isset($line[3]) || $line[3] !== '-') {
                break;
            }
        }
        return $out;
    };

    if (!$expect([220])) { fclose($fp); return false; }
    $write('EHLO mercy-flow.com');
    $readMulti();

    if ($useTls) {
        $write('STARTTLS');
        if (!$expect([220])) { fclose($fp); return false; }
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return false;
        }
        $write('EHLO mercy-flow.com');
        $readMulti();
    }

    $write('AUTH LOGIN');
    if (!$expect([334])) { fclose($fp); return false; }
    $write(base64_encode($cfg['user']));
    if (!$expect([334])) { fclose($fp); return false; }
    $write(base64_encode($cfg['pass']));
    if (!$expect([235])) { fclose($fp); return false; }

    $write('MAIL FROM:<' . NOTIFY_FROM . '>');
    if (!$expect([250])) { fclose($fp); return false; }
    $write('RCPT TO:<' . $to . '>');
    if (!$expect([250, 251])) { fclose($fp); return false; }
    $write('DATA');
    if (!$expect([354])) { fclose($fp); return false; }

    $headers = [
        'From: Mercy Flow website <' . NOTIFY_FROM . '>',
        'To: <' . $to . '>',
        'Reply-To: ' . $replyTo,
        'Subject: ' . $subject,
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@mercy-flow.com>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $data = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $text) . "\r\n.";
    $write($data);
    $ok = $expect([250]);
    $write('QUIT');
    fclose($fp);
    return $ok;
}

$subjectMap = [
    'general'         => 'Website enquiry',
    'prayer'          => 'Prayer request',
    'testimony'       => 'Testimony shared',
    'bible'           => 'Free Bible request',
    'events'          => 'Events / partnership enquiry',
    'prayerwarriors'  => 'Prayer Warriors application',
];

$lines = [
    'Reason:  ' . $subjectMap[$reason],
    'Name:    ' . $name,
    'Email:   ' . $email,
];
if ($reason === 'bible') {
    $lines[] = 'Address: ' . str_replace("\n", ', ', $address);
    $lines[] = 'Postcode: ' . $postcode;
}
if ($reason === 'prayer') {
    $lines[] = 'Keep private to the prayer team: ' . ($entry['private'] ? 'yes' : 'no');
}
if ($reason === 'testimony') {
    $lines[] = 'May be shared publicly: ' . ($entry['share'] ? 'yes' : 'no');
}
$lines[] = '';
$lines[] = $body;
$lines[] = '';
$lines[] = '--';
$lines[] = 'Sent from ' . ($entry['source'] ?: 'mercy-flow.com/contact.html');
$lines[] = 'Stored: ' . ($stored ? 'yes' : 'NO — check the data directory permissions');

$mailSent = MAIL_TRANSPORT === 'smtp'
    ? smtp_send($smtp, NOTIFY_TO, '[Mercy Flow] ' . $subjectMap[$reason], implode("\n", $lines), $email)
    : @mail(NOTIFY_TO, '[Mercy Flow] ' . $subjectMap[$reason], implode("\n", $lines),
            'From: ' . NOTIFY_FROM . "\r\nReply-To: " . $email);

if (!$stored && !$mailSent) {
    respond(500, 'We could not record your message. Please email us at ' . NOTIFY_TO . '.');
}

respond(200, match ($reason) {
    'prayer'        => 'Thank you — your request has reached our prayer team. We will stand with you.',
    'testimony'     => 'Thank you for sharing what God has done. That is an encouragement to us.',
    'bible'         => 'Thank you — we will post a Bible to you as soon as we can.',
    'prayerwarriors'=> 'Thank you for offering to pray with us. We will be in touch.',
    'events'        => 'Thank you — we will reply with the details you asked for.',
    default         => 'Thank you for getting in touch. Someone from the team will reply soon.',
});
