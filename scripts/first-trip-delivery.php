<?php
declare(strict_types=1);

// CLI only. Called by the existing authorized production deployment, never by HTTP.
// The Git repository contains public code and, later, a sealed delta, not the private HTML.
const OLD_SHA = 'ddaffdbd1b1ea62fc1fd231f75cf08b573a41e1591cbe1c602493db70b902210';

function ensure(bool $condition, string $reason): void {
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}
function decode(string $data): string {
    $bytes = base64_decode($data, true);
    ensure($bytes !== false, 'invalid envelope encoding');
    return $bytes;
}
function atomicWrite(string $path, string $bytes, int $owner, int $group): void {
    $tmp = tempnam(dirname($path), '.delivery-');
    ensure(is_string($tmp), 'temporary file creation failed');
    try {
        ensure(chmod($tmp, 0600), 'temporary permissions failed');
        ensure(file_put_contents($tmp, $bytes) === strlen($bytes), 'temporary write failed');
        ensure(chown($tmp, $owner) && chgrp($tmp, $group), 'ownership preservation failed');
        ensure(rename($tmp, $path), 'atomic replacement failed');
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}
try {
    ensure(PHP_SAPI === 'cli' && $argc === 4, 'CLI arguments required');
    $directory = $argv[1];
    $keyDir = $argv[2];
    $envelopePath = $argv[3];
    $path = $directory . '/release.json';
    $keyPath = $keyDir . '/v8-0-private.pem';
    if (!is_file($path)) {
        echo "FIRST_TRIP_DELIVERY=missing_catalog\n";
        exit(0);
    }
    $lock = fopen($directory . '/.install.lock', 'c');
    ensure(is_resource($lock), 'catalog lock unavailable');
    try {
        ensure(flock($lock, LOCK_EX), 'catalog lock failed');
        $raw = file_get_contents($path);
        ensure(is_string($raw), 'catalog read failed');
        $record = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        ensure(is_array($record) && is_string($record['html'] ?? null)
            && is_string($record['sha256'] ?? null)
            && is_string($record['password_hash'] ?? null)
            && hash_equals($record['sha256'], hash('sha256', $record['html'])), 'catalog integrity check failed');
        if (!hash_equals(OLD_SHA, $record['sha256'])) {
            echo "FIRST_TRIP_DELIVERY=unexpected_version_no_change\n";
            exit(0);
        }
        if (!is_dir($keyDir)) {
            ensure(mkdir($keyDir, 0700, true), 'key directory creation failed');
        }
        ensure(!is_link($keyDir) && chmod($keyDir, 0700), 'key directory security failed');
        if (!is_file($envelopePath)) {
            if (!is_file($keyPath)) {
                $key = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
                ensure($key !== false && openssl_pkey_export($key, $pem), 'key generation failed');
                atomicWrite($keyPath, $pem, fileowner($keyDir), filegroup($keyDir));
            }
            $key = openssl_pkey_get_private(file_get_contents($keyPath));
            ensure($key !== false, 'delivery key unavailable');
            $details = openssl_pkey_get_details($key);
            ensure(is_array($details) && is_string($details['key'] ?? null), 'public key extraction failed');
            echo "FIRST_TRIP_DELIVERY_PUBLIC_KEY=" . base64_encode($details['key']) . "\n";
            echo "FIRST_TRIP_DELIVERY=awaiting_sealed_delta\n";
            exit(0);
        }
        throw new RuntimeException('unexpected package during preparation');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
} catch (Throwable $error) {
    // No raw catalog content or secret material is ever logged.
    fwrite(STDERR, "FIRST_TRIP_DELIVERY=failed (see private server diagnostics if needed)\n");
    exit(1);
}
