<?php

namespace App\Exports\LoanLedger;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LedgerExcelFormatting
{
    public const MONEY_FORMAT   = '#,##0';
    public const PERCENT_FORMAT = '0.0%';
    public const DATE_FORMAT    = 'yyyy-mm-dd';

    /**
     * Write user-controlled text explicitly as a string to prevent Excel formula injection.
     */
    public static function writeText(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        $text = trim((string) ($value ?? ''));
        $sheet->setCellValueExplicit($coordinate, $text, DataType::TYPE_STRING);
    }

    /**
     * Write an ISO date string as a real Excel date serial, or leave blank if null.
     */
    public static function writeDate(Worksheet $sheet, string $coordinate, ?string $dateStr): void
    {
        if (!$dateStr) {
            return;
        }

        try {
            $serial = ExcelDate::PHPToExcel(Carbon::parse($dateStr)->startOfDay());
            $sheet->setCellValue($coordinate, $serial);
            $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
        } catch (\Throwable) {
            self::writeText($sheet, $coordinate, $dateStr);
        }
    }

    /**
     * Apply consistent page & banner styling for a ledger worksheet.
     */
    public static function styleBanner(Worksheet $sheet, string $range, string $title, string $subtitleRange = '', string $subtitle = ''): void
    {
        $sheet->mergeCells($range);
        $topLeft = explode(':', $range)[0];
        self::writeText($sheet, $topLeft, $title);

        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold'  => true,
                'size'  => 14,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '312E81'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        if ($subtitleRange !== '') {
            $sheet->mergeCells($subtitleRange);
            $subTopLeft = explode(':', $subtitleRange)[0];
            self::writeText($sheet, $subTopLeft, $subtitle);
            $sheet->getStyle($subtitleRange)->applyFromArray([
                'font' => [
                    'italic' => true,
                    'size'   => 10,
                    'color'  => ['rgb' => '475569'],
                ],
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F1F5F9'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                ],
            ]);
            $sheet->getRowDimension(2)->setRowHeight(20);
        }
    }

    public static function tableHeaderStyle(): array
    {
        return [
            'font' => [
                'bold'  => true,
                'size'  => 10,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '4F46E5'],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'CBD5E1'],
                ],
            ],
        ];
    }

    public static function totalRowStyle(): array
    {
        return [
            'font' => [
                'bold'  => true,
                'size'  => 10,
                'color' => ['rgb' => '0F172A'],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
            'borders' => [
                'top' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color'       => ['rgb' => '334155'],
                ],
                'bottom' => [
                    'borderStyle' => Border::BORDER_DOUBLE,
                    'color'       => ['rgb' => '0F172A'],
                ],
                'left' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'CBD5E1'],
                ],
                'right' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'CBD5E1'],
                ],
            ],
        ];
    }

    public static function dataBorders(): array
    {
        return [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }

    public static function configurePrint(Worksheet $sheet): void
    {
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->setShowGridlines(true);
    }
}
