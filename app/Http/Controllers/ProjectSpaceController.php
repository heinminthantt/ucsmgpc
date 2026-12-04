<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Project Space (docs/PROJECT_SPACE.md): one persistent workspace per
 * project. This controller serves the space page shell, the aggregated
 * space payload (sections, journey, checklist, permissions) and file
 * uploads that happen inside the space at any time. Stage submissions and
 * reviews stay in SubmissionController; logbook and comments keep their
 * own controllers and are aggregated here.
 */
class ProjectSpaceController extends Controller
{
    /** Inertia page shell for the space. */
    public function page(Project $project): Response
    {
        if (! $project->canAccessWorkspace(Auth::user())) {
            abort(404);
        }

        return Inertia::render('projects/space', [
            'project' => ['id' => $project->id, 'title' => $project->title],
        ]);
    }

    /** GET /api/projects/{project}/space — the whole space in one payload. */
    public function show(Project $project, SubmissionController $submissions): JsonResponse
    {
        $viewer = Auth::user();
        if (! $project->canAccessWorkspace($viewer)) {
            abort(404);
        }

        $project->load([
            'user:id,name,roll_number',
            'supervisor:id,name',
            'department:id,name',
            'course:id,name,code',
            'cycle:id,academic_year,semester',
            'team.leader:id,name,roll_number',
            'team.memberships.user:id,name,roll_number',
            'tags:id,name',
        ]);

        $canEdit = $viewer->can('update', $project);
        $isLeader = $project->user_id === $viewer->id
            || ($project->team && (int) $project->team->leader_id === (int) $viewer->id)
            || $viewer->isAdmin();
        $isSupervisor = $project->supervisor_id === $viewer->id;
        $canReview = $isSupervisor || $viewer->isAdmin()
            || ($viewer->isDepartmentAdmin() && (int) $viewer->department_id === (int) $project->department_id);

        $latestProposal = $project->submissions()->where('stage', 'proposal')->orderByDesc('id')->first();
        $latestFinal = $project->submissions()->where('stage', 'final')->orderByDesc('id')->first();

        // Full submission history for every stage: the Proposal tab shows
        // the proposal entries, the Final tab everything else, and the
        // supervisor review box picks the awaiting submission out of this
        // list. Shape matches the Submission type in space.tsx.
        $allSubmissions = $project->submissions()
            ->with(['submitter:id,name', 'reviews.reviewer:id,name'])
            ->orderBy('id')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'stage' => $s->stage,
                'version' => $s->version,
                'status' => $s->status,
                'submittedByName' => $s->submitter?->name,
                'submittedAt' => $s->submitted_at?->toISOString(),
                'reviews' => $s->reviews->sortBy('id')->map(fn ($r) => [
                    'id' => $r->id,
                    'reviewerName' => $r->reviewer?->name,
                    'decision' => $r->decision,
                    'comment' => $r->comment,
                    'createdAt' => $r->created_at?->toISOString(),
                ])->values(),
            ])->values();

        return response()->json([
            'project' => [
                'id' => $project->id,
                'title' => $project->title,
                'status' => $project->status,
                'description' => $project->description,
                'objectives' => $project->objectives,
                'benefits' => $project->benefits,
                // The space edits the body as plain text (a textarea), but
                // legacy rows store rich-text HTML; strip the tags for the
                // editor so it never shows raw <p> markup. The public
                // catalog keeps rendering the stored body as before.
                'body' => $project->body ? html_entity_decode(strip_tags($project->body), ENT_QUOTES, 'UTF-8') : $project->body,
                'github_link' => $project->github_link,
                'demo_video_url' => $project->demo_video_url,
                'cover_image_url' => $project->cover_image_url,
                'supervisor_id' => $project->supervisor_id,
                'supervisorName' => $project->supervisor?->name,
                'user_id' => $project->user_id,
                'team_id' => $project->team_id,
                'cycle_id' => $project->cycle_id,
                'department_id' => $project->department_id,
                'course_id' => $project->course_id,
                'published_at' => $project->published_at?->toISOString(),
                'tags' => $project->tags->pluck('name')->values(),
            ],
            'team' => $project->team ? [
                'id' => $project->team->id,
                'name' => $project->team->name ?? null,
                'members' => $project->team->memberships
                    ->where('invite_status', 'confirmed')
                    ->map(fn ($m) => [
                        'id' => $m->user?->id,
                        'name' => $m->user?->name,
                        'roll_number' => $m->user?->roll_number,
                    ])->values(),
            ] : null,
            'journey' => $this->journey($project),
            'sections' => [
                'proposal' => [
                    'status' => $this->proposalStatus($project, $latestProposal),
                    'latest' => $latestProposal ? [
                        'id' => $latestProposal->id,
                        'version' => $latestProposal->version,
                        'status' => $latestProposal->status,
                        'submitted_at' => $latestProposal->submitted_at?->toISOString(),
                    ] : null,
                ],
                'logbook' => $project->logbookEntries()
                    ->with('author:id,name')
                    ->orderBy('created_at')
                    ->get()
                    ->map(fn ($e) => [
                        'id' => $e->id,
                        'body' => $e->body,
                        'link' => $e->link,
                        'authorName' => $e->author?->name,
                        'created_at' => $e->created_at?->toISOString(),
                    ])->values(),
                'files' => $project->files()
                    ->orderByDesc('created_at')
                    ->get()
                    ->map(fn (ProjectFile $f) => $this->filePayload($f))->values(),
                'discussion' => $project->comments()
                    ->with('user:id,name')
                    ->orderBy('created_at')
                    ->get()
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'comment' => $c->comment,
                        'section' => $c->section ?? 'general',
                        'userName' => $c->user?->name,
                        'created_at' => $c->created_at?->toISOString(),
                    ])->values(),
                'activity' => AuditLog::query()
                    ->where('subject_type', $project->getMorphClass())
                    ->where('subject_id', $project->id)
                    ->with('actor:id,name')
                    ->orderByDesc('created_at')
                    ->limit(50)
                    ->get()
                    ->map(fn (AuditLog $a) => [
                        'id' => $a->id,
                        'action' => $a->action,
                        'actorName' => $a->actor?->name,
                        'details' => $a->meta_json,
                        'created_at' => $a->created_at?->toISOString(),
                    ])->values(),
            ],
            'submissions' => $allSubmissions,
            'finalChecklist' => $this->finalChecklistPayload($project, $submissions),
            'permissions' => [
                'canEdit' => $canEdit,
                'canReview' => $canReview,
                'canSubmit' => $isLeader && ! $project->isPublished() && $project->status !== 'archived',
                'isSupervisor' => $isSupervisor,
            ],
            'awaitingReview' => [
                'proposal' => $project->status === 'proposal_submitted' && $latestProposal
                    ? ['submissionId' => $latestProposal->id, 'version' => $latestProposal->version] : null,
                'final' => $project->status === 'final_submitted' && $latestFinal
                    ? ['submissionId' => $latestFinal->id, 'version' => $latestFinal->version] : null,
            ],
        ]);
    }

    /** POST /api/projects/{project}/files — upload into the space at any time. */
    public function uploadFile(Request $request, Project $project): JsonResponse
    {
        if (! Auth::user()->can('update', $project)) {
            abort(403, 'You cannot add files to this project space.');
        }

        $validated = $request->validate([
            'file' => 'required|file|max:102400',
            'kind' => 'sometimes|in:'.implode(',', ProjectFile::KINDS),
        ]);

        $uploaded = $request->file('file');
        $path = $uploaded->store('project-files', 'public');
        if ($path === false) {
            return response()->json(['message' => 'The file could not be stored.'], 500);
        }

        $file = ProjectFile::create([
            'project_id' => $project->id,
            'file_path' => Storage::url($path),
            'original_name' => $uploaded->getClientOriginalName(),
            'kind' => $validated['kind'] ?? 'other',
            'size_bytes' => $uploaded->getSize(),
            'mime_type' => $uploaded->getMimeType(),
        ]);

        return response()->json($this->filePayload($file), 201);
    }

    /** DELETE /api/projects/{project}/files/{file} */
    public function deleteFile(Project $project, ProjectFile $file): JsonResponse
    {
        if ($file->project_id !== $project->id) {
            abort(404);
        }
        if (! Auth::user()->can('update', $project)) {
            abort(403, 'You cannot remove files from this project space.');
        }

        // file_path is a public URL (/storage/...); map it back to the disk path.
        $diskPath = preg_replace('#^/storage/#', '', (string) parse_url($file->file_path, PHP_URL_PATH));
        if ($diskPath && ! str_starts_with((string) $file->file_path, 'http')) {
            Storage::disk('public')->delete($diskPath);
        }
        $file->delete();

        return response()->json(['message' => 'File deleted']);
    }

    /** @return array<int, array{key: string, label: string, state: string}> */
    private function journey(Project $project): array
    {
        $stageIndex = match ($project->status) {
            'draft', 'proposal_submitted', 'proposal_changes_requested', 'proposal_declined' => 0,
            'in_progress', 'mid_review_submitted' => 1,
            'final_submitted', 'revision_required' => 2,
            'approved_published', 'archived' => 3,
            default => 0,
        };

        $steps = [
            ['key' => 'proposal', 'label' => 'Proposal'],
            ['key' => 'in_progress', 'label' => 'In progress'],
            ['key' => 'final_review', 'label' => 'Final review'],
            ['key' => 'published', 'label' => 'Published'],
        ];

        return collect($steps)->map(fn ($step, $i) => [
            ...$step,
            'state' => $i < $stageIndex ? 'done' : ($i === $stageIndex ? 'current' : 'todo'),
        ])->all();
    }

    private function proposalStatus(Project $project, $latestProposal): string
    {
        return match ($project->status) {
            'draft' => 'not_submitted',
            'proposal_submitted' => 'submitted',
            'proposal_changes_requested' => 'changes_requested',
            'proposal_declined' => 'declined',
            default => 'approved',
        };
    }

    /**
     * Checklist in the contract shape: fixed items with done flags, derived
     * from the same rules SubmissionController enforces on final submit.
     *
     * @return array<int, array{key: string, label: string, done: bool}>
     */
    private function finalChecklistPayload(Project $project, SubmissionController $submissions): array
    {
        $missing = $submissions->finalChecklist($project);
        $missingText = implode(' | ', $missing);

        return [
            [
                'key' => 'proposal_approved',
                'label' => 'Proposal approved',
                'done' => ! in_array($project->status, ['draft', 'proposal_submitted', 'proposal_changes_requested', 'proposal_declined'], true),
            ],
            [
                'key' => 'abstract',
                'label' => 'Abstract / description written',
                'done' => ! str_contains($missingText, 'abstract'),
            ],
            [
                'key' => 'report',
                'label' => 'Report PDF uploaded (or report body written)',
                'done' => ! str_contains($missingText, 'final report'),
            ],
            [
                'key' => 'source',
                'label' => 'Source code linked (GitHub) or uploaded (source ZIP)',
                'done' => ! str_contains($missingText, 'source code'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function filePayload(ProjectFile $f): array
    {
        return [
            'id' => $f->id,
            'name' => $f->original_name,
            'kind' => $f->kind,
            'url' => $f->file_path,
            'size_bytes' => $f->size_bytes,
            'created_at' => $f->created_at?->toISOString(),
        ];
    }
}
