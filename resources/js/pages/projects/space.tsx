import { Head, usePage } from '@inertiajs/react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Circle, Clock, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useSupervisors } from '@/hooks/useCatalog';
import api from '@/lib/api';
import { cn } from '@/lib/utils';

type JourneyStep = { key: string; label: string; state: 'done' | 'current' | 'todo' };

type SubmissionReview = {
    id: number;
    reviewerName?: string;
    decision: string;
    comment?: string | null;
    createdAt?: string;
};

type Submission = {
    id: number;
    stage: string;
    version: number;
    status: string;
    submittedByName?: string;
    submittedAt?: string;
    reviews?: SubmissionReview[];
};

type SpaceProject = {
    id: number;
    title: string;
    status: string;
    description?: string | null;
    objectives?: string | null;
    benefits?: string | null;
    body?: string | null;
    github_link?: string | null;
    demo_video_url?: string | null;
    cover_image_url?: string | null;
    supervisor_id?: number | null;
    supervisorName?: string | null;
    user_id: number;
    team_id?: number | null;
    cycle_id?: number | null;
    department_id?: number | null;
    course_id?: number | null;
    published_at?: string | null;
};

type SpaceData = {
    project: SpaceProject;
    team: { id: number; name?: string | null; members: { id: number; name: string; roll_number?: string | null }[] } | null;
    journey: JourneyStep[];
    sections: {
        proposal: { status: string; latest: Submission | null };
        logbook: { id: number; title?: string | null; body: string; entry_date?: string | null; authorName?: string; created_at?: string }[];
        files: { id: number; name: string; kind: string; url: string; size_bytes?: number | null; created_at?: string }[];
        discussion: { id: number; comment: string; section?: string | null; userName?: string; created_at?: string }[];
        activity: { id: number; action: string; actorName?: string; created_at?: string; details?: string | null }[];
    };
    finalChecklist: { key: string; label: string; done: boolean }[];
    submissions: Submission[];
    permissions: { canEdit: boolean; canReview: boolean; canSubmit: boolean; isSupervisor: boolean };
};

const STATUS_LABELS: Record<string, string> = {
    draft: 'Draft',
    proposal_submitted: 'Proposal submitted',
    proposal_changes_requested: 'Changes requested',
    proposal_declined: 'Proposal declined',
    in_progress: 'In progress',
    mid_review_submitted: 'Mid review submitted',
    final_submitted: 'Final submitted',
    revision_required: 'Revision required',
    approved_published: 'Published',
    archived: 'Archived',
};

const DISCUSSION_SECTIONS = ['overview', 'proposal', 'logbook', 'files', 'final', 'general'] as const;
const FILE_KINDS = ['report_pdf', 'source_zip', 'slides', 'image', 'other'] as const;

const textareaClass =
    'w-full resize-y rounded-lg border border-input bg-background px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-ring';

const sectionClass = 'space-y-4 rounded-xl border border-border bg-card p-5';

function fmtDate(value?: string | null) {
    return value ? new Date(value).toLocaleString() : '';
}

function fmtSize(bytes?: number | null) {
    if (bytes == null) {
        return '';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** Supervisor review box for the submission of one stage that is awaiting review. */
function ReviewBox({ submission, onReviewed }: { submission: Submission; onReviewed: () => void }) {
    const [comment, setComment] = useState('');
    const [busy, setBusy] = useState(false);

    const review = async (decision: 'accept' | 'request_changes' | 'decline') => {
        if (decision !== 'accept' && !comment.trim()) {
            toast.error('A comment is required for this decision.');

            return;
        }

        setBusy(true);

        try {
            await api.post(`/submissions/${submission.id}/review`, {
                decision,
                ...(comment.trim() ? { comment: comment.trim() } : {}),
            });
            toast.success(
                decision === 'accept' ? 'Submission accepted.' : decision === 'request_changes' ? 'Changes requested.' : 'Submission declined.',
            );
            setComment('');
            onReviewed();
        } catch (err: any) {
            toast.error(err?.response?.data?.message ?? 'Review failed');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="space-y-3 rounded-lg border border-border bg-muted/40 p-4">
            <p className="text-sm font-medium">
                Review {submission.stage.replace(/_/g, ' ')} · v{submission.version}
            </p>
            <p className="text-[13px] text-muted-foreground">
                {submission.submittedByName ? `Submitted by ${submission.submittedByName}` : ''}
                {submission.submittedAt ? ` · ${fmtDate(submission.submittedAt)}` : ''}
            </p>
            <textarea
                rows={3}
                className={textareaClass}
                placeholder="Comment (required for request changes and decline)"
                value={comment}
                onChange={(e) => setComment(e.target.value)}
            />
            <div className="flex flex-wrap gap-2">
                <Button size="sm" disabled={busy} onClick={() => review('accept')}>
                    Accept
                </Button>
                <Button size="sm" variant="outline" disabled={busy} onClick={() => review('request_changes')}>
                    Request changes
                </Button>
                <Button size="sm" variant="destructive" disabled={busy} onClick={() => review('decline')}>
                    Decline
                </Button>
            </div>
        </div>
    );
}

function SubmissionHistory({ submissions }: { submissions: Submission[] }) {
    if (submissions.length === 0) {
        return <p className="text-sm text-muted-foreground">No submissions yet.</p>;
    }

    return (
        <div className="space-y-3">
            {submissions.map((s) => (
                <div key={s.id} className="rounded-lg border border-border p-4">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="font-medium">
                            {s.stage.replace(/_/g, ' ')} · v{s.version}
                        </span>
                        <Badge variant="outline">{s.status.replace(/_/g, ' ')}</Badge>
                        <span className="text-muted-foreground">
                            {s.submittedByName} {s.submittedAt ? `· ${fmtDate(s.submittedAt)}` : ''}
                        </span>
                    </div>
                    {(s.reviews ?? []).map((r) => (
                        <div key={r.id} className="mt-3 rounded-lg bg-muted px-3 py-2 text-sm">
                            <span className="font-medium">{r.reviewerName ?? 'Reviewer'}</span> · {r.decision.replace(/_/g, ' ')}
                            {r.comment && <p className="mt-1 text-muted-foreground">{r.comment}</p>}
                        </div>
                    ))}
                </div>
            ))}
        </div>
    );
}

type TabKey = 'overview' | 'proposal' | 'logbook' | 'files' | 'discussion' | 'final' | 'activity';

export default function ProjectSpace({ project: projectProp }: { project?: { id: number } }) {
    const page = usePage();
    const queryClient = useQueryClient();

    const projectId =
        projectProp?.id ??
        (() => {
            const match = page.url.match(/\/projects\/(\d+)\/space/);

            return match ? parseInt(match[1]) : NaN;
        })();

    const { data, isLoading, isError } = useQuery<SpaceData>({
        queryKey: ['project-space', projectId],
        queryFn: () => api.get(`/projects/${projectId}/space`).then((r) => r.data),
        enabled: Number.isFinite(projectId),
    });

    const { data: supervisors } = useSupervisors();
    const [tab, setTab] = useState<TabKey>('overview');

    const refresh = () => queryClient.invalidateQueries({ queryKey: ['project-space', projectId] });

    const errMsg = (err: any, fallback: string) => err?.response?.data?.message ?? fallback;

    // ── Draft field editing (autosave on blur) ──
    const p = data?.project;
    const [draft, setDraft] = useState<Record<string, string>>({});
    const [draftProjectId, setDraftProjectId] = useState<number | null>(null);

    if (p && draftProjectId !== p.id) {
        setDraftProjectId(p.id);
        setDraft({
            title: p.title ?? '',
            description: p.description ?? '',
            objectives: p.objectives ?? '',
            benefits: p.benefits ?? '',
            body: p.body ?? '',
            github_link: p.github_link ?? '',
            demo_video_url: p.demo_video_url ?? '',
            supervisor_id: p.supervisor_id ? String(p.supervisor_id) : '',
        });
    }

    const saveField = async (field: string) => {
        if (!p || !data.permissions.canEdit) {
            return;
        }

        const original =
            field === 'supervisor_id'
                ? p.supervisor_id
                    ? String(p.supervisor_id)
                    : ''
                : ((p as unknown as Record<string, unknown>)[field] as string | null) ?? '';

        if (draft[field] === original) {
            return;
        }

        try {
            await api.put(`/projects/${p.id}/draft`, {
                [field]: field === 'supervisor_id' ? (draft[field] ? parseInt(draft[field]) : null) : draft[field] || null,
            });
            toast.success('Saved');
            refresh();
        } catch (err: any) {
            toast.error(errMsg(err, 'Could not save'));
        }
    };

    // ── Submissions ──
    const [submitting, setSubmitting] = useState<string | null>(null);
    const [midSummary, setMidSummary] = useState('');

    const submitStage = async (stage: 'proposal' | 'mid_review' | 'final') => {
        if (!p) {
            return;
        }

        if (stage === 'mid_review' && !midSummary.trim()) {
            toast.error('Write a short progress summary first.');

            return;
        }

        setSubmitting(stage);

        try {
            await api.post(`/projects/${p.id}/submit`, {
                stage,
                ...(stage === 'mid_review' ? { payload: { progress_summary: midSummary.trim() } } : {}),
            });
            toast.success(stage === 'proposal' ? 'Proposal submitted' : stage === 'mid_review' ? 'Mid-review submitted' : 'Final submission sent');
            setMidSummary('');
            refresh();
        } catch (err: any) {
            const missing = err?.response?.data?.missing;
            toast.error(missing?.length ? `${errMsg(err, 'Submission failed')} Missing: ${missing.join(', ')}` : errMsg(err, 'Submission failed'));
        } finally {
            setSubmitting(null);
        }
    };

    // ── Logbook ──
    const [logForm, setLogForm] = useState({ title: '', body: '', entry_date: '' });
    const [logBusy, setLogBusy] = useState(false);

    const addLogEntry = async () => {
        if (!p || !logForm.body.trim()) {
            return;
        }

        setLogBusy(true);

        try {
            await api.post(`/projects/${p.id}/logbook`, {
                body: logForm.body.trim(),
                ...(logForm.title.trim() ? { title: logForm.title.trim() } : {}),
                ...(logForm.entry_date ? { entry_date: logForm.entry_date } : {}),
            });
            setLogForm({ title: '', body: '', entry_date: '' });
            toast.success('Logbook entry added');
            refresh();
        } catch (err: any) {
            toast.error(errMsg(err, 'Could not add the logbook entry'));
        } finally {
            setLogBusy(false);
        }
    };

    // ── Files ──
    const [fileKind, setFileKind] = useState<string>('other');
    const [uploading, setUploading] = useState(false);

    const uploadFile = async (file: File) => {
        if (!p) {
            return;
        }

        setUploading(true);

        try {
            const fd = new FormData();
            fd.append('file', file);
            fd.append('kind', fileKind);
            await api.post(`/projects/${p.id}/files`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
            toast.success('File uploaded');
            refresh();
        } catch (err: any) {
            toast.error(errMsg(err, 'Upload failed'));
        } finally {
            setUploading(false);
        }
    };

    const deleteFile = async (fileId: number) => {
        if (!p) {
            return;
        }

        try {
            await api.delete(`/projects/${p.id}/files/${fileId}`);
            toast.success('File deleted');
            refresh();
        } catch (err: any) {
            toast.error(errMsg(err, 'Could not delete the file'));
        }
    };

    // ── Discussion ──
    const [commentText, setCommentText] = useState('');
    const [commentSection, setCommentSection] = useState<string>('general');
    const [sectionFilter, setSectionFilter] = useState<string>('all');
    const [commentBusy, setCommentBusy] = useState(false);

    const addComment = async () => {
        if (!p || !commentText.trim()) {
            return;
        }

        setCommentBusy(true);

        try {
            await api.post('/comments', { project_id: p.id, comment: commentText.trim(), section: commentSection });
            setCommentText('');
            toast.success('Comment posted');
            refresh();
        } catch (err: any) {
            toast.error(errMsg(err, 'Could not post the comment'));
        } finally {
            setCommentBusy(false);
        }
    };

    if (isLoading || !data) {
        return (
            <>
                <Head title="Project space" />
                <div className="mx-auto w-full max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
                    <p className="text-sm text-muted-foreground">{isError ? 'Could not load this project space.' : 'Loading project space...'}</p>
                </div>
            </>
        );
    }

    const project = data.project;
    const perms = data.permissions;
    const status = project.status ?? '';
    const proposalSubmittable = ['draft', 'proposal_changes_requested', 'proposal_declined'].includes(status);
    const finalSubmittable = ['in_progress', 'mid_review_submitted', 'revision_required'].includes(status);
    const awaitingFor = (stage: string) =>
        data.submissions.filter((s) => s.stage === stage && s.status === 'submitted').sort((a, b) => b.id - a.id)[0];

    const filesByKind = FILE_KINDS.map((kind) => ({
        kind,
        files: data.sections.files.filter((f) => f.kind === kind),
    })).filter((g) => g.files.length > 0);
    const otherFiles = data.sections.files.filter((f) => !FILE_KINDS.includes(f.kind as (typeof FILE_KINDS)[number]));
    if (otherFiles.length > 0) {
        filesByKind.push({ kind: 'other' as never, files: otherFiles });
    }

    const discussion = data.sections.discussion.filter((c) => sectionFilter === 'all' || (c.section ?? 'general') === sectionFilter);

    const tabs: { key: TabKey; label: string }[] = [
        { key: 'overview', label: 'Overview' },
        { key: 'proposal', label: 'Proposal' },
        { key: 'logbook', label: 'Logbook' },
        { key: 'files', label: 'Files' },
        { key: 'discussion', label: 'Discussion' },
        { key: 'final', label: 'Final' },
        { key: 'activity', label: 'Activity' },
    ];

    const textField = (
        field: 'description' | 'objectives' | 'benefits' | 'body',
        label: string,
        placeholder: string,
        rows = 3,
    ) => (
        <div className="space-y-1.5">
            <Label htmlFor={`sp-${field}`}>{label}</Label>
            <textarea
                id={`sp-${field}`}
                rows={rows}
                className={textareaClass}
                placeholder={placeholder}
                value={draft[field] ?? ''}
                disabled={!perms.canEdit}
                onChange={(e) => setDraft((prev) => ({ ...prev, [field]: e.target.value }))}
                onBlur={() => saveField(field)}
            />
        </div>
    );

    return (
        <>
            <Head title={project.title || 'Project space'} />
            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
                <div className="space-y-8">
                    {/* Header */}
                    <header className="space-y-5">
                        {perms.canEdit ? (
                            <input
                                aria-label="Project title"
                                className="w-full bg-transparent text-3xl font-semibold text-foreground focus:outline-none sm:text-4xl"
                                value={draft.title ?? ''}
                                placeholder="Untitled project"
                                onChange={(e) => setDraft((prev) => ({ ...prev, title: e.target.value }))}
                                onBlur={() => saveField('title')}
                            />
                        ) : (
                            <h1 className="text-3xl font-semibold text-foreground sm:text-4xl">{project.title}</h1>
                        )}
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <Badge variant="secondary">{STATUS_LABELS[status] ?? status.replace(/_/g, ' ')}</Badge>
                            {project.supervisorName && <span>Supervisor: {project.supervisorName}</span>}
                            {data.team && (
                                <span>
                                    Team: {[data.team.name, ...data.team.members.map((m) => m.name)].filter(Boolean).join(', ')}
                                </span>
                            )}
                        </div>

                        {/* Journey stepper */}
                        <ol className="flex flex-wrap items-center gap-y-2">
                            {data.journey.map((step, i) => (
                                <li key={step.key} className="flex items-center">
                                    <span
                                        className={cn(
                                            'flex items-center gap-2 rounded-full border px-3 py-1.5 text-[13px]',
                                            step.state === 'done' && 'border-border bg-muted font-medium text-foreground',
                                            step.state === 'current' && 'border-foreground/40 font-medium text-foreground',
                                            step.state === 'todo' && 'border-border text-muted-foreground',
                                        )}
                                    >
                                        {step.state === 'done' ? (
                                            <Check className="size-3.5" />
                                        ) : step.state === 'current' ? (
                                            <Clock className="size-3.5" />
                                        ) : (
                                            <Circle className="size-3.5" />
                                        )}
                                        {step.label}
                                    </span>
                                    {i < data.journey.length - 1 && <span className="mx-2 h-px w-6 bg-border" />}
                                </li>
                            ))}
                        </ol>
                    </header>

                    {/* Tabs */}
                    <div className="flex flex-wrap gap-1 border-b border-border">
                        {tabs.map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => setTab(t.key)}
                                className={cn(
                                    '-mb-px border-b-2 px-3 py-2 text-sm transition-colors',
                                    tab === t.key
                                        ? 'border-foreground font-medium text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t.label}
                            </button>
                        ))}
                    </div>

                    {tab === 'overview' && (
                        <section className={sectionClass}>
                            {textField('description', 'Description', 'What is this project about? A short summary for readers.')}
                            {textField('objectives', 'Objectives', 'What does this project aim to achieve?')}
                            {textField('benefits', 'Benefits', 'Who benefits from this project, and how?', 2)}
                            {textField('body', 'Report', 'Write the full report of your work here...', 8)}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="sp-github">GitHub link</Label>
                                    <Input
                                        id="sp-github"
                                        placeholder="https://github.com/..."
                                        value={draft.github_link ?? ''}
                                        disabled={!perms.canEdit}
                                        onChange={(e) => setDraft((prev) => ({ ...prev, github_link: e.target.value }))}
                                        onBlur={() => saveField('github_link')}
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="sp-demo">Demo video URL</Label>
                                    <Input
                                        id="sp-demo"
                                        placeholder="https://www.youtube.com/watch?v=..."
                                        value={draft.demo_video_url ?? ''}
                                        disabled={!perms.canEdit}
                                        onChange={(e) => setDraft((prev) => ({ ...prev, demo_video_url: e.target.value }))}
                                        onBlur={() => saveField('demo_video_url')}
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label>Supervisor</Label>
                                    <Select
                                        value={draft.supervisor_id ?? ''}
                                        disabled={!perms.canEdit}
                                        onValueChange={(v) => {
                                            setDraft((prev) => ({ ...prev, supervisor_id: v }));
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Select supervisor" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {(supervisors ?? []).map((s: any) => (
                                                <SelectItem key={s.id} value={String(s.id)}>
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {perms.canEdit && (
                                        <Button size="sm" variant="outline" onClick={() => saveField('supervisor_id')}>
                                            Save supervisor
                                        </Button>
                                    )}
                                </div>
                            </div>
                            {perms.canEdit && <p className="text-xs text-muted-foreground">Fields save automatically when you click away.</p>}
                        </section>
                    )}

                    {tab === 'proposal' && (
                        <section className="space-y-4">
                            <div className={sectionClass}>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-base font-medium">Proposal</h2>
                                    <Badge variant="secondary">
                                        {STATUS_LABELS[data.sections.proposal.status] ?? data.sections.proposal.status.replace(/_/g, ' ')}
                                    </Badge>
                                </div>
                                {perms.canSubmit && proposalSubmittable && (
                                    <Button onClick={() => submitStage('proposal')} disabled={submitting !== null}>
                                        {submitting === 'proposal'
                                            ? 'Submitting...'
                                            : status === 'draft'
                                              ? 'Submit proposal'
                                              : 'Resubmit proposal'}
                                    </Button>
                                )}
                                {perms.canReview && awaitingFor('proposal') && (
                                    <ReviewBox submission={awaitingFor('proposal')!} onReviewed={refresh} />
                                )}
                            </div>
                            <SubmissionHistory submissions={data.submissions.filter((s) => s.stage === 'proposal')} />
                        </section>
                    )}

                    {tab === 'logbook' && (
                        <section className="space-y-4">
                            <div className="space-y-3">
                                {data.sections.logbook.length === 0 && (
                                    <p className="text-sm text-muted-foreground">No logbook entries yet. Add the first progress note.</p>
                                )}
                                {data.sections.logbook.map((e) => (
                                    <div key={e.id} className="rounded-xl border border-border bg-card p-4 text-sm">
                                        {e.title && <p className="font-medium">{e.title}</p>}
                                        <p className="mt-1 whitespace-pre-wrap">{e.body}</p>
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {e.authorName}
                                            {e.entry_date ? ` · ${e.entry_date}` : ''}
                                            {e.created_at ? ` · ${fmtDate(e.created_at)}` : ''}
                                        </p>
                                    </div>
                                ))}
                            </div>
                            {perms.canEdit && (
                                <div className="space-y-2 rounded-xl border border-border bg-card p-4">
                                    <Input
                                        placeholder="Title (optional)"
                                        value={logForm.title}
                                        onChange={(e) => setLogForm((prev) => ({ ...prev, title: e.target.value }))}
                                    />
                                    <textarea
                                        rows={3}
                                        className={textareaClass}
                                        placeholder="What did the team work on?"
                                        value={logForm.body}
                                        onChange={(e) => setLogForm((prev) => ({ ...prev, body: e.target.value }))}
                                    />
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Input
                                            type="date"
                                            className="w-auto"
                                            value={logForm.entry_date}
                                            onChange={(e) => setLogForm((prev) => ({ ...prev, entry_date: e.target.value }))}
                                        />
                                        <Button size="sm" onClick={addLogEntry} disabled={logBusy || !logForm.body.trim()}>
                                            {logBusy ? 'Adding...' : 'Add entry'}
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </section>
                    )}

                    {tab === 'files' && (
                        <section className="space-y-4">
                            {perms.canEdit && (
                                <div className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-card p-4">
                                    <div className="space-y-1.5">
                                        <Label>Kind</Label>
                                        <Select value={fileKind} onValueChange={setFileKind}>
                                            <SelectTrigger className="w-44">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {FILE_KINDS.map((k) => (
                                                    <SelectItem key={k} value={k}>
                                                        {k.replace(/_/g, ' ')}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-input px-3 py-2 text-sm hover:bg-muted">
                                        <Upload className="size-4" />
                                        {uploading ? 'Uploading...' : 'Upload file'}
                                        <input
                                            type="file"
                                            className="sr-only"
                                            disabled={uploading}
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];

                                                if (f) {
                                                    uploadFile(f);
                                                }

                                                e.target.value = '';
                                            }}
                                        />
                                    </label>
                                </div>
                            )}
                            {data.sections.files.length === 0 && <p className="text-sm text-muted-foreground">No files yet.</p>}
                            {filesByKind.map((group) => (
                                <div key={group.kind} className="space-y-2">
                                    <h3 className="text-sm font-medium capitalize">{group.kind.replace(/_/g, ' ')}</h3>
                                    <div className="overflow-hidden rounded-xl border border-border bg-card">
                                        {group.files.map((f, i) => (
                                            <div
                                                key={f.id}
                                                className={cn('flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-sm', i > 0 && 'border-t border-border')}
                                            >
                                                <a href={f.url} target="_blank" rel="noreferrer" className="font-medium hover:underline">
                                                    {f.name}
                                                </a>
                                                {f.size_bytes != null && <span className="text-muted-foreground">{fmtSize(f.size_bytes)}</span>}
                                                {f.created_at && <span className="text-muted-foreground">{fmtDate(f.created_at)}</span>}
                                                {perms.canEdit && (
                                                    <button
                                                        type="button"
                                                        aria-label={`Delete ${f.name}`}
                                                        className="ml-auto text-muted-foreground hover:text-destructive"
                                                        onClick={() => deleteFile(f.id)}
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </section>
                    )}

                    {tab === 'discussion' && (
                        <section className="space-y-4">
                            <div className="flex items-center gap-3">
                                <Label>Section</Label>
                                <Select value={sectionFilter} onValueChange={setSectionFilter}>
                                    <SelectTrigger className="w-44">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All sections</SelectItem>
                                        {DISCUSSION_SECTIONS.map((s) => (
                                            <SelectItem key={s} value={s}>
                                                {s}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-3">
                                {discussion.length === 0 && <p className="text-sm text-muted-foreground">No comments in this section yet.</p>}
                                {discussion.map((c) => (
                                    <div key={c.id} className="rounded-xl border border-border bg-card p-4 text-sm">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">{c.userName ?? 'User'}</span>
                                            <Badge variant="outline">{c.section ?? 'general'}</Badge>
                                            {c.created_at && <span className="text-xs text-muted-foreground">{fmtDate(c.created_at)}</span>}
                                        </div>
                                        <p className="mt-1 whitespace-pre-wrap">{c.comment}</p>
                                    </div>
                                ))}
                            </div>
                            <div className="space-y-2 rounded-xl border border-border bg-card p-4">
                                <textarea
                                    rows={3}
                                    className={textareaClass}
                                    placeholder="Write a comment..."
                                    value={commentText}
                                    onChange={(e) => setCommentText(e.target.value)}
                                />
                                <div className="flex flex-wrap items-center gap-2">
                                    <Select value={commentSection} onValueChange={setCommentSection}>
                                        <SelectTrigger className="w-44">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {DISCUSSION_SECTIONS.map((s) => (
                                                <SelectItem key={s} value={s}>
                                                    {s}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <Button size="sm" onClick={addComment} disabled={commentBusy || !commentText.trim()}>
                                        {commentBusy ? 'Posting...' : 'Post comment'}
                                    </Button>
                                </div>
                            </div>
                        </section>
                    )}

                    {tab === 'final' && (
                        <section className="space-y-4">
                            <div className={sectionClass}>
                                <h2 className="text-base font-medium">Final checklist</h2>
                                <ul className="space-y-2">
                                    {data.finalChecklist.map((item) => (
                                        <li key={item.key} className="flex items-center gap-2 text-sm">
                                            {item.done ? (
                                                <Check className="size-4 text-green-600" />
                                            ) : (
                                                <Circle className="size-4 text-muted-foreground" />
                                            )}
                                            <span className={item.done ? '' : 'text-muted-foreground'}>{item.label}</span>
                                        </li>
                                    ))}
                                </ul>
                                {status === 'in_progress' && perms.canSubmit && (
                                    <div className="space-y-2 border-t border-border pt-4">
                                        <Label htmlFor="sp-mid">Mid-review progress summary</Label>
                                        <textarea
                                            id="sp-mid"
                                            rows={3}
                                            className={textareaClass}
                                            placeholder="A short summary of progress so far..."
                                            value={midSummary}
                                            onChange={(e) => setMidSummary(e.target.value)}
                                        />
                                        <Button variant="secondary" onClick={() => submitStage('mid_review')} disabled={submitting !== null || !midSummary.trim()}>
                                            {submitting === 'mid_review' ? 'Submitting...' : 'Submit mid-review'}
                                        </Button>
                                    </div>
                                )}
                                {perms.canSubmit && finalSubmittable && (
                                    <div className="border-t border-border pt-4">
                                        <Button onClick={() => submitStage('final')} disabled={submitting !== null}>
                                            {submitting === 'final' ? 'Submitting...' : 'Submit final'}
                                        </Button>
                                    </div>
                                )}
                                {perms.canReview && awaitingFor('final') && <ReviewBox submission={awaitingFor('final')!} onReviewed={refresh} />}
                                {perms.canReview && awaitingFor('mid_review') && (
                                    <ReviewBox submission={awaitingFor('mid_review')!} onReviewed={refresh} />
                                )}
                            </div>
                            <SubmissionHistory submissions={data.submissions.filter((s) => s.stage !== 'proposal')} />
                        </section>
                    )}

                    {tab === 'activity' && (
                        <section className="space-y-3">
                            {data.sections.activity.length === 0 && <p className="text-sm text-muted-foreground">No activity yet.</p>}
                            {data.sections.activity.map((a) => (
                                <div key={a.id} className="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
                                    <span className="font-medium">{a.actorName ?? 'Someone'}</span>
                                    <span className="text-muted-foreground">{a.action.replace(/_/g, ' ')}</span>
                                    {a.details && <span className="text-muted-foreground">{a.details}</span>}
                                    {a.created_at && <span className="ml-auto text-xs text-muted-foreground">{fmtDate(a.created_at)}</span>}
                                </div>
                            ))}
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}
