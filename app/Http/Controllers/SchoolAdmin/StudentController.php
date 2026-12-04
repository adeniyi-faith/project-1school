<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentDocument;
use App\Support\SimpleXlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $students = Student::with(['schoolClass:id,name', 'section:id,name', 'guardian:id,name,phone'])
            ->when($request->search, fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('first_name', 'like', "%{$request->search}%")
                  ->orWhere('last_name',  'like', "%{$request->search}%")
                  ->orWhere('admission_no', 'like', "%{$request->search}%");
            }))
            ->when($request->class_id,  fn ($q) => $q->where('class_id',  $request->class_id))
            ->when($request->section_id, fn ($q) => $q->where('section_id', $request->section_id))
            ->when($request->status,    fn ($q) => $q->where('status',    $request->status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('SchoolAdmin/Students/Index', [
            'students' => [
                'data'  => $students->items(),
                'meta'  => [
                    'total'        => $students->total(),
                    'per_page'     => $students->perPage(),
                    'current_page' => $students->currentPage(),
                    'last_page'    => $students->lastPage(),
                    'from'         => $students->firstItem(),
                    'to'           => $students->lastItem(),
                ],
                'links' => [
                    'prev' => $students->previousPageUrl(),
                    'next' => $students->nextPageUrl(),
                ],
            ],
            'filters'  => $request->only('search', 'class_id', 'section_id', 'status'),
            'classes'  => SchoolClass::orderBy('numeric_name')->get(['id', 'name']),
            'sections' => Section::orderBy('name')->get(['id', 'class_id', 'name']),
            'stats'    => [
                'total'       => Student::count(),
                'active'      => Student::where('status', 'active')->count(),
                'alumni'      => Student::where('status', 'alumni')->count(),
                'transferred' => Student::where('status', 'transferred')->count(),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $sid = $this->getSchoolId();
        $data = $request->validate([
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('school_id', $sid)->whereNull('deleted_at')],
            'format' => ['nullable', Rule::in(['xlsx', 'csv'])],
        ]);
        $class = isset($data['class_id']) ? SchoolClass::where('school_id', $sid)->findOrFail($data['class_id']) : null;
        $students = Student::with(['schoolClass:id,name', 'section:id,name', 'guardian:id,name,relation,phone,email,occupation,address', 'house:id,name'])
            ->when($class, fn ($q) => $q->where('class_id', $class->id))
            ->orderBy('class_id')->orderBy('admission_no')->get();

        $headings = ['Admission number', 'First name', 'Middle name', 'Last name', 'Full name', 'Gender', 'Date of birth', 'Student phone', 'Student email', 'Home address', 'Class', 'Arm', 'House', 'Status', 'Category', 'Admission date', 'Previous school', 'Religion', 'Nationality', 'Blood group', 'Parent/guardian name', 'Relationship', 'Parent phone', 'Parent email', 'Parent occupation', 'Parent address'];
        $rows = [$headings];
        foreach ($students as $student) {
            $rows[] = [
                $student->admission_no, $student->first_name, $student->middle_name, $student->last_name, $student->full_name,
                $student->gender, $student->date_of_birth?->format('Y-m-d'), $student->phone, $student->email, $student->address,
                $student->schoolClass?->name, $student->section?->name, $student->house?->name, $student->status, $student->category,
                $student->admission_date?->format('Y-m-d'), $student->previous_school, $student->religion, $student->nationality,
                $student->blood_group, $student->guardian?->name, $student->guardian?->relation, $student->guardian?->phone,
                $student->guardian?->email, $student->guardian?->occupation, $student->guardian?->address,
            ];
        }

        $scope = $class ? str($class->name)->slug() : 'all-students';
        $format = $data['format'] ?? 'xlsx';
        $filename = "students-{$scope}.{$format}";
        if ($format === 'csv') {
            $out = fopen('php://temp', 'r+');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($value) => $this->safeCsvValue($value), $row));
            }
            rewind($out);
            $csv = stream_get_contents($out);
            fclose($out);

            return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$filename}\""]);
        }

        $widths = array_fill(0, count($headings), 20);
        $bytes = (new SimpleXlsx)->sheet('Students', $rows, ['bold_rows' => [0], 'freeze_rows' => 1, 'widths' => $widths])->bytes();

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    private function safeCsvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+\-@]/u', $value) ? "'{$value}" : $value;
    }

    public function create(): Response
    {
        return Inertia::render('SchoolAdmin/Students/Create', [
            'classes'  => SchoolClass::orderBy('numeric_name')->get(['id', 'name']),
            'sections' => Section::orderBy('name')->get(['id', 'class_id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // Personal
            'first_name'      => 'required|string|max:100',
            'middle_name'     => 'nullable|string|max:100',
            'last_name'       => 'nullable|string|max:100',
            'gender'          => 'required|in:male,female,other',
            'date_of_birth'   => 'nullable|date|before:tomorrow',
            'blood_group'     => 'nullable|string|max:5',
            'religion'        => 'nullable|string|max:50',
            'nationality'     => 'nullable|string|max:50',
            'phone'           => 'nullable|string|max:20',
            'email'           => 'nullable|email|max:150',
            'address'         => 'nullable|string|max:500',
            'category'        => 'required|in:general,disabled,quota',
            'status'          => 'required|in:active,alumni,transferred,inactive',
            'admission_date'  => 'nullable|date',
            'previous_school' => 'nullable|string|max:200',
            'roll_no'         => 'nullable|string|max:50',
            'admission_no'    => ['nullable', 'string', 'max:50', $this->uniqueNumber()],
            // Class
            'class_id'        => ['required', Rule::exists('classes', 'id')->where('school_id', $this->getSchoolId())->whereNull('deleted_at')],
            'section_id'      => ['nullable', Rule::exists('sections', 'id')->where('school_id', $this->getSchoolId())->where('class_id', $request->input('class_id'))->whereNull('deleted_at')],
            // Guardian
            'guardian.name'       => 'required|string|max:150',
            'guardian.relation'   => 'required|string|max:50',
            'guardian.phone'      => 'nullable|string|max:20',
            'guardian.email'      => 'nullable|email|max:150',
            'guardian.occupation' => 'nullable|string|max:100',
            'guardian.address'    => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($data, $request) {
            $guardian = Guardian::create(array_merge(
                $data['guardian'],
                ['school_id' => $this->getSchoolId()],
            ));

            Student::create(array_merge(
                collect($data)->except('guardian')->toArray(),
                ['guardian_id' => $guardian->id],
            ));
        });

        return redirect()->route('school.students.index')->with('success', 'Student admitted successfully.');
    }

    public function show(Student $student): Response
    {
        $student->load(['schoolClass', 'section', 'guardian', 'documents', 'house:id,name,colour', 'clubMemberships.club:id,name', 'idCards.issuer:id,name']);
        $user = auth()->user();

        return Inertia::render('SchoolAdmin/Students/Show', [
            'student' => $student,
            'classHistory' => PromotionController::historyFor($student),
            'activity' => app(\App\Services\StudentActivityService::class)->for($student, $user),
            'canEdit' => auth()->user()->can('students.edit'),
            'quick' => $this->quickLinks($student, $user),
            'certificates' => StudentCertificate::with('issuer:id,name')->where('student_id', $student->id)->latest('id')->get()
                ->map(fn (StudentCertificate $c) => CertificateController::row($c)),
            'canIssueCertificates' => auth()->user()->can('students.certificates'),
            'clubs' => $student->clubMemberships->map(fn ($m) => ['id' => $m->club_id, 'name' => $m->club?->name, 'role' => $m->role])->values(),
            'houses' => $user->can('houses.manage') ? \App\Models\House::where('is_active', true)->orderBy('name')->get(['id', 'name', 'colour']) : null,
            'idCards' => $user->can('students.idcard') ? $student->idCards->map(fn (\App\Models\StudentIdCard $c) => [
                'id' => $c->id, 'card_no' => $c->card_no, 'state' => $c->state(), 'expires_on' => $c->expires_on?->toDateString(),
                'issued_on' => $c->created_at?->toDateString(), 'issued_by' => $c->issuer?->name, 'note' => $c->note, 'prints' => $c->prints,
            ])->values() : null,
        ]);
    }

    /**
     * Shortcuts for the top of the student's page. A shortcut is null when the person may not use it
     * or there is nothing to open (no parent account, no results yet).
     */
    private function quickLinks(Student $student, $user): array
    {
        $summary = $user->can('reportcard.generate')
            ? \App\Models\TermResultSummary::where('student_id', $student->id)->latest('id')->first()
            : null;

        return [
            'collect' => $user->can('fees.collect') ? '/school/fees/invoices?status=open&search=' . urlencode($student->admission_no) : null,
            'message' => $user->can('messages.send') && $student->guardian?->user_id
                ? '/school/communication/messages?to=' . $student->guardian->user_id
                : null,
            'reportCard' => $summary ? route('school.results.report-cards.term', $summary->result_sheet_id) . '?student=' . $student->id : null,
        ];
    }

    public function edit(Student $student): Response
    {
        $student->load('guardian');

        return Inertia::render('SchoolAdmin/Students/Edit', [
            'student'  => $student,
            'classes'  => SchoolClass::orderBy('numeric_name')->get(['id', 'name']),
            'sections' => Section::orderBy('name')->get(['id', 'class_id', 'name']),
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'first_name'      => 'required|string|max:100',
            'middle_name'     => 'nullable|string|max:100',
            'last_name'       => 'nullable|string|max:100',
            'gender'          => 'required|in:male,female,other',
            'date_of_birth'   => 'nullable|date|before:tomorrow',
            'blood_group'     => 'nullable|string|max:5',
            'religion'        => 'nullable|string|max:50',
            'nationality'     => 'nullable|string|max:50',
            'phone'           => 'nullable|string|max:20',
            'email'           => 'nullable|email|max:150',
            'address'         => 'nullable|string|max:500',
            'category'        => 'required|in:general,disabled,quota',
            'status'          => 'required|in:active,alumni,transferred,inactive',
            'admission_date'  => 'nullable|date',
            'previous_school' => 'nullable|string|max:200',
            'roll_no'         => 'nullable|string|max:50',
            'admission_no'    => ['required', 'string', 'max:50', $this->uniqueNumber($student->id)],
            'class_id'        => ['required', Rule::exists('classes', 'id')->where('school_id', $this->getSchoolId())->whereNull('deleted_at')],
            'section_id'      => ['nullable', Rule::exists('sections', 'id')->where('school_id', $this->getSchoolId())->where('class_id', $request->input('class_id'))->whereNull('deleted_at')],
            'guardian.name'       => 'required|string|max:150',
            'guardian.relation'   => 'required|string|max:50',
            'guardian.phone'      => 'nullable|string|max:20',
            'guardian.email'      => 'nullable|email|max:150',
            'guardian.occupation' => 'nullable|string|max:100',
            'guardian.address'    => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($data, $student) {
            $student->update(collect($data)->except('guardian')->toArray());

            if ($student->guardian) {
                $student->guardian->update($data['guardian']);
            } else {
                $guardian = Guardian::create(array_merge(
                    $data['guardian'],
                    ['school_id' => $student->school_id],
                ));
                $student->update(['guardian_id' => $guardian->id]);
            }
        });

        return redirect()->route('school.students.show', $student)->with('success', 'Student updated.');
    }

    /** An admission number can be used only once in a school (removed students keep theirs) */
    private function uniqueNumber(?int $ignore = null): \Illuminate\Validation\Rules\Unique
    {
        return \Illuminate\Validation\Rule::unique('students', 'admission_no')
            ->where('school_id', $this->getSchoolId())->ignore($ignore);
    }

    public function destroy(Student $student): RedirectResponse
    {
        $student->delete();

        return redirect()->route('school.students.index')->with('success', 'Student removed.');
    }

    public function uploadDocument(Request $request, Student $student): RedirectResponse
    {
        $request->validate([
            'title' => 'required|string|max:150',
            'file'  => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $path = $request->file('file')->store("students/{$student->id}/documents", 'private');

        StudentDocument::create([
            'school_id'  => $student->school_id,
            'student_id' => $student->id,
            'title'      => $request->title,
            'file_path'  => $path,
            'file_type'  => $request->file('file')->getMimeType(),
            'file_size'  => $request->file('file')->getSize(),
        ]);

        return back()->with('success', 'Document uploaded.');
    }

    public function deleteDocument(StudentDocument $document): RedirectResponse
    {
        abort_unless(
            auth()->user()->hasRole('super-admin') || $document->school_id === auth()->user()->school_id,
            403
        );

        Storage::disk('private')->delete($document->file_path);
        $document->delete();

        return back()->with('success', 'Document deleted.');
    }

    public function downloadDocument(StudentDocument $document)
    {
        abort_unless(
            auth()->user()->hasRole('super-admin') || $document->school_id === auth()->user()->school_id,
            403
        );
        abort_unless(Storage::disk('private')->exists($document->file_path), 404);

        $extension = pathinfo($document->file_path, PATHINFO_EXTENSION);

        return Storage::disk('private')->download($document->file_path, str($document->title)->slug()->append('.'.$extension)->toString());
    }
}
