<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

test('message ok', fn() => eq([], message_errors(['name' => 'Peña 🌄', 'email' => 'a@b.co', 'phone' => '', 'message' => 'Hello there'])));
test('message bad', fn() => eq(['name', 'email', 'message'], array_keys(message_errors(['name' => '', 'email' => 'no', 'phone' => '', 'message' => 'hi']))));
test('message bad phone', fn() => eq(['phone'], array_keys(message_errors(['name' => 'Ana', 'email' => 'a@b.co', 'phone' => 'abc', 'message' => 'Hello there']))));
test('save, unread, open marks read', function () {
    save_message(['name' => 'Peña <b>', 'email' => 'a@b.co', 'phone' => '', 'message' => 'Hello there']);
    eq(1, unread_count());
    $m = open_message((int) list_messages()[0]['id']);
    eq(['Peña <b>', 1], [$m['name'], $m['is_read']]);
    eq(0, unread_count());
});
test('mark_message_unread restores unread state for existing message', function () {
    $id = (int) list_messages()[0]['id'];
    eq(true, mark_message_unread($id));
    eq(1, unread_count());
    eq(0, (int) db_one('SELECT is_read FROM messages WHERE id = ?', 'i', [$id])['is_read']);
    eq(false, mark_message_unread(999999));
});
test('delete message', function () {
    delete_message((int) list_messages()[0]['id']);
    eq(0, count(list_messages()));
});
test('gallery add/delete', function () {
    $id = add_gallery_photo('uploads/gallery/x.webp', 'Sunrise', 'nature');
    eq(19, count(gallery_photos()));
    eq('uploads/gallery/x.webp', delete_gallery_photo($id));
    eq(null, delete_gallery_photo($id));
});
