<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/http_helpers.php';

test('HTTP test cleanup preserves unrelated uploads created during a test run', function () {
    $root = sys_get_temp_dir() . '/lagalag-cleanup-check-' . bin2hex(random_bytes(6));
    mkdir($root . '/uploads/units', 0700, true);
    mkdir($root . '/uploads/gallery', 0700, true);
    $existing = 'uploads/units/' . str_repeat('a', 32) . '.png';
    $owned = 'uploads/units/' . str_repeat('b', 32) . '.png';
    $unrelatedNew = 'uploads/gallery/' . str_repeat('c', 32) . '.png';
    try {
        file_put_contents($root . '/' . $existing, 'existing user file');
        $baseline = wf_snapshot_uploads($root);
        file_put_contents($root . '/' . $owned, 'owned test file');
        file_put_contents($root . '/' . $unrelatedNew, 'concurrent user file');
        wf_cleanup_uploads($root, [$owned], $baseline);
        eq(false, is_file($root . '/' . $owned));
        eq(true, is_file($root . '/' . $existing));
        eq(true, is_file($root . '/' . $unrelatedNew));
    } finally {
        foreach ([$existing, $owned, $unrelatedNew] as $file) {
            if (is_file($root . '/' . $file)) unlink($root . '/' . $file);
        }
        rmdir($root . '/uploads/units');
        rmdir($root . '/uploads/gallery');
        rmdir($root . '/uploads');
        rmdir($root);
    }
});
