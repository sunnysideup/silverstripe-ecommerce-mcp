<?php

declare(strict_types=1);

namespace Sunnysideup\EcommerceMCP\Tasks;

use SilverStripe\Dev\BuildTask;
use SilverStripe\PolyExecution\PolyOutput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Sunnysideup\EcommerceMCP\Model\McpRequestLog;

/**
 * Deletes MCP request logs past their retention window.
 *
 * Run from cron:
 *   0 3 * * * /path/to/site/vendor/bin/sake dev/tasks/prune-mcp-request-logs
 *
 * Or in the browser (admin only): /dev/tasks/prune-mcp-request-logs
 * Pass --days=N to override the configured window for a single run.
 */
class PruneMcpRequestLogsTask extends BuildTask
{
    private static string $commandName = 'prune-mcp-request-logs';

    protected string $title = 'Prune MCP request logs';

    protected static string $description =
        'Deletes MCP request log entries older than the retention window '
        . '(McpRequestLog.delete_after_days, default 100). '
        . 'Pass --days=N to override for a single run.';

    public function getOptions(): array
    {
        return [
            new InputOption('days', null, InputOption::VALUE_REQUIRED, 'Override the retention window in days'),
        ];
    }

    protected function execute(InputInterface $input, PolyOutput $output): int
    {
        $override = $input->getOption('days');
        $days = ($override !== null && $override !== '')
            ? (int) $override
            : (int) McpRequestLog::config()->get('delete_after_days');

        if ($days <= 0) {
            $output->writeln('Pruning is disabled (delete_after_days <= 0). Nothing to do.');

            return Command::SUCCESS;
        }

        $deleted = McpRequestLog::prune($days);

        $output->writeln(sprintf(
            'Deleted %d MCP request log(s) older than %d day(s).',
            $deleted,
            $days
        ));

        return Command::SUCCESS;
    }
}
