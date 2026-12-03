<?php

namespace App\Actions\ReportManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\Group;
use Barryvdh\DomPDF\Facade\Pdf;

class RenderMemberStatementPdf
{
    /**
     * The member statement of a cycle as a PDF file in Swahili (the app's language), A4 landscape because a cycle has a column per
     * month.
     *
     * @param  array<string, mixed>  $statement  what BuildMemberStatement returned
     */
    public function handle(Group $group, FinancialCycle $cycle, array $statement): string
    {
        return Pdf::loadView('pdf.member-statement', compact('group', 'cycle', 'statement'))
            ->setPaper('a4', 'landscape')
            ->output();
    }
}
