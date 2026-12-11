export interface User {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar: string | null;
    role: string | null;
    school_id: number | null;
    status: string;
    last_login_at: string | null;
}

export interface School {
    id: number;
    name: string;
    slug: string;
    logo: string | null;
    logo_url: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    city: string | null;
    state: string | null;
    country: string;
    timezone: string;
    currency: string;
    language: string;
    status: 'active' | 'inactive' | 'suspended';
    users_count?: number;
    students_count?: number;
    last_login_at?: string | null;
    plan?: string | null;
    plan_status?: string | null;
    plan_ends?: string | null;
    created_at: string;
    updated_at: string;
}

export interface AcademicYear {
    id: number;
    school_id: number;
    name: string;
    start_date: string;
    end_date: string;
    is_current: boolean;
}

export interface PageProps {
    auth: {
        user: User | null;
        /** Permission names this person holds; ['*'] for the platform owner */
        permissions: string[];
        /** Page addresses this person may open (decided by the server from the route rules) */
        paths: string[];
        /** Numbers to show beside menu items that have something waiting (page address => count) */
        badges?: Record<string, number>;
    };
    school: School | null;
    flash: {
        success?: string;
        error?: string;
        info?: string;
        login_details?: { name: string; email: string; password: string }[];
    };
    faviconUrl: string | null;
    /** Set while the platform owner is working inside one school */
    acting_school?: {
        id: number; name: string;
        /** Who is inside: "Super Admin", "Support" ... */
        as: string;
        /** True when this person can look around but not change anything */
        read_only: boolean;
    } | null;
    /** Set for members of the platform team (not the owner): their role name and whether they are limited to some schools */
    platform?: { role: string; scoped: boolean } | null;
    /** Set while someone looks around the public demo, with the account type they chose */
    demo?: { label: string } | null;
    errors: Record<string, string>;
}

export interface Guardian {
    id: number;
    school_id: number;
    user_id: number | null;
    name: string;
    relation: string;
    phone: string | null;
    email: string | null;
    occupation: string | null;
    address: string | null;
    photo: string | null;
}

export interface StudentDocument {
    id: number;
    student_id: number;
    title: string;
    file_path: string;
    file_url: string;
    file_type: string | null;
    file_size: number | null;
    created_at: string;
}

export interface Student {
    id: number;
    school_id: number;
    class_id: number;
    section_id: number | null;
    house_id?: number | null;
    house?: { id: number; name: string; colour: string } | null;
    guardian_id: number | null;
    admission_no: string;
    roll_no: string | null;
    first_name: string;
    middle_name: string | null;
    last_name: string | null;
    full_name: string;
    gender: 'male' | 'female' | 'other';
    date_of_birth: string | null;
    blood_group: string | null;
    religion: string | null;
    nationality: string;
    phone: string | null;
    email: string | null;
    address: string | null;
    photo: string | null;
    photo_url: string | null;
    category: 'general' | 'disabled' | 'quota';
    status: 'active' | 'alumni' | 'transferred' | 'inactive';
    admission_date: string | null;
    previous_school: string | null;
    created_at: string;
    school_class?: SchoolClass;
    section?: Section;
    guardian?: Guardian;
    documents?: StudentDocument[];
}

export interface SchoolClass {
    id: number;
    school_id: number;
    name: string;
    numeric_name: number | null;
    /** early_years, primary, junior or senior */
    level: string | null;
    capacity: number;
    class_teacher_id: number | null;
    sections_count?: number;
    subjects_count?: number;
    sections?: Section[];
    subjects?: Subject[];
}

export interface Section {
    id: number;
    school_id: number;
    class_id: number;
    name: string;
    /** Senior arms: Science, Arts, Commercial ... */
    department: string | null;
    capacity: number;
    school_class?: SchoolClass;
    students_count?: number;
}

export interface Subject {
    id: number;
    school_id: number;
    /** The class it was first made for; a subject can be offered by many classes */
    class_id: number | null;
    name: string;
    code: string | null;
    type: 'theory' | 'practical';
    full_marks: number;
    pass_marks: number;
    /** Set on the marks screen: false when the signed-in teacher does not teach this subject here (view only) */
    can_edit?: boolean;
    school_class?: SchoolClass;
}

export interface Shift {
    id: number;
    school_id: number;
    name: string;
    start_time: string;
    end_time: string;
}

export interface Holiday {
    id: number;
    school_id: number;
    name: string;
    date: string;
    description: string | null;
}

export type DayOfWeek = 'monday' | 'tuesday' | 'wednesday' | 'thursday' | 'friday' | 'saturday' | 'sunday';

export interface Timetable {
    id: number;
    school_id: number;
    class_id: number;
    section_id: number | null;
    subject_id: number;
    teacher_id: number | null;
    day_of_week: DayOfWeek;
    start_time: string;
    end_time: string;
    room: string | null;
    notes: string | null;
    subject?: Subject;
    teacher?: Staff;
    school_class?: SchoolClass;
    section?: Section;
}

export interface TimeSlot {
    start: string;
    end: string;
}

export interface Attendance {
    id: number;
    school_id: number;
    date: string;
    attendable_type: string;
    attendable_id: number;
    status: 'present' | 'absent' | 'late' | 'half_day';
    remarks: string | null;
}

export interface Department {
    id: number;
    school_id: number;
    name: string;
    code: string | null;
    description: string | null;
    staff_count?: number;
}

export interface Designation {
    id: number;
    school_id: number;
    department_id: number | null;
    name: string;
    description: string | null;
    staff_count?: number;
    department?: Department;
}

export interface StaffDocument {
    id: number;
    staff_id: number;
    title: string;
    file_path: string;
    file_url: string;
    file_type: string | null;
    file_size: number | null;
    created_at: string;
}

export interface Staff {
    id: number;
    school_id: number;
    user_id: number | null;
    show_on_website?: boolean;
    department_id: number | null;
    designation_id: number | null;
    emp_id: string;
    first_name: string;
    middle_name: string | null;
    last_name: string | null;
    full_name: string;
    gender: 'male' | 'female' | 'other';
    date_of_birth: string | null;
    blood_group: string | null;
    religion: string | null;
    nationality: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    photo: string | null;
    photo_url: string | null;
    joining_date: string | null;
    salary_type: 'fixed' | 'hourly';
    salary: string | null;
    status: 'active' | 'resigned' | 'terminated' | 'on_leave';
    notes: string | null;
    created_at: string;
    department?: Department;
    designation?: Designation;
    documents?: StaffDocument[];
    /** Login role (school-admin, teacher ...), or null when the person has no login */
    role?: string | null;
}

export type PaginatedResponse<T> = {
    data: T[];
    meta: {
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
    };
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
};

// ───────────── School years, terms, score setups and grade scales ─────────────

export interface Term {
    id: number;
    name: string;
    sequence: number;
    start_date: string | null;
    end_date: string | null;
    is_current: boolean;
}

export interface AcademicYearWithTerms {
    id: number;
    name: string;
    start_date: string | null;
    end_date: string | null;
    is_current: boolean;
    terms: Term[];
}

/** A term as offered in a dropdown, e.g. "2026/2027 · First Term" */
export interface TermOption {
    id: number;
    label: string;
    is_current: boolean;
}

/** One score part, e.g. CA1 worth 20 marks */
export type AssessmentComponent = {
    id?: number;
    name: string;
    short_name: string;
    max_score: number;
};

export interface AssessmentScheme {
    id: number;
    name: string;
    is_default: boolean;
    components: AssessmentComponent[];
}

/** One grade in a grade scale, e.g. A1 from 75 to 100 */
export type GradeBand = {
    id?: number;
    grade: string;
    min_marks: number;
    max_marks: number;
    remarks: string | null;
    gpa: number;
};

export interface GradingScheme {
    id: number;
    name: string;
    is_default: boolean;
    bands: GradeBand[];
}

export interface AssessmentPresets {
    assessment: { key: string; name: string; components: AssessmentComponent[] }[];
    grading: { key: string; name: string; bands: GradeBand[] }[];
}

// ───────────── Term results ─────────────

export type ResultStatus = 'draft' | 'submitted' | 'approved' | 'published' | 'locked';
export type ResultAction = 'submit' | 'approve' | 'return' | 'publish' | 'unpublish' | 'lock' | 'unlock';

export interface BehaviourTrait {
    id: number;
    name: string;
    domain: 'affective' | 'psychomotor';
}

/** A published term result as parents and students see it */
export interface TermReport {
    id: number;
    term: string;
    class: string | null;
    average: number;
    total_score: number;
    position: number | null;
    class_size: number;
    class_average: number | null;
    subjects: { subject: string | null; total: number; grade: string | null; remarks: string | null; position: number | null; average: number | null }[];
    ratings: { name: string | null; domain: string | null; rating: number; label: string | null }[];
}

// ───────────── Invoices, ledger and scholarships ─────────────

export type InvoiceStatus = 'unpaid' | 'partial' | 'paid' | 'void';
export type LedgerType = 'charge' | 'fine' | 'payment' | 'discount' | 'reversal' | 'credit' | 'refund';
export type PaymentMethod = 'cash' | 'bank_transfer' | 'pos' | 'card' | 'online' | 'ussd';

export interface InvoiceRow {
    id: number;
    invoice_no: string;
    student: { id: number; name: string; admission_no: string; class: string | null } | null;
    fee: string;
    period: string;
    amount: number;
    balance: number;
    status: InvoiceStatus;
    due_date: string | null;
    instalments: InstalmentSummary | null;
    parent_phone?: string | null;
}

export interface InvoiceDetail extends InvoiceRow {
    void_reason: string | null;
    guardian: { name: string; phone: string | null } | null;
    net_paid: number;
    plan_name: string | null;
    term_dates: { start: string | null; end: string | null } | null;
}

/** Paying a fee in dated parts */
export type InstalmentState = 'paid' | 'overdue' | 'due' | 'upcoming' | 'cancelled';
export interface InstalmentPart { label: string; percent: number; due_date: string; amount: number; paid: number; left: number; state: InstalmentState }
export interface InstalmentSummary {
    parts: InstalmentPart[];
    due_now: number;
    overdue: number;
    next: { label: string; due_date: string; left: number } | null;
}
export interface PlanPart { label: string; percent: number | string; due_date?: string }
export interface PaymentPlanOption { id: number; name: string; parts: PlanPart[] }

/** One line of an invoice's record. Positive adds to what is owed; negative takes it away. */
export interface LedgerLine {
    id: number;
    type: LedgerType;
    amount: number;
    method: PaymentMethod | null;
    reference: string | null;
    entry_date: string | null;
    note: string | null;
    recorded_by: string | null;
    reverses_id: number | null;
    reversed: boolean;
}

export interface Scholarship {
    id: number;
    name: string;
    type: 'percent' | 'fixed';
    value: number;
    fee_category_id: number | null;
    fee_category: string | null;
    description: string | null;
    is_active: boolean;
    holders: number;
}

export interface ScholarshipAward {
    id: number;
    student: { name: string; admission_no: string; class: string | null } | null;
    scholarship: string | null;
    approved_by: string | null;
    approved_at: string | null;
    note: string | null;
    active: boolean;
}

// ───────────── Admissions ─────────────

export type InquiryStatus = 'new' | 'follow_up' | 'accepted' | 'admitted' | 'dropped';
export type AssessmentOutcome = 'pending' | 'passed' | 'failed' | 'absent';

/** An entrance exam or interview for one applicant */
export interface AdmissionAssessment {
    id: number;
    type: 'exam' | 'interview';
    scheduled_at: string | null;
    venue: string | null;
    score: number | null;
    max_score: number | null;
    outcome: AssessmentOutcome;
    remarks: string | null;
    recorded_by: string | null;
}

// ───────────── Year-end promotion ─────────────

export type PromotionOutcome = 'promoted' | 'repeated' | 'graduated';

/** A student waiting to be moved at the end of the year */
export interface PromotionCandidate {
    id: number;
    name: string;
    admission_no: string | null;
    section_id: number | null;
    section: string | null;
    year_average: number | null;
    terms_counted: number;
    suggested: PromotionOutcome;
}

/** One "move this class up" action, shown in the history list */
export interface PromotionBatchRow {
    id: number;
    year: string | null;
    from: string | null;
    to: string | null;
    promoted: number;
    repeated: number;
    graduated: number;
    by: string | null;
    at: string | null;
    undone: { by: string | null; at: string } | null;
}

/** One line of a student's class history */
export interface ClassHistoryLine {
    id: number;
    year: string | null;
    outcome: PromotionOutcome;
    from: string | null;
    to: string | null;
    to_section: string | null;
    year_average: number | null;
    reason: string | null;
    by: string | null;
    at: string | null;
}

// ───────────── Report cards ─────────────

/** A student on a class's report-card page, with the two comments */
export interface ReportCardStudent {
    id: number;
    name: string;
    admission_no: string | null;
    average: number;
    position: number | null;
    class_size: number;
    first_name: string;
    comment_name: string;
    gender: string | null;
    /** signer id → comment */
    remarks: Record<string, string>;
}

/** One person who comments on and/or signs report cards */
export interface ReportCardSignerRow {
    id: number | null;
    label: string;
    name: string | null;
    has_comment: boolean;
    show_signature: boolean;
    writer_permission: string;
    has_signature: boolean;
}

/** A report card design: layout, colours, titles, on/off parts and signers */
export interface ReportCardDesignRow {
    comment_name_field: 'first_name' | 'middle_name' | 'full_name';
    id: number;
    name: string;
    is_default: boolean;
    template: 'classic' | 'modern' | 'compact' | 'banner' | 'elegant' | 'studio' | 'tiles';
    primary_color: string;
    accent_color: string;
    font_size: 'small' | 'normal' | 'large';
    paper: 'a4' | 'letter';
    term_title: string;
    session_title: string;
    footer_note: string | null;
    options: Record<string, boolean>;
    has_stamp: boolean;
    signers: ReportCardSignerRow[];
}

/** A saved report card comment, used for students whose average is in its range */
export interface CommentBankEntry {
    id: number;
    writer_permission: string;
    min_average: number;
    max_average: number;
    comment: string;
}

/** A testimonial or transfer certificate in a list */
export interface CertificateRow {
    id: number;
    type: 'testimonial' | 'transfer';
    title: string;
    serial: string;
    issued_on: string | null;
    student: string;
    student_id: number;
    admission_no: string | null;
    issued_by: string | null;
    revoked: boolean;
    revoke_reason: string | null;
    verify_code: string;
}

/** One SMS or email blast in the sent-messages log */
export interface MessageBatchRow {
    id: number;
    channel: 'sms' | 'email';
    audience: string;
    subject: string | null;
    preview: string;
    sent_by: string | null;
    created_at: string | null;
    counts: Record<'queued' | 'sent' | 'failed' | 'not_sent', number>;
    total: number;
}

/** One person in a blast and whether their message went */
export interface MessageDeliveryRow {
    id: number;
    recipient_type: 'parent' | 'student' | 'staff';
    recipient_name: string;
    to: string | null;
    status: 'queued' | 'sent' | 'failed' | 'not_sent';
    error: string | null;
    attempts: number;
    sent_at: string | null;
}

/* ---------- Computer-based tests ---------- */
export type CbtDifficulty = 'easy' | 'medium' | 'hard';

export interface CbtBankRow {
    id: number;
    name: string;
    description: string | null;
    subject_id: number | null;
    subject: string | null;
    questions: number;
    /** How many of the questions are theory (typed answers) */
    theory: number;
    levels: Record<CbtDifficulty, number>;
}

export type CbtQuestionType = 'objective' | 'theory';

export interface CbtQuestionRow {
    id: number;
    type: CbtQuestionType;
    text: string;
    /** Empty for theory questions */
    options: string[];
    correct_option: number | null;
    /** Theory only: what a full answer should contain, for the teacher who marks it */
    marking_guide: string | null;
    topic: string | null;
    difficulty: CbtDifficulty;
    marks: number;
    explanation: string | null;
    image: string | null;
}

export interface CbtTestRow {
    id: number;
    title: string;
    audience: 'students' | 'applicants';
    status: 'draft' | 'published' | 'closed';
    class: string | null;
    subject: string | null;
    term: string | null;
    duration_minutes: number;
    questions: number;
    opens_at: string;
    closes_at: string | null;
    pass_mark: number | null;
    has_code: boolean;
    show_score: boolean;
    max_page_leaves: number | null;
    allow_calculator: boolean;
}

export type CbtAttemptStatus = 'not_started' | 'in_progress' | 'submitted' | 'timed_out';

export interface CbtResultRow {
    /** "s12" for a student, "c5" for an entrance-exam applicant */
    key: string;
    candidate_id: number | null;
    inquiry_id?: number;
    class_interested?: string | null;
    /** Entrance exams: pending, passed, failed or absent, as on the admission record */
    outcome: 'pending' | 'passed' | 'failed' | 'absent' | null;
    name: string;
    admission_no: string | null;
    status: CbtAttemptStatus;
    score: number | null;
    max_score: number | null;
    percent: number | null;
    answered: number;
    questions: number;
    /** Handed in, but theory answers still to be marked (percent is null until then) */
    needs_marking: boolean;
    minutes: number | null;
    attempt_id?: number | null;
    page_leaves?: number;
}

export interface CbtPaperQuestion {
    id: number;
    section: number;
    text: string;
    image: string | null;
    type: CbtQuestionType;
    /** Empty for theory questions */
    options: { value: number; text: string }[];
}

// ── Lesson notes and schemes of work ──
export interface NoteSection { key: string; label: string; hint?: string }
export interface SchemeWeek { week: number; topic: string; details: string; taught?: boolean }
export interface DetectedNames { class_id: number | null; subject_id: number | null; term_id: number | null; title: string | null; class: string | null; subject: string | null }
export interface LessonNoteFormat { id: number; name: string; sections: NoteSection[]; is_default: boolean; notes?: number }
export interface LessonNoteRow {
    id: number;
    title: string;
    class: string | null;
    subject: string | null;
    term: string | null;
    week: number | null;
    week_start: string | null;
    teacher: string | null;
    status: 'draft' | 'submitted' | 'approved' | 'rejected';
    ai_drafted: boolean;
}
export interface SchemeRow { id: number; title: string; class: string | null; subject: string | null; term: string | null; weeks: number; taught: number; notes: number; has_file: boolean }
/** A subject in a picker, with the classes that offer it */
export interface SubjectChoice { id: number; name: string; class_ids: number[] }

export interface LessonChoices {
    classes: { id: number; name: string }[];
    subjects: SubjectChoice[];
    terms: { id: number; name: string; is_current: boolean }[];
}
export interface AiStyleChoice { key: string; label: string; hint: string }
export interface AiAvailability { shown: boolean; reason: string | null; styles?: AiStyleChoice[]; default_style?: string }

/** A printed exam paper in the list */
export interface ExamPaperRow {
    id: number;
    title: string;
    class: string | null;
    subject: string | null;
    term: string | null;
    questions: number;
    marks: number;
    by: string | null;
    updated: string | null;
}

export interface ExamPaperSection {
    title: string;
    instructions: string | null;
    /** Question ids, in the order they print */
    questions: number[];
}

export interface ExamPaperData {
    scope: string[];
    title: string;
    class_id: number | null;
    subject_id: number | null;
    term_id: number | null;
    duration_minutes: number | null;
    instructions: string;
    show_marks: boolean;
    sections: ExamPaperSection[];
}
