<?php

namespace App\Console\Commands;

use App\Actions\PaymentManagement\MoveContributions;
use App\Models\PaymentManagement\Contribution;
use App\Models\PaymentManagement\FinancialCycle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

#[Signature('contributions:move {from? : The id of the cycle to move from} {to? : The id of the cycle to move to} {--paid-from= : Only contributions paid on or after this date (YYYY-MM-DD)}')]
#[Description('Move contributions, and the shares they bought, from one financial cycle to another of the same group')]
class MoveContributionsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MoveContributions $move): int
    {
        $from = $this->cycle('from', 'Move from which cycle?');
        $to = $this->cycle('to', 'Move to which cycle?');

        if ($from === null || $to === null) {
            $this->error('That financial cycle does not exist.');

            return self::FAILURE;
        }

        $date = $this->option('paid-from');

        if ($date !== null && ! Carbon::hasFormat($date, 'Y-m-d')) {
            $this->error('--paid-from must be a date like 2026-12-14.');

            return self::FAILURE;
        }

        $paidFrom = $date === null ? null : Carbon::parse($date);

        try {
            $move->ensureCanMove($from, $to);

            $contributions = $move->candidates($from, $paidFrom)->with('groupMember:id,name')->get();

            if ($contributions->isEmpty()) {
                $this->info('There are no contributions to move.');

                return self::SUCCESS;
            }

            $this->table(['Number', 'Member', 'Date paid', 'Amount', 'Status'], $contributions->map(fn (Contribution $contribution) => [
                $contribution->contribution_number,
                $contribution->groupMember->name,
                $contribution->contribution_date->toDateString(),
                number_format((float) $contribution->total_amount, 2),
                $contribution->status,
            ])->all());

            if (! $this->confirm("Move these {$contributions->count()} contribution(s) from {$from->name} to {$to->name}?")) {
                $this->info('Nothing was moved.');

                return self::SUCCESS;
            }

            $moved = $move->handle($from, $to, $paidFrom);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Moved {$moved['contributions']} contribution(s) and {$moved['shares']} share record(s) to {$to->name}.");
        $this->line('Recalculate any draft share out of these cycles.');

        return self::SUCCESS;
    }

    private function cycle(string $argument, string $question): ?FinancialCycle
    {
        $id = $this->argument($argument);

        if ($id === null) {
            $options = FinancialCycle::query()->with('group:id,name')->orderBy('group_id')->orderBy('start_date')->get()
                ->map(fn (FinancialCycle $cycle) => "{$cycle->id}: {$cycle->group->name}, {$cycle->name} ({$cycle->status})")
                ->all();

            $id = (int) $this->choice($question, $options);
        }

        return FinancialCycle::query()->find($id);
    }
}
