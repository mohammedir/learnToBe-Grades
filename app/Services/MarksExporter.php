<?php

namespace App\Services;

use App\Models\AssessmentComponent;
use App\Models\Section;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarksExporter
{
    /** كشف واحد (شعبة + مادة) بكل العناصر */
    public function single(Section $section, Subject $subject): StreamedResponse
    {
        $book = new Spreadsheet;
        $this->fillSheet($book->getActiveSheet(), new GradeSheet($section, $subject), $subject->name);

        return $this->download($book, 'درجات '.$subject->name.' - '.$section->full_name.'.xlsx');
    }

    /**
     * درجات كل الطلاب: كل طالب في سطر واحد، ومواده بجانب بعض (لكل مادة عناصرها ثم مجموعها)، ثم المعدل.
     * ورقة «كل الطلاب» لجميع الشعب، ثم ورقة لكل شعبة بنفس الشكل.
     */
    public function all(): StreamedResponse
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $components = AssessmentComponent::active()->get();

        $allSubjects = collect();   // subject_id => Subject (لكل المدرسة)
        $sectionData = [];          // لكل شعبة: [section, subjects, sheets, students]
        foreach (Section::ordered()->with('gradeLevel')->get() as $section) {
            $assignments = TeachingAssignment::with(['subject', 'teacher'])->where('section_id', $section->id)->get()
                ->sortBy(fn ($a) => sprintf('%05d|%s', $a->subject->sort_order ?? 0, $a->subject->name))->values();
            if ($assignments->isEmpty()) {
                continue;
            }
            $sheets = $assignments->mapWithKeys(fn ($a) => [$a->subject_id => new GradeSheet($section, $a->subject)]);
            foreach ($assignments as $a) {
                $allSubjects[$a->subject_id] = $a->subject;
            }
            $sectionData[] = [$section, $assignments, $sheets, $sheets->first()->students];
        }
        $allSubjects = $allSubjects->sortBy(fn ($s) => sprintf('%05d|%s', $s->sort_order ?? 0, $s->name))->values();

        // الورقة المجمّعة
        $ws = $book->createSheet();
        $ws->setTitle('كل الطلاب');
        $rows = [];
        foreach ($sectionData as [$section, $assignments, $sheets, $students]) {
            foreach ($students as $st) {
                $rows[] = [[$section->full_name, $st->name, $st->gender_label], $this->studentCells($st->id, $allSubjects, $sheets, $components)];
            }
        }
        $this->wide($ws, 'درجات كل الطلاب — '.now()->format('Y/m/d'), ['الشعبة', 'اسم الطالب', 'الجنس'], $allSubjects, $components, $rows);

        // ورقة لكل شعبة
        foreach ($sectionData as [$section, $assignments, $sheets, $students]) {
            $ws = $book->createSheet();
            $ws->setTitle($this->sheetTitle($section->full_name));
            $subjects = $assignments->pluck('subject');
            $rows = $students->map(fn ($st) => [[$st->name, $st->gender_label], $this->studentCells($st->id, $subjects, $sheets, $components)])->all();
            $teachers = $assignments->mapWithKeys(fn ($a) => [$a->subject_id => $a->teacher?->name]);
            $this->wide($ws, $section->full_name.' — درجات الطلاب', ['اسم الطالب', 'الجنس'], $subjects, $components, $rows, $teachers);
        }

        if (! $book->getSheetCount()) {
            $book->createSheet()->setCellValue('A1', 'لا توجد كشوف بعد.');
        }
        $book->setActiveSheetIndex(0);

        return $this->download($book, 'درجات الطلاب - كل الشعب.xlsx');
    }

    /** قيم طالب واحد: لكل مادة [درجة كل عنصر..., المجموع]، ثم المعدل */
    private function studentCells(int $studentId, $subjects, $sheets, $components): array
    {
        $cells = [];
        $percents = [];
        foreach ($subjects as $sub) {
            $sheet = $sheets[$sub->id] ?? null;
            if (! $sheet) {
                $cells[] = array_fill(0, $components->count() + 1, null);
                continue;
            }
            $vals = $components->map(fn ($c) => $sheet->score($studentId, $c->id))->all();
            $vals[] = $sheet->total($studentId);
            $cells[] = $vals;
            if ($sheet->isComplete($studentId) && $sheet->maxTotal() > 0) {
                $percents[] = $sheet->total($studentId) / $sheet->maxTotal() * 100;
            }
        }

        return [$cells, $percents ? round(array_sum($percents) / count($percents), 1) : null];
    }

    /**
     * جدول عريض: صف عنوان، ثم صف أسماء المواد (مدموج فوق عناصرها)، ثم صف العناصر، ثم سطر لكل طالب.
     */
    private function wide(Worksheet $ws, string $title, array $lead, $subjects, $components, array $rows, $teachers = null): void
    {
        $ws->setRightToLeft(true);
        $C = fn (int $i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $per = $components->count() + 1;
        $leadN = count($lead) + 1; // + عمود «م»
        $lastCol = $leadN + $subjects->count() * $per + 1;
        $L = $C($lastCol);
        $max = $this->num((float) $components->sum('max_score'));

        // العنوان
        $ws->mergeCells("A1:{$L}1");
        $ws->setCellValue('A1', 'مدرسة تعلم لتكون الخاصة — '.$title);
        $ws->getStyle("A1:{$L}1")->getFont()->setBold(true)->setSize(14)->setName('Arial')->getColor()->setRGB('FFFFFF');
        $ws->getStyle("A1:{$L}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F3864');
        $ws->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $ws->getRowDimension(1)->setRowHeight(26);

        // رؤوس الأعمدة الثابتة (مدموجة على صفين)
        foreach (array_merge(['م'], $lead) as $i => $h) {
            $col = $C($i + 1);
            $ws->mergeCells("{$col}2:{$col}3");
            $ws->setCellValue("{$col}2", $h);
        }
        $ws->mergeCells("{$L}2:{$L}3");
        $ws->setCellValue("{$L}2", 'المعدل %');

        // رؤوس المواد والعناصر
        $palette = ['DCE6F4', 'E8F1E4', 'FBEFD9', 'EDE4F3', 'DDF0F0', 'F6E2E2'];
        foreach ($subjects->values() as $k => $sub) {
            $from = $leadN + 1 + $k * $per;
            $to = $from + $per - 1;
            $ws->mergeCells($C($from).'2:'.$C($to).'2');
            $ws->setCellValue($C($from).'2', $sub->name.($teachers && ($teachers[$sub->id] ?? null) ? ' — '.$teachers[$sub->id] : ''));
            foreach ($components->values() as $j => $c) {
                $ws->setCellValue($C($from + $j).'3', $c->name.' ('.$this->num($c->max_score).')');
            }
            $ws->setCellValue($C($to).'3', 'المجموع ('.$max.')');
            $fill = $palette[$k % count($palette)];
            $ws->getStyle($C($from).'2:'.$C($to).(3 + count($rows)))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fill);
            $ws->getStyle($C($to).'3:'.$C($to).(3 + count($rows)))->getFont()->setBold(true);
            for ($x = $from; $x <= $to; $x++) {
                $ws->getColumnDimension($C($x))->setWidth($x === $to ? 10 : 9);
            }
        }

        // البيانات
        $r = 4;
        foreach ($rows as $i => [$leadVals, [$cells, $avg]]) {
            $line = array_merge([$i + 1], $leadVals);
            foreach ($cells as $vals) {
                array_push($line, ...$vals);
            }
            $line[] = $avg;
            $ws->fromArray($line, null, "A{$r}", true);
            $r++;
        }
        $end = max(3, $r - 1);

        $head = $ws->getStyle("A2:{$L}3");
        $head->getFont()->setBold(true)->setName('Arial');
        $head->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getStyle("A2:".$C($leadN)."3")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2F5DA8');
        $ws->getStyle("A2:".$C($leadN)."3")->getFont()->getColor()->setRGB('FFFFFF');
        $ws->getStyle("{$L}2:{$L}3")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F3864');
        $ws->getStyle("{$L}2:{$L}3")->getFont()->getColor()->setRGB('FFFFFF');
        $ws->getRowDimension(2)->setRowHeight(24);
        $ws->getRowDimension(3)->setRowHeight(34);
        $all = $ws->getStyle("A2:{$L}{$end}");
        $all->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setRGB('B7C3D6');
        // إطار واضح حول كل مادة ليسهل تتبع درجات الطالب
        foreach ($subjects->values() as $k => $sub) {
            $from = $leadN + 1 + $k * $per;
            $ws->getStyle($C($from).'2:'.$C($from + $per - 1).$end)->getBorders()->getOutline()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM)->getColor()->setRGB('1F3864');
        }
        $ws->getStyle("A4:{$L}{$end}")->getFont()->setName('Arial');
        $ws->getStyle("A4:{$L}{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $nameCol = $C(array_search('اسم الطالب', $lead) + 2);
        $ws->getStyle("{$nameCol}4:{$nameCol}{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $ws->getStyle("{$nameCol}4:{$nameCol}{$end}")->getFont()->setBold(true);
        $ws->getStyle("{$L}4:{$L}{$end}")->getFont()->setBold(true);
        $ws->getColumnDimension('A')->setWidth(5);
        foreach ($lead as $i => $h) {
            $ws->getColumnDimension($C($i + 2))->setWidth($h === 'اسم الطالب' ? 30 : ($h === 'الشعبة' ? 24 : 7));
        }
        $ws->getColumnDimension($L)->setWidth(10);
        // تثبيت اسم الطالب والرؤوس عند التمرير
        $ws->freezePane($C($leadN + 1).'4');
        $ws->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(2, 3);
    }

    /**
     * كل كشوف مدرس واحد في ملف واحد:
     * ورقة «كل الكشوف» فيها الكشوف متتالية، فوق كل كشف ترويسة (المدرسة، الصف والشعبة، المادة، المدرس)
     * مع فاصل صفحات للطباعة، ثم ورقة مستقلة لكل كشف بنفس الترويسة.
     */
    public function teacher(\App\Models\User $teacher): StreamedResponse
    {
        $assignments = $teacher->assignments()->with(['section.gradeLevel', 'subject'])->get()
            ->sortBy(fn ($a) => sprintf('%05d|%s|%05d', $a->section->gradeLevel->sort_order ?? 0, $a->section->name, $a->subject->sort_order ?? 0))->values();

        $book = new Spreadsheet;
        $all = $book->getActiveSheet();
        $all->setTitle('كل الكشوف');
        $this->pageSetup($all);
        $row = 1;
        $maxCols = 1;
        $parts = [];

        if ($assignments->isEmpty()) {
            $all->setCellValue('A1', 'لا توجد كشوف مسندة للمدرس '.$teacher->name);
        }

        foreach ($assignments as $i => $a) {
            $sheet = new GradeSheet($a->section, $a->subject);
            $parts[] = [$a, $sheet];
            if ($i > 0) {
                $all->setBreak('A'.($row - 1), Worksheet::BREAK_ROW);
            }
            [$row, $cols] = $this->writeBlock($all, $row, $sheet, $a->section, $a->subject->name, $teacher->name);
            $maxCols = max($maxCols, $cols);
            $row += 2;
        }
        for ($c = 1; $c <= $maxCols; $c++) {
            $all->getColumnDimensionByColumn($c)->setWidth($c === 1 ? 6 : ($c === 2 ? 32 : ($c === 3 ? 8 : 14)));
        }

        $used = ['كل الكشوف' => true];
        foreach ($parts as [$a, $sheet]) {
            $ws = $book->createSheet();
            $title = $this->sheetTitle($a->subject->name.' '.$a->section->full_name);
            for ($n = 2; isset($used[$title]); $n++) {
                $title = mb_substr($title, 0, 28).' '.$n;
            }
            $used[$title] = true;
            $ws->setTitle($title);
            $this->pageSetup($ws);
            [, $cols] = $this->writeBlock($ws, 1, $sheet, $a->section, $a->subject->name, $teacher->name);
            for ($c = 1; $c <= $cols; $c++) {
                $ws->getColumnDimensionByColumn($c)->setWidth($c === 1 ? 6 : ($c === 2 ? 32 : ($c === 3 ? 8 : 14)));
            }
            $ws->freezePane('A6');
            $ws->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(5, 5);
        }
        $book->setActiveSheetIndex(0);

        return $this->download($book, 'كشوف المدرس '.$teacher->name.'.xlsx');
    }

    /** يكتب كشفاً واحداً بترويسته بدءاً من صف معيّن، ويعيد [الصف التالي, عدد الأعمدة] */
    private function writeBlock(Worksheet $ws, int $r, GradeSheet $sheet, Section $section, string $subject, string $teacher): array
    {
        $head = array_merge(['م', 'اسم الطالب', 'الجنس'],
            $sheet->components->map(fn ($c) => $c->name.' ('.$this->num($c->max_score).')')->all(),
            ['المجموع ('.$this->num($sheet->maxTotal()).')']);
        $cols = count($head);
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cols);

        $lines = [
            ['مدرسة تعلم لتكون الخاصة — كشف درجات', 15, '1F3864', 'FFFFFF'],
            ['الصف: '.($section->gradeLevel->name ?? '').'   |   الشعبة: '.$section->short_name, 13, 'D9E2F3', '1F3864'],
            ['المادة: '.$subject.'   |   المدرس: '.$teacher.'   |   عدد الطلاب: '.$sheet->students->count(), 12, 'EEF2F9', '1F3864'],
        ];
        foreach ($lines as [$text, $size, $bg, $fg]) {
            $ws->mergeCells("A{$r}:{$last}{$r}");
            $ws->setCellValue("A{$r}", $text);
            $st = $ws->getStyle("A{$r}:{$last}{$r}");
            $st->getFont()->setBold(true)->setSize($size)->setName('Arial')->getColor()->setRGB($fg);
            $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
            $st->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $ws->getRowDimension($r)->setRowHeight($size + 11);
            $r++;
        }
        $r++; // سطر فارغ

        $headRow = $r;
        $rows = [$head];
        foreach ($sheet->students as $i => $stu) {
            $rows[] = array_merge([$i + 1, $stu->name, $stu->gender_label],
                $sheet->components->map(fn ($c) => $sheet->score($stu->id, $c->id))->all(), [$sheet->total($stu->id)]);
        }
        $ws->fromArray($rows, null, "A{$r}", true);
        $end = $r + count($rows) - 1;

        $h = $ws->getStyle("A{$headRow}:{$last}{$headRow}");
        $h->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $h->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2F5DA8');
        $h->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getRowDimension($headRow)->setRowHeight(32);
        $body = $ws->getStyle("A{$headRow}:{$last}{$end}");
        $body->getFont()->setName('Arial');
        $body->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setRGB('B7C3D6');
        if ($end > $headRow) {
            $ws->getStyle("A".($headRow + 1).":A{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle("C".($headRow + 1).":{$last}{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle("{$last}".($headRow + 1).":{$last}{$end}")->getFont()->setBold(true);
        }

        return [$end + 1, $cols];
    }

    private function pageSetup(Worksheet $ws): void
    {
        $ws->setRightToLeft(true);
        $ws->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
        $ws->getSheetView()->setZoomScale(100);
    }

    private function fillSheet(Worksheet $ws, GradeSheet $sheet, string $title): void
    {
        $ws->setTitle($this->sheetTitle($title));
        $rows = [array_merge(['م', 'اسم الطالب', 'الجنس'],
            $sheet->components->map(fn ($c) => $c->name.' ('.$this->num($c->max_score).')')->all(),
            ['المجموع ('.$this->num($sheet->maxTotal()).')'])];
        foreach ($sheet->students as $i => $st) {
            $rows[] = array_merge([$i + 1, $st->name, $st->gender_label],
                $sheet->components->map(fn ($c) => $sheet->score($st->id, $c->id))->all(), [$sheet->total($st->id)]);
        }
        $ws->fromArray($rows, null, 'A1', true);
        $this->style($ws, count($rows[0]), count($rows));
    }

    private function style(Worksheet $ws, int $cols, int $rows): void
    {
        $ws->setRightToLeft(true);
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cols);
        $head = $ws->getStyle("A1:{$last}1");
        $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F3864');
        $head->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $ws->getStyle("A1:{$last}{$rows}")->getFont()->setName('Arial');
        for ($i = 1; $i <= $cols; $i++) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $ws->freezePane('A2');
    }

    private function sheetTitle(string $name): string
    {
        return mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name), 0, 31);
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private function download(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
