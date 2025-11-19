<?php

namespace App\Service;

use Hyperf\Mail\Message;
use Hyperf\Mail\Mailer;
use Psr\Log\LoggerInterface;
use Carbon\Carbon;

class MailService
{
    protected Mailer $mailer;
    protected LoggerInterface $logger;

    public function __construct(Mailer $mailer, LoggerInterface $logger)
    {
        $this->mailer = $mailer;
        $this->logger = $logger;
    }

    /**
     * Envia email de saque realizado com sucesso.
     *
     * @param array $data
     * [
     *   'to' => 'email@example.com',
     *   'type' => 'email',
     *   'amount' => 150.75,
     *   'withdrawed_at' => '2025-01-01 10:00:00',
     *   'account_id' => 'uuid',
     *   'withdraw_id' => 'uuid'
     * ]
     */
    public function sendWithdrawNotification(array $data): void
    {
        try {
            $this->mailer->raw($this->buildSuccessTemplate($data), function (Message $message) use ($data) {
                $message->to($data['to'])
                    ->subject('Confirmação de Saque PIX');
            });

            $this->logger->info('mail.success_sent', [
                'to' => $data['to'],
                'withdraw_id' => $data['withdraw_id'] ?? null,
                'account_id' => $data['account_id'] ?? null,
            ]);
        } catch (\Throwable $e) {
            // **Importante**: falha no envio não afeta o saque.
            $this->logger->error('mail.success_failed', [
                'to' => $data['to'],
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Envia email de falha por saldo insuficiente.
     *
     * @param array $data
     * [
     *   'to' => 'email@example.com',
     *   'amount' => 150.75,
     *   'withdrawed_at' => '2025-01-01 10:00:00',
     *   'reason' => 'Saldo insuficiente'
     * ]
     */
    public function sendWithdrawFailureNotification(array $data): void
    {
        try {
            $this->mailer->raw($this->buildFailureTemplate($data), function (Message $message) use ($data) {
                $message->to($data['to'])
                    ->subject('Falha no Saque PIX');
            });

            $this->logger->info('mail.failure_sent', [
                'to' => $data['to'],
                'reason' => $data['reason'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('mail.failure_failed', [
                'to' => $data['to'],
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Template simples de saque realizado com sucesso.
     */
    protected function buildSuccessTemplate(array $d): string
    {
        return <<<TXT
Seu saque PIX foi realizado com sucesso!

🕒 Data/Hora: {$d['withdrawed_at']}
💰 Valor sacado: R$ {$d['amount']}
🔑 Chave PIX: {$d['to']}

Detalhes:
- Conta: {$d['account_id']}
- Operação: {$d['withdraw_id']}

Se você não reconhece esta operação, entre em contato imediatamente.
TXT;
    }

    /**
     * Template simples para falha por saldo insuficiente.
     */
    protected function buildFailureTemplate(array $d): string
    {
        return <<<TXT
Falha ao processar seu saque PIX.

🕒 Tentativa: {$d['withdrawed_at']}
💰 Valor solicitado: R$ {$d['amount']}
❌ Motivo: {$d['reason']}

Por favor, verifique seu saldo e tente novamente.
TXT;
    }
}
