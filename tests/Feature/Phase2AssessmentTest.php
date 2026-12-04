<?php

use App\Mail\ProjectNotificationMail;
use App\Models\AcademicCycle;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectNotification;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

/**
 * Phase 2 on the self-hosted branch (docs/PROJECT_SPACE.md): the lifecycle
 * is APPROVAL ONLY. Grading (rubrics, scores, examiners, defense records,
 * pass/fail, evaluation conflicts) was removed; these tests cover the
 * approval-only final review, logbook, mid-review, deadline reminders,
 * cycle export, department board, audit logging and publish overrides.
 */
function phase2Department(): Department
{
    return Department::create(['name' => 'Computer Science']);
}

function phase2Cycle(Department $dept, User $creator, array $overrides = []): AcademicCycle
{
    return AcademicCycle::create(array_merge([
        'department_id' => $dept->id,
        'academic_year' => '2026-2027',
        'semester' => 'Semester VI',
        'project_type' => 'final_year_project',
        'team_min' => 1,
        'team_max' => 3,
        'supervisor_capacity' => 6,
        'proposal_deadline' => now()->addDays(7),
        'final_deadline' => now()->addDays(60),
        'status' => 'open',
        'created_by' => $creator->id,
    ], $overrides));
}

/** Draft project with a confirmed leader-only team. Returns [project, leader]. */
function phase2Project(Department $dept, AcademicCycle $cycle, User $supervisor, string $roll, string $title): array
{
    $leader = User::factory()->create(['department_id' => $dept->id, 'roll_number' => $roll]);
    $team = Team::create(['cycle_id' => $cycle->id, 'leader_id' => $leader->id, 'status' => 'active']);
    TeamUser::create(['team_id' => $team->id, 'user_id' => $leader->id, 'role' => 'leader',
        'invite_status' => 'confirmed', 'invited_at' => now(), 'confirmed_at' => now()]);

    $project = Project::create([
        'title' => $title,
        'description' => 'Problem statement for '.$title,
        'objectives' => 'Objectives for '.$title,
        'body' => 'Full report body for '.$title,
        'github_link' => 'https://github.com/example/'.$roll,
        'user_id' => $leader->id,
        'department_id' => $dept->id,
        'supervisor_id' => $supervisor->id,
        'cycle_id' => $cycle->id,
        'team_id' => $team->id,
        'approval_status' => 'pending',
        'status' => 'draft',
    ]);

    return [$project, $leader];
}

/** Drive a draft project through proposal acceptance to a submitted final. Returns the final Submission. */
function phase2DriveToFinal($test, Project $project, User $leader, User $supervisor): Submission
{
    $test->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal = Submission::where('project_id', $project->id)->where('stage', 'proposal')->latest('id')->first();
    $test->actingAs($supervisor)->postJson("/api/submissions/{$proposal->id}/review", ['decision' => 'accept'])->assertOk();
    expect($project->refresh()->status)->toBe('in_progress');

    $test->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'final'])->assertCreated();

    return Submission::where('project_id', $project->id)->where('stage', 'final')->latest('id')->first();
}

// ── Approval-only final review ──────────────────────────────────────────

test('final review is approval only: the supervisor accept publishes, no scores involved', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-201', 'Approval Only Project');
    $final = phase2DriveToFinal($this, $project, $leader, $supervisor);

    $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", [
        'decision' => 'accept',
    ])->assertOk()->assertJsonPath('projectStatus', 'approved_published');

    expect($project->refresh()->status)->toBe('approved_published')
        ->and($project->published_at)->not->toBeNull();

    // The published project is in the public catalog.
    $this->getJson("/api/projects/{$project->id}")->assertOk();
});

test('final request_changes and decline send the project back for revision, and resubmission can be approved', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-202', 'Revision Project');
    $final = phase2DriveToFinal($this, $project, $leader, $supervisor);

    // A negative decision without a comment is rejected.
    $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", [
        'decision' => 'request_changes',
    ])->assertStatus(422);

    $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", [
        'decision' => 'request_changes', 'comment' => 'The report needs a results chapter.',
    ])->assertOk()->assertJsonPath('projectStatus', 'revision_required');

    // Team edits the space and resubmits the final stage (a new version).
    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'final'])->assertCreated();
    $final2 = Submission::where('project_id', $project->id)->where('stage', 'final')->latest('id')->first();
    expect($final2->version)->toBeGreaterThan($final->version);

    $this->actingAs($supervisor)->postJson("/api/submissions/{$final2->id}/review", [
        'decision' => 'accept',
    ])->assertOk()->assertJsonPath('projectStatus', 'approved_published');
});

test('grading decisions are no longer accepted by the review endpoint', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-203', 'No Grading Project');
    $final = phase2DriveToFinal($this, $project, $leader, $supervisor);

    foreach (['pass', 'fail', 'revision_required'] as $decision) {
        $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", [
            'decision' => $decision, 'comment' => 'x',
        ])->assertStatus(422);
    }
    expect($project->refresh()->status)->toBe('final_submitted');
});

test('grading endpoints are gone', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project] = phase2Project($dept, $cycle, $supervisor, 'UCS-204', 'Gone Endpoints Project');

    $this->actingAs($admin)->getJson('/api/rubric-templates')->assertNotFound();
    $this->actingAs($admin)->getJson("/api/projects/{$project->id}/evaluation")->assertNotFound();
    $this->actingAs($admin)->postJson("/api/projects/{$project->id}/assign-examiner", ['examiner_id' => $supervisor->id])->assertNotFound();
    $this->actingAs($admin)->postJson("/api/projects/{$project->id}/defense", ['scheduled_at' => now()->addDay()->toDateTimeString()])->assertNotFound();
    $this->actingAs($supervisor)->getJson('/api/examiner/queue')->assertNotFound();
});

// ── Logbook ─────────────────────────────────────────────────────────────

test('logbook is append-only for team members and hidden from other teams', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-205', 'Logbook Project');
    [, $otherLeader] = phase2Project($dept, $cycle, $supervisor, 'UCS-206', 'Other Team Project');

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/logbook", [
        'body' => 'Finished the database schema.', 'link' => 'https://github.com/example/x/commit/1',
    ])->assertCreated()->assertJsonPath('authorName', $leader->name);

    $this->actingAs($leader)->getJson("/api/projects/{$project->id}/logbook")
        ->assertOk()->assertJsonCount(1)->assertJsonFragment(['body' => 'Finished the database schema.']);

    $this->actingAs($supervisor)->getJson("/api/projects/{$project->id}/logbook")->assertOk()->assertJsonCount(1);

    // Another team's student can neither read nor write.
    $this->actingAs($otherLeader)->getJson("/api/projects/{$project->id}/logbook")->assertNotFound();
    $this->actingAs($otherLeader)->postJson("/api/projects/{$project->id}/logbook", ['body' => 'Intrusion'])
        ->assertForbidden();
});

// ── Mid-review ──────────────────────────────────────────────────────────

test('mid-review flow: summary required, feedback required, returns to in_progress', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-207', 'Mid Review Project');

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal = Submission::where('project_id', $project->id)->where('stage', 'proposal')->first();
    $this->actingAs($supervisor)->postJson("/api/submissions/{$proposal->id}/review", ['decision' => 'accept'])->assertOk();

    // No progress summary -> blocked by the mid checklist.
    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'mid_review'])
        ->assertStatus(422)->assertJsonFragment(['missing' => ['progress summary']]);

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", [
        'stage' => 'mid_review', 'payload' => ['progress_summary' => 'Prototype done, testing next.'],
    ])->assertCreated();
    expect($project->refresh()->status)->toBe('mid_review_submitted');

    $mid = Submission::where('project_id', $project->id)->where('stage', 'mid_review')->first();

    // Feedback is required even for an on-track accept.
    $this->actingAs($supervisor)->postJson("/api/submissions/{$mid->id}/review", ['decision' => 'accept'])
        ->assertStatus(422);

    $this->actingAs($supervisor)->postJson("/api/submissions/{$mid->id}/review", [
        'decision' => 'accept', 'comment' => 'On track.',
    ])->assertOk();
    expect($project->refresh()->status)->toBe('in_progress');
});

// ── Deadline reminders ──────────────────────────────────────────────────

test('reminder command notifies the team once per project, stage and offset', function () {
    Mail::fake();
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);

    $deadline = Carbon::now('Asia/Yangon')->addDays(3)->setTime(12, 0);
    $cycle = phase2Cycle($dept, $admin, [
        'proposal_deadline' => $deadline,
        'final_deadline' => Carbon::now('Asia/Yangon')->addDays(40)->setTime(12, 0),
    ]);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-209', 'Reminder Project');

    Artisan::call('reminders:send');
    expect(ProjectNotification::where('recipient_user_id', $leader->id)->where('notification_type', 'deadline_reminder')->count())->toBe(1);
    Mail::assertQueued(ProjectNotificationMail::class);

    // Second run: dedupe table blocks a repeat.
    Artisan::call('reminders:send');
    expect(ProjectNotification::where('recipient_user_id', $leader->id)->where('notification_type', 'deadline_reminder')->count())->toBe(1);
});

// ── Export + board ──────────────────────────────────────────────────────

test('cycle export contains the project row and respects department scope', function () {
    $dept = phase2Department();
    $otherDept = Department::create(['name' => 'Computer Technology']);
    $admin = User::factory()->create(['role' => 'admin']);
    $deptAdmin = User::factory()->create(['role' => 'department_admin', 'department_id' => $dept->id]);
    $otherAdmin = User::factory()->create(['role' => 'department_admin', 'department_id' => $otherDept->id]);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-210', 'Exportable Project');
    $final = phase2DriveToFinal($this, $project, $leader, $supervisor);
    $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", [
        'decision' => 'accept',
    ])->assertOk();

    $csv = $this->actingAs($deptAdmin)->get("/api/cycles/{$cycle->id}/export?format=csv")->assertOk();
    $content = $csv->streamedContent();
    expect($content)->toContain('Exportable Project')
        ->and($content)->toContain($leader->name)
        ->and($content)->toContain('UCS-210')
        ->and($content)->toContain('Approved (published)')
        ->and($content)->not->toContain('rubric');

    $json = $this->actingAs($deptAdmin)->getJson("/api/cycles/{$cycle->id}/export?format=json")->assertOk();
    expect($json->json('rows.0.Result'))->toBe('Approved (published)');

    $this->actingAs($otherAdmin)->getJson("/api/cycles/{$cycle->id}/export")->assertForbidden();
});

test('department board returns counts and the project list', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $deptAdmin = User::factory()->create(['role' => 'department_admin', 'department_id' => $dept->id]);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project] = phase2Project($dept, $cycle, $supervisor, 'UCS-211', 'Board Project');

    $response = $this->actingAs($deptAdmin)->getJson("/api/department/board?cycle_id={$cycle->id}")->assertOk();
    $response->assertJsonPath('total', 1)->assertJsonPath('counts.draft', 1);
    expect($response->json('projects.0.title'))->toBe('Board Project')
        ->and($response->json('projects.0.waitingOver7Days'))->toBeFalse();
});

// ── Audit + publish overrides ───────────────────────────────────────────

test('role change writes an audit log row', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create(['role' => 'user']);

    $this->actingAs($admin)->putJson("/api/admin/users/{$student->id}/role", ['role' => 'supervisor'])->assertOk();

    $log = AuditLog::where('action', 'user.role_changed')->where('subject_id', $student->id)->first();
    expect($log)->not->toBeNull()
        ->and($log->actor_id)->toBe($admin->id)
        ->and($log->meta_json['to'])->toBe('supervisor');

    $this->actingAs($admin)->getJson('/api/audit-logs')->assertOk()->assertJsonFragment(['action' => 'user.role_changed']);
});

test('unpublish returns the project to final review and publish restores it, both audited', function () {
    $dept = phase2Department();
    $admin = User::factory()->create(['role' => 'admin']);
    $deptAdmin = User::factory()->create(['role' => 'department_admin', 'department_id' => $dept->id]);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = phase2Cycle($dept, $admin);
    [$project, $leader] = phase2Project($dept, $cycle, $supervisor, 'UCS-212', 'Publish Toggle Project');
    $final = phase2DriveToFinal($this, $project, $leader, $supervisor);
    $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", [
        'decision' => 'accept',
    ])->assertOk();
    expect($project->refresh()->status)->toBe('approved_published');

    $this->actingAs($deptAdmin)->postJson("/api/projects/{$project->id}/unpublish")
        ->assertOk()->assertJsonPath('status', 'final_submitted');

    // No longer in the public catalog.
    $this->getJson("/api/projects/{$project->id}")->assertNotFound();

    $this->actingAs($deptAdmin)->postJson("/api/projects/{$project->id}/publish")
        ->assertOk()->assertJsonPath('status', 'approved_published');

    expect(AuditLog::where('action', 'project.unpublished')->where('subject_id', $project->id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'project.published')->where('subject_id', $project->id)->exists())->toBeTrue();
});
