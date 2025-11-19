<?php

declare(strict_types=1);

namespace Tests\Feature;

use Hyperf\Testing\Client;
use Hyperf\Testing\TestCase;
use App\Model\Account;

class WithdrawScheduledTest extends TestCase
{
    public function test_can_schedule_withdraw(): void
    {
        $client = make(Client::class);

        $account = Account::create([
            'id' => uuid_create(),
            'name' => 'Maria',
            'balance' => 600,
        ]);

        $date = date('Y-m-d H:i:s', strtotime("+2 hours"));

        $response = $client->json('POST', "/account/{$account->id}/balance/withdraw", [
            'method' => 'PIX',
            'pix' => [
                'type' => 'email',
                'key' => 'usuario@example.com'
            ],
            'amount' => 200,
            'schedule' => $date
        ]);

        $response->assertStatus(201);

        $this->assertDatabaseHas('account_withdraw', [
            'account_id' => $account->id,
            'scheduled' => true,
            'done' => false
        ]);
    }
}