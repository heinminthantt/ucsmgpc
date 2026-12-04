<?php

use App\Models\AcademicCycle;
use App\Models\Department;
use App\Models\Project;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Project Space (docs/PROJECT_SPACE.md): instant creation, the space
 * payload and its permissions, the proposal approve / request-changes
 * loop inside the space, the auto-derived final checklist, in-space file
 * uploads, publishing as the public view of the same space (logbook and
 * discussion stay private), and the restored /api prefix.
 */
function spaceDepartment(): Department
{
    return Department::create(['name' => 'Computer Science']);
}

function spaceCycle(Department $dept, User $creator): AcademicCycle
{
    return AcademicCycle::create([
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
    ]);
}

/** A draft space owned by a leader-only team. Returns [project, leader]. */
function spaceProject(Department $dept, AcademicCycle $cycle, User $supervisor, string $roll, array $overrides = []): array
{
    $leader = User::factory()->create(['department_id' => $dept->id, 'roll_number' => $roll]);
    $team = Team::create(['cycle_id' => $cycle->id, 'leader_id' => $leader->id, 'status' => 'active']);
    TeamUser::create(['team_id' => $team->id, 'user_id' => $leader->id, 'role' => 'leader',
        'invite_status' => 'confirmed', 'invited_at' => now(), 'confirmed_at' => now()]);

    $project = Project::create(array_merge([
        'title' => 'Space Project '.$roll,
        'description' => 'Problem statement for '.$roll,
        'objectives' => 'Objectives for '.$roll,
        'user_id' => $leader->id,
        'department_id' => $dept->id,
        'supervisor_id' => $supervisor->id,
        'cycle_id' => $cycle->id,
        'team_id' => $team->id,
        'approval_status' => 'pending',
        'status' => 'draft',
    ], $overrides));

    return [$project, $leader];
}

test('creating a space needs only a title and starts as a draft', function () {
    $student = User::factory()->create();

    $created = $this->actingAs($student)->postJson('/api/projects', [
        'space' => true,
        'title' => 'My new idea',
    ])->assertCreated();

    $project = Project::find($created->json('id'));
    expect($project->status)->toBe('draft')
        ->and($project->description)->toBeNull();

    // A title is still required.
    $this->actingAs($student)->postJson('/api/projects', ['space' => true])->assertStatus(422);

    // The legacy form still demands its full field set without space=true.
    $this->actingAs($student)->postJson('/api/projects', ['title' => 'Legacy'])->assertStatus(422);
});

test('the JSON API lives under /api again, not /data', function () {
    $this->getJson('/api/projects/search')->assertOk();
    $this->getJson('/data/projects/search')->assertNotFound();
});

test('space payload: sections, journey and permissions; strangers get 404', function () {
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-301');
    $stranger = User::factory()->create(['department_id' => $dept->id]);

    $payload = $this->actingAs($leader)->getJson("/api/projects/{$project->id}/space")
        ->assertOk()
        ->assertJsonPath('project.status', 'draft')
        ->assertJsonPath('journey.0.state', 'current')
        ->assertJsonPath('journey.0.key', 'proposal')
        ->assertJsonPath('sections.proposal.status', 'not_submitted')
        ->assertJsonPath('permissions.canEdit', true)
        ->assertJsonPath('permissions.canSubmit', true)
        ->assertJsonPath('team.members.0.roll_number', 'UCS-301')
        ->json();
    expect($payload['sections'])->toHaveKeys(['proposal', 'logbook', 'files', 'discussion', 'activity'])
        ->and($payload['finalChecklist'])->toHaveCount(4);

    $this->actingAs($supervisor)->getJson("/api/projects/{$project->id}/space")
        ->assertOk()
        ->assertJsonPath('permissions.canReview', true)
        ->assertJsonPath('permissions.canEdit', false);

    // A student from another team cannot even learn the space exists.
    $this->actingAs($stranger)->getJson("/api/projects/{$project->id}/space")->assertNotFound();
    $this->actingAs($stranger)->get("/projects/{$project->id}/space")->assertNotFound();
});

test('proposal loop inside the space: request changes, edit, resubmit, approve', function () {
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-302');

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal = Submission::where('project_id', $project->id)->where('stage', 'proposal')->latest('id')->first();

    // The space tells the supervisor a review is waiting.
    $this->actingAs($supervisor)->getJson("/api/projects/{$project->id}/space")
        ->assertOk()
        ->assertJsonPath('awaitingReview.proposal.submissionId', $proposal->id);

    $this->actingAs($supervisor)->postJson("/api/submissions/{$proposal->id}/review", [
        'decision' => 'request_changes', 'comment' => 'Narrow the scope to one faculty first.',
    ])->assertOk()->assertJsonPath('projectStatus', 'proposal_changes_requested');

    // Editing the space (draft save) does not change the status by itself.
    $this->actingAs($leader)->putJson("/api/projects/{$project->id}/draft", [
        'objectives' => 'Revised: one faculty pilot.',
    ])->assertOk()->assertJsonPath('status', 'proposal_changes_requested');

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal2 = Submission::where('project_id', $project->id)->where('stage', 'proposal')->latest('id')->first();
    expect($proposal2->version)->toBe(2);

    $this->actingAs($supervisor)->postJson("/api/submissions/{$proposal2->id}/review", [
        'decision' => 'accept',
    ])->assertOk()->assertJsonPath('projectStatus', 'in_progress');

    $this->actingAs($leader)->getJson("/api/projects/{$project->id}/space")
        ->assertOk()
        ->assertJsonPath('sections.proposal.status', 'approved')
        ->assertJsonPath('journey.1.state', 'current')
        ->assertJsonPath('finalChecklist.0.done', true);
});

test('space payload includes the full submission history with reviews for the proposal and final tabs', function () {
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-307');

    // Proposal v1 is sent back, v2 is accepted.
    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal1 = Submission::where('project_id', $project->id)->where('stage', 'proposal')->latest('id')->first();
    $this->actingAs($supervisor)->postJson("/api/submissions/{$proposal1->id}/review", [
        'decision' => 'request_changes', 'comment' => 'Tighten the scope.',
    ])->assertOk();
    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal2 = Submission::where('project_id', $project->id)->where('stage', 'proposal')->latest('id')->first();
    $this->actingAs($supervisor)->postJson("/api/submissions/{$proposal2->id}/review", ['decision' => 'accept'])->assertOk();

    // Fill the space and submit the final stage, which stays awaiting review.
    $this->actingAs($leader)->putJson("/api/projects/{$project->id}/draft", [
        'body' => 'Full report body',
        'github_link' => 'https://github.com/example/space-307',
    ])->assertOk();
    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'final'])->assertCreated();

    $payload = $this->actingAs($supervisor)->getJson("/api/projects/{$project->id}/space")
        ->assertOk()
        ->assertJsonStructure(['submissions' => [['id', 'stage', 'version', 'status', 'submittedByName', 'submittedAt', 'reviews']]])
        ->json();

    $submissions = collect($payload['submissions']);
    expect($submissions)->toHaveCount(3);

    // Proposal tab data (stage === 'proposal'): both versions, in order,
    // with their review decisions, reviewer names and comments attached.
    $proposals = $submissions->where('stage', 'proposal')->values();
    expect($proposals[0]['id'])->toBe($proposal1->id)
        ->and($proposals[0]['version'])->toBe(1)
        ->and($proposals[0]['status'])->toBe('changes_requested')
        ->and($proposals[0]['submittedByName'])->toBe($leader->name)
        ->and($proposals[0]['submittedAt'])->not->toBeNull()
        ->and($proposals[0]['reviews'])->toHaveCount(1)
        ->and($proposals[0]['reviews'][0]['decision'])->toBe('request_changes')
        ->and($proposals[0]['reviews'][0]['comment'])->toBe('Tighten the scope.')
        ->and($proposals[0]['reviews'][0]['reviewerName'])->toBe($supervisor->name)
        ->and($proposals[1]['version'])->toBe(2)
        ->and($proposals[1]['status'])->toBe('accepted')
        ->and($proposals[1]['reviews'][0]['decision'])->toBe('accept');

    // Final tab data (stage !== 'proposal'): the final submission is there
    // and still awaiting review, so the supervisor review box can find it.
    $finals = $submissions->filter(fn ($s) => $s['stage'] !== 'proposal')->values();
    expect($finals)->toHaveCount(1)
        ->and($finals[0]['stage'])->toBe('final')
        ->and($finals[0]['status'])->toBe('submitted');
});

test('catalog search survives a second load inside the cache TTL on a serializing cache driver', function () {
    // Regression: search() used to cache the JsonResponse object itself;
    // on a serializing driver (file/Redis) the cached value unserialized
    // to __PHP_Incomplete_Class and the second load threw.
    config(['cache.default' => 'file']);
    Cache::store('file')->flush();

    $dept = spaceDepartment();
    $owner = User::factory()->create(['department_id' => $dept->id]);
    Project::create([
        'title' => 'Cacheable catalog project',
        'description' => 'A published project for the cache regression test.',
        'objectives' => 'Objectives',
        'body' => 'Report body',
        'user_id' => $owner->id,
        'department_id' => $dept->id,
        'approval_status' => 'approved',
        'status' => 'approved_published',
        'published_at' => now()->subDay(),
    ]);

    $first = $this->getJson('/api/projects/search')->assertOk()->json();
    $second = $this->getJson('/api/projects/search')->assertOk()->json();

    expect($second)->toBe($first)
        ->and($second['totalElements'])->toBe(1)
        ->and($second['content'][0]['title'])->toBe('Cacheable catalog project');
});

test('final checklist gates the final submission until the space is complete', function () {
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    // In progress (proposal approved) but no report and no source yet.
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-303', ['status' => 'in_progress']);

    $payload = $this->actingAs($leader)->getJson("/api/projects/{$project->id}/space")->assertOk()->json();
    $byKey = collect($payload['finalChecklist'])->keyBy('key');
    expect($byKey['proposal_approved']['done'])->toBeTrue()
        ->and($byKey['abstract']['done'])->toBeTrue()
        ->and($byKey['report']['done'])->toBeFalse()
        ->and($byKey['source']['done'])->toBeFalse();

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'final'])
        ->assertStatus(422)->assertJsonStructure(['missing']);

    // Fill the space: report body + GitHub link via draft autosave.
    $this->actingAs($leader)->putJson("/api/projects/{$project->id}/draft", [
        'body' => '<p>Full report</p>',
        'github_link' => 'https://github.com/example/space-303',
    ])->assertOk();

    $payload = $this->actingAs($leader)->getJson("/api/projects/{$project->id}/space")->assertOk()->json();
    $byKey = collect($payload['finalChecklist'])->keyBy('key');
    expect($byKey['report']['done'])->toBeTrue()
        ->and($byKey['source']['done'])->toBeTrue();

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'final'])->assertCreated();
    expect($project->refresh()->status)->toBe('final_submitted');
});

test('files can be uploaded into the space at any time and listed back', function () {
    Storage::fake('public');
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-304');
    $stranger = User::factory()->create(['department_id' => $dept->id]);

    $file = UploadedFile::fake()->create('source.zip', 128, 'application/zip');
    $created = $this->actingAs($leader)->postJson("/api/projects/{$project->id}/files", [
        'file' => $file, 'kind' => 'source_zip',
    ])->assertCreated()->assertJsonPath('kind', 'source_zip')->json();

    $payload = $this->actingAs($leader)->getJson("/api/projects/{$project->id}/space")->assertOk()->json();
    expect(collect($payload['sections']['files'])->pluck('id'))->toContain($created['id']);

    // A stranger cannot add files to someone else's space.
    $this->actingAs($stranger)->postJson("/api/projects/{$project->id}/files", [
        'file' => UploadedFile::fake()->create('evil.zip', 8, 'application/zip'), 'kind' => 'other',
    ])->assertForbidden();

    $this->actingAs($leader)->deleteJson("/api/projects/{$project->id}/files/{$created['id']}")->assertOk();
    expect($project->files()->count())->toBe(0);
});

test('section-scoped discussion works inside an unpublished space', function () {
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-305');
    $stranger = User::factory()->create(['department_id' => $dept->id]);

    $this->actingAs($supervisor)->postJson('/api/comments', [
        'project_id' => $project->id,
        'comment' => 'Please expand the problem statement.',
        'section' => 'proposal',
    ])->assertCreated()->assertJsonPath('section', 'proposal');

    $payload = $this->actingAs($leader)->getJson("/api/projects/{$project->id}/space")->assertOk()->json();
    expect($payload['sections']['discussion'])->toHaveCount(1)
        ->and($payload['sections']['discussion'][0]['section'])->toBe('proposal');

    // Outsiders cannot discuss an unpublished space.
    $this->actingAs($stranger)->postJson('/api/comments', [
        'project_id' => $project->id, 'comment' => 'Hello?', 'section' => 'general',
    ])->assertStatus(422);
});

test('publishing exposes the public view of the space while the logbook stays private', function () {
    $dept = spaceDepartment();
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor', 'department_id' => $dept->id]);
    $cycle = spaceCycle($dept, $admin);
    [$project, $leader] = spaceProject($dept, $cycle, $supervisor, 'UCS-306', [
        'body' => 'Full report body',
        'github_link' => 'https://github.com/example/space-306',
    ]);

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/logbook", [
        'body' => 'Private logbook note about week 3.',
    ])->assertCreated();

    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'proposal'])->assertCreated();
    $proposal = Submission::where('project_id', $project->id)->where('stage', 'proposal')->latest('id')->first();
    $this->actingAs($supervisor)->postJson("/api/submissions/{$proposal->id}/review", ['decision' => 'accept'])->assertOk();
    $this->actingAs($leader)->postJson("/api/projects/{$project->id}/submit", ['stage' => 'final'])->assertCreated();
    $final = Submission::where('project_id', $project->id)->where('stage', 'final')->latest('id')->first();
    $this->actingAs($supervisor)->postJson("/api/submissions/{$final->id}/review", ['decision' => 'accept'])->assertOk();
    expect($project->refresh()->status)->toBe('approved_published');

    // Public API: the space's public view, with no logbook/discussion keys.
    $public = $this->getJson("/api/projects/{$project->id}")->assertOk()->json();
    expect($public)->not->toHaveKeys(['logbook', 'discussion', 'sections'])
        ->and(json_encode($public))->not->toContain('Private logbook note');

    // Public page renders for a guest and does not leak the logbook either.
    $page = $this->get("/projects/{$project->id}/view")->assertOk();
    expect($page->getContent())->not->toContain('Private logbook note');

    // The logbook endpoint still refuses non-members after publishing.
    $stranger = User::factory()->create(['department_id' => $dept->id]);
    $this->actingAs($stranger)->getJson("/api/projects/{$project->id}/logbook")->assertNotFound();
});
