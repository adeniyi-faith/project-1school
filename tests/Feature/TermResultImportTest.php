<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentScheme;
use App\Models\ClassSubject;
use App\Models\ResultSheet;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectScore;
use App\Models\TermResult;
use App\Models\User;
use App\Support\SimpleXlsx;
use App\Support\SimpleXlsxReader;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Security\SecurityTestCase;

class TermResultImportTest extends SecurityTestCase
{
    private School $school;
    private User $admin;
    private SchoolClass $class;
    private array $parts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = $this->makeSchool('Bulk Results School');
        $this->admin = $this->makeUser($this->school, 'school-admin');
        $this->actingAs($this->admin);

        $year = AcademicYear::create(['school_id' => $this->school->id, 'name' => '2026/2027', 'start_date' => '2026-09-07', 'end_date' => '2027-07-23', 'is_current' => true]);
        $this->class = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'JSS 1']);
        $this->parts = AssessmentScheme::where('school_id', $this->school->id)->where('is_default', true)->sole()
            ->components->pluck('id', 'short_name')->all();
        $this->assertNotEmpty($year->terms);
    }

    private function student(): Student
    {
        return Student::create([
            'school_id' => $this->school->id,
            'class_id' => $this->class->id,
            'first_name' => 'Ada',
            'last_name' => 'Test',
            'admission_no' => 'ADM-001',
            'gender' => 'female',
            'status' => 'active',
        ]);
    }

    private function sheet(): ResultSheet
    {
        $this->get('/school/results', ['X-Inertia' => 'true'])->assertOk();

        return ResultSheet::where('class_id', $this->class->id)->sole();
    }

    public function test_import_saves_multiple_scores_adds_an_existing_subject_to_the_class_and_creates_a_new_one(): void
    {
        $student = $this->student();
        $student->update(['admission_no' => null]);
        $sheet = $this->sheet();
        $existing = Subject::create([
            'school_id' => $this->school->id,
            'class_id' => null,
            'name' => 'Civic Studies',
            'code' => 'CIV',
        ]);
        $csv = implode("\n", [
            'student_id,admission_no,subject,component,score',
            "{$student->id},,Civic Studies,CA1,14",
            "{$student->id},,Digital Skills,CA2,17",
        ]);

        $this->post("/school/results/{$sheet->id}/import", ['file' => UploadedFile::fake()->createWithContent('scores.csv', $csv)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $new = Subject::where('school_id', $this->school->id)->where('name', 'Digital Skills')->sole();
        $this->assertTrue(ClassSubject::where('class_id', $this->class->id)->where('subject_id', $existing->id)->exists());
        $this->assertTrue(ClassSubject::where('class_id', $this->class->id)->where('subject_id', $new->id)->exists());
        $this->assertSame(14.0, SubjectScore::where('result_sheet_id', $sheet->id)->where('subject_id', $existing->id)->sole()->score);
        $this->assertSame(17.0, SubjectScore::where('result_sheet_id', $sheet->id)->where('subject_id', $new->id)->sole()->score);
        $this->assertSame(14.0, TermResult::where('result_sheet_id', $sheet->id)->where('subject_id', $existing->id)->sole()->total);
        $this->assertSame(17.0, TermResult::where('result_sheet_id', $sheet->id)->where('subject_id', $new->id)->sole()->total);
    }

    public function test_downloaded_template_has_no_student_id_column(): void
    {
        $sheet = $this->sheet();
        $response = $this->get("/school/results/{$sheet->id}/import-template")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'scores').'.xlsx';
        file_put_contents($path, $response->getContent());
        try {
            $rows = SimpleXlsxReader::rows($path);
            $this->assertSame(['admission_no', 'subject', 'component', 'score'], $rows[0]);
        } finally {
            @unlink($path);
        }
    }

    public function test_scores_can_be_uploaded_using_admission_number_without_student_id(): void
    {
        $this->student();
        $sheet = $this->sheet();
        $csv = "admission_no,subject,component,score\nADM-001,Digital Skills,CA1,14";

        $this->post("/school/results/{$sheet->id}/import", ['file' => UploadedFile::fake()->createWithContent('scores.csv', $csv)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $subject = Subject::where('school_id', $this->school->id)->where('name', 'Digital Skills')->sole();
        $this->assertSame(14.0, SubjectScore::where('result_sheet_id', $sheet->id)->where('subject_id', $subject->id)->sole()->score);
    }

    public function test_valid_xlsx_is_accepted_when_mobile_upload_uses_a_generic_mime_type(): void
    {
        $this->student();
        $sheet = $this->sheet();
        $bytes = (new SimpleXlsx())->sheet('Scores', [
            ['admission_no', 'subject', 'component', 'score'],
            ['ADM-001', 'Digital Skills', 'CA1', 14],
        ])->bytes();
        $path = tempnam(sys_get_temp_dir(), 'score-upload');
        file_put_contents($path, $bytes);
        $upload = new UploadedFile($path, 'scores.xlsx', 'application/octet-stream', null, true);

        try {
            $this->post("/school/results/{$sheet->id}/import", ['file' => $upload])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        } finally {
            @unlink($path);
        }

        $subject = Subject::where('school_id', $this->school->id)->where('name', 'Digital Skills')->sole();
        $this->assertSame(14.0, SubjectScore::where('result_sheet_id', $sheet->id)->where('subject_id', $subject->id)->sole()->score);
    }

    public function test_a_bad_row_prevents_every_score_and_new_subject_from_being_saved(): void
    {
        $student = $this->student();
        $sheet = $this->sheet();
        $csv = implode("\n", [
            'student_id,admission_no,subject,component,score',
            "{$student->id},ADM-001,New Subject,CA1,10",
            "{$student->id},ADM-001,New Subject,CA2,999",
        ]);

        $this->post("/school/results/{$sheet->id}/import", ['file' => UploadedFile::fake()->createWithContent('scores.csv', $csv)])
            ->assertSessionHasErrors('import.0');

        $this->assertDatabaseMissing('subjects', ['school_id' => $this->school->id, 'name' => 'New Subject']);
        $this->assertDatabaseMissing('subject_scores', ['result_sheet_id' => $sheet->id]);
    }

    public function test_import_is_rejected_after_results_leave_draft(): void
    {
        $student = $this->student();
        $sheet = $this->sheet();
        $sheet->update(['status' => 'submitted']);
        $csv = implode("\n", [
            'student_id,admission_no,subject,component,score',
            "{$student->id},ADM-001,Mathematics,CA1,10",
        ]);

        $this->post("/school/results/{$sheet->id}/import", ['file' => UploadedFile::fake()->createWithContent('scores.csv', $csv)])
            ->assertSessionHasErrors('scores');

        $this->assertDatabaseMissing('subject_scores', ['result_sheet_id' => $sheet->id]);
    }
}
