<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Post;
use App\Models\Comment;
use App\Models\Message;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    /**
     * Dashboard stats
     */
    public function dashboard()
    {
        $totalUsers = User::count();
        $totalPosts = Post::count();
        $totalComments = Comment::count();
        $totalMessages = Message::count();
        
        $postsByStatus = [
            'sharing_idea' => Post::where('status', 'sharing_idea')->count(),
            'open_to_collaborate' => Post::where('status', 'open_to_collaborate')->count(),
            'seeking_investment' => Post::where('status', 'seeking_investment')->count(),
        ];
        
        // Top contributors (users with most posts)
        $topContributors = User::withCount('posts')
            ->orderBy('posts_count', 'desc')
            ->limit(10)
            ->get(['id', 'name', 'email', 'role']);
        
        // Add posts_count to each user
        foreach ($topContributors as $user) {
            $user->posts_count = $user->posts_count;
        }
        
        // Recent posts
        $recentPosts = Post::with('user:id,name,email,role')
            ->latest()
            ->limit(10)
            ->get();
        
        // Recent users
        $recentUsers = User::latest()
            ->limit(10)
            ->get(['id', 'name', 'email', 'role', 'created_at']);
        
        return response()->json([
            'total_users' => $totalUsers,
            'total_posts' => $totalPosts,
            'total_comments' => $totalComments,
            'total_messages' => $totalMessages,
            'posts_by_status' => $postsByStatus,
            'top_contributors' => $topContributors,
            'recent_posts' => $recentPosts,
            'recent_users' => $recentUsers,
        ]);
    }
    
    /**
     * Get all users (admin view)
     */
    public function users()
    {
        $users = User::orderBy('created_at', 'desc')
            ->get(['id', 'name', 'email', 'role', 'is_admin', 'created_at']);
        
        return response()->json(['users' => $users]);
    }
    
    /**
     * Create a new user (admin)
     */
    public function createUser(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|unique:users',
            'password' => 'required|string|min:8',
            'role' => 'required|in:innovator,investor',
            'is_admin' => 'sometimes|boolean',
        ]);
        
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'is_admin' => $request->is_admin ?? false,
        ]);
        
        return response()->json([
            'user' => $user,
            'message' => 'User created successfully'
        ], 201);
    }
    
    /**
     * Update user role (admin)
     */
    public function updateRole(Request $request, $id)
    {
        $user = User::findOrFail($id);
        
        $request->validate([
            'role' => 'required|in:innovator,investor',
            'is_admin' => 'sometimes|boolean',
        ]);
        
        $user->update([
            'role' => $request->role,
            'is_admin' => $request->is_admin ?? $user->is_admin,
        ]);
        
        return response()->json([
            'user' => $user,
            'message' => 'User role updated successfully'
        ]);
    }
    
    /**
     * Delete a user (admin)
     */
    public function deleteUser($id)
    {
        $user = User::findOrFail($id);
        
        // Prevent admin from deleting themselves
        if ($user->id === auth()->id()) {
            return response()->json([
                'message' => 'You cannot delete your own account'
            ], 403);
        }
        
        // Delete user's posts
        Post::where('user_id', $user->id)->delete();
        
        // Delete user's comments
        Comment::where('user_id', $user->id)->delete();
        
        // Delete user's messages
        Message::where('sender_id', $user->id)->orWhere('receiver_id', $user->id)->delete();
        
        $user->delete();
        
        return response()->json([
            'message' => 'User deleted successfully'
        ]);
    }
    
    /**
     * Get all posts (admin view)
     */
    public function allPosts()
    {
        $posts = Post::with('user:id,name,email,role')
            ->latest()
            ->get();
        
        return response()->json(['posts' => $posts]);
    }
    
    /**
     * Delete any post (admin)
     */
    public function deletePost($id)
    {
        $post = Post::findOrFail($id);
        $post->delete();
        
        return response()->json([
            'message' => 'Post deleted successfully'
        ]);
    }

public function resetPassword(Request $request, $id)
{
    $user = User::findOrFail($id);
    
    $request->validate([
        'password' => 'required|string|min:8',
    ]);
    
    $user->password = Hash::make($request->password);
    $user->save();
    
    return response()->json(['message' => 'Password reset successfully']);
}

public function updateUser(Request $request, $id)
{
    $user = User::findOrFail($id);
    
    $request->validate([
        'email' => 'required|email|unique:users,email,' . $id,
        'password' => 'nullable|string|min:8',
    ]);
    
    $user->email = $request->email;
    
    if ($request->filled('password')) {
        $user->password = Hash::make($request->password);
    }
    
    $user->save();
    
    return response()->json(['user' => $user, 'message' => 'User updated']);
}

/**
 * Get all messages (admin view)
 */
public function allMessages()
{
    $messages = Message::with(['sender', 'receiver', 'conversation'])
        ->latest()
        ->get();
    
    return response()->json(['messages' => $messages]);
}

/**
 * Delete any message (admin)
 */
public function deleteMessage($id)
{
    $message = Message::findOrFail($id);
    $message->delete();
    
    return response()->json(['message' => 'Message deleted successfully']);
}

/**
 * Get all comments (admin view)
 */
public function allComments()
{
    $comments = Comment::with(['user', 'post'])
        ->latest()
        ->get();
    
    return response()->json(['comments' => $comments]);
}

/**
 * Delete any comment (admin)
 */
// Delete any comment (admin)
public function deleteComment($id)
{
    $comment = Comment::findOrFail($id);
    $comment->delete();
    
    return response()->json(['message' => 'Comment deleted successfully.']);
}

/**
 * Update any post (admin)
 */
public function updatePost(Request $request, $id)
{
    $post = Post::findOrFail($id);
    
    $request->validate([
        'title' => 'required|string|max:255',
        'body' => 'required|string',
        'status' => 'required|in:sharing_idea,open_to_collaborate,seeking_investment',
    ]);
    
    $post->update([
        'title' => $request->title,
        'body' => $request->body,
        'status' => $request->status,
    ]);
    
    $post->load('user:id,name,email,role');
    
    return response()->json(['post' => $post, 'message' => 'Post updated successfully']);
}

}