<?php

namespace App\Controller;

use App\Service\WithdrawService;
use Hyperf\HttpServer\Contract\ResponseInterface;
use Hyperf\Validation\Contract\ValidatorFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class WithdrawController
{
    protected WithdrawService $withdrawService;
    protected ValidatorFactoryInterface $validatorFactory;
    protected LoggerInterface $logger;

    public function __construct(
        WithdrawService $withdrawService,
        ValidatorFactoryInterface $validatorFactory,
        LoggerInterface $logger
    ) {
        $this->withdrawService = $withdrawService;
        $this->validatorFactory = $validatorFactory;
        $this->logger = $logger;
    }

    /**
     * POST /account/{accountId}/balance/withdraw
     */
    public function withdraw(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $accountId
    ) {
        $data = $request->getParsedBody();

        // Validação da request
        $validator = $this->validatorFactory->make($data, [
            'method' => 'required|string|in:PIX,pix',
            'amount' => 'required|numeric|min:0.01',

            'pix.type' => 'required|string|in:email',
            'pix.key' => 'required|string|email',

            'schedule' => 'nullable|string',
        ], [
            'method.in' => 'Atualmente apenas método PIX é suportado.',
            'pix.key.email' => 'A chave PIX deve ser um email válido.',
        ]);

        if ($validator->fails()) {
            return $response->json([
                'error' => true,
                'message' => 'Dados inválidos.',
                'details' => $validator->errors()->toArray(),
            ], 422);
        }

        try {
            $withdraw = $this->withdrawService->createWithdraw($accountId, $data);

            return $response->json([
                'error' => false,
                'message' => $withdraw->scheduled
                    ? 'Saque agendado com sucesso.'
                    : 'Saque realizado com sucesso.',
                'withdraw' => [
                    'id' => $withdraw->id,
                    'scheduled' => $withdraw->scheduled,
                    'scheduled_for' => $withdraw->scheduled_for,
                    'amount' => $withdraw->amount,
                    'done' => $withdraw->done,
                    'error' => $withdraw->error,
                    'error_reason' => $withdraw->error_reason,
                ]
            ], 200);

        } catch (Throwable $e) {

            $this->logger->error('withdraw.controller_error', [
                'account_id' => $accountId,
                'error' => $e->getMessage(),
            ]);

            // Erros de regra de negócio
            if ($e instanceof \InvalidArgumentException) {
                return $response->json([
                    'error' => true,
                    'message' => $e->getMessage(),
                ], 400);
            }

            // Erros inesperados
            return $response->json([
                'error' => true,
                'message' => 'Erro interno ao processar o saque.',
            ], 500);
        }
    }
}
