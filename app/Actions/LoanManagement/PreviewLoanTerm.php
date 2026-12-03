<?php

namespace App\Actions\LoanManagement;

use App\Models\LoanManagement\LoanProduct;
use Illuminate\Support\Carbon;

class PreviewLoanTerm
{
    /**
     * The term and the date a loan would end, before anything is saved. Ranged products take the term from the amount; other
     * products from the duration asked for.
     *
     * @return array{term_months: int|null, end_date: string|null, repayment_mode: string, message: string|null}
     */
    public function handle(LoanProduct $product, float $amount, ?int $months, ?Carbon $from = null): array
    {
        $months = $product->hasRanges() ? $product->termFor($amount) : $months;

        if (! $months) {
            return ['term_months' => null, 'end_date' => null, 'repayment_mode' => $product->repayment_mode, 'message' => $product->hasRanges() ? __('messages.loan.no_range') : __('messages.loan.enter_duration')];
        }

        return [
            'term_months' => $months,
            'end_date' => $product->endDateFor($months, $from ?? today())->toDateString(),
            'repayment_mode' => $product->repayment_mode,
            'message' => null,
        ];
    }
}
