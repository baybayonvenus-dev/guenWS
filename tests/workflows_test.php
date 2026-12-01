<?php
declare(strict_types=1);

require __DIR__ . '/http_helpers.php';

$projectRoot = realpath(__DIR__ . '/..');
if ($projectRoot === false) {
    throw new RuntimeException('Cannot resolve project root.');
}

$sandbox = wf_create_sandbox();
define('MAIL_OUTBOX', $sandbox['outbox']);

require __DIR__ . '/db_bootstrap.php';

$baselineUploads = wf_snapshot_uploads($projectRoot);
$trackedUploads = [];
$server = null;
$cleanedUp = false;

$cleanup = static function () use (&$cleanedUp, &$server, $projectRoot, &$trackedUploads, $baselineUploads, $sandbox): void {
    if ($cleanedUp) {
        return;
    }
    $cleanedUp = true;
    wf_stop_server($server);
    $server = null;
    wf_cleanup_uploads($projectRoot, $trackedUploads, $baselineUploads);
    wf_cleanup_sandbox($sandbox);
};

register_shutdown_function($cleanup);

try {
    $server = wf_start_server($sandbox, $projectRoot);

    $trackUpload = static function (?string $relPath) use (&$trackedUploads): void {
        if ($relPath !== null && $relPath !== '') {
            $trackedUploads[] = $relPath;
        }
    };

    $resortToday = static fn(): string => (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $resortOffset = static fn(int $days): string => (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))
        ->modify(($days >= 0 ? '+' : '') . $days . ' days')
        ->format('Y-m-d');

    $adminUser = 'wf-admin@example.test';
    $adminPass = 'AdminPass!234';
    $adminDisplay = 'Workflow Admin';
    create_admin($adminUser, $adminPass, $adminDisplay);

    $adminClient = wf_http_client($server, $sandbox, 'admin');
    $guestClient = wf_http_client($server, $sandbox, 'guest1');
    $guest2Client = wf_http_client($server, $sandbox, 'guest2');
    $anonClient = wf_http_client($server, $sandbox, 'anon');

    $ensureAdminLoggedIn = static function () use ($adminClient, $adminUser, $adminPass): void {
        $probe = wf_http_get($adminClient, '/admin/dashboard.php');
        if ($probe['status'] === 200) {
            return;
        }
        $loginPage = wf_http_get($adminClient, '/admin/login.php');
        eq(200, $loginPage['status']);
        $csrf = wf_csrf($loginPage['body']);
        $post = wf_http_post($adminClient, '/admin/login.php', [
            'csrf' => $csrf,
            'username' => $adminUser,
            'password' => $adminPass,
        ]);
        eq(302, $post['status']);
        eq('dashboard.php', $post['location']);
    };

    $completeHttpBooking = static function (
        array $client,
        int $unitId,
        string $startDate,
        string $endDate,
        int $adults,
        int $kids,
        string $guestName,
        string $phone,
        string $notes = ''
    ): array {
        $step1 = wf_http_get($client, '/html/book.php?unit=' . $unitId);
        wf_assert_clean_response($step1, 'GET book step 1');
        eq(200, $step1['status']);
        $csrf1 = wf_csrf($step1['body']);

        $choose = wf_http_post($client, '/html/book.php', [
            'csrf' => $csrf1,
            'action' => 'choose',
            'unit_id' => (string) $unitId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'adults' => (string) $adults,
            'kids' => (string) $kids,
        ]);
        wf_assert_clean_response($choose, 'POST book choose');
        eq(302, $choose['status']);
        eq('book.php?step=2', $choose['location']);

        $step2 = wf_http_get($client, '/html/book.php?step=2');
        wf_assert_clean_response($step2, 'GET book step 2');
        eq(200, $step2['status']);
        $csrf2 = wf_csrf($step2['body']);

        $details = wf_http_post($client, '/html/book.php', [
            'csrf' => $csrf2,
            'action' => 'details',
            'guest_name' => $guestName,
            'phone' => $phone,
            'notes' => $notes,
        ]);
        wf_assert_clean_response($details, 'POST book details');
        eq(302, $details['status']);
        eq('book.php?step=3', $details['location']);

        $step3 = wf_http_get($client, '/html/book.php?step=3');
        wf_assert_clean_response($step3, 'GET book step 3');
        eq(200, $step3['status']);
        $csrf3 = wf_csrf($step3['body']);
        $draftSig = wf_input_value($step3['body'], 'draft_sig');
        eq(1, preg_match('/^[a-f0-9]{64}$/', $draftSig));

        $submit = wf_http_post($client, '/html/book.php', [
            'csrf' => $csrf3,
            'action' => 'submit',
            'draft_sig' => $draftSig,
        ]);
        wf_assert_clean_response($submit, 'POST book submit');
        eq(302, $submit['status']);
        $matched = preg_match('/^status\.php\?token=([a-f0-9]{32})&new=1$/', (string) $submit['location'], $m);
        eq(1, $matched);

        return [
            'token' => $m[1],
            'step1_html' => $step1['body'],
            'step3_html' => $step3['body'],
            'csrf3' => $csrf3,
            'draft_sig' => $draftSig,
            'location' => (string) $submit['location'],
        ];
    };

    // ------------------------------------------------------------------
    // Isolation assertions
    // ------------------------------------------------------------------
    test('parent and disposable server are isolated to lagalag_test and temp outbox', function () use ($server, $sandbox, $anonClient) {
        eq('lagalag_test', LAGALAG_DB);
        if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') { // a PostgreSQL test run uses its own throwaway server
            eq('lagalag_test', db_one('SELECT DATABASE() AS db')['db']);
        }
        eq(false, mail_is_configured());
        eq(wf_norm_path($sandbox['outbox']), wf_norm_path(mail_outbox_path()));
        eq(1, preg_match('#^http://127\.0\.0\.1:\d+$#', $server['base_url']));
        $health = wf_http_get($anonClient, '/__workflow_health');
        eq(200, $health['status']);
        $isolation = json_decode($health['body'], true, 512, JSON_THROW_ON_ERROR);
        eq('lagalag_test', $isolation['db']);
        eq(wf_norm_path($sandbox['outbox']), $isolation['outbox']);
        eq(wf_norm_path($sandbox['session_dir']), wf_norm_path($isolation['sessions']));
    });

    test('router blocks internal directories and sensitive files on the test server', function () use ($anonClient) {
        foreach (['/includes/db.php', '/config/mail.php', '/tests/workflows_test.php', '/storage/.htaccess', '/router.php'] as $path) {
            $res = wf_http_get($anonClient, $path);
            eq(403, $res['status']);
        }
    });

    // ------------------------------------------------------------------
    // Workflow 1: Admin authentication, protected routes, and CSRF refusal
    // ------------------------------------------------------------------
    test('unauthenticated requests to protected admin routes redirect to login without mutating DB', function () use ($anonClient, $resortOffset) {
        $protectedGets = [
            '/admin/dashboard.php',
            '/admin/reservations.php',
            '/admin/reservation.php?id=1',
            '/admin/accommodations.php',
            '/admin/gallery.php',
            '/admin/messages.php',
            '/admin/reports.php',
            '/admin/export.php?from=' . $resortOffset(1) . '&to=' . $resortOffset(2),
            '/admin/settings.php',
        ];
        foreach ($protectedGets as $path) {
            $res = wf_http_get($anonClient, $path);
            eq(302, $res['status']);
            eq('login.php', $res['location']);
        }

        $unitBefore = (int) db_one('SELECT COUNT(*) AS n FROM units')['n'];
        $galleryBefore = (int) db_one('SELECT COUNT(*) AS n FROM gallery_photos')['n'];
        $resBefore = (int) db_one('SELECT COUNT(*) AS n FROM reservations')['n'];

        foreach ([
            ['/admin/accommodations.php', ['action' => 'fees', 'entrance_adult' => '999', 'entrance_kid' => '999']],
            ['/admin/gallery.php', ['action' => 'delete', 'id' => '1']],
            ['/admin/reservation.php', ['action' => 'approve', 'id' => '1']],
            ['/admin/messages.php', ['action' => 'delete', 'id' => '1']],
            ['/admin/settings.php', ['action' => 'profile', 'display_name' => 'Hacked', 'username' => 'hack@example.test']],
        ] as [$path, $fields]) {
            $res = wf_http_post($anonClient, $path, $fields);
            eq(302, $res['status']);
            eq('login.php', $res['location']);
        }

        eq($unitBefore, (int) db_one('SELECT COUNT(*) AS n FROM units')['n']);
        eq($galleryBefore, (int) db_one('SELECT COUNT(*) AS n FROM gallery_photos')['n']);
        eq($resBefore, (int) db_one('SELECT COUNT(*) AS n FROM reservations')['n']);
        eq(['entrance_adult' => 50.0, 'entrance_kid' => 30.0], entrance_fees());
    });

    test('admin login, dedicated session storage, logout guards, and authenticated CSRF refusal', function () use ($adminClient, $sandbox, $adminUser, $adminPass, $adminDisplay) {
        $loginGet = wf_http_get($adminClient, '/admin/login.php');
        wf_assert_clean_response($loginGet, 'GET admin login');
        eq(200, $loginGet['status']);
        $csrf = wf_csrf($loginGet['body']);

        // Bad CSRF on login refuses with 400.
        $badCsrf = wf_http_post($adminClient, '/admin/login.php', [
            'csrf' => str_repeat('0', 64),
            'username' => $adminUser,
            'password' => $adminPass,
        ]);
        eq(400, $badCsrf['status']);

        // Wrong password shows error and does not authenticate.
        $wrongPass = wf_http_post($adminClient, '/admin/login.php', [
            'csrf' => $csrf,
            'username' => $adminUser,
            'password' => 'wrong-password',
        ]);
        wf_assert_clean_response($wrongPass, 'POST admin login wrong password');
        eq(200, $wrongPass['status']);
        eq(true, strpos($wrongPass['body'], 'Wrong username or password.') !== false);
        eq(302, wf_http_get($adminClient, '/admin/dashboard.php')['status']);

        // Valid admin login succeeds and persists the session in the test database's sessions table.
        $okLogin = wf_http_post($adminClient, '/admin/login.php', [
            'csrf' => $csrf,
            'username' => $adminUser,
            'password' => $adminPass,
        ]);
        wf_assert_clean_response($okLogin, 'POST admin login');
        eq(302, $okLogin['status']);
        eq('dashboard.php', $okLogin['location']);

        $dash = wf_http_get($adminClient, '/admin/dashboard.php');
        wf_assert_clean_response($dash, 'GET admin dashboard');
        eq(200, $dash['status']);
        eq(true, strpos($dash['body'], $adminDisplay) !== false);
        eq(true, (int) db_one('SELECT COUNT(*) AS n FROM sessions')['n'] >= 1);

        // GET logout does nothing.
        $getLogout = wf_http_get($adminClient, '/admin/logout.php');
        eq(302, $getLogout['status']);
        eq('dashboard.php', $getLogout['location']);
        eq(200, wf_http_get($adminClient, '/admin/dashboard.php')['status']);

        // POST logout with bad CSRF is refused and keeps session active.
        $badLogout = wf_http_post($adminClient, '/admin/logout.php', ['csrf' => 'bad-token']);
        eq(400, $badLogout['status']);
        eq(200, wf_http_get($adminClient, '/admin/dashboard.php')['status']);

        // Valid POST logout clears session.
        $dashCsrf = wf_csrf($dash['body']);
        $okLogout = wf_http_post($adminClient, '/admin/logout.php', ['csrf' => $dashCsrf]);
        eq(302, $okLogout['status']);
        eq('login.php', $okLogout['location']);
        eq(302, wf_http_get($adminClient, '/admin/dashboard.php')['status']);

        // Re-login and verify CSRF refusal on authenticated admin mutations leaves DB untouched.
        $loginAgain = wf_http_get($adminClient, '/admin/login.php');
        $loginCsrf2 = wf_csrf($loginAgain['body']);
        eq(302, wf_http_post($adminClient, '/admin/login.php', [
            'csrf' => $loginCsrf2,
            'username' => $adminUser,
            'password' => $adminPass,
        ])['status']);

        $unitCountBefore = count(all_units());
        $galleryCountBefore = count(gallery_photos());
        $badMutations = [
            ['/admin/accommodations.php', ['csrf' => 'invalid', 'action' => 'save', 'name' => 'Blocked Unit', 'type' => 'room', 'rate' => '900', 'capacity' => '2']],
            ['/admin/accommodations.php', ['csrf' => 'invalid', 'action' => 'fees', 'entrance_adult' => '120', 'entrance_kid' => '80']],
            ['/admin/gallery.php', ['csrf' => 'invalid', 'action' => 'delete', 'id' => '1']],
            ['/admin/settings.php', ['csrf' => 'invalid', 'action' => 'profile', 'display_name' => 'Tampered', 'username' => $adminUser]],
        ];
        foreach ($badMutations as [$path, $fields]) {
            eq(400, wf_http_post($adminClient, $path, $fields)['status']);
        }
        eq($unitCountBefore, count(all_units()));
        eq($galleryCountBefore, count(gallery_photos()));
        eq(['entrance_adult' => 50.0, 'entrance_kid' => 30.0], entrance_fees());
        eq($adminDisplay, db_one('SELECT display_name FROM admins WHERE username = ?', 's', [$adminUser])['display_name']);
    });

    // ------------------------------------------------------------------
    // Workflow 2: Accommodations create, edit + photo replacement, validation, fees
    // ------------------------------------------------------------------
    $createdUnitId = null;

    test('accommodation multipart create stores unit data and verified photo on disk', function () use ($adminClient, &$sandbox, $projectRoot, $trackUpload, &$createdUnitId, $ensureAdminLoggedIn) {
        $ensureAdminLoggedIn();
        $page = wf_http_get($adminClient, '/admin/accommodations.php?add=1');
        wf_assert_clean_response($page, 'GET accommodations?add=1');
        eq(200, $page['status']);
        $csrf = wf_csrf($page['body']);

        $png = wf_create_test_image($sandbox, 'png', 'unit-create');
        $post = wf_http_post_multipart($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf,
            'action' => 'save',
            'id' => '',
            'name' => 'Pine View Suite',
            'type' => 'room',
            'rate' => '1850.00',
            'capacity' => '5',
            'description' => 'Quiet suite surrounded by mountain pines.',
            'amenities' => "Hot shower\nPrivate balcony",
            'is_active' => '1',
            'photo' => new CURLFile($png, 'image/png', 'pine-view.png'),
        ]);
        wf_assert_clean_response($post, 'POST accommodations create');
        eq(302, $post['status']);
        eq('accommodations.php', $post['location']);

        $unit = db_one('SELECT * FROM units WHERE name = ?', 's', ['Pine View Suite']);
        eq(true, $unit !== null);
        $trackUpload($unit['photo']);
        $createdUnitId = (int) $unit['id'];

        eq('room', $unit['type']);
        eq('1850.00', $unit['rate']);
        eq('night', $unit['rate_basis']);
        eq(5, (int) $unit['capacity']);
        eq(1, (int) $unit['is_active']);
        eq(1, preg_match('#^uploads/units/[a-f0-9]{32}\.png$#', (string) $unit['photo']));
        $absPhoto = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $unit['photo']);
        eq(true, is_file($absPhoto));
        eq('png', detect_image_ext($absPhoto));

        $after = wf_http_get($adminClient, '/admin/accommodations.php');
        eq(200, $after['status']);
        eq(true, strpos($after['body'], 'Added Pine View Suite.') !== false);

        $services = wf_http_get($adminClient, '/html/services.php');
        eq(200, $services['status']);
        eq(true, strpos($services['body'], 'Pine View Suite') !== false);
        eq(true, strpos($services['body'], '../' . $unit['photo']) !== false);
    });

    test('accommodation edit updates fields, replaces photo while deleting old upload, and preserves photo when toggled active', function () use ($adminClient, &$sandbox, $projectRoot, $trackUpload, &$createdUnitId, $ensureAdminLoggedIn) {
        eq(true, $createdUnitId !== null);
        $ensureAdminLoggedIn();

        $before = find_unit($createdUnitId);
        eq(true, $before !== null);
        $oldPhoto = (string) $before['photo'];

        $editPage = wf_http_get($adminClient, '/admin/accommodations.php?edit=' . $createdUnitId);
        wf_assert_clean_response($editPage, 'GET accommodations?edit');
        eq(200, $editPage['status']);
        $csrf = wf_csrf($editPage['body']);

        $jpg = wf_create_test_image($sandbox, 'jpg', 'unit-edit');
        // Omit is_active to deactivate during edit, while replacing PNG with JPG.
        $postEdit = wf_http_post_multipart($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf,
            'action' => 'save',
            'id' => (string) $createdUnitId,
            'name' => 'Pine Ridge Suite',
            'type' => 'room',
            'rate' => '2100.50',
            'capacity' => '6',
            'description' => 'Updated mountain ridge suite.',
            'amenities' => "Hot shower\nMountain deck",
            'photo' => new CURLFile($jpg, 'image/jpeg', 'pine-ridge.jpg'),
        ]);
        wf_assert_clean_response($postEdit, 'POST accommodations edit');
        eq(302, $postEdit['status']);
        eq('accommodations.php', $postEdit['location']);

        $edited = find_unit($createdUnitId);
        eq('Pine Ridge Suite', $edited['name']);
        eq('2100.50', $edited['rate']);
        eq(6, (int) $edited['capacity']);
        eq(0, (int) $edited['is_active']);
        eq('Updated mountain ridge suite.', $edited['description']);
        eq("Hot shower\nMountain deck", $edited['amenities']);
        $newPhoto = (string) $edited['photo'];
        $trackUpload($newPhoto);

        eq(1, preg_match('#^uploads/units/[a-f0-9]{32}\.jpg$#', $newPhoto));
        eq(true, $newPhoto !== $oldPhoto);
        eq(false, is_file($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPhoto)));
        $newAbs = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $newPhoto);
        eq(true, is_file($newAbs));
        eq('jpg', detect_image_ext($newAbs));

        // Inactive unit is hidden from public services page.
        $servicesInactive = wf_http_get($adminClient, '/html/services.php');
        eq(false, strpos($servicesInactive['body'], 'Pine Ridge Suite') !== false);

        // Re-activate without uploading a new photo: prior upload must be preserved.
        $editPage2 = wf_http_get($adminClient, '/admin/accommodations.php?edit=' . $createdUnitId);
        $csrf2 = wf_csrf($editPage2['body']);
        $reactivate = wf_http_post_multipart($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf2,
            'action' => 'save',
            'id' => (string) $createdUnitId,
            'name' => 'Pine Ridge Suite',
            'type' => 'room',
            'rate' => '2100.50',
            'capacity' => '6',
            'description' => 'Updated mountain ridge suite.',
            'amenities' => "Hot shower\nMountain deck",
            'is_active' => '1',
        ]);
        eq(302, $reactivate['status']);
        $activeUnit = find_unit($createdUnitId);
        eq(1, (int) $activeUnit['is_active']);
        eq($newPhoto, $activeUnit['photo']);
        eq(true, is_file($newAbs));
    });

    test('invalid accommodation rate/photo and invalid entrance fees preserve saved data and reopen only their own dialog', function () use ($adminClient, &$sandbox, $projectRoot, $createdUnitId, $ensureAdminLoggedIn) {
        eq(true, $createdUnitId !== null);
        $ensureAdminLoggedIn();

        $savedBefore = find_unit($createdUnitId);
        $page = wf_http_get($adminClient, '/admin/accommodations.php');
        $csrf = wf_csrf($page['body']);

        // Invalid accommodation rate.
        $badRate = wf_http_post_multipart($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf,
            'action' => 'save',
            'id' => (string) $createdUnitId,
            'name' => 'Unsaved Rate Change',
            'type' => 'room',
            'rate' => '-50',
            'capacity' => '6',
            'description' => 'Should not save',
            'amenities' => '',
            'is_active' => '1',
        ]);
        wf_assert_clean_response($badRate, 'POST accommodations invalid rate');
        eq(200, $badRate['status']);
        eq($savedBefore, find_unit($createdUnitId));

        $xpRate = wf_xpath($badRate['body']);
        $accomModal = $xpRate->query('//*[@id="accommodation-modal"]')->item(0);
        $feesModal = $xpRate->query('//*[@id="entrance-fees-modal"]')->item(0);
        eq(true, $accomModal instanceof DOMElement && !$accomModal->hasAttribute('hidden'));
        eq(true, $feesModal instanceof DOMElement && $feesModal->hasAttribute('hidden'));
        eq(1, $xpRate->query('//*[@id="err-rate"]')->length);
        eq('Unsaved Rate Change', wf_input_value($badRate['body'], 'name'));

        // Disguised PHP upload on accommodation edit leaves saved photo and uploads/units untouched.
        $unitFilesBefore = wf_snapshot_uploads($projectRoot)['units'];
        $fakeImg = wf_create_disguised_php($sandbox, 'evil-unit.jpg');
        $badPhoto = wf_http_post_multipart($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf,
            'action' => 'save',
            'id' => (string) $createdUnitId,
            'name' => 'Pine Ridge Suite',
            'type' => 'room',
            'rate' => '2100.50',
            'capacity' => '6',
            'description' => 'Updated mountain ridge suite.',
            'amenities' => "Hot shower\nMountain deck",
            'is_active' => '1',
            'photo' => new CURLFile($fakeImg, 'image/jpeg', 'evil-unit.jpg'),
        ]);
        wf_assert_clean_response($badPhoto, 'POST accommodations disguised PHP upload');
        eq(200, $badPhoto['status']);
        eq($savedBefore, find_unit($createdUnitId));
        eq($unitFilesBefore, wf_snapshot_uploads($projectRoot)['units']);
        $xpPhoto = wf_xpath($badPhoto['body']);
        $photoModal = $xpPhoto->query('//*[@id="accommodation-modal"]')->item(0);
        eq(true, $photoModal instanceof DOMElement && !$photoModal->hasAttribute('hidden'));
        eq(1, $xpPhoto->query('//*[@id="err-photo"]')->length);

        // Invalid entrance fees reopen entrance-fees-modal without saving.
        $feesBefore = entrance_fees();
        $badFees = wf_http_post($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf,
            'action' => 'fees',
            'entrance_adult' => '-10',
            'entrance_kid' => '25',
        ]);
        wf_assert_clean_response($badFees, 'POST accommodations invalid fees');
        eq(200, $badFees['status']);
        eq($feesBefore, entrance_fees());
        $xpFees = wf_xpath($badFees['body']);
        $feesModal2 = $xpFees->query('//*[@id="entrance-fees-modal"]')->item(0);
        $accomModal2 = $xpFees->query('//*[@id="accommodation-modal"]')->item(0);
        eq(true, $feesModal2 instanceof DOMElement && !$feesModal2->hasAttribute('hidden'));
        eq(true, $accomModal2 instanceof DOMElement && $accomModal2->hasAttribute('hidden'));
        eq(1, $xpFees->query('//*[@id="err-entrance_adult"]')->length);
        eq('-10', wf_input_value($badFees['body'], 'entrance_adult'));
        eq('25', wf_input_value($badFees['body'], 'entrance_kid'));

        // Valid entrance fees persist and show on public services page.
        $goodFees = wf_http_post($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf,
            'action' => 'fees',
            'entrance_adult' => '75',
            'entrance_kid' => '40',
        ]);
        wf_assert_clean_response($goodFees, 'POST accommodations valid fees');
        eq(302, $goodFees['status']);
        eq('accommodations.php', $goodFees['location']);
        eq(['entrance_adult' => 75.0, 'entrance_kid' => 40.0], entrance_fees());

        $services = wf_http_get($adminClient, '/html/services.php');
        eq(200, $services['status']);
        eq(true, strpos($services['body'], '₱75.00') !== false);
        eq(true, strpos($services['body'], '₱40.00') !== false);
    });

    // ------------------------------------------------------------------
    // Workflow 3: Gallery uploads (PNG/JPG/WEBP), disguised PHP, invalid upload, CSRF delete
    // ------------------------------------------------------------------
    test('gallery uploads PNG, JPG, and WEBP, rejects disguised PHP and invalid inputs, and deletes via CSRF POST', function () use ($adminClient, &$sandbox, $projectRoot, $trackUpload, $ensureAdminLoggedIn) {
        $ensureAdminLoggedIn();
        $page = wf_http_get($adminClient, '/admin/gallery.php?upload=1');
        wf_assert_clean_response($page, 'GET gallery?upload=1');
        eq(200, $page['status']);
        $csrf = wf_csrf($page['body']);

        $specs = [
            ['fmt' => 'png', 'mime' => 'image/png', 'cat' => 'nature', 'cap' => 'Pine Mist Dawn', 'sub' => 'Early morning mountain mist'],
            ['fmt' => 'jpg', 'mime' => 'image/jpeg', 'cat' => 'activities', 'cap' => 'Ridge Trail Hike', 'sub' => 'Guided trail walk'],
            ['fmt' => 'webp', 'mime' => 'image/webp', 'cat' => 'accommodations', 'cap' => 'Cabin Porch View', 'sub' => 'Wooden veranda overlooking trees'],
        ];
        $uploadedIds = [];

        foreach ($specs as $spec) {
            $imgPath = wf_create_test_image($sandbox, $spec['fmt'], 'gallery-' . $spec['fmt']);
            $post = wf_http_post_multipart($adminClient, '/admin/gallery.php', [
                'csrf' => $csrf,
                'action' => 'upload',
                'caption' => $spec['cap'],
                'subtitle' => $spec['sub'],
                'category' => $spec['cat'],
                'photo' => new CURLFile($imgPath, $spec['mime'], 'upload.' . $spec['fmt']),
            ]);
            wf_assert_clean_response($post, 'POST gallery upload ' . $spec['fmt']);
            eq(302, $post['status']);
            eq('gallery.php', $post['location']);

            $row = db_one('SELECT * FROM gallery_photos WHERE caption = ?', 's', [$spec['cap']]);
            eq(true, $row !== null);
            $trackUpload($row['file_path']);
            eq($spec['sub'], $row['subtitle']);
            eq($spec['cat'], $row['category']);
            eq(1, preg_match('#^uploads/gallery/[a-f0-9]{32}\.' . $spec['fmt'] . '$#', (string) $row['file_path']));

            $abs = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $row['file_path']);
            eq(true, is_file($abs));
            eq($spec['fmt'], detect_image_ext($abs));

            // Uploaded file is served by router.php as static image bytes.
            $served = wf_http_get($adminClient, '/' . $row['file_path']);
            eq(200, $served['status']);
            eq((string) file_get_contents($abs), $served['body']);

            $uploadedIds[] = ['id' => (int) $row['id'], 'path' => (string) $row['file_path'], 'cap' => $spec['cap'], 'sub' => $spec['sub'], 'cat' => $spec['cat']];
        }

        $pubGallery = wf_http_get($adminClient, '/html/gallery.php');
        wf_assert_clean_response($pubGallery, 'GET public gallery');
        eq(200, $pubGallery['status']);
        foreach ($uploadedIds as $item) {
            eq(true, strpos($pubGallery['body'], $item['cap']) !== false);
            eq(true, strpos($pubGallery['body'], $item['sub']) !== false);
            eq(true, strpos($pubGallery['body'], '../' . $item['path']) !== false);
        }

        // Disguised PHP payload must be rejected with no DB row and no stored file.
        $countBefore = count(gallery_photos());
        $filesBefore = wf_snapshot_uploads($projectRoot)['gallery'];
        $disguised = wf_create_disguised_php($sandbox, 'shell.jpg');
        $badFilePost = wf_http_post_multipart($adminClient, '/admin/gallery.php', [
            'csrf' => $csrf,
            'action' => 'upload',
            'caption' => 'Disguised Payload',
            'subtitle' => 'Should be rejected',
            'category' => 'nature',
            'photo' => new CURLFile($disguised, 'image/jpeg', 'shell.jpg'),
        ]);
        wf_assert_clean_response($badFilePost, 'POST gallery disguised PHP');
        eq(200, $badFilePost['status']);
        eq($countBefore, count(gallery_photos()));
        eq($filesBefore, wf_snapshot_uploads($projectRoot)['gallery']);
        $xpDisguised = wf_xpath($badFilePost['body']);
        $galModal = $xpDisguised->query('//*[@id="gallery-upload-modal"]')->item(0);
        eq(true, $galModal instanceof DOMElement && !$galModal->hasAttribute('hidden'));
        eq(1, $xpDisguised->query('//*[@id="err-photo"]')->length);

        // Missing file upload creates no row and no file.
        $noFilePost = wf_http_post_multipart($adminClient, '/admin/gallery.php', [
            'csrf' => $csrf,
            'action' => 'upload',
            'caption' => 'Missing File Photo',
            'subtitle' => '',
            'category' => 'nature',
        ]);
        eq(200, $noFilePost['status']);
        eq($countBefore, count(gallery_photos()));
        eq($filesBefore, wf_snapshot_uploads($projectRoot)['gallery']);
        eq(1, wf_xpath($noFilePost['body'])->query('//*[@id="err-photo"]')->length);

        // Invalid category with valid image creates no row and leaves no orphan file on disk.
        $validPng = wf_create_test_image($sandbox, 'png', 'gallery-invalid-cat');
        $badCatPost = wf_http_post_multipart($adminClient, '/admin/gallery.php', [
            'csrf' => $csrf,
            'action' => 'upload',
            'caption' => 'Bad Category Photo',
            'subtitle' => '',
            'category' => 'not-a-category',
            'photo' => new CURLFile($validPng, 'image/png', 'valid.png'),
        ]);
        eq(200, $badCatPost['status']);
        eq($countBefore, count(gallery_photos()));
        eq($filesBefore, wf_snapshot_uploads($projectRoot)['gallery']);
        eq(1, wf_xpath($badCatPost['body'])->query('//*[@id="err-category"]')->length);

        // CSRF-protected deletion removes both DB row and uploaded image file.
        $target = $uploadedIds[0];
        $targetAbs = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target['path']);
        eq(400, wf_http_post($adminClient, '/admin/gallery.php', [
            'csrf' => 'bad-csrf',
            'action' => 'delete',
            'id' => (string) $target['id'],
        ])['status']);
        eq(true, db_one('SELECT id FROM gallery_photos WHERE id = ?', 'i', [$target['id']]) !== null);
        eq(true, is_file($targetAbs));

        $delRes = wf_http_post($adminClient, '/admin/gallery.php', [
            'csrf' => $csrf,
            'action' => 'delete',
            'id' => (string) $target['id'],
        ]);
        wf_assert_clean_response($delRes, 'POST gallery delete');
        eq(302, $delRes['status']);
        eq('gallery.php', $delRes['location']);
        eq(null, db_one('SELECT id FROM gallery_photos WHERE id = ?', 'i', [$target['id']]));
        clearstatcache(true, $targetAbs); // The HTTP server deletes files in another PHP process.
        eq(false, is_file($targetAbs));

        $pubAfterDelete = wf_http_get($adminClient, '/html/gallery.php');
        eq(200, $pubAfterDelete['status']);
        eq(false, strpos($pubAfterDelete['body'], $target['cap']) !== false);
        eq(false, strpos($pubAfterDelete['body'], $target['path']) !== false);
    });

    // ------------------------------------------------------------------
    // Workflow 4: Guest registration, OTP verification via test outbox, and login
    // ------------------------------------------------------------------
    $guest1Email = 'clara.santos@example.test';
    $guest1Pass = 'forest-breeze-99';
    $guest1Name = 'Clara Santos';
    $guest1Phone = '09175550101';
    $guest1Id = null;

    test('guest registration verifies via synthetic OTP from test outbox and enforces CSRF', function () use ($guestClient, $sandbox, $guest1Email, $guest1Pass, $guest1Name, $guest1Phone, &$guest1Id) {
        $unauthMyBookings = wf_http_get($guestClient, '/html/my-bookings.php');
        eq(302, $unauthMyBookings['status']);
        eq('login.php?next=my-bookings.php', $unauthMyBookings['location']);

        $regPage = wf_http_get($guestClient, '/html/register.php');
        wf_assert_clean_response($regPage, 'GET register');
        eq(200, $regPage['status']);
        $regCsrf = wf_csrf($regPage['body']);

        // Missing/invalid CSRF refused.
        $outboxBefore = wf_outbox_size($sandbox['outbox']);
        eq(400, wf_http_post($guestClient, '/html/register.php', [
            'csrf' => 'invalid-csrf',
            'name' => $guest1Name,
            'email' => $guest1Email,
            'phone' => $guest1Phone,
            'password' => $guest1Pass,
            'password_confirm' => $guest1Pass,
        ])['status']);
        eq(null, find_guest_by_email($guest1Email));
        eq($outboxBefore, wf_outbox_size($sandbox['outbox']));

        // Valid registration writes synthetic OTP email to test outbox.
        $regPost = wf_http_post($guestClient, '/html/register.php', [
            'csrf' => $regCsrf,
            'name' => $guest1Name,
            'email' => $guest1Email,
            'phone' => $guest1Phone,
            'password' => $guest1Pass,
            'password_confirm' => $guest1Pass,
        ]);
        wf_assert_clean_response($regPost, 'POST register');
        eq(302, $regPost['status']);
        eq('verify.php', $regPost['location']);

        $unverified = find_guest_by_email($guest1Email);
        eq(true, $unverified !== null);
        eq(null, $unverified['email_verified_at']);
        $guest1Id = (int) $unverified['id'];

        $mailSlice = wf_outbox_slice($sandbox['outbox'], $outboxBefore);
        eq(true, strpos($mailSlice, '<' . $guest1Email . '>') !== false);
        eq(1, preg_match('/^Subject:\s*(\d{6})\b/m', $mailSlice, $otpMatch));
        $otpCode = $otpMatch[1];

        $verifyPage = wf_http_get($guestClient, '/html/verify.php');
        wf_assert_clean_response($verifyPage, 'GET verify');
        eq(200, $verifyPage['status']);
        $verifyCsrf = wf_csrf($verifyPage['body']);

        // Invalid CSRF on verify refused without verifying account.
        eq(400, wf_http_post($guestClient, '/html/verify.php', [
            'csrf' => 'invalid-csrf',
            'code' => $otpCode,
        ])['status']);
        eq(null, find_guest($guest1Id)['email_verified_at']);

        // Valid OTP verifies email and signs guest in.
        $verifyPost = wf_http_post($guestClient, '/html/verify.php', [
            'csrf' => $verifyCsrf,
            'code' => $otpCode,
        ]);
        wf_assert_clean_response($verifyPost, 'POST verify');
        eq(302, $verifyPost['status']);
        eq('my-bookings.php', $verifyPost['location']);

        $verified = find_guest($guest1Id);
        eq(true, $verified['email_verified_at'] !== null);
        eq(null, $verified['otp_hash']);

        $myBookings = wf_http_get($guestClient, '/html/my-bookings.php');
        wf_assert_clean_response($myBookings, 'GET my-bookings after verify');
        eq(200, $myBookings['status']);
        eq(true, strpos($myBookings['body'], 'Hi, Clara') !== false);
        eq(true, strpos($myBookings['body'], $guest1Email) !== false);

        // Logout CSRF check and real form login round-trip.
        $mbCsrf = wf_csrf($myBookings['body']);
        eq(400, wf_http_post($guestClient, '/html/logout.php', ['csrf' => 'bad-csrf'])['status']);
        eq(200, wf_http_get($guestClient, '/html/my-bookings.php')['status']);

        $logoutPost = wf_http_post($guestClient, '/html/logout.php', ['csrf' => $mbCsrf]);
        eq(302, $logoutPost['status']);
        eq('login.php', $logoutPost['location']);
        eq(302, wf_http_get($guestClient, '/html/my-bookings.php')['status']);

        $loginPage = wf_http_get($guestClient, '/html/login.php');
        eq(200, $loginPage['status']);
        $loginCsrf = wf_csrf($loginPage['body']);
        eq(400, wf_http_post($guestClient, '/html/login.php', [
            'csrf' => 'bad-csrf',
            'email' => $guest1Email,
            'password' => $guest1Pass,
        ])['status']);
        $loginPost = wf_http_post($guestClient, '/html/login.php', [
            'csrf' => $loginCsrf,
            'email' => $guest1Email,
            'password' => $guest1Pass,
        ]);
        eq(302, $loginPost['status']);
        eq('my-bookings.php', $loginPost['location']);
        eq(200, wf_http_get($guestClient, '/html/my-bookings.php')['status']);
    });

    // ------------------------------------------------------------------
    // Workflow 5: Three-step booking HTTP flow, unit photo usage, duplicate submit
    // ------------------------------------------------------------------
    $bookingUnit = null;
    $res1Id = null;
    $res1Token = null;
    $res1Start = $resortOffset(20);
    $res1End = $resortOffset(22);

    $ensureGuest1Ready = static function () use ($guestClient, &$guest1Id, &$guest1Email, &$guest1Name, &$guest1Phone, $guest1Pass): array {
        $probe = wf_http_get($guestClient, '/html/my-bookings.php');
        if ($probe['status'] === 200 && $guest1Id !== null) {
            return ['id' => $guest1Id, 'email' => $guest1Email, 'name' => $guest1Name, 'phone' => $guest1Phone];
        }
        $existing = find_guest_by_email($guest1Email);
        if ($existing === null) {
            $saved = save_unverified_guest([
                'name' => $guest1Name,
                'email' => $guest1Email,
                'phone' => $guest1Phone,
                'password' => $guest1Pass,
                'password_confirm' => $guest1Pass,
            ]);
            $guest1Id = (int) $saved['id'];
            db_run('UPDATE guests SET email_verified_at = NOW() WHERE id = ?', 'i', [$guest1Id]);
        } else {
            $guest1Id = (int) $existing['id'];
            if ($existing['email_verified_at'] === null) {
                db_run('UPDATE guests SET email_verified_at = NOW() WHERE id = ?', 'i', [$guest1Id]);
            }
        }
        $loginPage = wf_http_get($guestClient, '/html/login.php');
        $loginCsrf = wf_csrf($loginPage['body']);
        eq(302, wf_http_post($guestClient, '/html/login.php', [
            'csrf' => $loginCsrf,
            'email' => $guest1Email,
            'password' => $guest1Pass,
        ])['status']);
        return ['id' => $guest1Id, 'email' => $guest1Email, 'name' => $guest1Name, 'phone' => $guest1Phone];
    };

    test('three-step booking flow persists one pending reservation, displays unit photo, and blocks duplicate submit', function () use ($guestClient, $sandbox, $createdUnitId, &$bookingUnit, &$res1Id, &$res1Token, $res1Start, $res1End, $ensureGuest1Ready) {
        $booker = $ensureGuest1Ready();

        // Use created unit when available and active; otherwise fall back independently to seeded unit 1.
        $candidate = $createdUnitId !== null ? find_unit($createdUnitId) : null;
        $bookingUnit = ($candidate !== null && (int) $candidate['is_active'] === 1) ? $candidate : find_unit(1);
        eq(true, $bookingUnit !== null);
        $unitId = (int) $bookingUnit['id'];
        $expectedPhoto = (string) ($bookingUnit['photo'] ?: 'images/cottage4.webp');

        $services = wf_http_get($guestClient, '/html/services.php');
        eq(200, $services['status']);
        eq(true, strpos($services['body'], '../' . $expectedPhoto) !== false);

        // Step 1: Choose dates + CSRF guard.
        $step1 = wf_http_get($guestClient, '/html/book.php?unit=' . $unitId);
        wf_assert_clean_response($step1, 'GET book.php?unit');
        eq(200, $step1['status']);
        eq(true, strpos($step1['body'], '../' . $expectedPhoto) !== false);
        $csrf1 = wf_csrf($step1['body']);

        eq(400, wf_http_post($guestClient, '/html/book.php', [
            'csrf' => 'invalid-csrf',
            'action' => 'choose',
            'unit_id' => (string) $unitId,
            'start_date' => $res1Start,
            'end_date' => $res1End,
            'adults' => '2',
            'kids' => '1',
        ])['status']);

        $choose = wf_http_post($guestClient, '/html/book.php', [
            'csrf' => $csrf1,
            'action' => 'choose',
            'unit_id' => (string) $unitId,
            'start_date' => $res1Start,
            'end_date' => $res1End,
            'adults' => '2',
            'kids' => '1',
        ]);
        eq(302, $choose['status']);
        eq('book.php?step=2', $choose['location']);

        // Step 2: Guest details.
        $step2 = wf_http_get($guestClient, '/html/book.php?step=2');
        wf_assert_clean_response($step2, 'GET book.php?step=2');
        eq(200, $step2['status']);
        $csrf2 = wf_csrf($step2['body']);

        $details = wf_http_post($guestClient, '/html/book.php', [
            'csrf' => $csrf2,
            'action' => 'details',
            'guest_name' => $booker['name'],
            'phone' => $booker['phone'],
            'notes' => 'Quiet room near trailhead please.',
        ]);
        eq(302, $details['status']);
        eq('book.php?step=3', $details['location']);

        // Step 3: Review, draft_sig, and submit.
        $step3 = wf_http_get($guestClient, '/html/book.php?step=3');
        wf_assert_clean_response($step3, 'GET book.php?step=3');
        eq(200, $step3['status']);
        $quote = booking_quote($bookingUnit, $res1Start, $res1End, 2, 1, entrance_fees());
        eq(true, strpos($step3['body'], $bookingUnit['name']) !== false);
        eq(true, strpos($step3['body'], money($quote['total'])) !== false);

        $csrf3 = wf_csrf($step3['body']);
        $draftSig = wf_input_value($step3['body'], 'draft_sig');
        eq(1, preg_match('/^[a-f0-9]{64}$/', $draftSig));

        $outboxBefore = wf_outbox_size($sandbox['outbox']);
        $submit = wf_http_post($guestClient, '/html/book.php', [
            'csrf' => $csrf3,
            'action' => 'submit',
            'draft_sig' => $draftSig,
        ]);
        wf_assert_clean_response($submit, 'POST book submit');
        eq(302, $submit['status']);
        eq(1, preg_match('/^status\.php\?token=([a-f0-9]{32})&new=1$/', (string) $submit['location'], $tokMatch));
        $res1Token = $tokMatch[1];

        // Verify persisted reservation row linked to the booker.
        $mine = guest_reservations($booker['id']);
        eq(1, count($mine));
        $row = $mine[0];
        $res1Id = (int) $row['id'];
        eq('pending', $row['status']);
        eq($booker['id'], (int) $row['guest_id']);
        eq($unitId, (int) $row['unit_id']);
        eq($res1Start, $row['start_date']);
        eq($res1End, $row['end_date']);
        eq(2, (int) $row['adults']);
        eq(1, (int) $row['kids']);
        eq(number_format($quote['unit_total'], 2, '.', ''), $row['unit_total']);
        eq(number_format($quote['entrance_total'], 2, '.', ''), $row['entrance_total']);
        eq(number_format($quote['total'], 2, '.', ''), $row['total']);

        $statusPage = wf_http_get($guestClient, '/html/' . $submit['location']);
        wf_assert_clean_response($statusPage, 'GET status page after submit');
        eq(200, $statusPage['status']);
        eq(true, strpos($statusPage['body'], reference_code($res1Id)) !== false);
        eq(true, strpos($statusPage['body'], 'Pending') !== false);
        eq(true, strpos($statusPage['body'], 'Request sent!') !== false);

        $myBookings = wf_http_get($guestClient, '/html/my-bookings.php');
        eq(200, $myBookings['status']);
        eq(true, strpos($myBookings['body'], reference_code($res1Id)) !== false);
        eq(true, strpos($myBookings['body'], '../' . $expectedPhoto) !== false);

        $receiptMail = wf_outbox_slice($sandbox['outbox'], $outboxBefore);
        eq(true, strpos($receiptMail, '<' . $booker['email'] . '>') !== false);
        eq(true, strpos($receiptMail, reference_code($res1Id)) !== false);

        // Duplicate submit must redirect to step 1 without creating another reservation or email.
        $outboxBeforeDup = wf_outbox_size($sandbox['outbox']);
        $dup = wf_http_post($guestClient, '/html/book.php', [
            'csrf' => $csrf3,
            'action' => 'submit',
            'draft_sig' => $draftSig,
        ]);
        eq(302, $dup['status']);
        eq('book.php?step=1', $dup['location']);
        eq(1, count(guest_reservations($booker['id'])));
        eq($outboxBeforeDup, wf_outbox_size($sandbox['outbox']));
    });

    // ------------------------------------------------------------------
    // Workflow 6: Admin approval, repeated approval, conflict blocking, decline with note
    // ------------------------------------------------------------------
    test('admin approval confirms booking once, blocks overlapping approval/requests, and decline shows note to owner', function () use (
        $adminClient,
        $anonClient,
        $guest2Client,
        $sandbox,
        $ensureAdminLoggedIn,
        $completeHttpBooking,
        &$bookingUnit,
        &$res1Id,
        &$res1Token,
        $res1Start,
        $res1End,
        $guest1Email,
        $resortToday,
        $resortOffset
    ) {
        $ensureAdminLoggedIn();

        // Independent fixture fallback if Workflow 5 failed.
        if ($bookingUnit === null) {
            $bookingUnit = find_unit(1);
        }
        $unitId = (int) $bookingUnit['id'];
        if ($res1Id === null || $res1Token === null) {
            $fallback = create_reservation([
                'unit_id' => $unitId,
                'start_date' => $res1Start,
                'end_date' => $res1End,
                'adults' => 2,
                'kids' => 0,
                'guest_name' => 'Fallback Guest',
                'email' => $guest1Email,
                'phone' => '09175550101',
                'notes' => '',
            ], $resortToday());
            eq([], $fallback['errors']);
            $res1Token = (string) $fallback['token'];
            $res1Id = (int) reservation_by_token($res1Token)['id'];
        }
        $res1Email = (string) find_reservation($res1Id)['email'];

        // Second verified guest submits an overlapping pending booking via HTTP.
        $guest2Email = 'mateo.reyes@example.test';
        $guest2Pass = 'ridge-trail-88';
        $guest2Name = 'Mateo Reyes';
        $guest2Phone = '09185550202';
        $g2 = save_unverified_guest([
            'name' => $guest2Name,
            'email' => $guest2Email,
            'phone' => $guest2Phone,
            'password' => $guest2Pass,
            'password_confirm' => $guest2Pass,
        ]);
        $guest2Id = (int) $g2['id'];
        db_run('UPDATE guests SET email_verified_at = NOW() WHERE id = ?', 'i', [$guest2Id]);

        $login2 = wf_http_get($guest2Client, '/html/login.php');
        eq(302, wf_http_post($guest2Client, '/html/login.php', [
            'csrf' => wf_csrf($login2['body']),
            'email' => $guest2Email,
            'password' => $guest2Pass,
        ])['status']);

        $overlapStart = $resortOffset(21);
        $overlapEnd = $resortOffset(23);
        $booked2 = $completeHttpBooking($guest2Client, $unitId, $overlapStart, $overlapEnd, 1, 0, $guest2Name, $guest2Phone, 'Second overlapping request');
        $res2Token = $booked2['token'];
        $res2Row = reservation_by_token($res2Token);
        eq(true, $res2Row !== null);
        $res2Id = (int) $res2Row['id'];
        eq($guest2Id, (int) $res2Row['guest_id']);

        // Admin approves res1 (after checking CSRF refusal).
        $detail1 = wf_http_get($adminClient, '/admin/reservation.php?id=' . $res1Id);
        wf_assert_clean_response($detail1, 'GET admin reservation 1');
        eq(200, $detail1['status']);
        $csrf1 = wf_csrf($detail1['body']);

        eq(400, wf_http_post($adminClient, '/admin/reservation.php', [
            'csrf' => 'invalid-csrf',
            'id' => (string) $res1Id,
            'action' => 'approve',
            'note' => 'Should fail CSRF',
        ])['status']);
        eq('pending', find_reservation($res1Id)['status']);

        $outboxBeforeApprove = wf_outbox_size($sandbox['outbox']);
        $approveNote = 'Confirmed! Check-in starts at 2:00 PM.';
        $approveRes = wf_http_post($adminClient, '/admin/reservation.php', [
            'csrf' => $csrf1,
            'id' => (string) $res1Id,
            'action' => 'approve',
            'note' => $approveNote,
        ]);
        wf_assert_clean_response($approveRes, 'POST admin approve res1');
        eq(302, $approveRes['status']);

        $res1After = find_reservation($res1Id);
        eq('confirmed', $res1After['status']);
        eq(true, $res1After['decided_at'] !== null);
        eq($approveNote, $res1After['admin_note']);

        $confirmMail = wf_outbox_slice($sandbox['outbox'], $outboxBeforeApprove);
        eq(1, substr_count($confirmMail, 'Subject:'));
        eq(true, strpos($confirmMail, '<' . $res1Email . '>') !== false);
        eq(true, strpos($confirmMail, reference_code($res1Id)) !== false);
        eq(true, stripos($confirmMail, 'confirmed') !== false);
        eq(true, strpos($confirmMail, $approveNote) !== false);

        $status1 = wf_http_get($anonClient, '/html/status.php?token=' . $res1Token);
        eq(200, $status1['status']);
        eq(true, strpos($status1['body'], 'Confirmed') !== false);
        eq(true, strpos($status1['body'], $approveNote) !== false);

        // Repeated approval does not duplicate booking or send another email.
        $outboxBeforeRepeat = wf_outbox_size($sandbox['outbox']);
        $repeatApprove = wf_http_post($adminClient, '/admin/reservation.php', [
            'csrf' => $csrf1,
            'id' => (string) $res1Id,
            'action' => 'approve',
            'note' => 'Different note ignored',
        ]);
        eq(302, $repeatApprove['status']);
        eq($approveNote, find_reservation($res1Id)['admin_note']);
        eq($outboxBeforeRepeat, wf_outbox_size($sandbox['outbox']));

        // Overlapping pending res2 shows conflict and disabled Approve button; direct POST approve is refused.
        $detail2 = wf_http_get($adminClient, '/admin/reservation.php?id=' . $res2Id);
        wf_assert_clean_response($detail2, 'GET admin reservation 2 conflict');
        eq(200, $detail2['status']);
        $xp2 = wf_xpath($detail2['body']);
        eq(1, $xp2->query('//button[@name="action" and @value="approve" and @disabled]')->length);
        $csrf2 = wf_csrf($detail2['body']);

        $outboxBeforeConflict = wf_outbox_size($sandbox['outbox']);
        $conflictApprove = wf_http_post($adminClient, '/admin/reservation.php', [
            'csrf' => $csrf2,
            'id' => (string) $res2Id,
            'action' => 'approve',
            'note' => '',
        ]);
        eq(302, $conflictApprove['status']);
        eq('pending', find_reservation($res2Id)['status']);
        eq($outboxBeforeConflict, wf_outbox_size($sandbox['outbox']));

        // New HTTP booking attempt on confirmed dates is rejected at step 1.
        $totalBeforeConflictTry = (int) db_one('SELECT COUNT(*) AS n FROM reservations')['n'];
        $tryBookPage = wf_http_get($guest2Client, '/html/book.php?unit=' . $unitId);
        $tryChoose = wf_http_post($guest2Client, '/html/book.php', [
            'csrf' => wf_csrf($tryBookPage['body']),
            'action' => 'choose',
            'unit_id' => (string) $unitId,
            'start_date' => $res1Start,
            'end_date' => $res1End,
            'adults' => '1',
            'kids' => '0',
        ]);
        eq(200, $tryChoose['status']);
        eq(true, strpos($tryChoose['body'], 'Already booked') !== false);
        eq($totalBeforeConflictTry, (int) db_one('SELECT COUNT(*) AS n FROM reservations')['n']);
        eq($outboxBeforeConflict, wf_outbox_size($sandbox['outbox']));

        // Admin declines res2 with an admin note; owner sees note and receives decline email.
        $declineNote = 'Sorry, those dates are already confirmed for another guest.';
        $outboxBeforeDecline = wf_outbox_size($sandbox['outbox']);
        $declineRes = wf_http_post($adminClient, '/admin/reservation.php', [
            'csrf' => $csrf2,
            'id' => (string) $res2Id,
            'action' => 'decline',
            'note' => $declineNote,
        ]);
        wf_assert_clean_response($declineRes, 'POST admin decline res2');
        eq(302, $declineRes['status']);

        $res2After = find_reservation($res2Id);
        eq('declined', $res2After['status']);
        eq(true, $res2After['decided_at'] !== null);
        eq($declineNote, $res2After['admin_note']);

        $declineMail = wf_outbox_slice($sandbox['outbox'], $outboxBeforeDecline);
        eq(1, substr_count($declineMail, 'Subject:'));
        eq(true, strpos($declineMail, '<' . $guest2Email . '>') !== false);
        eq(true, strpos($declineMail, reference_code($res2Id)) !== false);
        eq(true, stripos($declineMail, 'declined') !== false);
        eq(true, strpos($declineMail, $declineNote) !== false);

        // Owner views declined booking in My Bookings and on Status page.
        $myBookings2 = wf_http_get($guest2Client, '/html/my-bookings.php');
        eq(200, $myBookings2['status']);
        eq(true, strpos($myBookings2['body'], reference_code($res2Id)) !== false);
        eq(true, strpos($myBookings2['body'], 'Declined') !== false);
        eq(true, strpos($myBookings2['body'], 'status.php?token=' . $res2Token) !== false);

        $status2 = wf_http_get($guest2Client, '/html/status.php?token=' . $res2Token);
        eq(200, $status2['status']);
        eq(true, strpos($status2['body'], 'Declined') !== false);
        eq(true, strpos($status2['body'], $declineNote) !== false);
    });

    // ------------------------------------------------------------------
    // Workflow 7: Contact form, invalid input, read marking, escaping, delete
    // ------------------------------------------------------------------
    test('contact form validates input, saves message, escapes HTML in admin, marks read on open, and deletes cleanly', function () use ($anonClient, $adminClient, $ensureAdminLoggedIn) {
        $contactPage = wf_http_get($anonClient, '/html/contact.php');
        wf_assert_clean_response($contactPage, 'GET contact');
        eq(200, $contactPage['status']);
        $csrf = wf_csrf($contactPage['body']);

        $msgCountBefore = count(list_messages());

        // Missing/invalid CSRF refused.
        eq(400, wf_http_post($anonClient, '/html/contact.php', [
            'csrf' => 'invalid-csrf',
            'firstname' => 'Marco',
            'lastname' => 'Diaz',
            'email' => 'marco@example.test',
            'message' => 'Hello resort team',
        ])['status']);
        eq($msgCountBefore, count(list_messages()));

        // Invalid input keeps form on 200 and inserts nothing.
        $invalid = wf_http_post($anonClient, '/html/contact.php', [
            'csrf' => $csrf,
            'firstname' => 'A',
            'lastname' => '',
            'email' => 'not-an-email',
            'phone' => 'invalid-phone',
            'message' => 'hi',
        ]);
        wf_assert_clean_response($invalid, 'POST contact invalid');
        eq(200, $invalid['status']);
        eq($msgCountBefore, count(list_messages()));
        $xpBad = wf_xpath($invalid['body']);
        foreach (['err-name', 'err-email', 'err-phone', 'err-message'] as $errId) {
            eq(1, $xpBad->query('//*[@id="' . $errId . '"]')->length);
        }

        // Valid contact submission with HTML/script characters.
        $rawLast = '<script>alert(1)</script>';
        $rawBody = 'Do you allow early check-in? <img src=x onerror=alert(2)>';
        $senderEmail = 'marco.sender@example.test';
        $valid = wf_http_post($anonClient, '/html/contact.php', [
            'csrf' => $csrf,
            'firstname' => 'Marco',
            'lastname' => $rawLast,
            'email' => $senderEmail,
            'phone' => '09181234567',
            'message' => $rawBody,
        ]);
        wf_assert_clean_response($valid, 'POST contact valid');
        eq(302, $valid['status']);
        eq('contact.php#contact-form', $valid['location']);

        $afterSubmit = wf_http_get($anonClient, '/html/contact.php');
        eq(200, $afterSubmit['status']);
        eq(true, strpos($afterSubmit['body'], 'Message Sent!') !== false);

        $saved = db_one('SELECT * FROM messages WHERE email = ? ORDER BY id DESC LIMIT 1', 's', [$senderEmail]);
        eq(true, $saved !== null);
        $msgId = (int) $saved['id'];
        eq(0, (int) $saved['is_read']);
        eq('Marco ' . $rawLast, $saved['name']);
        eq($rawBody, $saved['message']);

        // Admin inbox shows escaped sender without marking read yet.
        $ensureAdminLoggedIn();
        $inbox = wf_http_get($adminClient, '/admin/messages.php');
        wf_assert_clean_response($inbox, 'GET admin messages inbox');
        eq(200, $inbox['status']);
        eq(false, strpos($inbox['body'], $rawLast) !== false);
        eq(true, strpos($inbox['body'], 'Marco &lt;script&gt;alert(1)&lt;/script&gt;') !== false);
        eq(0, (int) db_one('SELECT is_read FROM messages WHERE id = ?', 'i', [$msgId])['is_read']);

        // Opening the message marks it read and keeps all HTML escaped.
        $reader = wf_http_get($adminClient, '/admin/messages.php?id=' . $msgId);
        wf_assert_clean_response($reader, 'GET admin message reader');
        eq(200, $reader['status']);
        eq(1, (int) db_one('SELECT is_read FROM messages WHERE id = ?', 'i', [$msgId])['is_read']);
        eq(false, strpos($reader['body'], $rawLast) !== false);
        eq(false, strpos($reader['body'], $rawBody) !== false);
        eq(true, strpos($reader['body'], '&lt;img src=x onerror=alert(2)&gt;') !== false);
        $xpReader = wf_xpath($reader['body']);
        eq(0, $xpReader->query('//script[contains(., "alert(1)")]')->length);
        eq(0, $xpReader->query('//img[@src="x"]')->length);

        $msgCsrf = wf_csrf($reader['body']);

        // Bad CSRF or unauthenticated unread/delete does not alter message.
        eq(400, wf_http_post($adminClient, '/admin/messages.php', [
            'csrf' => 'invalid-csrf',
            'action' => 'unread',
            'id' => (string) $msgId,
        ])['status']);
        eq(1, (int) db_one('SELECT is_read FROM messages WHERE id = ?', 'i', [$msgId])['is_read']);

        $unauthUnread = wf_http_post($anonClient, '/admin/messages.php', [
            'csrf' => $msgCsrf,
            'action' => 'unread',
            'id' => (string) $msgId,
        ]);
        eq(302, $unauthUnread['status']);
        eq('login.php', $unauthUnread['location']);
        eq(1, (int) db_one('SELECT is_read FROM messages WHERE id = ?', 'i', [$msgId])['is_read']);

        // Authenticated unread marks message back as unread and redirects to inbox.
        $markUnread = wf_http_post($adminClient, '/admin/messages.php', [
            'csrf' => $msgCsrf,
            'action' => 'unread',
            'id' => (string) $msgId,
        ]);
        wf_assert_clean_response($markUnread, 'POST admin mark message unread');
        eq(302, $markUnread['status']);
        eq('messages.php', $markUnread['location']);
        eq(0, (int) db_one('SELECT is_read FROM messages WHERE id = ?', 'i', [$msgId])['is_read']);

        // Bad CSRF or unauthenticated delete does not delete message.
        eq(400, wf_http_post($adminClient, '/admin/messages.php', [
            'csrf' => 'invalid-csrf',
            'action' => 'delete',
            'id' => (string) $msgId,
        ])['status']);
        eq(true, db_one('SELECT id FROM messages WHERE id = ?', 'i', [$msgId]) !== null);

        $unauthDel = wf_http_post($anonClient, '/admin/messages.php', [
            'csrf' => $msgCsrf,
            'action' => 'delete',
            'id' => (string) $msgId,
        ]);
        eq(302, $unauthDel['status']);
        eq('login.php', $unauthDel['location']);
        eq(true, db_one('SELECT id FROM messages WHERE id = ?', 'i', [$msgId]) !== null);

        // Authenticated delete removes the message.
        $del = wf_http_post($adminClient, '/admin/messages.php', [
            'csrf' => $msgCsrf,
            'action' => 'delete',
            'id' => (string) $msgId,
        ]);
        wf_assert_clean_response($del, 'POST admin delete message');
        eq(302, $del['status']);
        eq('messages.php', $del['location']);
        eq(null, db_one('SELECT id FROM messages WHERE id = ?', 'i', [$msgId]));

        $inboxAfter = wf_http_get($adminClient, '/admin/messages.php');
        eq(200, $inboxAfter['status']);
        // The notification bell retains the inquiry event; the deleted inbox row must be gone.
        eq(0, wf_xpath($inboxAfter['body'])->query('//*[@data-msg-item]//a[@href="messages.php?id=' . $msgId . '"]')->length);
    });

    // ------------------------------------------------------------------
    // Workflow 8: Reports monthly table and CSV export endpoint
    // ------------------------------------------------------------------
    test('reports page renders accurate 12-month table and export endpoint streams CSV with headers and range filtering', function () use ($adminClient, $anonClient, $ensureAdminLoggedIn, $resortToday, $resortOffset) {
        $ensureAdminLoggedIn();
        $today = $resortToday();

        // Add an out-of-range reservation (+250 days, valid within 365 days, outside [today+15, today+45] and outside 12-month table).
        $farStart = $resortOffset(250);
        $farEnd = $resortOffset(251);
        $far = create_reservation([
            'unit_id' => 1,
            'start_date' => $farStart,
            'end_date' => $farEnd,
            'adults' => 1,
            'kids' => 0,
            'guest_name' => 'Far Future Guest',
            'email' => 'far-future@example.test',
            'phone' => '09195550303',
            'notes' => '',
        ], $today);
        eq([], $far['errors']);
        $farId = (int) reservation_by_token((string) $far['token'])['id'];
        $farRef = reference_code($farId);

        // Verify reports.php 12-month breakdown table matches DB monthly_counts().
        $reportsPage = wf_http_get($adminClient, '/admin/reports.php');
        wf_assert_clean_response($reportsPage, 'GET admin reports');
        eq(200, $reportsPage['status']);

        $xp = wf_xpath($reportsPage['body']);
        $table = $xp->query('//table[contains(@class, "adm-reports-table")]')->item(0);
        eq(true, $table !== null);
        $rows = $xp->query('.//tbody/tr', $table);
        eq(12, $rows->length);

        $colSums = [0, 0, 0, 0];
        foreach ($rows as $row) {
            $cells = $xp->query('./td', $row);
            eq(5, $cells->length);
            $conf = (int) trim($cells->item(1)->textContent);
            $pend = (int) trim($cells->item(2)->textContent);
            $decl = (int) trim($cells->item(3)->textContent);
            $rowTot = (int) trim($cells->item(4)->textContent);
            eq($conf + $pend + $decl, $rowTot);
            $colSums[0] += $conf;
            $colSums[1] += $pend;
            $colSums[2] += $decl;
            $colSums[3] += $rowTot;
        }

        $footerCells = $xp->query('.//tfoot/tr/td', $table);
        eq(4, $footerCells->length);
        $footerVals = array_map(static fn(DOMNode $c): int => (int) trim($c->textContent), iterator_to_array($footerCells));
        eq($colSums, $footerVals);

        $dbMonths = monthly_counts($today);
        $dbTotals = [0, 0, 0, 0];
        foreach ($dbMonths as $m) {
            $dbTotals[0] += $m['confirmed'];
            $dbTotals[1] += $m['pending'];
            $dbTotals[2] += $m['declined'];
            $dbTotals[3] += $m['confirmed'] + $m['pending'] + $m['declined'];
        }
        eq($dbTotals, $footerVals);

        // CSV export endpoint guards and range filtering.
        $rangeFrom = $resortOffset(15);
        $rangeTo = $resortOffset(45);
        eq(302, wf_http_get($anonClient, "/admin/export.php?from={$rangeFrom}&to={$rangeTo}")['status']);

        $badRange = wf_http_get($adminClient, "/admin/export.php?from={$rangeTo}&to={$rangeFrom}");
        eq(302, $badRange['status']);
        eq('reports.php', $badRange['location']);

        $csvRes = wf_http_get($adminClient, "/admin/export.php?from={$rangeFrom}&to={$rangeTo}");
        eq(200, $csvRes['status']);
        eq(true, stripos($csvRes['headers']['content-type'] ?? '', 'text/csv') !== false);
        eq(true, stripos($csvRes['headers']['content-type'] ?? '', 'utf-8') !== false);
        eq('attachment; filename="lagalag-bookings-' . $rangeFrom . '-to-' . $rangeTo . '.csv"', $csvRes['headers']['content-disposition'] ?? '');
        eq(true, stripos($csvRes['headers']['cache-control'] ?? '', 'no-store') !== false);

        $parsed = wf_parse_csv($csvRes['body']);
        $expectedHeader = ['Reference', 'Status', 'Unit', 'Guest', 'Email', 'Phone', 'Check-in', 'Check-out', 'Adults', 'Kids', 'Unit total', 'Entrance total', 'Total', 'Requested at'];
        eq($expectedHeader, $parsed[0] ?? []);

        $expectedRows = export_reservations($rangeFrom, $rangeTo);
        $dataRows = array_slice($parsed, 1);
        eq(count($expectedRows), count($dataRows));
        eq(true, count($dataRows) >= 1);

        $exportedRefs = [];
        foreach ($expectedRows as $idx => $dbRow) {
            $csvRow = $dataRows[$idx];
            $expectedRef = reference_code((int) $dbRow['id']);
            $exportedRefs[] = $expectedRef;
            eq($expectedRef, $csvRow[0]);
            eq($dbRow['status'], $csvRow[1]);
            eq($dbRow['unit_name'], $csvRow[2]);
            eq(csv_cell((string) $dbRow['guest_name']), $csvRow[3]);
            eq(csv_cell((string) $dbRow['email']), $csvRow[4]);
            eq(csv_cell((string) $dbRow['phone']), $csvRow[5]);
            eq($dbRow['start_date'], $csvRow[6]);
            eq($dbRow['end_date'], $csvRow[7]);
            eq((string) $dbRow['adults'], $csvRow[8]);
            eq((string) $dbRow['kids'], $csvRow[9]);
            eq((string) $dbRow['unit_total'], $csvRow[10]);
            eq((string) $dbRow['entrance_total'], $csvRow[11]);
            eq((string) $dbRow['total'], $csvRow[12]);
        }
        eq(false, in_array($farRef, $exportedRefs, true));

        // Exact single-day range includes only the +250-day out-of-range fixture.
        $farCsvRes = wf_http_get($adminClient, "/admin/export.php?from={$farStart}&to={$farStart}");
        eq(200, $farCsvRes['status']);
        $farParsed = wf_parse_csv($farCsvRes['body']);
        eq(2, count($farParsed));
        eq($farRef, $farParsed[1][0]);
        eq('Far Future Guest', $farParsed[1][3]);
        eq($farStart, $farParsed[1][6]);
    });

    test('accommodation delete requires auth and CSRF, removes its photo, and protects booking history', function () use ($adminClient, $anonClient, &$sandbox, $projectRoot, $trackUpload, $ensureAdminLoggedIn, $createdUnitId, $res1Id) {
        $ensureAdminLoggedIn();
        $page = wf_http_get($adminClient, '/admin/accommodations.php?add=1');
        $csrf = wf_csrf($page['body']);
        $name = 'Temporary "<cottage>"';
        $image = wf_create_test_image($sandbox, 'png', 'delete-unit');
        $created = wf_http_post_multipart($adminClient, '/admin/accommodations.php', [
            'csrf' => $csrf, 'action' => 'save', 'id' => '', 'name' => $name,
            'type' => 'cottage', 'rate' => '400', 'capacity' => '4',
            'description' => 'Disposable HTTP deletion fixture', 'amenities' => '', 'is_active' => '1',
            'photo' => new CURLFile($image, 'image/png', 'delete-unit.png'),
        ]);
        eq(302, $created['status']);
        $unit = db_one('SELECT * FROM units WHERE name = ?', 's', [$name]);
        eq(true, $unit !== null);
        $id = (int) $unit['id'];
        $trackUpload($unit['photo']);
        $photo = $projectRoot . '/' . $unit['photo'];
        eq(true, is_file($photo));

        $inventory = wf_http_get($adminClient, '/admin/accommodations.php');
        $xp = wf_xpath($inventory['body']);
        $form = $xp->query('//form[@data-confirm-title][input[@name="action" and @value="delete"] and input[@name="id" and @value="' . $id . '"]]')->item(0);
        eq(true, $form instanceof DOMElement);
        eq(true, strpos($form->getAttribute('data-confirm'), $name) !== false);
        eq(1, $xp->query('//*[@id="adm-confirm-modal" and @role="alertdialog" and @hidden]')->length);
        eq(1, $xp->query('//*[@id="adm-confirm-accept"]')->length);
        eq(0, $xp->query('//cottage')->length);

        eq(302, wf_http_post($anonClient, '/admin/accommodations.php', ['action' => 'delete', 'id' => $id])['status']);
        eq(true, find_unit($id) !== null);
        eq(400, wf_http_post($adminClient, '/admin/accommodations.php', ['csrf' => 'invalid', 'action' => 'delete', 'id' => $id])['status']);
        eq(true, find_unit($id) !== null);
        wf_http_get($adminClient, '/admin/accommodations.php?action=delete&id=' . $id);
        eq(true, find_unit($id) !== null);

        $deleted = wf_http_post($adminClient, '/admin/accommodations.php', ['csrf' => $csrf, 'action' => 'delete', 'id' => $id]);
        eq(302, $deleted['status']);
        eq('accommodations.php', $deleted['location']);
        eq(null, find_unit($id));
        clearstatcache(true, $photo);
        eq(false, is_file($photo));
        $afterDelete = wf_http_get($adminClient, '/admin/accommodations.php');
        eq(true, strpos($afterDelete['body'], 'Accommodation deleted.') !== false);
        eq(false, strpos(wf_http_get($anonClient, '/html/services.php')['body'], 'Disposable HTTP deletion fixture') !== false);

        eq(true, $createdUnitId !== null && $res1Id !== null);
        $bookedBefore = find_unit($createdUnitId);
        $reservationBefore = find_reservation($res1Id);
        $refused = wf_http_post($adminClient, '/admin/accommodations.php', ['csrf' => $csrf, 'action' => 'delete', 'id' => $createdUnitId]);
        eq(302, $refused['status']);
        eq($bookedBefore, find_unit($createdUnitId));
        eq($reservationBefore, find_reservation($res1Id));
        eq(true, strpos(wf_http_get($adminClient, '/admin/accommodations.php')['body'], 'booking history') !== false);
        eq(true, is_file($projectRoot . '/' . $bookedBefore['photo']));

        $count = count(all_units());
        eq(302, wf_http_post($adminClient, '/admin/accommodations.php', ['csrf' => $csrf, 'action' => 'delete', 'id' => 'invalid'])['status']);
        eq($count, count(all_units()));
    });

    test('disposable server logged zero PHP warnings, notices, or fatal errors', function () use ($sandbox) {
        $phpErrors = is_file($sandbox['php_error_log']) ? trim((string) file_get_contents($sandbox['php_error_log'])) : '';
        eq('', $phpErrors);
    });
} finally {
    $cleanup();
}
