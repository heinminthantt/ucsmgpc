# Project Space — design spec (self-hosted branch)

Status: implemented on `deploy/self-hosted`. The Vercel demo on `main` is
unchanged; this branch targets a real self-hosted server (see
`docs/SELF_HOSTED.md`).

## Why

The old flow made a student fill one big "final" form before a project
existed. Creating a project felt like sitting an exam: every field required
at once, files uploaded on the spot, and a rejection meant starting over.

A project is now a **persistent workspace — a space — like a Figma file**.
You create it in seconds and it grows section by section over the semester.
Approval happens *inside* the space, per stage. There is no grading anywhere
in this branch: no rubrics, no scores, no examiners, no defense records, no
pass/fail, no evaluation conflicts. Approval only.

## Creating a space

`POST /api/projects` with `{space: true}` requires only a **title**.
Optional: `supervisor_id`, `cycle_id`, `team_id`. The project starts in
`draft`. Teammates are invited by roll number through the existing team
endpoints. Everything else is filled in later, inside the space, with
autosave (`PUT /api/projects/{id}/draft` never changes the status).

## Sections

The space page (`GET /projects/{id}/space`, data from
`GET /api/projects/{id}/space`) is one screen with sections:

- **Overview** — about/abstract (`description`), objectives, benefits,
  report body, GitHub link, demo video, cover image. Empty fields show short
  prompt placeholders ("Write your problem statement here") so a blank space
  guides instead of intimidating.
- **Proposal** — the proposal is the Overview content submitted as a stage.
  It carries its own submission versions and review state.
- **Logbook** — a timeline of entries, added like posts.
- **Files** — uploads at any time (`report_pdf`, `source_zip`, `slides`,
  `image`, `other`), stored on the server disk (public disk), with versions
  tied to submissions when uploaded during a stage submission.
- **Discussion** — comments attached to a section (`section` column on
  comments), so a supervisor's feedback sits next to what it is about.
- **Activity** — the audit trail for the project (creations, submissions,
  reviews, publish/unpublish).

## Workflow (approval only, Choice 2 lifecycle)

Status journey shown at the top of the space:

```
Proposal → In progress → Final review → Published
```

Lifecycle statuses (unchanged names, grading states removed):

```
draft → proposal_submitted → in_progress → final_submitted → approved_published
              ↑   ↓                ↑              ↓
   proposal_changes_requested ─────┘        revision_required ─→ final_submitted
   proposal_declined → draft (reopen)
   in_progress ⇄ mid_review_submitted (checkpoint, feedback only)
   approved_published → archived | final_submitted (unpublish)
```

- The supervisor works **inside the space**: comment on a section, then
  **Approve / Request changes / Decline** the pending stage submission
  (`POST /api/submissions/{id}/review`, decisions are exactly those three;
  a comment is required for Request changes and Decline).
- Request changes = the student edits the space and resubmits the stage.
  Nobody refills a form; every submission is a new immutable version.
- **Stage gate:** the final stage can only be submitted from `in_progress`
  or `revision_required`, which are only reachable after the proposal was
  accepted.
- **Final checklist** (mostly auto-derived from the space): proposal
  approved, abstract present, report PDF uploaded (or report body written),
  source present (GitHub link or an uploaded source file). The checklist is
  exposed in the space payload and enforced on final submission.

## Publishing

Publishing is not a conversion. The public catalog page
(`GET /projects/{id}/view`, `GET /api/projects/{id}`) is the **public view
of the same space**: overview, team and public files are visible; logbook,
discussion and activity stay private (`Project::canBeViewedBy` gates the
space payload the same way).

## Platform notes for this branch

- Database: PostgreSQL on the server. Files: server disk. Redis: cache,
  session and queue drivers only — never the source of truth. The public
  catalog search/show responses are cached in Redis with a version key
  derived from the newest approved project's `updated_at`, so any
  approve/publish/update self-invalidates the cache.
- The JSON API lives under `/api` again (the `/data` prefix was a Vercel
  workaround; a real server has no `/api` reservation).
