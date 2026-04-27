<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Post;

class PostController extends Controller
{
    // GET /api/posts — returns all posts with user info for feed
    public function index(Request $request)
    {
        $posts = Post::with('user:id,name,role')
            ->latest()
            ->get();

        return response()->json(['posts' => $posts]);
    }

    // POST /api/posts — create new post
    public function store(Request $request)
    {
        $request->validate([
            'title'  => 'required|string|max:255',
            'body'   => 'required|string',
            'status' => 'nullable|in:seeking_investment,open_to_collaborate,sharing_idea',
        ]);

        $post = Post::create([
            'user_id' => $request->user()->id,
            'title'   => $request->title,
            'body'    => $request->body,
            'status'  => $request->status,
        ]);

        $post->load('user:id,name,role');

        return response()->json(['post' => $post], 201);
    }

    // GET /api/posts/{id} — single post with user
    public function show($id)
    {
        $post = Post::with('user:id,name,role')->findOrFail($id);

        return response()->json(['post' => $post]);
    }

    // PUT /api/posts/{id} — update post (owner only)
    public function update(Request $request, $id)
    {
        $post = Post::findOrFail($id);

        if ($post->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $request->validate([
            'title'  => 'sometimes|string|max:255',
            'body'   => 'sometimes|string',
            'status' => 'nullable|in:seeking_investment,open_to_collaborate,sharing_idea',
        ]);

        $post->update($request->only(['title', 'body', 'status']));
        
        // ✅ FIX: Load user data before returning
        $post->load('user:id,name,role');

        return response()->json(['post' => $post]);
    }

    // DELETE /api/posts/{id} — delete post (owner only)
    public function destroy(Request $request, $id)
    {
        $post = Post::findOrFail($id);

        if ($post->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $post->delete();

        return response()->json(['message' => 'Post deleted.']);
    }
}