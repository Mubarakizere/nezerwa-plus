<?php

namespace App\Exports\LoanLedger;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class LoansBreakdownSheet implements WithTitle, WithEvents
{
    public const DATA_START_ROW = 5;

    public function __construct(
        protected array $ledgerData,
        protected int $ledgerEndRow,
        protected int $loanEndRow
    ) {
    }

    public function title(): string
    {
        return 'Loans Breakdown';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $party = $this->ledgerData['party'];
                $partyTypeLabel = $this->ledgerData['party_type'] === 'customer'
                    ? 'Customer (Receivable)'
                    : 'Supplier (Payable)';

                LedgerExcelFormatting::styleBanner(
                    $sheet,
                    'A1:M1',
                    'KING WINE — PER-LOAN STATUS & AUDIT BREAKDOWN',
                    'A2:M2',
                    "Party: {$party->name} ({$partyTypeLabel})  |  All totals verified via cross-sheet formulas from 'Repayment Ledger'"
                );

                // Table Headers (Row 4)
                $headers = [
                    'A4' => 'Loan #',
                    'B4' => 'Loan Date',
                    'C4' => 'Due Date',
                    'D4' => 'Linked Origin',
                    'E4' => 'Principal (RWF)',
                    'F4' => 'Prior Settled (RWF)',
                    'G4' => 'Payments in Ledger (RWF)',
                    'H4' => 'Manual Adj (RWF)',
                    'I4' => 'Remaining (RWF)',
                    'J4' => 'Paid %',
                    'K4' => 'Status',
                    'L4' => 'Due Alert',
                    'M4' => 'Notes',
                ];
                foreach ($headers as $cell => $text) {
                    LedgerExcelFormatting::writeText($sheet, $cell, $text);
                }
                $sheet->getStyle('A4:M4')->applyFromArray(LedgerExcelFormatting::tableHeaderStyle());
                $sheet->getStyle('E4:J4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(24);

                $loans = $this->ledgerData['loans_breakdown'];
                $start = self::DATA_START_ROW;
                $lStart = RepaymentLedgerSheet::DATA_START_ROW;
                $lEnd = $this->ledgerEndRow;

                if (count($loans) === 0) {
                    $row = $start;
                    LedgerExcelFormatting::writeText($sheet, "A{$row}", 'No Loans');
                    LedgerExcelFormatting::writeText($sheet, "D{$row}", '—');
                    $sheet->setCellValue("E{$row}", 0);
                    $sheet->setCellValue("F{$row}", 0);
                    $sheet->setCellValue("G{$row}", 0);
                    $sheet->setCellValue("H{$row}", 0);
                    $sheet->setCellValue("I{$row}", "=MAX(0, E{$row}-F{$row}-G{$row}-H{$row})");
                    $sheet->setCellValue("J{$row}", "=IF(E{$row}>0, MIN(1, (F{$row}+G{$row}+H{$row})/E{$row}), 0)");
                    LedgerExcelFormatting::writeText($sheet, "K{$row}", 'No Loans');
                    LedgerExcelFormatting::writeText($sheet, "L{$row}", '—');
                    LedgerExcelFormatting::writeText($sheet, "M{$row}", 'No loans match the selected filters.');
                } else {
                    foreach ($loans as $idx => $loan) {
                        $row = $start + $idx;

                        LedgerExcelFormatting::writeText($sheet, "A{$row}", $loan['loan_label']);
                        LedgerExcelFormatting::writeDate($sheet, "B{$row}", $loan['loan_date']);
                        LedgerExcelFormatting::writeDate($sheet, "C{$row}", $loan['due_date']);
                        LedgerExcelFormatting::writeText($sheet, "D{$row}", $loan['origin_label']);
                        $sheet->setCellValue("E{$row}", (float) $loan['principal']);
                        $sheet->setCellValue("F{$row}", (float) $loan['prior_settled']);

                        // Cross-sheet SUMIFS formulas referencing Repayment Ledger
                        $sheet->setCellValue(
                            "G{$row}",
                            "=SUMIFS('Repayment Ledger'!\$F\${$lStart}:\$F\${$lEnd}, 'Repayment Ledger'!\$B\${$lStart}:\$B\${$lEnd}, A{$row}, 'Repayment Ledger'!\$D\${$lStart}:\$D\${$lEnd}, \"Payment\")"
                        );
                        $sheet->setCellValue(
                            "H{$row}",
                            "=SUMIFS('Repayment Ledger'!\$F\${$lStart}:\$F\${$lEnd}, 'Repayment Ledger'!\$B\${$lStart}:\$B\${$lEnd}, A{$row}, 'Repayment Ledger'!\$D\${$lStart}:\$D\${$lEnd}, \"Manual Settlement\")"
                        );
                        $sheet->setCellValue("I{$row}", "=MAX(0, E{$row}-F{$row}-G{$row}-H{$row})");
                        $sheet->setCellValue("J{$row}", "=IF(E{$row}>0, MIN(1, (F{$row}+G{$row}+H{$row})/E{$row}), 0)");
                        $sheet->setCellValue("K{$row}", "=IF(I{$row}<=0.01, \"Paid\", \"Pending\")");
                        $sheet->setCellValue(
                            "L{$row}",
                            "=IF(K{$row}=\"Paid\", \"Settled\", IF(ISBLANK(C{$row}), \"No Due Date\", IF(C{$row}<TODAY(), \"Overdue (\"&(TODAY()-C{$row})&\"d)\", \"Due in \"&(C{$row}-TODAY())&\"d\")))"
                        );
                        LedgerExcelFormatting::writeText($sheet, "M{$row}", $loan['notes'] ?: '—');

                        if ($loan['is_overdue']) {
                            $sheet->getStyle("A{$row}:M{$row}")->getFill()
                                ->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()->setRGB('FFF1F2');
                            $sheet->getStyle("L{$row}")->getFont()->getColor()->setRGB('BE123C');
                            $sheet->getStyle("L{$row}")->getFont()->setBold(true);
                        } elseif ($idx % 2 === 1) {
                            $sheet->getStyle("A{$row}:M{$row}")->getFill()
                                ->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()->setRGB('F8FAFC');
                        }
                    }
                }

                $end = $this->loanEndRow;
                $sheet->getStyle("A{$start}:M{$end}")->applyFromArray(LedgerExcelFormatting::dataBorders());
                $sheet->getStyle("E{$start}:I{$end}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("J{$start}:J{$end}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::PERCENT_FORMAT);
                $sheet->getStyle("E{$start}:J{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                // Totals Row
                $totalRow = $end + 1;
                $sheet->mergeCells("A{$totalRow}:D{$totalRow}");
                LedgerExcelFormatting::writeText($sheet, "A{$totalRow}", 'TOTALS');
                $sheet->setCellValue("E{$totalRow}", "=SUM(E{$start}:E{$end})");
                $sheet->setCellValue("F{$totalRow}", "=SUM(F{$start}:F{$end})");
                $sheet->setCellValue("G{$totalRow}", "=SUM(G{$start}:G{$end})");
                $sheet->setCellValue("H{$totalRow}", "=SUM(H{$start}:H{$end})");
                $sheet->setCellValue("I{$totalRow}", "=SUM(I{$start}:I{$end})");
                $sheet->setCellValue("J{$totalRow}", "=IF(E{$totalRow}>0, MIN(1, (F{$totalRow}+G{$totalRow}+H{$totalRow})/E{$totalRow}), 0)");
                $sheet->setCellValue("K{$totalRow}", "=COUNTIF(K{$start}:K{$end},\"Paid\")&\" Paid / \"&COUNTIF(K{$start}:K{$end},\"Pending\")&\" Pending\"");
                LedgerExcelFormatting::writeText($sheet, "L{$totalRow}", '');
                LedgerExcelFormatting::writeText($sheet, "M{$totalRow}", '');

                $sheet->getStyle("A{$totalRow}:M{$totalRow}")->applyFromArray(LedgerExcelFormatting::totalRowStyle());
                $sheet->getStyle("E{$totalRow}:I{$totalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("J{$totalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::PERCENT_FORMAT);
                $sheet->getStyle("E{$totalRow}:J{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension($totalRow)->setRowHeight(22);

                $widths = [
                    'A' => 13,
                    'B' => 13,
                    'C' => 13,
                    'D' => 18,
                    'E' => 18,
                    'F' => 18,
                    'G' => 22,
                    'H' => 18,
                    'I' => 18,
                    'J' => 12,
                    'K' => 13,
                    'L' => 18,
                    'M' => 34,
                ];
                foreach ($widths as $col => $width) {
                    $sheet->getColumnDimension($col)->setWidth($width);
                }

                $sheet->freezePane('A5');
                $sheet->setAutoFilter("A4:M{$end}");
                LedgerExcelFormatting::configurePrint($sheet);
            },
        ];
    }
}
