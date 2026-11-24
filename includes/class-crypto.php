<?php
defined('ABSPATH') || exit;

/**
 * Symmetric encryption for stored secrets, keyed from the site's salts.
 * If the salts change, stored secrets must be entered again.
 */
// base64 is only used to store the encrypted binary (IV + MAC + ciphertext) as text; nothing is obfuscated.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
class ASES_Crypto
{
    const CIPHER = 'aes-256-cbc';

    public static function available()
    {
        return function_exists('openssl_encrypt') && in_array(self::CIPHER, openssl_get_cipher_methods(), true);
    }

    private static function key()
    {
        $material = (defined('ASES_ENCRYPTION_KEY') ? ASES_ENCRYPTION_KEY : '')
            . (defined('LOGGED_IN_KEY') ? LOGGED_IN_KEY : '')
            . (defined('LOGGED_IN_SALT') ? LOGGED_IN_SALT : '');

        if ($material === '') {
            $material = 'ases-' . site_url();
        }

        return hash('sha256', $material, true);
    }

    public static function encrypt($plain)
    {
        $plain = (string) $plain;
        if ($plain === '') {
            return '';
        }
        if (!self::available()) {
            return 'raw:' . base64_encode($plain);
        }
        $iv     = random_bytes(openssl_cipher_iv_length(self::CIPHER));
        $cipher = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv);
        $mac    = hash_hmac('sha256', $iv . $cipher, self::key(), true);

        return 'enc:' . base64_encode($iv . $mac . $cipher);
    }

    public static function decrypt($stored)
    {
        $stored = (string) $stored;
        if ($stored === '') {
            return '';
        }
        if (strpos($stored, 'raw:') === 0) {
            return (string) base64_decode(substr($stored, 4));
        }
        if (strpos($stored, 'enc:') !== 0 || !self::available()) {
            return $stored;
        }

        $data  = base64_decode(substr($stored, 4));
        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        if ($data === false || strlen($data) < $ivLen + 32) {
            return '';
        }

        $iv     = substr($data, 0, $ivLen);
        $mac    = substr($data, $ivLen, 32);
        $cipher = substr($data, $ivLen + 32);

        if (!hash_equals(hash_hmac('sha256', $iv . $cipher, self::key(), true), $mac)) {
            return '';
        }

        $plain = openssl_decrypt($cipher, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv);

        return $plain === false ? '' : $plain;
    }
}
