<?php

declare(strict_types=1);

// File uji hanya untuk CLI; jangan pernah dieksekusi lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Security\HtmlSanitizer;
use App\Services\Gmail\GmailMessageMapper;
use App\Services\Gmail\MessageCache;
use App\Services\Gmail\MimeBuilder;

$failures = 0;
$check = static function (bool $condition, string $name) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . "  {$name}\n";
    if (!$condition) {
        $failures++;
    }
};

// MIME builder ---------------------------------------------------------------
$raw = MimeBuilder::build([
    'from_email' => 'sender@example.com',
    'from_name' => 'Nama Pengirim',
    'to' => ['penerima@example.com'],
    'cc' => ['cc@example.com'],
    'subject' => "Halo\r\nBcc: evil@example.com",
    'html' => '<p>Halo <strong>dunia</strong></p>',
    'text' => 'Halo dunia',
    'attachments' => [[
        'name' => 'catatan.txt',
        'mime' => 'text/plain',
        'data' => 'isi lampiran',
    ]],
]);
$mime = base64_decode(strtr($raw, '-_', '+/'), true);

$check(is_string($mime) && $mime !== '', 'MIME base64url dapat didekode');
$check(str_contains((string) $mime, "From: \"Nama Pengirim\" <sender@example.com>"), 'header From terbentuk');
$check(str_contains((string) $mime, 'Content-Type: multipart/mixed'), 'lampiran memakai multipart/mixed');
$check(str_contains((string) $mime, 'filename="catatan.txt"'), 'nama lampiran masuk MIME');
$check(!str_contains((string) $mime, "\r\nBcc: evil@example.com"), 'header injection dibersihkan');

$unicodeRaw = MimeBuilder::build([
    'from_email' => 'sender@example.com',
    'to' => ['penerima@example.com'],
    'subject' => 'Undangan rapat ✅',
    'html' => '<p>Halo</p>',
]);
$unicodeMime = base64_decode(strtr($unicodeRaw, '-_', '+/'), true);
$check(str_contains((string) $unicodeMime, 'Subject: =?UTF-8?B?'), 'subjek non-ASCII di-encode');

// HTML sanitizer -------------------------------------------------------------
$dirty = '<p onclick="alert(1)">Halo<script>alert(2)</script></p>'
    . '<a href="javascript:alert(3)">klik</a>'
    . '<img src="https://tracker.example.com/pixel.gif" alt="x">'
    . '<img src="/api/v1/attachments/1/abc/inline" alt="inline">'
    . '<iframe src="https://evil.example.com"></iframe>';
$clean = HtmlSanitizer::clean($dirty, true);

$check(!str_contains($clean, '<script'), 'script dihapus');
$check(!str_contains($clean, 'onclick'), 'atribut event dihapus');
$check(!str_contains($clean, 'javascript:'), 'href javascript dihapus');
$check(!str_contains($clean, '<iframe'), 'iframe dihapus');
$check(str_contains($clean, 'data-blocked-src="https://tracker.example.com/pixel.gif"'), 'gambar eksternal diblokir');
$check(!str_contains($clean, ' src="https://tracker.example.com/pixel.gif"'), 'src gambar eksternal dihapus');
$check(str_contains($clean, 'src="/api/v1/attachments/1/abc/inline"'), 'gambar relatif dipertahankan');

// Mapper helpers -------------------------------------------------------------
$check(GmailMessageMapper::folderFromLabels(['INBOX', 'UNREAD']) === 'inbox', 'label INBOX menjadi folder inbox');
$check(GmailMessageMapper::folderFromLabels(['SENT']) === 'sent', 'label SENT menjadi folder sent');
$check(GmailMessageMapper::folderFromLabels(['TRASH', 'INBOX']) === 'trash', 'TRASH diprioritaskan');
$check(GmailMessageMapper::parseAddress('"Budi, S.Kom" <budi@example.com>')['email'] === 'budi@example.com', 'alamat dengan nama diparse');
$list = GmailMessageMapper::parseAddressList('A <a@example.com>, b@example.com');
$check(count($list) === 2 && $list[1]['email'] === 'b@example.com', 'daftar alamat diparse');

// Detail mapper must carry account/message identity so the reading pane can
// reload images and run actions after the first render.
$detailPart = new \Google\Service\Gmail\MessagePart();
$detailPart->setMimeType('text/html');
$detailPart->setHeaders([
    new \Google\Service\Gmail\MessagePartHeader(['name' => 'From', 'value' => 'Pengirim <sender@example.com>']),
    new \Google\Service\Gmail\MessagePartHeader(['name' => 'To', 'value' => 'phase3.a@example.test']),
    new \Google\Service\Gmail\MessagePartHeader(['name' => 'Subject', 'value' => 'Detail gambar']),
]);
$detailPart->setBody(new \Google\Service\Gmail\MessagePartBody([
    'data' => rtrim(strtr(base64_encode('<p>Halo <img src="https://tracker.example.com/pixel.gif"></p>'), '+/', '-_'), '='),
]));
$detailMessage = new \Google\Service\Gmail\Message();
$detailMessage->setId('msg-detail-1');
$detailMessage->setThreadId('thread-detail-1');
$detailMessage->setInternalDate((string) (time() * 1000));
$detailMessage->setLabelIds(['INBOX']);
$detailMessage->setPayload($detailPart);
$detail = GmailMessageMapper::detail($detailMessage, true, 42, 'msg-detail-1');
$check(($detail['account_id'] ?? null) === 42, 'detail menyertakan account_id');
$check(!empty($detail['date']) && !empty($detail['gmail_message_id']), 'detail menyertakan tanggal dan id pesan');
$check(($detail['blocked_images'] ?? false) === true, 'detail menandai gambar eksternal diblokir');

$detailShown = GmailMessageMapper::detail($detailMessage, false, 42, 'msg-detail-1');
$check(str_contains($detailShown['html'], 'src="https://tracker.example.com/pixel.gif"'), 'detail memuat gambar eksternal saat diizinkan');

// Cache + ownership ----------------------------------------------------------
$pdo = Database::connection();
$cache = new MessageCache();
$pdo->beginTransaction();

try {
    $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
        ->execute(['Phase3 User A', 'phase3.user.a@example.test', password_hash('x', PASSWORD_DEFAULT)]);
    $userA = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO google_accounts (user_id, google_sub, email, display_name, connection_status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userA, 'phase3-sub-a', 'phase3.a@example.test', 'Akun A', 'connected']);
    $accountA = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
        ->execute(['Phase3 User B', 'phase3.user.b@example.test', password_hash('x', PASSWORD_DEFAULT)]);
    $userB = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO google_accounts (user_id, google_sub, email, display_name, connection_status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userB, 'phase3-sub-b', 'phase3.b@example.test', 'Akun B', 'connected']);
    $accountB = (int) $pdo->lastInsertId();

    $cache->upsert($accountA, [
        'gmail_message_id' => 'msg-inbox-1',
        'thread_id' => 'thread-1',
        'history_id' => 10,
        'from_name' => 'Pengirim Satu',
        'from_email' => 'satu@example.com',
        'to_emails' => [['name' => '', 'email' => 'phase3.a@example.test']],
        'cc_emails' => [],
        'subject' => 'Invoice bulanan',
        'snippet' => 'Terlampir invoice untuk bulan ini.',
        'internal_date' => date('Y-m-d H:i:s', time() - 60),
        'is_unread' => 1,
        'is_starred' => 0,
        'is_important' => 1,
        'has_attachment' => 1,
        'label_ids' => ['INBOX', 'UNREAD'],
        'folder' => 'inbox',
        'size_estimate' => 2048,
    ]);

    $cache->upsert($accountA, [
        'gmail_message_id' => 'msg-inbox-2',
        'thread_id' => 'thread-2',
        'history_id' => 11,
        'from_name' => 'Pengirim Dua',
        'from_email' => 'dua@example.com',
        'to_emails' => [],
        'cc_emails' => [],
        'subject' => 'Rapat mingguan',
        'snippet' => 'Jadwal rapat minggu depan.',
        'internal_date' => date('Y-m-d H:i:s', time() - 120),
        'is_unread' => 0,
        'is_starred' => 1,
        'is_important' => 0,
        'has_attachment' => 0,
        'label_ids' => ['INBOX', 'STARRED'],
        'folder' => 'inbox',
        'size_estimate' => 1024,
    ]);

    $cache->upsert($accountA, [
        'gmail_message_id' => 'msg-sent-1',
        'thread_id' => 'thread-3',
        'history_id' => 12,
        'from_name' => 'Akun A',
        'from_email' => 'phase3.a@example.test',
        'to_emails' => [['name' => '', 'email' => 'tujuan@example.com']],
        'cc_emails' => [],
        'subject' => 'Balasan terkirim',
        'snippet' => 'Sudah saya kirim.',
        'internal_date' => date('Y-m-d H:i:s', time() - 180),
        'is_unread' => 0,
        'is_starred' => 0,
        'is_important' => 0,
        'has_attachment' => 0,
        'label_ids' => ['SENT'],
        'folder' => 'sent',
        'size_estimate' => 512,
    ]);

    $cache->upsert($accountB, [
        'gmail_message_id' => 'msg-b-1',
        'thread_id' => 'thread-b',
        'history_id' => 1,
        'from_name' => 'Rahasia B',
        'from_email' => 'rahasia@example.com',
        'to_emails' => [],
        'cc_emails' => [],
        'subject' => 'Pesan user B',
        'snippet' => 'Tidak boleh terlihat user A.',
        'internal_date' => date('Y-m-d H:i:s'),
        'is_unread' => 1,
        'is_starred' => 0,
        'is_important' => 0,
        'has_attachment' => 0,
        'label_ids' => ['INBOX'],
        'folder' => 'inbox',
        'size_estimate' => 100,
    ]);

    $inbox = $cache->listForUser($userA, ['folder' => 'inbox', 'page' => 1, 'per_page' => 25]);
    $check($inbox['total'] === 2, 'inbox user A hanya berisi 2 pesan');
    $check($inbox['messages'][0]['gmail_message_id'] === 'msg-inbox-1', 'pesan terbaru diurutkan pertama');
    $check($inbox['messages'][0]['is_unread'] === true, 'status unread terbaca');

    $search = $cache->listForUser($userA, ['folder' => 'all', 'q' => 'invoice']);
    $check($search['total'] === 1 && $search['messages'][0]['from_email'] === 'satu@example.com', 'pencarian subjek berfungsi');

    $sent = $cache->listForUser($userA, ['folder' => 'sent']);
    $check($sent['total'] === 1, 'folder sent terpisah');

    $counts = $cache->countsForUser($userA);
    $check($counts['inbox'] === 2 && $counts['unread'] === 1 && $counts['starred'] === 1 && $counts['sent'] === 1, 'hitungan folder akurat');

    $filtered = $cache->listForUser($userA, ['folder' => 'inbox', 'account_ids' => [$accountA]]);
    $check($filtered['total'] === 2, 'filter akun berfungsi');

    $foreign = $cache->listForUser($userA, ['folder' => 'inbox', 'account_ids' => [$accountB]]);
    $check($foreign['total'] === 0, 'akun user lain tidak terlihat');

    $cache->patchLabels($accountA, 'msg-inbox-2', [], ['STARRED']);
    $updated = $cache->find($accountA, 'msg-inbox-2');
    $check($updated !== null && $updated['is_starred'] === false, 'patch label memperbarui bintang');

    $cache->applyLabels($accountA, 'msg-inbox-1', ['INBOX', 'STARRED']);
    $updated = $cache->find($accountA, 'msg-inbox-1');
    $check($updated['is_starred'] === true && $updated['is_unread'] === false, 'applyLabels memperbarui status');

    $cache->replaceAttachments((int) $updated['id'], [[
        'id' => 'att-1',
        'filename' => 'invoice.pdf',
        'mime_type' => 'application/pdf',
        'size' => 12345,
        'content_id' => '',
        'is_inline' => false,
    ]]);
    $attachment = $cache->findAttachment($accountA, 'msg-inbox-1', 'att-1');
    $check($attachment !== null && $attachment['filename'] === 'invoice.pdf', 'metadata lampiran tersimpan');

    $cache->remove($accountA, 'msg-inbox-2');
    $afterDelete = $cache->listForUser($userA, ['folder' => 'inbox']);
    $check($afterDelete['total'] === 1, 'hapus cache berfungsi');
} finally {
    $pdo->rollBack();
}

echo "\n";
if ($failures === 0) {
    echo "Semua uji Fase 3 lulus.\n";
    exit(0);
}

echo "{$failures} uji gagal.\n";
exit(1);
