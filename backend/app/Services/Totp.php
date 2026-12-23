<?php

namespace App\Services;

/** Time-based one-time passwords, RFC 6238 (SHA-1, 6 digits, 30 seconds). */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function secret(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $this->decode($secret), true);
        $o = ord($hash[19]) & 0xF;
        $n = unpack('N', substr($hash, $o, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Returns the matched time step, or null. Steps up to $lastStep were already used and are refused. */
    public function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $now = intdiv($time ?? time(), 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (($lastStep === null || $step > $lastStep) && hash_equals($this->code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public function uri(string $secret, string $email, string $issuer): string
    {
        return sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%s', rawurlencode($issuer), rawurlencode($email), $secret, rawurlencode($issuer));
    }

    private function decode(string $s): string
    {
        $bits = '';
        foreach (str_split(strtoupper($s)) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }
}
