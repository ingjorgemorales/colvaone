<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TaskReportService
{
    public function spreadsheet(array $data): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->getProperties()->setCreator(config('app.name'))->setTitle('Proyectos y actividades');
        $summary = $data['summary'];
        $rows = [
            ['Actividades', $summary['total_activities']], ['Finalizadas / completadas', $summary['completed']],
            ['Retrasadas', $summary['overdue']], ['Avance promedio (%)', $summary['average_progress'] ?? 'Sin datos'],
        ];
        if ($data['canViewProjects']) array_unshift($rows, ['Proyectos', $summary['total_projects']]);
        $rows[] = ['', ''];
        $rows[] = ['ESTADOS DE ACTIVIDADES', 'TOTAL'];
        foreach ($summary['activity_states'] as $state) $rows[] = [$state['label'], $state['count']];
        if ($data['canViewProjects']) {
            $rows[] = ['', ''];
            $rows[] = ['ESTADOS DE PROYECTOS', 'TOTAL'];
            foreach ($summary['project_states'] as $state) $rows[] = [$state['label'], $state['count']];
        }
        $this->sheet($book->getActiveSheet(), 'Resumen', ['Indicador', 'Valor'], $rows, $data);
        if ($data['canViewProjects']) {
            $rows = $data['projects']->map(fn ($project) => [
                $project->id, $project->name, $project->area ?? '', $project->group?->name ?? '', $project->status_label,
                $project->start_date->format('d/m/Y'), $project->end_date->format('d/m/Y'),
                $project->activity_count, $project->average_progress === null ? 'Sin datos' : round($project->average_progress, 1),
            ])->all();
            $this->sheet($book->createSheet(), 'Proyectos', ['ID', 'Proyecto', 'Area', 'Grupo', 'Estado', 'Inicio', 'Fin', 'Actividades visibles', 'Avance (%)'], $rows, $data);
        }
        $rows = $data['activities']->map(fn ($task) => [
            $task->id, $task->title, $task->project?->name ?? '', $task->group?->name ?? '',
            $task->creator ? trim($task->creator->name.' '.$task->creator->last_name) : '',
            $task->assignees->map(fn ($u) => trim($u->name.' '.$u->last_name))->implode(', '),
            $task->start_date->format('d/m/Y'), $task->end_date->format('d/m/Y'), $task->status_label,
            ucfirst($task->priority), $task->progress, $task->isDelayed() ? $task->days_delayed : 0,
        ])->all();
        $this->sheet($book->createSheet(), 'Actividades', ['ID', 'Actividad', 'Proyecto', 'Grupo', 'Creada por', 'Asignados', 'Inicio', 'Fin', 'Estado', 'Prioridad', 'Avance (%)', 'Dias de retraso'], $rows, $data);
        $book->setActiveSheetIndex(0);
        return $book;
    }

    private function sheet(Worksheet $sheet, string $title, array $headers, array $rows, array $data): void
    {
        $sheet->setTitle($title);
        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->mergeCells('A1:'.$lastColumn.'1');
        $sheet->setCellValue('A1', 'COLVAONE - '.$title);
        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '123F6E']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(32);
        foreach ([2 => 'Generado por: '.trim($data['user']->name.' '.$data['user']->last_name),
            3 => 'Fecha: '.$data['generatedAt']->format('d/m/Y H:i'),
            4 => 'Filtros: '.(implode(' | ', $data['filterLabels'] ?? []) ?: 'Todos los registros visibles'),
        ] as $row => $text) {
            $sheet->mergeCells('A'.$row.':'.$lastColumn.$row);
            $sheet->setCellValueExplicit('A'.$row, $text, DataType::TYPE_STRING);
            $sheet->getStyle('A'.$row)->getAlignment()->setWrapText(true);
        }
        $sheet->getRowDimension(4)->setRowHeight(30);
        array_unshift($rows, $headers);
        foreach ($rows as $index => $values) {
            $row = $index + 6;
            foreach (array_values($values) as $column => $value) {
                $sheet->setCellValueExplicit([$column + 1, $row], $value, is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
            if ($index === 0) {
                $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '24538A']],
                ]);
            } elseif ($index % 2 === 0) {
                $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');
            }
        }
        $lastRow = max(6, count($rows) + 5);
        $sheet->getStyle('A6:'.$lastColumn.$lastRow)->getAlignment()->setWrapText(true)->setVertical('top');
        for ($i = 1; $i <= count($headers); $i++) $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth($i === 1 ? 15 : 28);
        $sheet->setAutoFilter('A6:'.$lastColumn.$lastRow);
        $sheet->freezePane('B7');
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(6, 6);
    }

    public function pdf(array $data): string
    {
        $workDirectory = storage_path('app/private/pdf');
        File::ensureDirectoryExists($workDirectory);
        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false,
            'chroot' => storage_path('app/private'), 'tempDir' => $workDirectory, 'fontCache' => $workDirectory,
        ]));
        $data['logo'] = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo-login.png')));
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('tasks.report-pdf', $data)->render());
        $pdf->render();
        $pdf->getCanvas()->page_text(32, 566, 'ColvaOne | Proyectos y actividades | {PAGE_NUM} / {PAGE_COUNT}', null, 8, [0.39, 0.45, 0.55]);
        return $pdf->output();
    }
}
