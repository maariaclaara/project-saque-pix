<?php

namespace App\Service;

use App\Models\Account;
use App\Models\AccountWithdraw;
use App\Models\AccountWithdrawPix;
use Carbon\Carbon;
use Hyperf\DbConnection\Db;
use Psr\Log\LoggerInterface;
use Hyperf\Utils\Arr;
use InvalidArgumentException;
use Exception;

class WithdrawService
{
    protected MailService $mailService;
    protected LoggerInterface $logger;

    public function __construct(MailService $mailService, LoggerInterface $logger)
    {
        $this->mailService = $mailService;
        $this->logger = $logger;
    }

    /**
     * Cria um saque (imediato ou agendado).
     *
     * @param string $accountId
     * @param array $payload - [
     *   'method' => 'PIX',
     *   'pix' => ['type' => 'email', 'key' => 'user@ex.com'],
     *   'amount' => 150.75,
     *   'schedule' => null | 'YYYY-MM-DD HH:ii'
     * ]
     *
     * @return AccountWithdraw
     *
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function createWithdraw(string $accountId, array $payload): AccountWithdraw
    {
        // Normalizar dados
        $method = Arr::get($payload, 'method');
        $pix = Arr::get($payload, 'pix', []);
        $amount = floatval(Arr::get($payload, 'amount', 0));
        $schedule = Arr::get($payload, 'schedule', null);

        // Validações básicas
        if (empty($method) || strtoupper($method) !== 'PIX') {
            throw new InvalidArgumentException('Apenas método PIX é suportado no momento.');
        }

        if (!is_array($pix) || empty($pix['type']) || empty($pix['key'])) {
            throw new InvalidArgumentException('Dados do PIX inválidos.');
        }

        // Somente email por enquanto
        if (strtolower($pix['type']) !== 'email') {
            throw new InvalidArgumentException('Apenas chaves PIX do tipo "email" são aceitas.');
        }

        if (!filter_var($pix['key'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Chave PIX inválida: não é um email válido.');
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount deve ser maior que zero.');
        }

        // Validar schedule (se informado)
        $isScheduled = false;
        $scheduledFor = null;
        if (!is_null($schedule)) {
            try {
                $scheduledFor = Carbon::parse($schedule);
            } catch (\Throwable $e) {
                throw new InvalidArgumentException('Formato de schedule inválido. Use "YYYY-MM-DD HH:ii".');
            }

            $now = Carbon::now();
            if ($scheduledFor->lessThanOrEqualTo($now)) {
                throw new InvalidArgumentException('Não é permitido agendar para data/hora no passado.');
            }

            if ($scheduledFor->greaterThan($now->copy()->addDays(7))) {
                throw new InvalidArgumentException('Não é permitido agendar para mais de 7 dias no futuro.');
            }

            $isScheduled = true;
        }

        // Criação do registro (agendado ou para processamento imediato)
        // Use transação para consistência ao criar registros relacionados
        return Db::transaction(function () use (
            $accountId,
            $method,
            $pix,
            $amount,
            $isScheduled,
            $scheduledFor
        ) {
            // Buscar conta (sem lock aqui — lockagem só na execução do saque)
            $account = Account::find($accountId);
            if (! $account) {
                throw new InvalidArgumentException('Conta não encontrada.');
            }

            // Criar registro de withdraw com estado inicial
            $withdraw = new AccountWithdraw();
            $withdraw->id = (string) \Hyperf\Utils\Str::uuid();
            $withdraw->account_id = $account->id;
            $withdraw->method = strtoupper($method);
            $withdraw->amount = $amount;
            $withdraw->scheduled = $isScheduled;
            $withdraw->scheduled_for = $isScheduled ? $scheduledFor->toDateTimeString() : null;
            $withdraw->done = false;
            $withdraw->error = false;
            $withdraw->error_reason = null;
            $withdraw->save();

            // Criar registro PIX
            $pixModel = new AccountWithdrawPix();
            $pixModel->account_withdraw_id = $withdraw->id;
            $pixModel->type = strtolower($pix['type']);
            $pixModel->key = $pix['key'];
            $pixModel->save();

            $this->logger->info('withdraw.created', [
                'withdraw_id' => $withdraw->id,
                'account_id' => $accountId,
                'scheduled' => $isScheduled,
                'amount' => $amount,
            ]);

            // Se agendado, apenas retorna o registro (cron fará o processamento)
            if ($isScheduled) {
                return $withdraw;
            }

            // Senão, processa imediatamente
            try {
                $this->processImmediateWithdraw($withdraw, $account, $pixModel);
            } catch (\Throwable $e) {
                // Em caso de erro, marca e re-lança para que a transação seja revertida
                $withdraw->error = true;
                $withdraw->error_reason = 'internal_error';
                $withdraw->save();

                $this->logger->error('withdraw.immediate_error', [
                    'withdraw_id' => $withdraw->id,
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }

            // Recarregar e retornar
            $withdraw->refresh();
            return $withdraw;
        });
    }

    /**
     * Executa o fluxo de saque imediato dentro de transação externa.
     *
     * @param AccountWithdraw $withdraw
     * @param Account $account
     * @param AccountWithdrawPix $pixModel
     *
     * @return void
     *
     * @throws Exception
     */
    protected function processImmediateWithdraw(AccountWithdraw $withdraw, Account $account, AccountWithdrawPix $pixModel): void
    {
        // Garantir atomicidade e proteção contra concorrência
        Db::beginTransaction();
        try {
            // Recarrega a conta com lock for update
            $lockedAccount = Account::where('id', $account->id)->lockForUpdate()->first();

            if (! $lockedAccount) {
                throw new Exception('Conta não encontrada (lock).');
            }

            // Verifica saldo
            $currentBalance = floatval($lockedAccount->balance);
            if ($currentBalance < floatval($withdraw->amount)) {
                // marca como processado com erro de saldo insuficiente
                $withdraw->done = true;
                $withdraw->error = true;
                $withdraw->error_reason = 'insufficient_balance';
                $withdraw->save();

                Db::commit();

                $this->logger->warning('withdraw.insufficient_balance', [
                    'withdraw_id' => $withdraw->id,
                    'account_id'  => $lockedAccount->id,
                    'balance'     => $currentBalance,
                    'amount'      => $withdraw->amount,
                ]);

                return;
            }

            // Debitar saldo
            $lockedAccount->balance = $currentBalance - floatval($withdraw->amount);
            $lockedAccount->save();

            // Marcar withdraw como concluído
            $withdraw->done = true;
            $withdraw->error = false;
            $withdraw->error_reason = null;
            $withdraw->save();

            Db::commit();

            $this->logger->info('withdraw.processed', [
                'withdraw_id' => $withdraw->id,
                'account_id' => $lockedAccount->id,
                'new_balance' => $lockedAccount->balance,
                'amount' => $withdraw->amount,
            ]);

            // Enviar email de notificação (executado fora da transação)
            try {
                $this->mailService->sendWithdrawNotification([
                    'to' => $pixModel->key,
                    'type' => $pixModel->type,
                    'amount' => $withdraw->amount,
                    'withdrawed_at' => Carbon::now()->toDateTimeString(),
                    'account_id' => $lockedAccount->id,
                    'withdraw_id' => $withdraw->id,
                ]);
                $this->logger->info('withdraw.email_sent', [
                    'withdraw_id' => $withdraw->id,
                    'to' => $pixModel->key,
                ]);
            } catch (\Throwable $mailEx) {
                // Logar falha no envio, mas não reverter o saque (idéia: tentar reenvio / DLQ)
                $this->logger->error('withdraw.email_failed', [
                    'withdraw_id' => $withdraw->id,
                    'error' => $mailEx->getMessage(),
                ]);
            }
        } catch (\Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    /**
     * Método utilizado pelo cron para processar saques agendados.
     * Deve ser chamado por ProcessScheduledWithdrawCommand.
     *
     * @param AccountWithdraw $withdraw
     * @return void
     */
    public function processScheduledWithdraw(AccountWithdraw $withdraw): void
    {
        // Validações de segurança redundantes
        if (! $withdraw->scheduled) {
            $this->logger->warning('withdraw.process_scheduled_called_on_non_scheduled', [
                'withdraw_id' => $withdraw->id
            ]);
            return;
        }

        // Buscar conta e pix
        $account = Account::find($withdraw->account_id);
        $pix = $withdraw->pix()->first();

        if (! $account || ! $pix) {
            $withdraw->done = true;
            $withdraw->error = true;
            $withdraw->error_reason = 'account_or_pix_missing';
            $withdraw->save();

            $this->logger->error('withdraw.scheduled_missing_data', [
                'withdraw_id' => $withdraw->id
            ]);
            return;
        }

        // Reaplicar validações (por segurança)
        if (strtolower($pix->type) !== 'email' || !filter_var($pix->key, FILTER_VALIDATE_EMAIL)) {
            $withdraw->done = true;
            $withdraw->error = true;
            $withdraw->error_reason = 'invalid_pix';
            $withdraw->save();

            $this->logger->error('withdraw.scheduled_invalid_pix', [
                'withdraw_id' => $withdraw->id,
                'pix_type' => $pix->type,
                'pix_key' => $pix->key,
            ]);
            return;
        }

        // Processamento similar ao imediato (utiliza lock e cheque de saldo)
        Db::beginTransaction();
        try {
            $lockedAccount = Account::where('id', $account->id)->lockForUpdate()->first();
            if (! $lockedAccount) {
                throw new Exception('Conta não encontrada (lock) ao processar agendado.');
            }

            $currentBalance = floatval($lockedAccount->balance);
            if ($currentBalance < floatval($withdraw->amount)) {
                $withdraw->done = true;
                $withdraw->error = true;
                $withdraw->error_reason = 'insufficient_balance';
                $withdraw->save();

                Db::commit();

                $this->logger->warning('withdraw.scheduled_insufficient_balance', [
                    'withdraw_id' => $withdraw->id,
                    'account_id' => $lockedAccount->id,
                    'balance' => $currentBalance,
                    'amount' => $withdraw->amount,
                ]);

                // enviar e-mail informando falha por saldo insuficiente (requisito do PDF)
                try {
                    $this->mailService->sendWithdrawFailureNotification([
                        'to' => $pix->key,
                        'amount' => $withdraw->amount,
                        'withdrawed_at' => Carbon::now()->toDateTimeString(),
                        'reason' => 'Saldo insuficiente'
                    ]);
                    $this->logger->info('withdraw.scheduled_failure_email_sent', [
                        'withdraw_id' => $withdraw->id,
                        'to' => $pix->key
                    ]);
                } catch (\Throwable $mailEx) {
                    $this->logger->error('withdraw.scheduled_failure_email_error', [
                        'withdraw_id' => $withdraw->id,
                        'error' => $mailEx->getMessage()
                    ]);
                }

                return;
            }

            // Debitar saldo
            $lockedAccount->balance = $currentBalance - floatval($withdraw->amount);
            $lockedAccount->save();

            // Marcar como processado com sucesso
            $withdraw->done = true;
            $withdraw->error = false;
            $withdraw->error_reason = null;
            $withdraw->save();

            Db::commit();

            $this->logger->info('withdraw.scheduled_processed', [
                'withdraw_id' => $withdraw->id,
                'account_id' => $lockedAccount->id,
                'new_balance' => $lockedAccount->balance,
                'amount' => $withdraw->amount,
            ]);

            // Enviar e-mail de confirmação
            try {
                $this->mailService->sendWithdrawNotification([
                    'to' => $pix->key,
                    'type' => $pix->type,
                    'amount' => $withdraw->amount,
                    'withdrawed_at' => Carbon::now()->toDateTimeString(),
                    'account_id' => $lockedAccount->id,
                    'withdraw_id' => $withdraw->id,
                ]);
                $this->logger->info('withdraw.scheduled_email_sent', [
                    'withdraw_id' => $withdraw->id,
                    'to' => $pix->key,
                ]);
            } catch (\Throwable $mailEx) {
                $this->logger->error('withdraw.scheduled_email_failed', [
                    'withdraw_id' => $withdraw->id,
                    'error' => $mailEx->getMessage(),
                ]);
            }

        } catch (\Throwable $e) {
            Db::rollBack();

            $withdraw->done = true;
            $withdraw->error = true;
            $withdraw->error_reason = 'internal_error';
            $withdraw->save();

            $this->logger->error('withdraw.scheduled_internal_error', [
                'withdraw_id' => $withdraw->id,
                'error' => $e->getMessage()
            ]);
        }
    }
}
