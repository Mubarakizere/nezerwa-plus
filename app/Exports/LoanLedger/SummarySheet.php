<?php

namespace App\Exports\LoanLedger;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class SummarySheet implements WithTitle, WithEvents
{
    public function __construct(
        protected array $ledgerData,
        protected int $ledgerEndRow,
        protected int $loanEndRow
    ) {
    }

    public function title(): string
    {
        return 'Summary';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $party = $this->ledgerData['party'];
                $filters = $this->ledgerData['filters'];

                $partyTypeLabel = $this->ledgerData['party_type'] === 'customer'
                    ? 'Customer (Loans Given / Receivable)'
                    : 'Supplier (Loans Taken / Payable)';

                $scopeLabel = ($filters['from'] || $filters['to'])
                    ? (($filters['from'] ?: 'Beginning') . ' to ' . ($filters['to'] ?: 'Today'))
                    : 'All Time';

                $loanScopeLabel = $filters['loan_id']
                    ? 'Loan #' . $filters['loan_id']
                    : ($filters['status'] !== 'all' ? ucfirst($filters['status']) . ' Loans' : 'All Loans');

                LedgerExcelFormatting::styleBanner(
                    $sheet,
                    'A1:E1',
                    'KING WINE — LOAN REPAYMENT STATEMENT & ANALYTICS',
                    'A2:E2',
                    'All figures below are dynamically computed with live Excel formulas from Repayment Ledger & Loans Breakdown'
                );

                // Party Metadata Block (Rows 4-7)
                $metaRows = [
                    4 => ['Counterparty', $party->name, 'Type', $partyTypeLabel],
                    5 => ['Phone', $party->phone ?: '—', 'Email', $party->email ?: '—'],
                    6 => ['Date Scope', $scopeLabel, 'Loan Filter', $loanScopeLabel],
                    7 => ['Generated At', now()->format('Y-m-d H:i'), 'Currency', 'RWF'],
                ];
                foreach ($metaRows as $r => [$l1, $v1, $l2, $v2]) {
                    LedgerExcelFormatting::writeText($sheet, "A{$r}", $l1);
                    LedgerExcelFormatting::writeText($sheet, "B{$r}", $v1);
                    LedgerExcelFormatting::writeText($sheet, "D{$r}", $l2);
                    LedgerExcelFormatting::writeText($sheet, "E{$r}", $v2);
                    $sheet->getStyle("A{$r}")->getFont()->setBold(true);
                    $sheet->getStyle("D{$r}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$r}:E{$r}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('F8FAFC');
                }
                $sheet->getStyle('A4:E7')->applyFromArray(LedgerExcelFormatting::dataBorders());

                // Section 1: Executive Financial Summary (Rows 9-23)
                LedgerExcelFormatting::writeText($sheet, 'A9', 'EXECUTIVE FINANCIAL SUMMARY');
                $sheet->mergeCells('A9:E9');
                $sheet->getStyle('A9:E9')->getFont()->setBold(true)->setSize(11);

                LedgerExcelFormatting::writeText($sheet, 'A10', 'Metric');
                $sheet->mergeCells('A10:B10');
                LedgerExcelFormatting::writeText($sheet, 'C10', 'Value');
                LedgerExcelFormatting::writeText($sheet, 'D10', 'Formula Basis / Audit Note');
                $sheet->mergeCells('D10:E10');
                $sheet->getStyle('A10:E10')->applyFromArray(LedgerExcelFormatting::tableHeaderStyle());
                $sheet->getStyle('C10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                $lStart  = RepaymentLedgerSheet::DATA_START_ROW;
                $lEnd    = $this->ledgerEndRow;
                $lnStart = LoansBreakdownSheet::DATA_START_ROW;
                $lnEnd   = $this->loanEndRow;

                $kpis = [
                    11 => [
                        'label'  => 'Total Original Loan Principal (RWF)',
                        'formula'=> "=SUM('Loans Breakdown'!E{$lnStart}:E{$lnEnd})",
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'Sum of all scoped loan principals',
                        'color'  => '0F172A',
                        'bold'   => true,
                    ],
                    12 => [
                        'label'  => 'Prior Settled Before Date Filter (RWF)',
                        'formula'=> "=SUM('Loans Breakdown'!F{$lnStart}:F{$lnEnd})",
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => '0 in All-Time view; settlements prior to From Date otherwise',
                        'color'  => '475569',
                        'bold'   => false,
                    ],
                    13 => [
                        'label'  => 'Payments Recorded in Ledger (RWF)',
                        'formula'=> "=SUMIFS('Repayment Ledger'!F{$lStart}:F{$lEnd}, 'Repayment Ledger'!D{$lStart}:D{$lEnd}, \"Payment\")",
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'All recorded installments in Repayment Ledger',
                        'color'  => '047857',
                        'bold'   => true,
                    ],
                    14 => [
                        'label'  => 'Manual Mark-Paid Adjustments (RWF)',
                        'formula'=> "=SUMIFS('Repayment Ledger'!F{$lStart}:F{$lEnd}, 'Repayment Ledger'!D{$lStart}:D{$lEnd}, \"Manual Settlement\")",
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'Loans closed manually via Mark Paid without payment rows',
                        'color'  => 'B45309',
                        'bold'   => false,
                    ],
                    15 => [
                        'label'  => 'Total Settled to Date (RWF)',
                        'formula'=> '=C12+C13+C14',
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'Prior Settled + Ledger Payments + Manual Adjustments',
                        'color'  => '047857',
                        'bold'   => true,
                    ],
                    16 => [
                        'label'  => 'Remaining Balance Due (RWF)',
                        'formula'=> '=MAX(0, C11-C15)',
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'Total Principal minus Total Settled',
                        'color'  => 'BE123C',
                        'bold'   => true,
                    ],
                    17 => [
                        'label'  => 'Overall Repayment Progress (%)',
                        'formula'=> '=IF(C11>0, MIN(1, C15/C11), 0)',
                        'format' => LedgerExcelFormatting::PERCENT_FORMAT,
                        'note'   => 'Total Settled divided by Total Principal',
                        'color'  => '4338CA',
                        'bold'   => true,
                    ],
                    18 => [
                        'label'  => 'Total Scoped Loans Count',
                        'formula'=> "=COUNTIF('Loans Breakdown'!K{$lnStart}:K{$lnEnd}, \"Paid\")+COUNTIF('Loans Breakdown'!K{$lnStart}:K{$lnEnd}, \"Pending\")",
                        'format' => '#,##0',
                        'note'   => 'Paid Loans + Pending Loans',
                        'color'  => '0F172A',
                        'bold'   => false,
                    ],
                    19 => [
                        'label'  => 'Pending Loans Count',
                        'formula'=> "=COUNTIF('Loans Breakdown'!K{$lnStart}:K{$lnEnd}, \"Pending\")",
                        'format' => '#,##0',
                        'note'   => 'Loans with remaining balance > 0',
                        'color'  => 'B45309',
                        'bold'   => false,
                    ],
                    20 => [
                        'label'  => 'Paid Loans Count',
                        'formula'=> "=COUNTIF('Loans Breakdown'!K{$lnStart}:K{$lnEnd}, \"Paid\")",
                        'format' => '#,##0',
                        'note'   => 'Loans fully settled',
                        'color'  => '047857',
                        'bold'   => false,
                    ],
                    21 => [
                        'label'  => 'Overdue Balance Due (RWF)',
                        'formula'=> "=SUMIFS('Loans Breakdown'!I{$lnStart}:I{$lnEnd}, 'Loans Breakdown'!K{$lnStart}:K{$lnEnd}, \"Pending\", 'Loans Breakdown'!C{$lnStart}:C{$lnEnd}, \"<\"&TODAY())",
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'Pending loans whose due date is before TODAY()',
                        'color'  => 'BE123C',
                        'bold'   => true,
                    ],
                    22 => [
                        'label'  => 'Installment Payments Count',
                        'formula'=> "=COUNTIF('Repayment Ledger'!D{$lStart}:D{$lEnd}, \"Payment\")",
                        'format' => '#,##0',
                        'note'   => 'Number of recorded repayment installments',
                        'color'  => '0F172A',
                        'bold'   => false,
                    ],
                    23 => [
                        'label'  => 'Average Installment Amount (RWF)',
                        'formula'=> '=IF(C22>0, C13/C22, 0)',
                        'format' => LedgerExcelFormatting::MONEY_FORMAT,
                        'note'   => 'Payments Recorded divided by Installments Count',
                        'color'  => '0F172A',
                        'bold'   => false,
                    ],
                ];

                foreach ($kpis as $row => $cfg) {
                    $sheet->mergeCells("A{$row}:B{$row}");
                    $sheet->mergeCells("D{$row}:E{$row}");
                    LedgerExcelFormatting::writeText($sheet, "A{$row}", $cfg['label']);
                    $sheet->setCellValue("C{$row}", $cfg['formula']);
                    LedgerExcelFormatting::writeText($sheet, "D{$row}", $cfg['note']);

                    $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode($cfg['format']);
                    $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("C{$row}")->getFont()->getColor()->setRGB($cfg['color']);
                    if ($cfg['bold']) {
                        $sheet->getStyle("A{$row}:C{$row}")->getFont()->setBold(true);
                    }
                    $sheet->getStyle("D{$row}")->getFont()->getColor()->setRGB('64748B');
                    $sheet->getStyle("D{$row}")->getFont()->setSize(9);

                    if ($row === 16) {
                        $sheet->getStyle("A{$row}:E{$row}")->getFill()
                            ->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()->setRGB('FFF1F2');
                    } elseif ($row % 2 === 0) {
                        $sheet->getStyle("A{$row}:E{$row}")->getFill()
                            ->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()->setRGB('F8FAFC');
                    }
                }
                $sheet->getStyle('A11:E23')->applyFromArray(LedgerExcelFormatting::dataBorders());

                // Section 2: How They Paid — Payment Method Breakdown (Rows 25+)
                $secRow = 25;
                LedgerExcelFormatting::writeText($sheet, "A{$secRow}", 'HOW THEY PAID — PAYMENT METHOD BREAKDOWN');
                $sheet->mergeCells("A{$secRow}:E{$secRow}");
                $sheet->getStyle("A{$secRow}:E{$secRow}")->getFont()->setBold(true)->setSize(11);

                $hdrRow = $secRow + 1;
                LedgerExcelFormatting::writeText($sheet, "A{$hdrRow}", 'Payment Method / Channel');
                LedgerExcelFormatting::writeText($sheet, "B{$hdrRow}", 'Installments');
                LedgerExcelFormatting::writeText($sheet, "C{$hdrRow}", 'Total Paid (RWF)');
                LedgerExcelFormatting::writeText($sheet, "D{$hdrRow}", 'Share %');
                LedgerExcelFormatting::writeText($sheet, "E{$hdrRow}", 'Formula Note');
                $sheet->getStyle("A{$hdrRow}:E{$hdrRow}")->applyFromArray(LedgerExcelFormatting::tableHeaderStyle());
                $sheet->getStyle("B{$hdrRow}:D{$hdrRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                $methods = collect($this->ledgerData['method_breakdown'])->pluck('label')->values()->all();
                if (empty($methods)) {
                    $methods = ['Cash', 'Mobile Money (MoMo)', 'Bank Transfer'];
                }

                $mStart = $hdrRow + 1;
                $mEnd = $mStart + count($methods) - 1;
                $mTotalRow = $mEnd + 1;

                foreach ($methods as $idx => $methodLabel) {
                    $r = $mStart + $idx;
                    LedgerExcelFormatting::writeText($sheet, "A{$r}", $methodLabel);
                    $sheet->setCellValue(
                        "B{$r}",
                        "=COUNTIFS('Repayment Ledger'!\$D\${$lStart}:\$D\${$lEnd}, \"Payment\", 'Repayment Ledger'!\$G\${$lStart}:\$G\${$lEnd}, A{$r})"
                    );
                    $sheet->setCellValue(
                        "C{$r}",
                        "=SUMIFS('Repayment Ledger'!\$F\${$lStart}:\$F\${$lEnd}, 'Repayment Ledger'!\$D\${$lStart}:\$D\${$lEnd}, \"Payment\", 'Repayment Ledger'!\$G\${$lStart}:\$G\${$lEnd}, A{$r})"
                    );
                    $sheet->setCellValue("D{$r}", "=IF(\$C\${$mTotalRow}>0, C{$r}/\$C\${$mTotalRow}, 0)");
                    LedgerExcelFormatting::writeText($sheet, "E{$r}", 'Dynamic SUMIFS / COUNTIFS on Repayment Ledger');
                    $sheet->getStyle("E{$r}")->getFont()->getColor()->setRGB('64748B');
                    $sheet->getStyle("E{$r}")->getFont()->setSize(9);

                    if ($idx % 2 === 1) {
                        $sheet->getStyle("A{$r}:E{$r}")->getFill()
                            ->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()->setRGB('F8FAFC');
                    }
                }

                $sheet->getStyle("A{$mStart}:E{$mEnd}")->applyFromArray(LedgerExcelFormatting::dataBorders());
                $sheet->getStyle("B{$mStart}:B{$mEnd}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("C{$mStart}:C{$mEnd}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("D{$mStart}:D{$mEnd}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::PERCENT_FORMAT);
                $sheet->getStyle("B{$mStart}:D{$mEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                // Method Breakdown Totals Row
                LedgerExcelFormatting::writeText($sheet, "A{$mTotalRow}", 'TOTAL PAYMENTS BY CHANNEL');
                $sheet->setCellValue("B{$mTotalRow}", "=SUM(B{$mStart}:B{$mEnd})");
                $sheet->setCellValue("C{$mTotalRow}", "=SUM(C{$mStart}:C{$mEnd})");
                $sheet->setCellValue("D{$mTotalRow}", "=IF(C{$mTotalRow}>0, SUM(D{$mStart}:D{$mEnd}), 0)");
                LedgerExcelFormatting::writeText($sheet, "E{$mTotalRow}", 'Matches Payments Recorded in Ledger (C13)');

                $sheet->getStyle("A{$mTotalRow}:E{$mTotalRow}")->applyFromArray(LedgerExcelFormatting::totalRowStyle());
                $sheet->getStyle("B{$mTotalRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("C{$mTotalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("D{$mTotalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::PERCENT_FORMAT);
                $sheet->getStyle("B{$mTotalRow}:D{$mTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                $widths = [
                    'A' => 28,
                    'B' => 20,
                    'C' => 22,
                    'D' => 18,
                    'E' => 44,
                ];
                foreach ($widths as $col => $width) {
                    $sheet->getColumnDimension($col)->setWidth($width);
                }

                LedgerExcelFormatting::configurePrint($sheet);
            },
        ];
    }
}
