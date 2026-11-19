<?php

namespace Tests\Unit;

use App\Modules\Identity\Services\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** Vecteurs de test de la RFC 6238 (annexe B, SHA-1), tronqués à 6 chiffres. */
    public function test_rfc6238_vectors(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, Totp::codeAt($secret, Totp::currentStep($time)), "t={$time}");
        }
    }

    public function test_verify_accepts_clock_drift_and_refuses_replay(): void
    {
        $secret = Totp::generateSecret();
        $this->assertSame(32, strlen($secret));
        $now = 1_700_000_000;
        $step = Totp::currentStep($now);

        $this->assertSame($step, Totp::verify($secret, Totp::codeAt($secret, $step), timestamp: $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::codeAt($secret, $step - 1), timestamp: $now));
        $this->assertNull(Totp::verify($secret, Totp::codeAt($secret, $step - 3), timestamp: $now));
        $this->assertNull(Totp::verify($secret, Totp::codeAt($secret, $step), afterStep: $step, timestamp: $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', timestamp: $now));
    }

    public function test_base32_round_trip_and_uri(): void
    {
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        $uri = Totp::provisioningUri('ABC', 'rh@insp.cd', 'SIGRH');
        $this->assertStringStartsWith('otpauth://totp/SIGRH:rh%40insp.cd?secret=ABC&issuer=SIGRH', $uri);
    }
}
