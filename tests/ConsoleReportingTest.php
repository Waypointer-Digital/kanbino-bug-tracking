<?php

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Kanbino\BugTracking\KanbinoClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../src/KanbinoClient.php';

final class ConsoleReportingTest extends TestCase
{
    #[DataProvider('reportingCases')]
    public function test_reporting_filter(array $argv, bool $console, bool $ignoreTinker, string $disabled, bool $expected): void
    {
        $previousApp = Container::getInstance();
        $previousArgv = $_SERVER['argv'] ?? null;
        $previousDisabled = getenv('KANBINO_BUG_TRACKING_DISABLED');

        try {
            $app = new class($console) extends Application
            {
                public function __construct(private bool $console) { parent::__construct(); }
                public function runningInConsole() { return $this->console; }
            };
            Container::setInstance($app);
            $app->instance('config', new Repository(['kanbino-bug-tracking' => [
                'ignore_tinker' => $ignoreTinker,
                'queue' => false,
            ]]));
            $_SERVER['argv'] = $argv;
            putenv('KANBINO_BUG_TRACKING_DISABLED='.$disabled);

            $client = new class('test', 'https://example.test', 'testing') extends KanbinoClient
            {
                public bool $sent = false;
                protected function buildPayload(Throwable $e, array $breadcrumbs, array $extraContext): array { return []; }
                protected function sendSync(array $payload): void { $this->sent = true; }
            };
            $client->captureException(new RuntimeException('Invalid diagnostic query'));
            self::assertSame($expected, $client->sent);
        } finally {
            Container::setInstance($previousApp);
            if ($previousArgv === null) {
                unset($_SERVER['argv']);
            } else {
                $_SERVER['argv'] = $previousArgv;
            }
            putenv($previousDisabled === false ? 'KANBINO_BUG_TRACKING_DISABLED' : 'KANBINO_BUG_TRACKING_DISABLED='.$previousDisabled);
        }
    }

    public static function reportingCases(): array
    {
        return [
            'interactive tinker' => [['artisan', 'tinker'], true, true, '', false],
            'tinker execute' => [['artisan', 'tinker', '--execute=throw new Exception();'], true, true, '', false],
            'global option before tinker' => [['artisan', '--env=production', 'tinker'], true, true, '', false],
            'tinker opt in' => [['artisan', 'tinker'], true, false, '', true],
            'queue worker' => [['artisan', 'queue:work'], true, true, '', true],
            'scheduler' => [['artisan', 'schedule:run'], true, true, '', true],
            'normal command' => [['artisan', 'catalog:audit'], true, true, '', true],
            'argument named tinker' => [['artisan', 'catalog:audit', 'tinker'], true, true, '', true],
            'http' => [['index.php'], false, true, '', true],
            'stdin script remains opt in' => [[], true, true, '', true],
            'diagnostic disabled' => [[], true, true, '1', false],
            'diagnostic disabled true' => [[], true, true, 'true', false],
            'disabled false' => [[], true, true, 'false', true],
        ];
    }
}
