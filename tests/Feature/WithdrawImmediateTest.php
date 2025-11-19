<?php

declare(strict_types=1);

namespace Tests\Feature;

use Hyperf\Testing\Client;
use Hyperf\Testing\TestCase;
use App\Model\Account;

class WithdrawImmediateTest extends TestCase
{
    public function test_can_make_immediate_withdraw(): void
    {
        $client = make(Client::class);

        $account = Account::create([
            'id' => uuid_create(),
            'name' => 'Maria',
            'balance' => 500,
        ]);

        $response = $client->json('POST', "/account/{$account->id}/balance/withdraw", [
            "method" => "PIX",
            "pix" => [
                "type" => "email",
                "key" => "usuario@example.com"
            ],
            "amount" => 120.50,
            "schedule" => null
        ]);

        $response->assertStatus(201);

        $account->refresh();

        $this->assertEquals(379.50, (float) $account->balance);
    }
}
