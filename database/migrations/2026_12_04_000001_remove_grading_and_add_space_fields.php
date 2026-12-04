<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Self-hosted branch (docs/PROJECT_SPACE.md): grading is removed and the
 * Project Space lands.
 *
 * - Drops the rubric tables, defense records, the examiner assignment and
 *   the evaluation-conflict flag. Approval is the only outcome now.
 * - Adds comments.section so discussion can attach to a space section.
 * - Adds indexes for the public catalog's search/filter/sort fields and
 *   the space's per-project lookups (PostgreSQL does not index foreign
 *   keys automatically).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Drop grading foreign keys, then columns, then tables ──────────
        if (Schema::hasColumn('academic_cycles', 'rubric_template_id')) {
            Schema::table('academic_cycles', function (Blueprint $table) {
                $table->dropForeign(['rubric_template_id']);
            });
            Schema::table('academic_cycles', function (Blueprint $table) {
                $table->dropColumn('rubric_template_id');
            });
        }

        if (Schema::hasColumn('projects', 'examiner_id')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropForeign(['examiner_id']);
            });
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('examiner_id');
            });
        }

        if (Schema::hasColumn('projects', 'evaluation_conflict')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('evaluation_conflict');
            });
        }

        Schema::dropIfExists('rubric_scores');
        Schema::dropIfExists('rubric_templates');
        Schema::dropIfExists('defense_records');

        // ── Project Space: a space is created with a title only, so the
        // description (abstract) must be allowed to arrive later ─────────
        Schema::table('projects', function (Blueprint $table) {
            $table->text('description')->nullable()->change();
        });

        // ── Project Space: section-scoped discussion ──────────────────────
        if (! Schema::hasColumn('comments', 'section')) {
            Schema::table('comments', function (Blueprint $table) {
                $table->string('section', 32)->default('general')->after('project_id');
            });
        }

        // ── Catalog / space performance indexes ───────────────────────────
        $this->addIndex('projects', ['status', 'is_featured', 'created_at'], 'projects_catalog_sort_idx');
        $this->addIndex('projects', ['department_id'], 'projects_department_idx');
        $this->addIndex('projects', ['course_id'], 'projects_course_idx');
        $this->addIndex('projects', ['academic_year'], 'projects_academic_year_idx');
        $this->addIndex('projects', ['student_year'], 'projects_student_year_idx');
        $this->addIndex('comments', ['project_id', 'section'], 'comments_project_section_idx');
        $this->addIndex('project_files', ['project_id', 'kind'], 'project_files_project_kind_idx');
    }

    public function down(): void
    {
        // Indexes and the discussion column are safe to roll back.
        foreach ([
            ['projects', 'projects_catalog_sort_idx'],
            ['projects', 'projects_department_idx'],
            ['projects', 'projects_course_idx'],
            ['projects', 'projects_academic_year_idx'],
            ['projects', 'projects_student_year_idx'],
            ['comments', 'comments_project_section_idx'],
            ['project_files', 'project_files_project_kind_idx'],
        ] as [$tableName, $index]) {
            if (Schema::hasIndex($tableName, $index)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($index));
            }
        }

        if (Schema::hasColumn('comments', 'section')) {
            Schema::table('comments', fn (Blueprint $table) => $table->dropColumn('section'));
        }

        // Rows created as spaces may have a null description; give them an
        // empty string before restoring the NOT NULL constraint.
        DB::table('projects')->whereNull('description')->update(['description' => '']);
        Schema::table('projects', function (Blueprint $table) {
            $table->text('description')->nullable(false)->change();
        });

        // NOTE: the grading tables/columns are intentionally NOT recreated
        // here. Rolling back this migration restores the space changes only;
        // grading data removed by up() is gone by design on this branch.
    }

    private function addIndex(string $tableName, array $columns, string $index): void
    {
        if (Schema::hasTable($tableName) && ! Schema::hasIndex($tableName, $index)) {
            Schema::table($tableName, fn (Blueprint $table) => $table->index($columns, $index));
        }
    }
};
