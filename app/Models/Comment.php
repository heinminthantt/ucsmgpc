<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    public const SECTIONS = ['general', 'overview', 'proposal', 'logbook', 'files', 'final'];

    protected $fillable = ['project_id', 'user_id', 'comment', 'section'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
