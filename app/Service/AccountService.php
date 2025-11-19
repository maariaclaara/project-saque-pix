<?php

namespace App\Service;

use App\Models\Account;
use Hyperf\DbConnection\Db;
use Psr\Log\LoggerInterface;
use Exception;

class AccountService
{
    protected LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Busca uma conta pelo ID.
     */
    public function find(string $id): ?Account
    {
        return Account::find($id);
    }

    /**
     * Debita o saldo de forma segura usando lock pessimista.
     *
     * IMPORTANTE:
     *  - Garante atomicidade
     *  - Protege contra race condition e double spending
     *  - Retorna:
     *      true  → débito realizado
     *      false → saldo insuficiente
     *
     * @throws Exception
     */
    public function debitWithLock(string $accountId, float $amount): array
    {
        return Db::transaction(function () use ($accountId, $amount) {

            // Bloqueia o registro para evitar concorrência
            $account = Account::where('id', $accountId)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw new Exception("Conta {$accountId} não encontrada.");
            }

            $currentBalance = floatval($account->balance);

            // Saldo insuficiente
            if ($currentBalance < $amount) {
                $this->logger->warning('account.debit_insufficient_balance', [
                    'account_id' => $accountId,
                    'balance'    => $currentBalance,
                    'requested'  => $amount,
                ]);

                return [
                    'success' => false,
                    'balance' => $currentBalance,
                    'new_balance' => $currentBalance,
                ];
            }

            // Debitar
            $newBalance = $currentBalance - $amount;
            $account->balance = $newBalance;
            $account->save();

            $this->logger->info('account.debited', [
                'account_id'   => $accountId,
                'old_balance'  => $currentBalance,
                'new_balance'  => $newBalance,
                'amount'       => $amount,
            ]);

            return [
                'success' => true,
                'balance' => $currentBalance,
                'new_balance' => $newBalance,
            ];
        });
    }

    /**
     * Crédito seguro (útil para estornos e possíveis extensões).
     */
    public function credit(string $accountId, float $amount): array
    {
        return Db::transaction(function () use ($accountId, $amount) {

            $account = Account::where('id', $accountId)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw new Exception("Conta {$accountId} não encontrada.");
            }

            $oldBalance = floatval($account->balance);
            $newBalance = $oldBalance + $amount;

            $account->balance = $newBalance;
            $account->save();

            $this->logger->info('account.credited', [
                'account_id' => $accountId,
                'old_balance' => $oldBalance,
                'new_balance' => $newBalance,
                'amount' => $amount,
            ]);

            return [
                'success' => true,
                'balance' => $oldBalance,
                'new_balance' => $newBalance,
            ];
        });
    }
}
