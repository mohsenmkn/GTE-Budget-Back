<?php

namespace Modules\Budget\App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BudgetPerformanceExport implements WithMultipleSheets
{
    public function __construct(private readonly array $data, private readonly array $metadata)
    {
    }

    public function sheets(): array
    {
        $periods = $this->data['periods'];
        $metadata = $this->metadata;
        $scale = (float) ($metadata['scale'] ?? 1);
        $moneyUnit = $metadata['money_unit'] ?? 'مبلغ';
        $summary = [[
            'دوره مالی', 'نسخه بودجه', 'سناریو', 'واحد سازمانی', 'بودجه مصوب (' . $moneyUnit . ')', 'هزینه واقعی (' . $moneyUnit . ')', 'مانده بودجه (' . $moneyUnit . ')',
            ...array_map(fn ($period) => 'ماه ' . $period['period_number'] . ' - وضعیت', $periods),
        ]];
        foreach ($this->data['summary'] as $unit) {
            $approved = array_sum(array_map(fn ($period) => (float) ($unit['periods'][$period['period_number']]['approved_budget'] ?? 0), $periods));
            $actual = array_sum(array_map(fn ($period) => (float) ($unit['periods'][$period['period_number']]['actual_expense'] ?? 0), $periods));
            $summary[] = [
                $this->data['cycle']['name'], $metadata['version'], $metadata['scenario'], $unit['unit_title'],
                $approved / $scale, $actual / $scale, ($approved - $actual) / $scale,
                ...array_map(fn ($period) => $this->statusLabel($unit['periods'][$period['period_number']]['workflow_status'] ?? 'draft'), $periods),
            ];
        }

        $activities = [['واحد', 'فعالیت', 'هدف', 'برنامه', 'پروژه', 'ماه', 'بودجه مصوب (' . $moneyUnit . ')', 'هزینه واقعی (' . $moneyUnit . ')', 'خروجی', 'واحد خروجی', 'توضیحات']];
        foreach ($this->data['activities'] as $activity) {
            foreach ($activity['periods'] as $period) {
                $activities[] = [
                    $activity['unit_title'], $activity['title'], $activity['objective_title'], $activity['program_title'],
                    $activity['project_title'], $period['period_number'], (float) $period['approved_amount'] / $scale,
                    $period['actual_amount'] === null ? null : (float) $period['actual_amount'] / $scale,
                    $period['actual_quantity'], $activity['output_unit'], $period['note'],
                ];
            }
        }

        $kpis = [['واحد مسئول', 'شاخص', 'هدف مرتبط', 'مقدار مبنا', 'هدف دوره', 'واحد سنجش', 'ماه', 'مقدار واقعی', 'توضیحات']];
        foreach ($this->data['kpis'] as $kpi) {
            foreach ($kpi['periods'] as $period) {
                $kpis[] = [
                    $kpi['unit_title'], $kpi['title'], $kpi['objective_title'], $kpi['baseline_value'], $kpi['target_value'],
                    $kpi['unit_of_measure'], $period['period_number'], $period['actual_value'], $period['note'],
                ];
            }
        }

        return [
            new BudgetPerformanceArraySheet('خلاصه', $summary),
            new BudgetPerformanceArraySheet('عملکرد فعالیت‌ها', $activities),
            new BudgetPerformanceArraySheet('عملکرد شاخص‌ها', $kpis),
        ];
    }

    private function statusLabel(string $status): string
    {
        return [
            'draft' => 'پیش‌نویس', 'submitted' => 'ارسال‌شده', 'under_review' => 'در بررسی',
            'approved' => 'تصویب‌شده', 'returned' => 'بازگشت برای اصلاح',
        ][$status] ?? $status;
    }
}

class BudgetPerformanceArraySheet implements FromArray, WithTitle, WithStyles, WithColumnWidths, WithEvents
{
    public function __construct(private readonly string $title, private readonly array $rows)
    {
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '1E3A5F']]]];
    }

    public function columnWidths(): array
    {
        return ['A' => 22, 'B' => 30, 'C' => 28, 'D' => 24, 'E' => 18, 'F' => 18, 'G' => 18, 'H' => 18, 'I' => 18, 'J' => 18, 'K' => 36];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $sheet->setRightToLeft(true);
            $sheet->freezePane('A2');
            $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
            $sheet->getDefaultRowDimension()->setRowHeight(22);
            $sheet->getStyle($sheet->calculateWorksheetDimension())->getAlignment()->setVertical('center');
            $sheet->getStyle($sheet->calculateWorksheetDimension())->getFont()->setName('Tahoma');
            $lastRow = $sheet->getHighestRow();
            $numericRanges = match ($this->title) {
                'خلاصه' => ['E2:G' . $lastRow],
                'عملکرد فعالیت‌ها' => ['G2:H' . $lastRow],
                'عملکرد شاخص‌ها' => ['D2:E' . $lastRow, 'H2:H' . $lastRow],
                default => [],
            };
            foreach ($numericRanges as $range) {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode('#,##0.00;[Red](#,##0.00);-');
            }
        }];
    }
}
