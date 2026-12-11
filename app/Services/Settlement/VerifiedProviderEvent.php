<?php

namespace App\Services\Settlement;

use App\Support\Money\Decimal;
use InvalidArgumentException;

/**
 * Facts a provider adapter has verified. `reference` is OUR instruction reference (pay_transactions.uuid) that
 * the provider echoes back; `providerReference` is the provider's own transaction id.
 */
final class VerifiedProviderEvent
{
    public const TYPES = ['payment.succeeded', 'payment.failed'];

    public function __construct(
        public readonly string $eventId,
        public readonly string $type,
        public readonly string $reference,
        public readonly ?string $providerReference,
        public readonly string $amount,
        public readonly string $currency,
        public readonly string $direction,
        public readonly ?string $failureReason = null,
    ) {
        if ($eventId === '' || !in_array($type, self::TYPES, true) || $reference === '') {
            throw new InvalidArgumentException('Incomplete provider event.');
        }
        if (!Decimal::isValid($amount) || !in_array($direction, ['inbound', 'outbound'], true) || strlen($currency) !== 3) {
            throw new InvalidArgumentException('Provider event amount, currency or direction is malformed.');
        }
        if ($type === 'payment.succeeded' && ($providerReference === null || $providerReference === '')) {
            throw new InvalidArgumentException('A successful provider event needs the provider reference.');
        }
    }
}
