<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Account;
use App\Service\WithdrawService;
use Hyperf\Testing\TestCase;

class WithdrawServiceTest extends TestCase
{
    public function test_cannot_withdraw_more_than_balance(): void
    {
        $account = new Account([
            'id' => uuid_create(),
            'name' => 'Test User',
            'balance' => 100,
        ]);

        $service = make(WithdrawService::class);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Insufficient balance');

        $service->withdrawImmediate($account, 200, [
            'type' => 'email',
            'key' => 'test@example.com',
        ]);
    }
}
