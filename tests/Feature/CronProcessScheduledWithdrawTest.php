<?php

declare(strict_types=1);

namespace Tests\Feature;

use Hyperf\Testing\TestCase;
use App\Model\Account;
use App\Model\AccountWithdraw;

class CronProcessScheduledWithdrawTest extends TestCase
{
    public function test_cron_processes_scheduled_withdraw(): void
    {
        $account = Account::create([
            'id' => uuid_create(),
            'name' => 'Maria',
            'balance' => 400,
        ]);

        $withdraw = AccountWithdraw::create([
            'id' => uuid_create(),
            'account_id' => $account->id,
            'amount' => 100,
            'scheduled' => true,
            'scheduled_for' => date('Y-m-d H:i:s', strtotime("-10 minutes")),
            'done' => false,
        ]);

        $this->artisan('withdraw:process-scheduled');

        $withdraw->refresh();
        $account->refresh();

        $this->assertTrue($withdraw->done);
        $this->assertEquals(300, (float) $account->balance);
    }
}
