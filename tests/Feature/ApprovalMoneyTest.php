<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Approvals\ApprovalQueueService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ApprovalMoneyTest extends TestCase
{
    public function test_money_comparison_preserves_decimal_precision(): void
    {
        $this->assertSame(0, ApprovalQueueService::compareMoney('1.0000', '1'));
        $this->assertSame(1, ApprovalQueueService::compareMoney('100000000000.0001', '100000000000.0000'));
        $this->assertSame(-1, ApprovalQueueService::compareMoney('99.9999', '100.0000'));
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        ApprovalQueueService::compareMoney('1.00001', '1.0000');
    }
}
