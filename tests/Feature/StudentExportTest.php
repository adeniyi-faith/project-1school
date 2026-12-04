<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Support\SimpleXlsxReader;
use Tests\Feature\Security\SecurityTestCase;

class StudentExportTest extends SecurityTestCase
{
    public function test_school_wide_csv_export_includes_student_and_guardian_details_but_not_another_school(): void
    {
        $school = $this->makeSchool('Export School');
        $admin = $this->makeUser($school, 'school-admin');
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'JSS 1']);
        $guardian = Guardian::create(['school_id' => $school->id, 'name' => 'Mrs Obi', 'relation' => 'Mother', 'phone' => '08030000000']);
        Student::create([
            'school_id' => $school->id, 'class_id' => $class->id, 'guardian_id' => $guardian->id,
            'admission_no' => 'ADM-001', 'first_name' => 'Ada', 'middle_name' => 'Ngozi', 'last_name' => 'Obi',
            'gender' => 'female', 'status' => 'active', 'category' => 'general',
        ]);

        $otherSchool = $this->makeSchool('Other Export School');
        $otherClass = SchoolClass::create(['school_id' => $otherSchool->id, 'name' => 'JSS 1']);
        Student::create([
            'school_id' => $otherSchool->id, 'class_id' => $otherClass->id, 'admission_no' => 'OTHER-001',
            'first_name' => 'Other', 'gender' => 'male', 'status' => 'active', 'category' => 'general',
        ]);

        $response = $this->actingAs($admin)->get('/school/students/export?format=csv')->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $response->getContent();
        $this->assertStringContainsString('Admission number', $csv);
        $this->assertStringContainsString('Ada Ngozi Obi', $csv);
        $this->assertStringContainsString('Mrs Obi', $csv);
        $this->assertStringNotContainsString('OTHER-001', $csv);
    }

    public function test_class_xlsx_export_is_limited_to_that_class_and_other_schools_are_rejected(): void
    {
        $school = $this->makeSchool('Class Export School');
        $admin = $this->makeUser($school, 'school-admin');
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'JSS 1']);
        $otherClass = SchoolClass::create(['school_id' => $school->id, 'name' => 'JSS 2']);
        foreach ([[$class, 'Ada'], [$otherClass, 'Bayo']] as [$studentClass, $name]) {
            Student::create([
                'school_id' => $school->id, 'class_id' => $studentClass->id,
                'admission_no' => strtoupper($name).'-001', 'first_name' => $name,
                'gender' => 'female', 'status' => 'active', 'category' => 'general',
            ]);
        }

        $response = $this->actingAs($admin)->get('/school/students/export?class_id='.$class->id.'&format=xlsx')->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename="students-jss-1.xlsx"');
        $this->assertStringStartsWith('PK', $response->getContent());
        $path = tempnam(sys_get_temp_dir(), 'students').'.xlsx';
        file_put_contents($path, $response->getContent());
        try {
            $rows = SimpleXlsxReader::rows($path);
            $this->assertSame('Ada', $rows[1][1]);
            $this->assertCount(2, $rows);
        } finally {
            @unlink($path);
        }
        $this->get('/school/students/export?class_id=999999&format=csv')->assertSessionHasErrors('class_id');
    }
}
