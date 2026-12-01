<?php
declare(strict_types=1);

/**
 * Isolated HTTP test helpers for workflows_test.php.
 * Launches a disposable PHP 8.0 built-in server pinned to lagalag_test and test-only outbox/sessions.
 */

function wf_norm_path(string $path): string
{
    return str_replace('\\', '/', $path);
}

/**
 * Creates an isolated temporary sandbox root under sys_get_temp_dir() for server config,
 * logs, dedicated session.save_path, cookie jars, and test-only MAIL_OUTBOX.
 *
 * @return array{
 *   root:string,
 *   session_dir:string,
 *   outbox:string,
 *   prepend:string,
 *   stdout_log:string,
 *   stderr_log:string,
 *   php_error_log:string,
 *   files:array<int,string>
 * }
 */
function wf_create_sandbox(): array
{
    $sysTemp = realpath(sys_get_temp_dir());
    if ($sysTemp === false) {
        throw new RuntimeException('Cannot resolve sys_get_temp_dir().');
    }
    $root = $sysTemp . DIRECTORY_SEPARATOR . 'lagalag-wf-' . getmypid() . '-' . bin2hex(random_bytes(4));
    $sessionDir = $root . DIRECTORY_SEPARATOR . 'sessions';
    if (!mkdir($sessionDir, 0700, true) && !is_dir($sessionDir)) {
        throw new RuntimeException('Cannot create temp sandbox directory: ' . $root);
    }

    $outbox = $root . DIRECTORY_SEPARATOR . 'mail-outbox.log';
    $prepend = $root . DIRECTORY_SEPARATOR . 'auto_prepend.php';
    $stdoutLog = $root . DIRECTORY_SEPARATOR . 'server-stdout.log';
    $stderrLog = $root . DIRECTORY_SEPARATOR . 'server-stderr.log';
    $phpErrorLog = $root . DIRECTORY_SEPARATOR . 'php-errors.log';
    $router = $root . DIRECTORY_SEPARATOR . 'test-router.php';

    $prependCode = "<?php\n"
        . "declare(strict_types=1);\n"
        . "if (!defined('LAGALAG_DB')) {\n"
        . "    define('LAGALAG_DB', 'lagalag_test');\n"
        . "}\n"
        . "if (!defined('MAIL_OUTBOX')) {\n"
        . "    define('MAIL_OUTBOX', " . var_export(wf_norm_path($outbox), true) . ");\n"
        . "}\n"
        . "if (session_status() === PHP_SESSION_NONE) {\n"
        . "    ini_set('session.save_path', " . var_export(wf_norm_path($sessionDir), true) . ");\n"
        . "}\n";

    if (file_put_contents($prepend, $prependCode) === false) {
        throw new RuntimeException('Cannot write auto_prepend_file.');
    }
    touch($stdoutLog);
    touch($stderrLog);
    touch($phpErrorLog);

    return [
        'root' => $root,
        'session_dir' => $sessionDir,
        'outbox' => $outbox,
        'prepend' => $prepend,
        'stdout_log' => $stdoutLog,
        'stderr_log' => $stderrLog,
        'php_error_log' => $phpErrorLog,
        'router' => $router,
        'files' => [$outbox, $prepend, $stdoutLog, $stderrLog, $phpErrorLog, $router],
    ];
}

/** Tracks an owned temporary file inside $sandbox['root'] for cleanup. */
function wf_track_temp_file(array &$sandbox, string $path): string
{
    $sandbox['files'][] = $path;
    return $path;
}

/** Validates that a sandbox path resolves strictly inside sys_get_temp_dir()/lagalag-wf-*. */
function wf_is_valid_sandbox_root(string $root): bool
{
    $resolvedSys = realpath(sys_get_temp_dir());
    $resolvedRoot = realpath($root);
    if ($resolvedSys === false || $resolvedRoot === false || $resolvedRoot === $resolvedSys) {
        return false;
    }
    $prefix = rtrim($resolvedSys, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'lagalag-wf-';
    return strncmp($resolvedRoot, $prefix, strlen($prefix)) === 0;
}

/** Removes tracked temp files, session files, and the validated owned sandbox directory. */
function wf_cleanup_sandbox(array $sandbox): void
{
    if (!isset($sandbox['root']) || !is_dir($sandbox['root']) || !wf_is_valid_sandbox_root($sandbox['root'])) {
        return;
    }
    $resolvedRoot = realpath($sandbox['root']);
    if ($resolvedRoot === false) {
        return;
    }
    foreach ($sandbox['files'] ?? [] as $file) {
        $real = realpath($file);
        if ($real !== false && strncmp($real, $resolvedRoot . DIRECTORY_SEPARATOR, strlen($resolvedRoot) + 1) === 0 && is_file($real)) {
            @unlink($real);
        }
    }
    $sessionDir = $sandbox['session_dir'] ?? '';
    if ($sessionDir !== '' && is_dir($sessionDir)) {
        $resolvedSess = realpath($sessionDir);
        if ($resolvedSess !== false && $resolvedSess === $resolvedRoot . DIRECTORY_SEPARATOR . 'sessions') {
            foreach (glob($resolvedSess . DIRECTORY_SEPARATOR . 'sess_*') ?: [] as $sessFile) {
                if (is_file($sessFile)) {
                    @unlink($sessFile);
                }
            }
            @rmdir($resolvedSess);
        }
    }
    @rmdir($resolvedRoot);
}

/** Snapshots regular filenames currently in uploads/units and uploads/gallery so existing files are never touched. */
function wf_snapshot_uploads(string $projectRoot): array
{
    $snapshot = [];
    foreach (['units', 'gallery'] as $sub) {
        $dir = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $sub;
        $snapshot[$sub] = [];
        if (!is_dir($dir)) {
            continue;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (is_file($dir . DIRECTORY_SEPARATOR . $entry)) {
                $snapshot[$sub][$entry] = true;
            }
        }
    }
    return $snapshot;
}

/** Removes only explicitly tracked test uploads, preserving existing and concurrent user uploads. */
function wf_cleanup_uploads(string $projectRoot, array $trackedRelativePaths, array $baseline): void
{
    $pattern = '#^uploads/(units|gallery)/[a-f0-9]{32}\.(jpg|png|webp)$#';
    foreach ($trackedRelativePaths as $rel) {
        if (preg_match($pattern, $rel, $m) === 1) {
            $sub = $m[1];
            $base = basename($rel);
            if (!isset($baseline[$sub][$base])) {
                $abs = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
    }
}

/** Reserves and releases a free ephemeral loopback TCP port. */
function wf_pick_free_port(): int
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new RuntimeException("Failed to bind ephemeral loopback port: {$errno} {$errstr}");
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    if (!is_string($name) || !preg_match('/:(\d+)$/', $name, $m)) {
        throw new RuntimeException('Could not determine bound port.');
    }
    return (int) $m[1];
}

/**
 * Starts a disposable PHP 8.0 built-in server bound to 127.0.0.1 on a free port.
 *
 * @return array{proc:resource, port:int, base_url:string, sandbox:array}
 */
function wf_start_server(array $sandbox, string $projectRoot): array
{
    $router = $projectRoot . DIRECTORY_SEPARATOR . 'router.php';
    if (!is_file($router)) {
        throw new RuntimeException('router.php not found at ' . $router);
    }

    // Enforce isolation in the router too, before dispatching any application request.
    // This remains safe even if PHP ignores auto_prepend_file for a router request.
    $routerCode = "<?php\nrequire_once " . var_export($sandbox['prepend'], true) . ";\n"
        . "if (LAGALAG_DB !== 'lagalag_test' || MAIL_OUTBOX !== " . var_export(wf_norm_path($sandbox['outbox']), true) . ") { http_response_code(503); exit('Test isolation failed'); }\n"
        . "if (parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/__workflow_health') { header('Content-Type: application/json'); echo json_encode(['db' => LAGALAG_DB, 'outbox' => MAIL_OUTBOX, 'sessions' => ini_get('session.save_path')]); return true; }\n"
        . 'return require ' . var_export($router, true) . ";\n";
    if (file_put_contents($sandbox['router'], $routerCode) === false) {
        throw new RuntimeException('Cannot write isolated test router.');
    }

    $lastError = 'unknown error';
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $port = wf_pick_free_port();
        $cmd = [
            PHP_BINARY,
            '-d', 'auto_prepend_file=' . wf_norm_path($sandbox['prepend']),
            '-d', 'session.save_path=' . wf_norm_path($sandbox['session_dir']),
            '-d', 'display_errors=1',
            '-d', 'error_reporting=' . (string) E_ALL,
            '-d', 'log_errors=1',
            '-d', 'error_log=' . wf_norm_path($sandbox['php_error_log']),
            '-S', '127.0.0.1:' . $port,
            '-t', wf_norm_path($projectRoot),
            wf_norm_path($sandbox['router']),
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $sandbox['stdout_log'], 'a'],
            2 => ['file', $sandbox['stderr_log'], 'a'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes, $projectRoot);
        if (!is_resource($proc)) {
            $lastError = 'proc_open failed';
            continue;
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        $baseUrl = 'http://127.0.0.1:' . $port;
        $server = [
            'proc' => $proc,
            'port' => $port,
            'base_url' => $baseUrl,
            'sandbox' => $sandbox,
        ];

        if (wf_wait_for_server($server)) {
            return $server;
        }

        $lastError = wf_read_server_logs($sandbox);
        wf_stop_server($server);
    }

    throw new RuntimeException("Could not start PHP built-in test server: {$lastError}");
}

/** Bounded readiness polling against the disposable loopback server. */
function wf_wait_for_server(array $server): bool
{
    $url = $server['base_url'] . '/admin/login.php';
    for ($i = 0; $i < 80; $i++) {
        $status = proc_get_status($server['proc']);
        if (!$status['running']) {
            return false;
        }
        $ch = curl_init($url);
        try {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT_MS => 300,
                CURLOPT_TIMEOUT_MS => 1000,
                CURLOPT_NOBODY => false,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($body !== false && $code === 200) {
                return true;
            }
        } finally {
            curl_close($ch);
        }
        usleep(50000);
    }
    return false;
}

/** Reads captured server logs for diagnostic errors. */
function wf_read_server_logs(array $sandbox): string
{
    $parts = [];
    foreach (['stdout' => 'stdout_log', 'stderr' => 'stderr_log', 'php_errors' => 'php_error_log'] as $label => $key) {
        $path = $sandbox[$key] ?? '';
        if ($path !== '' && is_file($path)) {
            $txt = trim((string) file_get_contents($path));
            if ($txt !== '') {
                $parts[] = "[{$label}] {$txt}";
            }
        }
    }
    return $parts === [] ? '(no output)' : implode("\n", $parts);
}

/** Reliably terminates and closes the disposable PHP built-in server process. */
function wf_stop_server(?array $server): void
{
    if ($server === null || !isset($server['proc']) || !is_resource($server['proc'])) {
        return;
    }
    $proc = $server['proc'];
    $status = proc_get_status($proc);
    if ($status['running']) {
        @proc_terminate($proc);
        for ($i = 0; $i < 100; $i++) {
            usleep(20000);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                break;
            }
        }
    }
    @proc_close($proc);
}

/**
 * Creates an isolated HTTP client descriptor with its own cookie jar inside $sandbox.
 *
 * @return array{base_url:string, cookie_jar:string}
 */
function wf_http_client(array $server, array &$sandbox, string $name): array
{
    $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $name);
    $jar = wf_track_temp_file($sandbox, $sandbox['root'] . DIRECTORY_SEPARATOR . "cookie-{$safe}-" . bin2hex(random_bytes(3)) . '.txt');
    touch($jar);
    return [
        'base_url' => $server['base_url'],
        'cookie_jar' => $jar,
    ];
}

/**
 * Performs a single HTTP request without following redirects.
 *
 * @param array{base_url:string, cookie_jar:string} $client
 * @param array<string,mixed>|string|null $postFields
 * @return array{status:int, headers:array<string,string>, set_cookies:array<int,string>, raw_headers:string, location:?string, body:string}
 */
function wf_http_request(array $client, string $method, string $path, $postFields = null): array
{
    $cleanPath = explode('#', $path, 2)[0];
    if ($cleanPath === '' || $cleanPath[0] !== '/') {
        $cleanPath = '/' . ltrim($cleanPath, '/');
    }
    $url = $client['base_url'] . $cleanPath;

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('curl_init failed for ' . $url);
    }

    try {
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $client['cookie_jar'],
            CURLOPT_COOKIEFILE => $client['cookie_jar'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Expect:'],
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $postFields ?? '';
        } else {
            $opts[CURLOPT_HTTPGET] = true;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        if ($raw === false) {
            throw new RuntimeException('HTTP ' . $method . ' ' . $cleanPath . ' failed: ' . curl_error($ch));
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $rawHeaders = (string) substr($raw, 0, $headerSize);
        $body = (string) substr($raw, $headerSize);
    } finally {
        curl_close($ch);
    }

    $headers = [];
    $setCookies = [];
    foreach (preg_split('/\r\n|\n|\r/', $rawHeaders) ?: [] as $line) {
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $key = strtolower(trim(substr($line, 0, $pos)));
        $val = trim(substr($line, $pos + 1));
        if ($key === 'set-cookie') {
            $setCookies[] = $val;
        }
        $headers[$key] = $val;
    }

    return [
        'status' => $status,
        'headers' => $headers,
        'set_cookies' => $setCookies,
        'raw_headers' => $rawHeaders,
        'location' => $headers['location'] ?? null,
        'body' => $body,
    ];
}

function wf_http_get(array $client, string $path): array
{
    return wf_http_request($client, 'GET', $path);
}

/** Sends application/x-www-form-urlencoded POST. */
function wf_http_post(array $client, string $path, array $fields = []): array
{
    $clean = [];
    foreach ($fields as $k => $v) {
        $clean[(string) $k] = is_array($v) ? $v : (string) $v;
    }
    return wf_http_request($client, 'POST', $path, http_build_query($clean));
}

/** Sends multipart/form-data POST (for CURLFile uploads). */
function wf_http_post_multipart(array $client, string $path, array $fields): array
{
    $clean = [];
    foreach ($fields as $k => $v) {
        $clean[(string) $k] = ($v instanceof CURLFile) ? $v : (string) $v;
    }
    return wf_http_request($client, 'POST', $path, $clean);
}

/** Resolves a redirect Location header relative to the current request path (dropping #fragment). */
function wf_resolve_location(string $fromPath, ?string $location): string
{
    if ($location === null || $location === '') {
        throw new RuntimeException('Missing Location header from ' . $fromPath);
    }
    if (preg_match('#^https?://#i', $location) === 1) {
        throw new RuntimeException('Unexpected external/absolute redirect Location: ' . $location);
    }
    $noFrag = explode('#', $location, 2)[0];
    if ($noFrag !== '' && $noFrag[0] === '/') {
        return $noFrag;
    }
    $baseDir = str_replace('\\', '/', dirname(explode('?', explode('#', $fromPath, 2)[0], 2)[0]));
    if ($baseDir === '.' || $baseDir === '/') {
        $baseDir = '';
    }
    return rtrim($baseDir, '/') . '/' . ltrim($noFrag, '/');
}

/** Parses HTML into DOMXPath. */
function wf_xpath(string $html): DOMXPath
{
    if (trim($html) === '') {
        throw new RuntimeException('Cannot parse empty HTML body.');
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    return new DOMXPath($doc);
}

/** Extracts an <input name="..."> value via DOMXPath. */
function wf_input_value(string $html, string $name): string
{
    $xpath = wf_xpath($html);
    $nodes = $xpath->query('//input[@name="' . $name . '"]');
    if ($nodes === false || $nodes->length === 0) {
        throw new RuntimeException('Missing form input named "' . $name . '".');
    }
    $node = $nodes->item(0);
    if (!$node instanceof DOMElement) {
        throw new RuntimeException('Unexpected node type for input "' . $name . '".');
    }
    return $node->getAttribute('value');
}

/** Extracts a 64-hex-char CSRF token from HTML. */
function wf_csrf(string $html): string
{
    $token = wf_input_value($html, 'csrf');
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        throw new RuntimeException('Invalid CSRF token format in page.');
    }
    return $token;
}

/** Checks that an HTTP response body contains no unexpected PHP errors/warnings. */
function wf_assert_clean_response(array $res, string $label): void
{
    if ($res['status'] >= 500) {
        throw new RuntimeException("{$label} returned HTTP {$res['status']}.");
    }
    if (preg_match('/\b(?:Fatal error|Parse error|Warning|Notice):/', $res['body']) === 1) {
        throw new RuntimeException("{$label} output contained a PHP error/warning.");
    }
}

/**
 * Generates a small valid image file (png, jpg, or webp).
 * Uses GD when available, with valid minimal 1x1 binary payloads as fallback.
 */
function wf_create_test_image(array &$sandbox, string $format, string $prefix = 'img'): string
{
    $format = strtolower($format);
    $path = wf_track_temp_file(
        $sandbox,
        $sandbox['root'] . DIRECTORY_SEPARATOR . "{$prefix}-" . bin2hex(random_bytes(3)) . '.' . $format
    );

    $usedGd = false;
    if (extension_loaded('gd') && function_exists('imagecreatetruecolor')) {
        $im = imagecreatetruecolor(8, 8);
        if ($im !== false) {
            $color = imagecolorallocate($im, 16, 120, 80);
            imagefilledrectangle($im, 0, 0, 7, 7, $color);
            if ($format === 'png' && function_exists('imagepng')) {
                $usedGd = imagepng($im, $path);
            } elseif ($format === 'jpg' && function_exists('imagejpeg')) {
                $usedGd = imagejpeg($im, $path, 85);
            } elseif ($format === 'webp' && function_exists('imagewebp')) {
                $usedGd = imagewebp($im, $path, 85);
            }
            imagedestroy($im);
        }
    }

    if (!$usedGd) {
        $fixtures = [
            'png' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVQI12NgAAIAAAUAAeImBZsAAAAASUVORK5CYII=',
            'jpg' => '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            'webp' => 'UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=',
        ];
        if (!isset($fixtures[$format])) {
            throw new InvalidArgumentException('Unsupported test image format: ' . $format);
        }
        $bytes = base64_decode($fixtures[$format], true);
        if ($bytes === false || file_put_contents($path, $bytes) === false) {
            throw new RuntimeException('Failed writing image fixture: ' . $path);
        }
    }

    if (function_exists('detect_image_ext') && detect_image_ext($path) !== $format) {
        throw new RuntimeException("Generated image failed detect_image_ext() for {$format}.");
    }

    return $path;
}

/** Writes a disguised PHP payload with an image-looking filename for rejection testing. */
function wf_create_disguised_php(array &$sandbox, string $filename = 'disguised.jpg'): string
{
    $path = wf_track_temp_file(
        $sandbox,
        $sandbox['root'] . DIRECTORY_SEPARATOR . bin2hex(random_bytes(3)) . '-' . $filename
    );
    if (file_put_contents($path, "<?php echo 'not-an-image';\n") === false) {
        throw new RuntimeException('Failed writing disguised PHP fixture.');
    }
    return $path;
}

/** Parses UTF-8 BOM-prefixed CSV response body into an array of rows. */
function wf_parse_csv(string $body): array
{
    if (strncmp($body, "\xEF\xBB\xBF", 3) !== 0) {
        throw new RuntimeException('CSV response missing UTF-8 BOM.');
    }
    $csv = substr($body, 3);
    $stream = fopen('php://temp', 'r+');
    if ($stream === false) {
        throw new RuntimeException('Failed opening php://temp for CSV parsing.');
    }
    try {
        fwrite($stream, $csv);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = $row;
        }
        return $rows;
    } finally {
        fclose($stream);
    }
}

/** Reads bytes appended to the test outbox since $offset without printing sensitive contents. */
function wf_outbox_slice(string $outboxPath, int $offset): string
{
    if (!is_file($outboxPath)) {
        return '';
    }
    $all = (string) file_get_contents($outboxPath);
    return $offset >= strlen($all) ? '' : substr($all, $offset);
}

/** Returns current test outbox file byte length. */
function wf_outbox_size(string $outboxPath): int
{
    clearstatcache(true, $outboxPath);
    return is_file($outboxPath) ? (int) filesize($outboxPath) : 0;
}
