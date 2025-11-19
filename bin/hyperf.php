#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hyperf\Utils\ApplicationContext;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Framework\Bootstrap\ServerBootstrap;
use Hyperf\Utils\Coroutine;
use Hyperf\Contract\StdoutLoggerInterface as LoggerInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Função principal para inicializar o Hyperf.
 * Suporta:
 * 1. Rodar servidor HTTP
 * 2. Rodar comandos CLI (ex: ProcessScheduledWithdrawCommand)
 */

Coroutine::create(function () {
    $container = ApplicationContext::getContainer();

    /** @var ConfigInterface $config */
    $config = $container->get(ConfigInterface::class);

    /** @var LoggerInterface $logger */
    $logger = $container->get(LoggerInterface::class);

    $logger->info(sprintf('Starting %s...', $config->get('server.name', 'Hyperf')));

    $bootstrap = new ServerBootstrap($container);

    // Detectar argumentos CLI
    global $argv;
    if (isset($argv[1])) {
        $command = $argv[1];

        // Comando customizado: processar saques agendados
        if ($command === 'process:scheduled-withdraw') {
            $logger->info('Running scheduled withdraw processing...');
            $commandClass = \App\Commands\ProcessScheduledWithdrawCommand::class;
            $commandInstance = $container->get($commandClass);
            $commandInstance->handle();
            $logger->info('Scheduled withdraw processing completed.');
            return;
        }
    }

    // Se não houver comando, iniciar servidor HTTP
    $bootstrap->start();
});
