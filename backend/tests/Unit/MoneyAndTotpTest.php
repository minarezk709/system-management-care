<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\Services\TotpService;
use App\Shared\Domain\ValueObjects\Money;

test('Money Value Object computes exact bcmath decimals without float drift', function (): void {
    $a = new Money('0.10', 'EGP');
    $b = new Money('0.20', 'EGP');
    $sum = $a->add($b);

    expect($sum->amount())->toBe('0.3000')
        ->and($sum->currency())->toBe('EGP')
        ->and($sum->equals(new Money('0.3', 'EGP')))->toBeTrue();
});

test('Money Value Object rejects currency mismatch', function (): void {
    $egp = new Money('100.00', 'EGP');
    $sar = new Money('100.00', 'SAR');

    expect(fn () => $egp->add($sar))->toThrow(InvalidArgumentException::class);
});

test('TotpService generates and verifies RFC 6238 6-digit codes', function (): void {
    $totp = new TotpService;
    $secret = $totp->generateSecret();
    $now = 1767072000;
    $code = $totp->generateCode($secret, $now);

    expect(strlen($code))->toBe(6)
        ->and($totp->verifyCode($secret, $code, 1, $now))->toBeTrue()
        ->and($totp->verifyCode($secret, '000000', 0, $now))->toBeFalse();
});
