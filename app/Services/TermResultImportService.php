<?php

namespace App\Services;

use App\Models\AssessmentScheme;
use App\Models\ResultSheet;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectScore;
use App\Models\User;
use App\Support\ScoreAccess;
use App\Support\SimpleXlsx;
use App\Support\SimpleXlsxReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** Imports term scores in a simple row format: student, subject, score part, mark. */
class TermResultImportService
{
    public const HEADINGS = ['student_id', 'admission_no', 'subject', 'component', 'score'];

    public function import(UploadedFile $file, ResultSheet $sheet, User $user): array
    {
        $rows = $this->read($file);
        if (count($rows) < 2) {
            throw ValidationException::withMessages(['file' => 'The file has no score rows.']);
        }
        if (count($rows) > 5001) {
            throw ValidationException::withMessages(['file' => 'The file has more than 5,000 score rows. Split it into smaller files and try again.']);
        }

        $header = array_map(fn ($value) => $this->normaliseHeader((string) $value), array_shift($rows));
        $columns = $this->columns($header);
        if ($columns === null) {
            throw ValidationException::withMessages(['file' => 'Use the template columns: student_id, admission_no, subject, component, score.']);
        }

        $classStudents = Student::with('section:id,department')
            ->where('class_id', $sheet->class_id)->where('status', 'active')
            ->get(['id', 'admission_no', 'section_id']);
        $studentsById = $classStudents->keyBy('id');
        $studentsByAdmission = $classStudents->filter(fn (Student $student) => filled($student->admission_no))
            ->keyBy(fn (Student $student) => $this->normalise((string) $student->admission_no));
        $allSubjects = Subject::with('classLines')->where('school_id', $sheet->school_id)->get();
        $subjects = $allSubjects->keyBy(fn (Subject $subject) => $this->normalise($subject->name));
        $byCode = $allSubjects->filter(fn (Subject $subject) => filled($subject->code))
            ->keyBy(fn (Subject $subject) => $this->normalise((string) $subject->code));

        $class = $sheet->schoolClass()->firstOrFail();
        $newSubjectScheme = AssessmentScheme::query()
            ->whereKey($class->assessment_scheme_id)->first()
            ?? AssessmentScheme::where('school_id', $sheet->school_id)->where('is_default', true)->first();

        $plan = [];
        $newSubjectNames = [];
        $problems = [];
        $seen = [];
        $schemes = [];

        foreach (array_slice($rows, 0, 5000) as $index => $row) {
            $line = $index + 2;
            $studentId = isset($columns['student_id']) ? trim((string) ($row[$columns['student_id']] ?? '')) : '';
            $admissionNo = isset($columns['admission_no']) ? trim((string) ($row[$columns['admission_no']] ?? '')) : '';
            $subjectLabel = trim((string) ($row[$columns['subject']] ?? ''));
            $componentLabel = trim((string) ($row[$columns['component']] ?? ''));
            $scoreText = trim((string) ($row[$columns['score']] ?? ''));

            // A fully blank row, or a row with a blank score, is ignored. This makes a pre-filled template safe to use.
            if ($studentId === '' && $admissionNo === '' && $subjectLabel === '' && $componentLabel === '' && $scoreText === '') {
                continue;
            }
            if ($scoreText === '') {
                continue;
            }
            if (($studentId === '' && $admissionNo === '') || $subjectLabel === '' || $componentLabel === '') {
                $problems[] = "Row {$line}: a student ID or admission number, subject, component and score are required.";
                continue;
            }

            $student = $studentId !== '' && ctype_digit($studentId)
                ? $studentsById->get((int) $studentId)
                : ($admissionNo !== '' ? $studentsByAdmission->get($this->normalise($admissionNo)) : null);
            if ($student && $admissionNo !== '' && $this->normalise((string) $student->admission_no) !== $this->normalise($admissionNo)) {
                $student = null;
            }
            if (! $student) {
                $identity = $admissionNo !== '' ? "admission number '{$admissionNo}'" : "student ID '{$studentId}'";
                $problems[] = "Row {$line}: {$identity} is not an active student in this class.";
                continue;
            }

            $normalSubject = $this->normalise($subjectLabel);
            $subject = $subjects->get($normalSubject) ?? $byCode->get($normalSubject);
            $isNew = $subject === null;
            if ($isNew) {
                $key = $normalSubject;
                if (! isset($newSubjectNames[$key])) {
                    $newSubjectNames[$key] = ['name' => $subjectLabel];
                }
            }

            $schemeKey = $isNew ? 'new' : 'subject-'.$subject->id;
            if (! array_key_exists($schemeKey, $schemes)) {
                $schemes[$schemeKey] = $isNew ? $newSubjectScheme : AssessmentScheme::forSubject($subject, $sheet->class_id);
            }
            $scheme = $schemes[$schemeKey];
            $component = $scheme?->components->first(fn ($part) =>
                $this->normalise($part->short_name) === $this->normalise($componentLabel)
                || $this->normalise($part->name) === $this->normalise($componentLabel)
            );
            if (! $component) {
                $problems[] = "Row {$line}: '{$componentLabel}' is not a score part for '{$subjectLabel}'.";
                continue;
            }

            if (! is_numeric($scoreText) || (float) $scoreText < 0) {
                $problems[] = "Row {$line}: score must be a number of zero or more.";
                continue;
            }
            $score = (float) $scoreText;
            if ($score > $component->max_score) {
                $problems[] = "Row {$line}: {$component->short_name} is out of {$component->max_score}; '{$scoreText}' is too high.";
                continue;
            }

            if (! $user->can('marks.entry') || ! ScoreAccess::canEnter($user, $sheet->class_id, $isNew ? null : $subject->id)) {
                $problems[] = "Row {$line}: you cannot enter scores for '{$subjectLabel}'. Teachers can upload only subjects assigned to them; ask a class-wide admin to add a new subject.";
                continue;
            }

            $lineForClass = $isNew ? null : $subject->lineFor($sheet->class_id);
            if ($lineForClass && ! $lineForClass->takenBy($student->section?->department)) {
                $problems[] = "Row {$line}: '{$student->admission_no}' is not assigned to '{$subjectLabel}'.";
                continue;
            }

            $unique = implode(':', [$student->id, $isNew ? $normalSubject : $subject->id, $component->id]);
            if (isset($seen[$unique])) {
                $problems[] = "Row {$line}: this student, subject and component appears more than once.";
                continue;
            }
            $seen[$unique] = true;
            $plan[] = [
                'student_id' => $student->id,
                'subject_id' => $isNew ? null : $subject->id,
                'subject_key' => $isNew ? $normalSubject : null,
                'component_id' => $component->id,
                'score' => $score,
            ];
        }

        if ($problems) {
            throw ValidationException::withMessages(collect(array_slice($problems, 0, 30))->values()->mapWithKeys(fn ($message, $i) => ["import.{$i}" => $message])->all());
        }
        if (! $plan) {
            throw ValidationException::withMessages(['file' => 'No scores were found. Fill in the score column and try again.']);
        }

        return DB::transaction(function () use ($sheet, $plan, $newSubjectNames, $user) {
            $lockedSheet = ResultSheet::whereKey($sheet->id)->lockForUpdate()->firstOrFail();
            if (! $lockedSheet->isEditable()) {
                throw ValidationException::withMessages(['file' => 'These results are no longer in draft, so scores cannot be changed.']);
            }

            $created = 0;
            $subjectIds = [];
            foreach ($newSubjectNames as $key => $data) {
                $subject = Subject::create([
                    'school_id' => $sheet->school_id,
                    'class_id' => $sheet->class_id,
                    'name' => $data['name'],
                    'type' => 'theory',
                    'full_marks' => 100,
                    'pass_marks' => 33,
                ]);
                $subject->offerIn([$sheet->class_id]);
                $subjectIds[$key] = $subject->id;
                $created++;
            }

            foreach ($plan as $row) {
                $subjectId = $row['subject_id'] ?? $subjectIds[$row['subject_key']];
                $subject = Subject::findOrFail($subjectId);
                $subject->offerIn([$sheet->class_id]);
                SubjectScore::updateOrCreate(
                    [
                        'result_sheet_id' => $sheet->id,
                        'student_id' => $row['student_id'],
                        'subject_id' => $subjectId,
                        'assessment_component_id' => $row['component_id'],
                    ],
                    ['school_id' => $sheet->school_id, 'score' => $row['score']],
                );
            }

            app(TermResultService::class)->compute($lockedSheet);

            return ['scores' => count($plan), 'subjects_created' => $created];
        });
    }

    public function template(ResultSheet $sheet): string
    {
        $subjects = Subject::offeredIn($sheet->class_id)->orderBy('name')->get();
        $students = Student::where('class_id', $sheet->class_id)->where('status', 'active')->orderBy('admission_no')->get(['id', 'admission_no']);
        $rows = [self::HEADINGS];
        foreach ($students as $student) {
            foreach ($subjects as $subject) {
                foreach (AssessmentScheme::forSubject($subject, $sheet->class_id)?->components ?? [] as $component) {
                    $rows[] = [$student->id, $student->admission_no, $subject->name, $component->short_name, ''];
                    if (count($rows) >= 5001) {
                        break 3;
                    }
                }
            }
        }

        return (new SimpleXlsx())->sheet('Scores', $rows)->bytes();
    }

    /** @return list<list<string>> */
    private function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        try {
            if ($extension === 'xlsx') {
                return SimpleXlsxReader::rows($file->getRealPath(), 5002);
            }
            if ($extension === 'csv' || $extension === 'txt') {
                $handle = fopen($file->getRealPath(), 'rb');
                if ($handle === false) {
                    throw new RuntimeException('This file could not be opened.');
                }
                $rows = [];
                while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false && count($rows) < 5002) {
                    $row = array_map(fn ($value) => trim((string) $value), $row);
                    if ($rows === [] && isset($row[0])) {
                        $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
                    }
                    $rows[] = $row;
                }
                fclose($handle);

                return $rows;
            }
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        throw ValidationException::withMessages(['file' => 'Use an Excel workbook (.xlsx) or a comma-separated file (.csv).']);
    }

    private function normalise(string $value): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
    }

    private function normaliseHeader(string $value): string
    {
        return str_replace([' ', '-'], '_', $this->normalise($value));
    }

    /** @param list<string> $header @return array{student_id?:int,admission_no?:int,subject:int,component:int,score:int}|null */
    private function columns(array $header): ?array
    {
        $aliases = [
            'student_id' => ['student_id', 'student_no', 'id'],
            'admission_no' => ['admission_no', 'admission_number', 'student_admission_no'],
            'subject' => ['subject', 'subject_name', 'subject_code'],
            'component' => ['component', 'component_name', 'score_part', 'assessment_component'],
            'score' => ['score', 'marks', 'mark'],
        ];
        $columns = [];
        foreach ($aliases as $name => $accepted) {
            foreach ($accepted as $alias) {
                $position = array_search($alias, $header, true);
                if ($position !== false) {
                    $columns[$name] = $position;
                    break;
                }
            }
        }

        return isset($columns['subject'], $columns['component'], $columns['score'])
            && (isset($columns['student_id']) || isset($columns['admission_no']))
            ? $columns
            : null;
    }
}
