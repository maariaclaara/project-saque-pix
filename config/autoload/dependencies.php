<?php
use Hyperf\Utils\ApplicationContext;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Logger\LoggerFactory;
use App\Service\MailService;

return [
    MailService::class => function () {
        $container = ApplicationContext::getContainer();
        $logger = $container->get(StdoutLoggerInterface::class);
        $mailer = $container->get(\Hyperf\Mail\Mailer::class);
        return new MailService($mailer, $logger);
    },
];
