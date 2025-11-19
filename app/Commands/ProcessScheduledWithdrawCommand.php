<?php

namespace App\Commands;

use App\Models\AccountWithdraw;
use App\Service\WithdrawService;
use Carbon\Carbon;
use Hyperf\Command\Command as HyperfCommand;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Hyperf\Utils\Coroutine;
use Hyperf\Context\ApplicationContext;
use Hyperf\Di\Annotation\Inject;
use Hyperf\DbConnection\Db;

/**
 * Command para processar saques agendados.
 *
 * Uso:
 *  php bin/hyperf.php withdraw:process-scheduled
 */
class ProcessScheduledWithdrawCommand extends HyperfCommand
{
    protected ?string $name = 'withdraw:process-scheduled';

    /**
     * @var WithdrawService
     */
    protected WithdrawService $withdrawService;

    /**
     * @var LoggerInterface
     */
    protected LoggerInterface $logger;

    public function __construct(WithdrawService $withdrawService, LoggerInterface $logger)
    {
        parent::__construct();
        $this->withdrawService = $withdrawService;
        $this->logger = $logger;
    }

    protected function configure()
    {
        parent::configure();
        $this->setName($this->name)
            ->setDescription('Processa saques agendados (scheduled withdraws).')
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'Máximo de registros por execução (chunk size)', 50)
            ->addOption('max', null, InputOption::VALUE_OPTIONAL, 'Máximo total de registros para processar nesta execução (0 = ilimitado)', 0);
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $limit = (int) $input->getOption('limit') ?: 50;
        $max = (int) $input->getOption('max') ?: 0;

        $now = Carbon::now()->toDateTimeString();
        $output->writeln("[withdraw:process-scheduled] Iniciando processamento de saques agendados - now={$now}");
        $this->logger->info('withdraw.scheduled_command_start', ['now' => $now, 'limit' => $limit, 'max' => $max]);

        $processed = 0;
        $query = AccountWithdraw::query()
            ->where('scheduled', true)
            ->where('done', false)
            ->where('scheduled_for', '<=', $now)
            ->orderBy('scheduled_for', 'asc');

        // Se max > 0, limitamos os ids processados
        if ($max > 0 && $max < $limit) {
            $limit = $max;
        }

        try {
            $query->chunkById($limit, function ($withdraws) use (&$processed, $max, $limit, $output) {
                foreach ($withdraws as $withdraw) {
                    // Se atingimos o máximo pedido, encerramos
                    if ($max > 0 && $processed >= $max) {
                        $output->writeln("[withdraw:process-scheduled] Limite máximo atingido ({$max}).");
                        return false; // interrompe o chunkById
                    }

                    $output->writeln(sprintf(
                        "[withdraw:process-scheduled] Processando withdraw id=%s account_id=%s scheduled_for=%s amount=%s",
                        $withdraw->id,
                        $withdraw->account_id,
                        $withdraw->scheduled_for,
                        $withdraw->amount
                    ));

                    $this->logger->info('withdraw.scheduled_processing_start', [
                        'withdraw_id' => $withdraw->id,
                        'account_id' => $withdraw->account_id,
                        'scheduled_for' => $withdraw->scheduled_for,
                        'amount' => $withdraw->amount,
                    ]);

                    try {
                        // Delega o processamento ao serviço (que faz lock/transaction)
                        $this->withdrawService->processScheduledWithdraw($withdraw);

                        $this->logger->info('withdraw.scheduled_processing_done', [
                            'withdraw_id' => $withdraw->id,
                            'account_id' => $withdraw->account_id,
                            'done' => $withdraw->done,
                            'error' => $withdraw->error,
                            'error_reason' => $withdraw->error_reason,
                        ]);
                    } catch (\Throwable $e) {
                        // Em caso de erro, registrar e continuar
                        $this->logger->error('withdraw.scheduled_processing_error', [
                            'withdraw_id' => $withdraw->id,
                            'account_id' => $withdraw->account_id,
                            'message' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);

                        $output->writeln(sprintf(
                            "[withdraw:process-scheduled] Erro ao processar withdraw id=%s: %s",
                            $withdraw->id,
                            $e->getMessage()
                        ));

                        // Garantir que o withdraw seja marcado como processado com erro, caso o serviço não tenha feito
                        try {
                            if (! $withdraw->done) {
                                Db::transaction(function () use ($withdraw, $e) {
                                    $withdraw->done = true;
                                    $withdraw->error = true;
                                    $withdraw->error_reason = 'internal_error_command';
                                    $withdraw->save();
                                });
                            }
                        } catch (\Throwable $inner) {
                            $this->logger->error('withdraw.scheduled_mark_error_failed', [
                                'withdraw_id' => $withdraw->id,
                                'error' => $inner->getMessage()
                            ]);
                        }
                    }

                    $processed++;
                }

                // continua chunkById
                return true;
            });
        } catch (\Throwable $e) {
            $this->logger->critical('withdraw.scheduled_command_failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $output->writeln('[withdraw:process-scheduled] Falha crítica: ' . $e->getMessage());
            return 1;
        }

        $output->writeln("[withdraw:process-scheduled] Finalizado. Total processado: {$processed}");
        $this->logger->info('withdraw.scheduled_command_finished', ['processed' => $processed]);

        return 0;
    }
}
