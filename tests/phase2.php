<?php

declare(strict_types=1);

// File uji hanya untuk CLI; jangan pernah dieksekusi lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Security\CredentialCipher;
use App\Services\OAuth\StateStore;

$failures = 0;
$check = static function (bool $condition, string $name) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . "  {$name}\n";
    if (!$condition) {
        $failures++;
    }
};

$cipher = new CredentialCipher();
$aad = CredentialCipher::aad(1, 1);
$secret = 'refresh-token-contoh-' . bin2hex(random_bytes(8));
$blob = $cipher->encrypt($secret, $aad);

$check($blob !== $secret, 'ciphertext berbeda dari plaintext');
$check(strlen($blob) > 29, 'format blob memiliki nonce + tag');
$check($cipher->decrypt($blob, $aad) === $secret, 'dekripsi mengembalikan plaintext');

$tampered = $blob;
$tampered[strlen($tampered) - 1] = chr(ord($tampered[strlen($tampered) - 1]) ^ 0x01);
$threw = false;
try {
    $cipher->decrypt($tampered, $aad);
} catch (Throwable) {
    $threw = true;
}
$check($threw, 'ciphertext dimodifikasi ditolak');

$threw = false;
try {
    $cipher->decrypt($blob, CredentialCipher::aad(2, 1));
} catch (Throwable) {
    $threw = true;
}
$check($threw, 'AAD berbeda ditolak');

$states = new StateStore($cipher);
$bundle = $states->create(1, 'add_account', null, '/accounts');
$consumed = $states->consume($bundle['state'], 1);
$check($consumed !== null, 'state OAuth dapat dikonsumsi');
$check(($consumed['verifier'] ?? null) === $bundle['verifier'], 'PKCE verifier utuh');
$check($states->consume($bundle['state'], 1) === null, 'state OAuth tidak dapat dipakai ulang');
$check($states->consume('state-palsu', 1) === null, 'state palsu ditolak');

echo "\n";
if ($failures === 0) {
    echo "Semua uji kriptografi/state lulus.\n";
    exit(0);
}

echo "{$failures} uji gagal.\n";
exit(1);
