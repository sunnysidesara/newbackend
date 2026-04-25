<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Comment;
use App\Models\Post;

class CommentController extends Controller
{
    // GET /api/posts/{post_id}/comments
    public function index($post_id)
    {
        // Verify post exists
        Post::findOrFail($post_id);

        $comments = Comment::with('user:id,name')
            ->where('post_id', $post_id)
            ->latest()
            ->get();

        return response()->json(['comments' => $comments]);
    }

    // POST /api/posts/{post_id}/comments
    public function store(Request $request, $post_id)
    {
        Post::findOrFail($post_id);

        $request->validate([
            'body' => 'required|string|max:1000',
        ]);

        $comment = Comment::create([
            'post_id' => $post_id,
            'user_id' => $request->user()->id,
            'body'    => $request->body,
        ]);

        $comment->load('user:id,name');

        return response()->json(['comment' => $comment], 201);
    }

    // DELETE /api/comments/{id}
    public function destroy(Request $request, $id)
    {
        $comment = Comment::findOrFail($id);

        if ($comment->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $comment->delete();

        return response()->json(['message' => 'Comment deleted.']);
    }
}