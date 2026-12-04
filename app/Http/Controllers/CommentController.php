<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Project;
use App\Models\ProjectNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        // Comments live on published projects only (spec 10.2).
        if (! $project->isPublished() && ! $project->canBeViewedBy(Auth::user())) {
            abort(404);
        }
        $comments = $project->comments()
            ->with('user:id,name,avatar_url')
            ->latest()
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'userId' => $c->user_id,
                'userName' => $c->user?->name,
                'userAvatar' => $c->user?->avatar_url,
                'comment' => $c->comment,
                'section' => $c->section ?? 'general',
                'createdAt' => $c->created_at->toISOString(),
            ]);

        return response()->json($comments);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'comment' => 'required|string|max:1000',
            // Project Space discussion: a comment may attach to one section
            // of the space (defaults to the general discussion).
            'section' => 'nullable|in:'.implode(',', Comment::SECTIONS),
        ]);

        $target = Project::findOrFail($validated['project_id']);
        // Published projects are open to any signed-in user; an unpublished
        // space can only be discussed by the people who can view it (team,
        // supervisor, dept staff) — that is the space's Discussion section.
        if (! $target->isPublished() && ! $target->canBeViewedBy(Auth::user())) {
            return response()->json(['message' => 'Comments are only open on published projects and to project space members.'], 422);
        }

        $comment = Comment::create([
            'project_id' => $validated['project_id'],
            'user_id' => Auth::id(),
            'comment' => $validated['comment'],
            'section' => $validated['section'] ?? 'general',
        ]);

        // Notify project owner
        $project = Project::find($validated['project_id']);
        if ($project && $project->user_id !== Auth::id()) {
            ProjectNotification::create([
                'recipient_user_id' => $project->user_id,
                'message' => Auth::user()->name.' commented on your project.',
                'project_id' => $project->id,
                'comment_id' => $comment->id,
                'notification_type' => 'comment',
                'project_title' => $project->title,
                'comment_text' => $comment->comment,
                'commenter_name' => Auth::user()->name,
            ]);
        }

        $comment->load('user:id,name,avatar_url');

        return response()->json([
            'id' => $comment->id,
            'userId' => $comment->user_id,
            'userName' => $comment->user?->name,
            'userAvatar' => $comment->user?->avatar_url,
            'comment' => $comment->comment,
            'section' => $comment->section ?? 'general',
            'createdAt' => $comment->created_at->toISOString(),
        ], 201);
    }

    public function destroy(Comment $comment): JsonResponse
    {
        if ($comment->user_id !== Auth::id() && ! Auth::user()->isAdmin()) {
            abort(403);
        }
        $comment->delete();

        return response()->json(['message' => 'Comment deleted']);
    }
}
