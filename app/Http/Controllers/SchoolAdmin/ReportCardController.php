<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Http\Controllers\Controller;
use App\Models\ReportCardCommentBank;
use App\Models\ReportCardDesign;
use App\Models\ReportCardRemark;
use App\Models\ReportCardSigner;
use App\Models\ResultSheet;
use App\Models\TermResultSummary;
use App\Services\AiCommentWriter;
use App\Services\AiService;
use App\Services\ReportCardCommentService;
use App\Services\ReportCardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Report cards for one class and term: the comments page (one column per signer the class's
 * design has: Class Teacher, Head Teacher ...), and the term and full-year PDFs (one student,
 * or the whole class in one file). Cards for results that are not published yet say "Preview".
 */
class ReportCardController extends Controller
{
    public function __construct(private ReportCardService $cards) {}

    public function index(Request $request, ResultSheet $sheet): InertiaResponse
    {
        $sheet->load(['term.academicYear:id,name', 'schoolClass:id,name']);
        $user = $request->user();
        $design = ReportCardDesign::forClass($sheet->school_id, $sheet->class_id)->load('signers');
        $signers = $design->signers->where('has_comment', true)->values();
        $remarks = ReportCardRemark::where('result_sheet_id', $sheet->id)->get()->groupBy('student_id');

        return Inertia::render('SchoolAdmin/Results/ReportCards', [
            'sheet' => [
                'id' => $sheet->id,
                'term_id' => $sheet->term_id,
                'status' => $sheet->status,
                'term' => trim(($sheet->term?->academicYear?->name ?? '').' · '.$sheet->term?->name, ' ·'),
                'class_name' => $sheet->schoolClass?->name,
            ],
            'design' => ['id' => $design->id, 'name' => $design->name],
            'signers' => $signers->map(fn (ReportCardSigner $s) => [
                'id' => $s->id,
                'label' => $s->label,
                'writer_permission' => $s->writer_permission,
                'can_write' => $sheet->status !== 'locked' && $s->canWrite($user),
            ]),
            'students' => TermResultSummary::where('result_sheet_id', $sheet->id)->with('student:id,first_name,middle_name,last_name,admission_no,gender')->get()
                ->filter(fn ($s) => $s->student)
                ->sortBy(fn ($s) => $s->student->full_name)
                ->map(fn (TermResultSummary $s) => [
                    'id' => $s->student_id,
                    'name' => $s->student->full_name,
                    'admission_no' => $s->student->admission_no,
                    'first_name' => $s->student->first_name,
                    'comment_name' => $design->commentName($s->student),
                    'gender' => $s->student->gender,
                    'average' => $s->average,
                    'position' => $s->position,
                    'class_size' => $s->class_size,
                    'remarks' => (object) ($remarks[$s->student_id] ?? collect())->pluck('comment', 'report_card_signer_id')->all(),
                ])->values(),
            'canDesign' => $user->can('settings.edit'),
            // Whether the AI can draft comments here, and why not; hidden altogether while the platform has no AI
            'ai' => [
                'shown' => app(AiService::class)->schoolState($sheet->school_id)['platform_ready'],
                'reason' => app(AiService::class)->unavailable($sheet->school_id, 'result_comments'),
            ],
            // Saved comments for the boxes this person may write, to pick from per student
            'bank' => ReportCardCommentBank::whereIn('writer_permission', $signers->filter(fn ($s) => $s->canWrite($user))->pluck('writer_permission')->unique())
                ->orderByDesc('min_average')->orderBy('id')->get(['id', 'writer_permission', 'min_average', 'max_average', 'comment']),
        ]);
    }

    /** Fill one signer's comments for the whole class from the comment bank (or one same comment) */
    public function fillComments(Request $request, ResultSheet $sheet, ReportCardCommentService $comments): RedirectResponse
    {
        if ($sheet->status === 'locked') {
            throw ValidationException::withMessages(['comments' => 'These results are locked, so comments can no longer be changed.']);
        }

        $data = $request->validate([
            'signer_id' => 'required|integer',
            'overwrite' => 'boolean',
            'text' => 'nullable|string|max:600',
        ]);

        $design = ReportCardDesign::forClass($sheet->school_id, $sheet->class_id);
        $signer = ReportCardSigner::where('report_card_design_id', $design->id)->findOrFail($data['signer_id']);
        abort_unless($signer->canWrite($request->user()), 403);

        $text = trim((string) ($data['text'] ?? ''));
        $written = $comments->fill($sheet, $signer, $request->user(), $request->boolean('overwrite'), $text !== '' ? $text : null);

        return $written
            ? back()->with('success', "{$written} {$signer->label} ".str('comment')->plural($written).' filled in. Check them and change any you want.')
            : back()->with('info', 'No comments were filled in. Every student may already have one, or no saved comment fits their averages. Add comments on the Comment Bank page.');
    }

    /**
     * Comments drafted by the AI for one signer: for the students whose box is empty, or for everyone.
     * Nothing is saved: the drafts go into the boxes and the teacher saves them after reading.
     */
    public function aiComments(Request $request, ResultSheet $sheet, AiCommentWriter $writer): JsonResponse
    {
        if ($sheet->status === 'locked') {
            throw ValidationException::withMessages(['ai' => 'These results are locked, so comments can no longer be changed.']);
        }
        $data = $request->validate([
            'signer_id' => 'required|integer',
            'student_ids' => 'required|array|min:1|max:200',
            'student_ids.*' => 'integer',
        ]);
        $design = ReportCardDesign::forClass($sheet->school_id, $sheet->class_id);
        $signer = ReportCardSigner::where('report_card_design_id', $design->id)->findOrFail($data['signer_id']);
        abort_unless($signer->canWrite($request->user()), 403);

        return response()->json(['comments' => (object) $writer->draft($sheet, $signer, $data['student_ids'], $request->user(), $design)]);
    }

    /** One signer's comments for the class. Who may write is set on the signer (teachers or heads). */
    public function saveComments(Request $request, ResultSheet $sheet): RedirectResponse
    {
        if ($sheet->status === 'locked') {
            throw ValidationException::withMessages(['comments' => 'These results are locked, so comments can no longer be changed.']);
        }

        $data = $request->validate([
            'signer_id' => 'required|integer',
            'comments' => 'present|array|max:500',
            'comments.*.student_id' => 'required|integer',
            'comments.*.comment' => 'nullable|string|max:600',
        ]);

        $design = ReportCardDesign::forClass($sheet->school_id, $sheet->class_id);
        $signer = ReportCardSigner::where('report_card_design_id', $design->id)->findOrFail($data['signer_id']);
        abort_unless($signer->canWrite($request->user()), 403);

        $onSheet = TermResultSummary::where('result_sheet_id', $sheet->id)->pluck('student_id')->flip();
        $existing = ReportCardRemark::where('result_sheet_id', $sheet->id)->where('report_card_signer_id', $signer->id)->get()->keyBy('student_id');

        foreach ($data['comments'] as $row) {
            if (! $onSheet->has($row['student_id'])) {
                continue;
            }
            $text = trim((string) ($row['comment'] ?? ''));
            $current = $existing[$row['student_id']] ?? null;

            if ($text === '') {
                $current?->delete();
            } elseif (! $current || $current->comment !== $text) {
                ReportCardRemark::updateOrCreate(
                    ['result_sheet_id' => $sheet->id, 'student_id' => $row['student_id'], 'report_card_signer_id' => $signer->id],
                    ['school_id' => $sheet->school_id, 'comment' => $text, 'written_by' => $request->user()->id],
                );
            }
        }

        return back()->with('success', "{$signer->label}'s comments saved.");
    }

    /** Term report card PDF: ?student=ID for one student, else the whole class */
    public function term(Request $request, ResultSheet $sheet): Response
    {
        $student = $request->integer('student') ?: null;
        $cards = $this->cards->termCards($sheet, $student ? [$student] : null);
        abort_if(! $cards, 404, 'There are no results to print for this class and term yet.');

        $sheet->loadMissing(['term', 'schoolClass']);
        $name = $student ? $cards[0]['student']['name'] : $sheet->schoolClass?->name;

        return self::pdfResponse('report-cards.term', $cards, "Report card {$name} {$sheet->term?->name}");
    }

    /** Full-year report card PDF for the sheet's class and school year */
    public function session(Request $request, ResultSheet $sheet): Response
    {
        $sheet->loadMissing(['term.academicYear', 'schoolClass']);
        abort_if(! $sheet->term?->academicYear, 404);

        $student = $request->integer('student') ?: null;
        $cards = $this->cards->sessionCards($sheet->term->academicYear, $sheet->class_id, $student ? [$student] : null);
        abort_if(! $cards, 404, 'There are no results to print for this class and year yet.');
        $name = $student ? $cards[0]['student']['name'] : $sheet->schoolClass?->name;

        return self::pdfResponse('report-cards.session', $cards, "Full year report {$name} {$sheet->term->academicYear->name}");
    }

    /** The PDF itself, on the paper size the design asks for */
    public static function pdfBytes(string $view, array $cards): string
    {
        return Pdf::loadView($view, ['cards' => $cards])
            ->setPaper($cards[0]['design']['paper'] ?? 'a4', 'portrait')
            ->output();
    }

    /**
     * Normally the PDF. With ?view=html it is the same card shown as a web page instead, because
     * phone browsers (Chrome on Android) download a PDF instead of showing it.
     */
    public static function pdfResponse(string $view, array $cards, string $title): Response
    {
        if (request()->query('view') === 'html') {
            return self::htmlResponse($view, $cards, $title);
        }

        return response(self::pdfBytes($view, $cards), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($title).'.pdf"',
        ]);
    }

    /** The card as a page that fits the screen, with Download PDF and Print buttons on top */
    public static function htmlResponse(string $view, array $cards, string $title, bool $download = true): Response
    {
        return self::screenPage(view($view, ['cards' => $cards])->render(), $title, $download, 794);
    }

    /** A plain page telling someone why a preview could not be made (shown in the preview tab) */
    public static function problemPage(string $message): Response
    {
        $text = e($message);

        return response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Preview</title>'
            .'<body style="font:16px system-ui,sans-serif;padding:24px;color:#334155;max-width:36rem;margin:auto"><h2 style="color:#b91c1c">The preview could not be made</h2><p>'.$text.'</p>'
            .'</body>', 422, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Puts an already built page into a screen wrapper: a top bar (Print, zoom, Download PDF) and a sheet
     * that is scaled to fit the screen. $download is false for previews of unsaved choices (no PDF exists yet).
     */
    public static function screenPage(string $html, string $title, bool $download = true, int $width = 794): Response
    {
        $pdfUrl = e(request()->fullUrlWithoutQuery('view'));
        $pageTitle = e($title);

        $head = '<meta name="viewport" content="width=device-width, initial-scale=1"><title>'.$pageTitle.'</title>'
            .'<style>'
            .'*{-webkit-print-color-adjust:exact;print-color-adjust:exact}html{background:#e5e7eb}body{margin:0;padding:0 0 24px}'
            .'.vbar{position:sticky;top:0;z-index:5;display:flex;gap:8px;align-items:center;justify-content:space-between;padding:10px 12px;background:#1e293b;color:#fff;font:600 14px system-ui,sans-serif}'
            .'.vbar a,.vbar button{font:600 13px system-ui,sans-serif;color:#fff;background:#4f46e5;border:0;border-radius:8px;padding:9px 14px;text-decoration:none;cursor:pointer}'
            .'.vbar button{background:#475569}'
            .'.vbar>span:first-child{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.vbar>span:last-child{flex-shrink:0}'
            .'@media(max-width:480px){.vbar{padding:8px}.vbar a,.vbar button{padding:9px 10px}}'
            .'#sheet{width:'.$width.'px;margin:12px auto;transform-origin:top left}'
            .'#sheet .card{background:#fff;padding:30px;margin-bottom:16px;box-shadow:0 1px 4px rgba(0,0,0,.18);page-break-after:auto!important}'
            .'@media print{html{background:#fff}.vbar{display:none}#sheet{width:auto;margin:0;zoom:1!important}#sheet .card{box-shadow:none;padding:0;margin:0;page-break-after:always!important}#sheet .card:last-child{page-break-after:auto!important}}'
            .'</style>';

        $bar = '<div class="vbar"><span>'.$pageTitle.'</span><span style="display:flex;gap:8px"><button type="button" onclick="zoomBy(-0.15)" aria-label="Smaller">&minus;</button><button type="button" onclick="zoomBy(0.15)" aria-label="Bigger">+</button><button type="button" onclick="window.print()">Print</button>'.($download ? '<a href="'.$pdfUrl.'">Download PDF</a>' : '').'</span></div><div id="sheet">';

        $script = '</div><script>var W='.$width.',z=null,s=document.getElementById("sheet");function fit(){return Math.min(1,(document.documentElement.clientWidth-16)/W)}function zoomBy(d){z=Math.max(fit(),Math.min(2,(z||fit())+d));s.style.zoom=z}function apply(){s.style.zoom=z===null?fit():Math.max(fit(),z)}apply();addEventListener("resize",apply)</script>';

        $html = str_replace('<head>', '<head>'.$head, $html);
        $html = preg_replace('/<body[^>]*>/', '$0'.$bar, $html, 1);
        $html = str_replace('</body>', $script.'</body>', $html);

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
