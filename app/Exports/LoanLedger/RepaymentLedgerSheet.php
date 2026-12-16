<?php

namespace App\Exports\LoanLedger;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class RepaymentLedgerSheet implements WithTitle, WithEvents
{
    public const DATA_START_ROW = 5;

    public function __construct(
        protected array $ledgerData,
        protected int $ledgerEndRow
    ) {
    }

    public function title(): string
    {
        return 'Repayment Ledger';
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
                $filters = $this->ledgerData['filters'];
                $scopeLabel = ($filters['from'] || $filters['to'])
                    ? (($filters['from'] ?: 'Beginning') . ' to ' . ($filters['to'] ?: 'Today'))
                    : 'All Time';

                LedgerExcelFormatting::styleBanner(
                    $sheet,
                    'A1:K1',
                    'KING WINE — CHRONOLOGICAL LOAN REPAYMENT LEDGER',
                    'A2:K2',
                    "Party: {$party->name} ({$partyTypeLabel})  |  Period: {$scopeLabel}"
                );

                // Table Headers (Row 4)
                $headers = [
                    'A4' => 'Date',
                    'B4' => 'Loan #',
                    'C4' => 'Linked Reference',
                    'D4' => 'Entry Type',
                    'E4' => 'Loan Principal (RWF)',
                    'F4' => 'Payment Amount (RWF)',
                    'G4' => 'Method / Channel',
                    'H4' => 'Running Balance (RWF)',
                    'I4' => 'Cumulative Paid %',
                    'J4' => 'Recorded By',
                    'K4' => 'Notes',
                ];
                foreach ($headers as $cell => $text) {
                    LedgerExcelFormatting::writeText($sheet, $cell, $text);
                }
                $sheet->getStyle('A4:K4')->applyFromArray(LedgerExcelFormatting::tableHeaderStyle());
                $sheet->getStyle('E4:F4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle('H4:I4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(24);

                $events = $this->ledgerData['ledger_events'];
                $start = self::DATA_START_ROW;

                if (count($events) === 0) {
                    $row = $start;
                    LedgerExcelFormatting::writeText($sheet, "B{$row}", '');
                    LedgerExcelFormatting::writeText($sheet, "C{$row}", '');
                    LedgerExcelFormatting::writeText($sheet, "D{$row}", 'No Activity');
                    $sheet->setCellValue("E{$row}", 0);
                    $sheet->setCellValue("F{$row}", 0);
                    LedgerExcelFormatting::writeText($sheet, "G{$row}", '—');
                    $sheet->setCellValue("H{$row}", "=E{$row}-F{$row}");
                    $sheet->setCellValue("I{$row}", "=IF(E{$row}>0,F{$row}/E{$row},0)");
                    LedgerExcelFormatting::writeText($sheet, "J{$row}", '');
                    LedgerExcelFormatting::writeText($sheet, "K{$row}", 'No loans or payments recorded in this filter scope.');
                } else {
                    foreach ($events as $idx => $ev) {
                        $row = $start + $idx;

                        LedgerExcelFormatting::writeDate($sheet, "A{$row}", $ev['sort_date']);
                        LedgerExcelFormatting::writeText($sheet, "B{$row}", $ev['loan_label']);
                        LedgerExcelFormatting::writeText($sheet, "C{$row}", $ev['origin_label']);
                        LedgerExcelFormatting::writeText($sheet, "D{$row}", $ev['entry_type']);
                        $sheet->setCellValue("E{$row}", (float) $ev['principal_amount']);
                        $sheet->setCellValue("F{$row}", (float) $ev['payment_amount']);
                        LedgerExcelFormatting::writeText($sheet, "G{$row}", $ev['method_label']);

                        // Live Excel formulas for running balance and cumulative % paid
                        if ($row === $start) {
                            $sheet->setCellValue("H{$row}", "=E{$row}-F{$row}");
                        } else {
                            $prev = $row - 1;
                            $sheet->setCellValue("H{$row}", "=H{$prev}+E{$row}-F{$row}");
                        }

                        $sheet->setCellValue(
                            "I{$row}",
                            "=IF(SUM(\$E\${$start}:E{$row})>0, MIN(1, SUM(\$F\${$start}:F{$row})/SUM(\$E\${$start}:E{$row})), 0)"
                        );

                        LedgerExcelFormatting::writeText($sheet, "J{$row}", $ev['recorded_by'] ?: 'System');

                        $noteText = $ev['notes'] ?? '';
                        if (!empty($ev['payment_sale_id'])) {
                            $noteText = trim(($noteText ? "{$noteText} " : '') . "[Offset Sale #{$ev['payment_sale_id']}]");
                        }
                        LedgerExcelFormatting::writeText($sheet, "K{$row}", $noteText ?: '—');

                        // Subtle row coloring by entry type
                        if ($ev['event_kind'] === 'payment') {
                            $sheet->getStyle("D{$row}")->getFont()->getColor()->setRGB('047857');
                            $sheet->getStyle("F{$row}")->getFont()->getColor()->setRGB('047857');
                            $sheet->getStyle("F{$row}")->getFont()->setBold(true);
                        } elseif ($ev['event_kind'] === 'loan') {
                            $sheet->getStyle("D{$row}")->getFont()->getColor()->setRGB('1D4ED8');
                            $sheet->getStyle("E{$row}")->getFont()->setBold(true);
                        } elseif ($ev['event_kind'] === 'opening') {
                            $sheet->getStyle("A{$row}:K{$row}")->getFill()
                                ->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()->setRGB('FEF3C7');
                        } elseif ($idx % 2 === 1) {
                            $sheet->getStyle("A{$row}:K{$row}")->getFill()
                                ->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()->setRGB('F8FAFC');
                        }
                    }
                }

                $end = $this->ledgerEndRow;
                $sheet->getStyle("A{$start}:K{$end}")->applyFromArray(LedgerExcelFormatting::dataBorders());
                $sheet->getStyle("E{$start}:F{$end}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("H{$start}:H{$end}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("I{$start}:I{$end}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::PERCENT_FORMAT);
                $sheet->getStyle("E{$start}:F{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("H{$start}:I{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                // Totals Row
                $totalRow = $end + 1;
                $sheet->mergeCells("A{$totalRow}:D{$totalRow}");
                LedgerExcelFormatting::writeText($sheet, "A{$totalRow}", 'TOTALS');
                $sheet->setCellValue("E{$totalRow}", "=SUM(E{$start}:E{$end})");
                $sheet->setCellValue("F{$totalRow}", "=SUM(F{$start}:F{$end})");
                LedgerExcelFormatting::writeText($sheet, "G{$totalRow}", '');
                $sheet->setCellValue("H{$totalRow}", "=MAX(0, E{$totalRow}-F{$totalRow})");
                $sheet->setCellValue("I{$totalRow}", "=IF(E{$totalRow}>0, MIN(1, F{$totalRow}/E{$totalRow}), 0)");
                LedgerExcelFormatting::writeText($sheet, "J{$totalRow}", '');
                LedgerExcelFormatting::writeText($sheet, "K{$totalRow}", '');

                $sheet->getStyle("A{$totalRow}:K{$totalRow}")->applyFromArray(LedgerExcelFormatting::totalRowStyle());
                $sheet->getStyle("E{$totalRow}:F{$totalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("H{$totalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::MONEY_FORMAT);
                $sheet->getStyle("I{$totalRow}")->getNumberFormat()->setFormatCode(LedgerExcelFormatting::PERCENT_FORMAT);
                $sheet->getStyle("E{$totalRow}:F{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("H{$totalRow}:I{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension($totalRow)->setRowHeight(22);

                // Column widths & freeze pane
                $widths = [
                    'A' => 13,
                    'B' => 14,
                    'C' => 18,
                    'D' => 18,
                    'E' => 20,
                    'F' => 20,
                    'G' => 22,
                    'H' => 21,
                    'I' => 17,
                    'J' => 18,
                    'K' => 38,
                ];
                foreach ($widths as $col => $width) {
                    $sheet->getColumnDimension($col)->setWidth($width);
                }

                $sheet->freezePane('A5');
                $sheet->setAutoFilter("A4:K{$end}");
                LedgerExcelFormatting::configurePrint($sheet);
            },
        ];
    }
}
