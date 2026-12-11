<?php
declare(strict_types=1);

// CLI only. Called by the existing authorized production deployment, never by HTTP.
// The Git repository contains public code and, later, a sealed delta, not the private HTML.
const OLD_SHA = 'f2922c6e48066c0ec67ba4e1ba4b96a290aa56004ed8c0fc66a49d3a823e7ac6';
const NEW_SHA = 'f7e87d5fea9848c8275d80fdf4dc2fc8536bbec243a20e756a3a244312d12edb';
const NEW_SIZE = 1782150;
const AAD = 'first-trip-delivery:DR31.6:' . OLD_SHA . ':' . NEW_SHA;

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
    $keyPath = $keyDir . '/dr31-6-private.pem';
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
        if (hash_equals(NEW_SHA, $record['sha256'])) {
            if (is_file($keyPath)) {
                ensure(unlink($keyPath), 'delivery key removal failed');
            }
            echo "FIRST_TRIP_DELIVERY=already_installed sha256=" . NEW_SHA . "\n";
            exit(0);
        }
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
        ensure(is_file($keyPath), 'private delivery key missing');
        ensure(filesize($envelopePath) <= 256 * 1024, 'sealed delta too large');
        $envelope = json_decode(file_get_contents($envelopePath), true, 8, JSON_THROW_ON_ERROR);
        ensure(is_array($envelope) && array_keys($envelope) === ['key', 'nonce', 'tag', 'ciphertext'], 'invalid envelope schema');
        $private = openssl_pkey_get_private(file_get_contents($keyPath));
        ensure($private !== false && openssl_private_decrypt(decode($envelope['key']), $aes, $private, OPENSSL_PKCS1_OAEP_PADDING)
            && strlen($aes) === 32, 'sealed key verification failed');
        $nonce = decode($envelope['nonce']);
        $tag = decode($envelope['tag']);
        ensure(strlen($nonce) === 12 && strlen($tag) === 16, 'invalid AES-GCM parameters');
        $compressed = openssl_decrypt(decode($envelope['ciphertext']), 'aes-256-gcm', $aes,
            OPENSSL_RAW_DATA, $nonce, $tag, AAD);
        ensure(is_string($compressed), 'sealed delta authentication failed');
        $delta = gzdecode($compressed, 256 * 1024);
        ensure(is_string($delta), 'delta decompression failed');
        $ops = json_decode($delta, true, 8, JSON_THROW_ON_ERROR);
        ensure(is_array($ops) && array_is_list($ops) && count($ops) <= 100, 'invalid delta operations');
        $html = '';
        $oldHtml = $record['html'];
        foreach ($ops as $op) {
            ensure(is_array($op) && count($op) === 1, 'invalid delta operation');
            if (isset($op['copy'])) {
                $copy = $op['copy'];
                ensure(is_array($copy) && array_is_list($copy) && count($copy) === 2
                    && is_int($copy[0]) && is_int($copy[1])
                    && $copy[0] >= 0 && $copy[1] >= 0 && $copy[0] <= strlen($oldHtml)
                    && $copy[1] <= strlen($oldHtml) - $copy[0], 'invalid delta copy range');
                $html .= substr($oldHtml, $copy[0], $copy[1]);
            } else {
                ensure(is_string($op['add'] ?? null), 'invalid delta insertion');
                $html .= decode($op['add']);
            }
            ensure(strlen($html) <= NEW_SIZE, 'delta output too large');
        }
        ensure(strlen($html) === NEW_SIZE && hash_equals(NEW_SHA, hash('sha256', $html)), 'new catalog hash mismatch');
        $owner = fileowner($path);
        $group = filegroup($path);
        ensure(is_int($owner) && is_int($group), 'catalog ownership unavailable');
        $archive = $directory . '/catalog-previous-' . OLD_SHA . '.html';
        if (!is_file($archive)) {
            atomicWrite($archive, $oldHtml, $owner, $group);
        }
        ensure(hash_equals(OLD_SHA, hash_file('sha256', $archive)), 'old catalog archive verification failed');
        $record['html'] = $html;
        $record['sha256'] = NEW_SHA;
        atomicWrite($path, json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $owner, $group);
        $installed = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        ensure(hash_equals(NEW_SHA, hash('sha256', $installed['html'])) && $installed === $record, 'post-install verification failed');
        ensure(unlink($keyPath), 'delivery key removal failed');
        echo "FIRST_TRIP_DELIVERY=installed sha256=" . NEW_SHA . " bytes=" . NEW_SIZE . "\n";
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
} catch (Throwable $error) {
    // No raw catalog content or secret material is ever logged.
    fwrite(STDERR, "FIRST_TRIP_DELIVERY=failed (see private server diagnostics if needed)\n");
    exit(1);
}
