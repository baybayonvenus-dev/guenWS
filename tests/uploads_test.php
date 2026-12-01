<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/uploads.php';

$tmp = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($tmp, '<?php echo 1;');

test('webp detected', fn() => eq('webp', detect_image_ext(__DIR__ . '/../images/pool.webp')));
test('php disguised rejected', fn() => eq(null, detect_image_ext($tmp)));
test('no file', fn() => eq(['error' => 'Choose an image up to 5 MB.'], store_image(['error' => UPLOAD_ERR_NO_FILE, 'size' => 0, 'tmp_name' => '', 'name' => ''], 'gallery')));
test('ini size', fn() => eq(['error' => 'Image is larger than 5 MB.'], store_image(['error' => UPLOAD_ERR_INI_SIZE, 'size' => 0, 'tmp_name' => '', 'name' => 'a.jpg'], 'gallery')));
test('too big', fn() => eq(['error' => 'Image is larger than 5 MB.'], store_image(['error' => UPLOAD_ERR_OK, 'size' => 5 * 1024 * 1024 + 1, 'tmp_name' => $tmp, 'name' => 'a.jpg'], 'gallery')));
test('wrong type', fn() => eq(['error' => 'Only JPG, PNG or WEBP images are allowed.'], store_image(['error' => UPLOAD_ERR_OK, 'size' => 20, 'tmp_name' => $tmp, 'name' => 'a.jpg'], 'gallery')));
test('not an uploaded file', fn() => eq(['error' => 'Upload failed. Try again.'], store_image(['error' => UPLOAD_ERR_OK, 'size' => 1000, 'tmp_name' => __DIR__ . '/../images/pool.webp', 'name' => 'pool.webp'], 'gallery')));
test('bad subdir', fn() => eq(['error' => 'Upload failed. Try again.'], store_image(['error' => UPLOAD_ERR_OK, 'size' => 1000, 'tmp_name' => __DIR__ . '/../images/pool.webp', 'name' => 'pool.webp'], '../evil')));
unlink($tmp);
