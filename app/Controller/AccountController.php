<?php

namespace App\Controller;

use App\Service\AccountService;
use Hyperf\HttpServer\Contract\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class AccountController
{
    protected AccountService $accountService;
    protected LoggerInterface $logger;

    public function __construct(
        AccountService $accountService,
        LoggerInterface $logger
    ) {
        $this->accountService = $accountService;
        $this->logger = $logger;
    }

    /**
     * GET /account/{accountId}
     * Retorna os dados da conta.
     */
    public function getAccount(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $accountId
    ) {
        try {
            $account = $this->accountService->find($accountId);

            if (! $account) {
                return $response->json([
                    'error' => true,
                    'message' => 'Conta não encontrada.',
                ], 404);
            }

            return $response->json([
                'error' => false,
                'account' => [
                    'id' => $account->id,
                    'name' => $account->name,
                    'balance' => floatval($account->balance),
                ]
            ], 200);

        } catch (Throwable $e) {
            $this->logger->error('account.get_error', [
                'account_id' => $accountId,
                'error' => $e->getMessage()
            ]);

            return $response->json([
                'error' => true,
                'message' => 'Erro interno ao buscar conta.',
            ], 500);
        }
    }

    /**
     * GET /account/{accountId}/balance
     * Retorna apenas o saldo.
     */
    public function getBalance(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $accountId
    ) {
        try {
            $account = $this->accountService->find($accountId);

            if (! $account) {
                return $response->json([
                    'error' => true,
                    'message' => 'Conta não encontrada.',
                ], 404);
            }

            return $response->json([
                'error' => false,
                'balance' => floatval($account->balance),
            ], 200);

        } catch (Throwable $e) {
            $this->logger->error('account.balance_error', [
                'account_id' => $accountId,
                'error' => $e->getMessage()
            ]);

            return $response->json([
                'error' => true,
                'message' => 'Erro interno ao buscar saldo.',
            ], 500);
        }
    }
}
