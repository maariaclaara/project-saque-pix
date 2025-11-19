<?php

declare(strict_types=1);

namespace Tests\Feature;

use Hyperf\Testing\Client;
use Hyperf\Testing\TestCase;
use App\Model\Account;

class WithdrawScheduledInsufficientBalanceTest extends TestCase
{
    public function test_scheduled_withdraw_fails_when_balance_insufficient(): void
    {
        $client = make(Client::class);

        $account = Account::create([
            'id' => uuid_create(),
            'name' => 'Maria',
            'balance' => 50,
        ]);

        $date = date('Y-m-d H:i:s', strtotime("+1 hour"));

        $response = $client->json('POST', "/account/{$account->id}/balance/withdraw", [
            "method" => "PIX",
            "pix" => [
                "type" => "email",
                "key" => "usuario@example.com"
            ],
            "amount" => 300,
            "schedule" => $date
        ]);

        $response->assertStatus(400);
    }
}
