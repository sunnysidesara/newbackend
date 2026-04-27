<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Post;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Partnership;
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
            'is_admin' => filter_var($request->is_admin ?? false, FILTER_VALIDATE_BOOLEAN),
        ]);
        
        return response()->json([
            'user' => $user->makeHidden(['password', 'remember_token']),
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
        
        // 🔴 FIX: Properly handle boolean conversion
        $isAdmin = $request->has('is_admin') 
            ? filter_var($request->is_admin, FILTER_VALIDATE_BOOLEAN) 
            : $user->is_admin;
        
        $user->update([
            'role' => $request->role,
            'is_admin' => $isAdmin,
        ]);
        
        // Refresh to get updated values
        $user->refresh();
        
        return response()->json([
            'user' => $user->makeHidden(['password', 'remember_token']),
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
        
        // Prevent deleting the only admin
        if ($user->is_admin && User::where('is_admin', true)->count() === 1) {
            return response()->json([
                'message' => 'Cannot delete the only admin user. Please assign another admin first.'
            ], 422);
        }
        
        // Delete user's posts
        Post::where('user_id', $user->id)->delete();
        
        // Delete user's comments
        Comment::where('user_id', $user->id)->delete();
        
        // Delete user's messages
        Message::where('sender_id', $user->id)->orWhere('receiver_id', $user->id)->delete();
        
        // Delete user's conversations
        // Conversation::where('user_one', $user->id)->orWhere('user_two', $user->id)->delete();
        
        // Delete user's tokens
        $user->tokens()->delete();
        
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

    /**
     * Reset user password (admin)
     */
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

    /**
     * Update user email and password (admin)
     */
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
        
        return response()->json([
            'user' => $user->makeHidden(['password', 'remember_token']), 
            'message' => 'User updated'
        ]);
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
    public function deleteComment($id)
    {
        $comment = Comment::findOrFail($id);
        $comment->delete();
        
        return response()->json(['message' => 'Comment deleted successfully']);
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

    /**
     * Get all partnerships (admin view)
     */
    public function allPartnerships()
    {
        $partnerships = Partnership::with(['requester', 'requested'])
            ->orderBy('created_at', 'desc')
            ->get();
        
        return response()->json(['partnerships' => $partnerships]);
    }

    /**
     * Create a partnership (admin)
     */
    public function createPartnership(Request $request)
    {
        $request->validate([
            'user1_id' => 'required|exists:users,id',
            'user2_id' => 'required|exists:users,id|different:user1_id',
        ]);
        
        // Check if partnership already exists
        $existing = Partnership::where(function ($q) use ($request) {
            $q->where('requester_id', $request->user1_id)->where('requested_id', $request->user2_id);
        })->orWhere(function ($q) use ($request) {
            $q->where('requester_id', $request->user2_id)->where('requested_id', $request->user1_id);
        })->first();
        
        if ($existing) {
            if ($existing->status === 'accepted') {
                return response()->json(['message' => 'Partnership already exists'], 422);
            }
            // Update existing pending/declined to accepted
            $existing->status = 'accepted';
            $existing->save();
            return response()->json(['partnership' => $existing, 'message' => 'Partnership created']);
        }
        
        $partnership = Partnership::create([
            'requester_id' => $request->user1_id,
            'requested_id' => $request->user2_id,
            'status' => 'accepted',
        ]);
        
        return response()->json(['partnership' => $partnership, 'message' => 'Partnership created'], 201);
    }

    /**
     * Delete a partnership (admin)
     */
    public function deletePartnership($id)
    {
        $partnership = Partnership::findOrFail($id);
        $partnership->delete();
        
        return response()->json(['message' => 'Partnership removed']);
    }

    /**
     * Search users for admin (exclude current admin)
     */
    public function adminSearchUsers(Request $request)
    {
        $query = $request->get('q');
        
        $users = User::where('id', '!=', $request->user()->id)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('email', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get(['id', 'name', 'email', 'role', 'bio']);
        
        return response()->json(['users' => $users]);
    }

    /**
     * Search users with their partner count (for admin partnerships page)
     */
    public function searchUsersWithPartners(Request $request)
    {
        $query = $request->get('q');
        
        $users = User::where('id', '!=', $request->user()->id)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('email', 'like', "%{$query}%");
            })
            ->limit(20)
            ->get(['id', 'name', 'email', 'role']);
        
        // Add partner count for each user
        $users = $users->map(function ($user) {
            $partnerIds = Partnership::where(function ($q) use ($user) {
                $q->where('requester_id', $user->id)->orWhere('requested_id', $user->id);
            })->where('status', 'accepted')->get()->map(function ($p) use ($user) {
                return $p->requester_id === $user->id ? $p->requested_id : $p->requester_id;
            });
            $user->partners = $partnerIds->count();
            return $user;
        });
        
        return response()->json(['users' => $users]);
    }

    /**
     * Get a user's detailed partner list (for admin)
     */
    public function getUserPartners($id)
    {
        $user = User::findOrFail($id);
        
        $partnerships = Partnership::where(function ($q) use ($id) {
            $q->where('requester_id', $id)->orWhere('requested_id', $id);
        })->where('status', 'accepted')->get();
        
        $partners = $partnerships->map(function ($p) use ($id) {
            $partnerId = $p->requester_id === $id ? $p->requested_id : $p->requester_id;
            $partner = User::find($partnerId);
            return [
                'id' => $partner->id,
                'name' => $partner->name,
                'role' => $partner->role,
                'partnership_id' => $p->id,
                'status' => $p->status,
            ];
        });
        
        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'partners' => $partners,
            ]
        ]);
    }

    public function getUserPartnerships($id)
    {
        $user = User::findOrFail($id);
        
        // All partnerships involving this user
        $allPartnerships = Partnership::where('requester_id', $id)
            ->orWhere('requested_id', $id)
            ->with(['requester', 'requested'])
            ->get();
        
        $pendingFromOthers = []; // Others requested this user (Pending Approval)
        $requestedToOthers = [];  // This user requested others (Requested)
        $partners = [];           // Accepted partnerships (Partners)
        
        foreach ($allPartnerships as $p) {
            if ($p->status === 'accepted') {
                $partners[] = $p;
            } elseif ($p->status === 'pending') {
                if ($p->requested_id === $id) {
                    $pendingFromOthers[] = $p;
                } else {
                    $requestedToOthers[] = $p;
                }
            }
        }
        
        return response()->json([
            'pending_from_others' => $pendingFromOthers,
            'requested_to_others' => $requestedToOthers,
            'partners' => $partners,
        ]);
    }
}