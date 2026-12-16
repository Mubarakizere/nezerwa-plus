<?php

namespace App\Exports;

use App\Exports\LoanLedger\LoansBreakdownSheet;
use App\Exports\LoanLedger\RepaymentLedgerSheet;
use App\Exports\LoanLedger\SummarySheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;
use Maatwebsite\Excel\Concerns\WithProperties;

class LoanRepaymentLedgerExport implements WithMultipleSheets, WithPreCalculateFormulas, WithProperties
{
    public function __construct(
        protected array $ledgerData
    ) {
    }

    public function sheets(): array
    {
        $eventsCount = count($this->ledgerData['ledger_events']);
        $loansCount  = count($this->ledgerData['loans_breakdown']);

        $ledgerEndRow = RepaymentLedgerSheet::DATA_START_ROW + max(1, $eventsCount) - 1;
        $loanEndRow   = LoansBreakdownSheet::DATA_START_ROW + max(1, $loansCount) - 1;

        return [
            new SummarySheet($this->ledgerData, $ledgerEndRow, $loanEndRow),
            new RepaymentLedgerSheet($this->ledgerData, $ledgerEndRow),
            new LoansBreakdownSheet($this->ledgerData, $ledgerEndRow, $loanEndRow),
        ];
    }

    public function properties(): array
    {
        $partyName = $this->ledgerData['party']->name ?? 'Counterparty';

        return [
            'creator'     => config('app.name', 'KingWine'),
            'title'       => "Loan Repayment Ledger - {$partyName}",
            'subject'     => 'Loan Repayment Statement with Live Formulas',
            'description' => "Chronological loan and repayment breakdown for {$partyName}",
        ];
    }
}
