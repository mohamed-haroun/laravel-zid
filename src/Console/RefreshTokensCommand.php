<?php

namespace MohamedHaroun\Zid\Console;

use Illuminate\Console\Command;
use MohamedHaroun\Zid\Auth\RefreshResult;
use MohamedHaroun\Zid\Auth\TokenRefresher;
use MohamedHaroun\Zid\Auth\TokenStore;
use Throwable;

/**
 * The one place that refreshes tokens.
 *
 * Schedule this command, not a refresh inside every worker. Zid rotates the
 * refresh token on every refresh, so the refresh belongs to a single scheduled
 * run per store, and TokenRefresher takes a lock on the store while it does it.
 */
class RefreshTokensCommand extends Command
{
    protected $signature = 'zid:refresh-tokens {--store=* : Refresh only these store ids}';

    protected $description = 'Refresh the Zid tokens of every store whose refresh is due';

    public function handle(TokenRefresher $refresher, TokenStore $store): int
    {
        $only = array_values(array_filter(
            (array) $this->option('store'),
            fn ($storeId) => is_string($storeId) && $storeId !== '',
        ));

        $storeIds = $only !== [] ? $only : $store->storeIds();

        if ($storeIds === []) {
            $this->line('No Zid stores to refresh.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($storeIds as $storeId) {
            try {
                $this->report($storeId, $refresher->refresh($storeId));
            } catch (Throwable $e) {
                $failed++;
                $this->error('Zid store '.$storeId.': '.$e->getMessage());
            }
        }

        // A store held by another process is not a failure: that process is
        // doing the refresh right now. A thrown refresh is.
        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    protected function report(string $storeId, RefreshResult $result): void
    {
        $due = $result->tokens?->refreshDueAt();
        $when = $due !== null ? ' until '.$due->toDateString() : '';

        match ($result->status) {
            RefreshResult::REFRESHED => $this->info('Refreshed '.$storeId.'; next refresh'.$when.'.'),
            RefreshResult::NOT_DUE => $this->line($storeId.' is not due'.$when.'.'),
            RefreshResult::HELD => $this->warn('Skipped '.$storeId.': another process is refreshing it.'),
            RefreshResult::MISSING => $this->warn('Skipped '.$storeId.': no tokens are stored for it.'),
            default => $this->line($storeId.': '.$result->status.'.'),
        };
    }
}
