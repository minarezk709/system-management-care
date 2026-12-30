<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObjects;

use InvalidArgumentException;

final readonly class Money
{
    public const SUPPORTED_CURRENCIES = ['EGP', 'SAR', 'AED', 'USD'];

    private string $amount;

    private string $currency;

    public function __construct(string $amount, string $currency = 'EGP')
    {
        if (! preg_match('/^-?\d+(\.\d{1,4})?$/', $amount)) {
            throw new InvalidArgumentException("Invalid decimal monetary amount: {$amount}");
        }

        $normalizedCurrency = strtoupper(trim($currency));
        if (! in_array($normalizedCurrency, self::SUPPORTED_CURRENCIES, true)) {
            throw new InvalidArgumentException("Unsupported currency: {$normalizedCurrency}");
        }

        $this->amount = bcadd($amount, '0', 4);
        $this->currency = $normalizedCurrency;
    }

    public static function zero(string $currency = 'EGP'): self
    {
        return new self('0.0000', $currency);
    }

    public function amount(): string
    {
        return $this->amount;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(bcadd($this->amount, $other->amount, 4), $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(bcsub($this->amount, $other->amount, 4), $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency
            && bccomp($this->amount, $other->amount, 4) === 0;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Currency mismatch: cannot combine {$this->currency} with {$other->currency}"
            );
        }
    }
}
