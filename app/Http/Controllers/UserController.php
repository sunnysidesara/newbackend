<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Post;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Conversation;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    // GET /api/users/{id} — get profile
    public function show($id)
    {
        $user = User::findOrFail($id);
        return response()->json(['user' => $user->makeHidden(['password', 'remember_token'])]);
    }

    // PUT /api/users/{id} — update own profile
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $request->validate([
            'name'   => 'sometimes|string|max:255',
            'email'  => 'sometimes|string|email|unique:users,email,' . $id,
            'bio'    => 'nullable|string|max:1000',
            'status' => 'nullable|in:looking_for_investor,looking_to_collaborate,open_to_connect',
            'role'   => 'sometimes|in:innovator,investor',
        ]);

        $user->update($request->only(['name', 'email', 'bio', 'status', 'role']));

        return response()->json(['user' => $user->makeHidden(['password', 'remember_token'])]);
    }

    // GET /api/users/{id}/posts — get all posts by a user
    public function posts($id)
    {
        User::findOrFail($id);

        $posts = Post::with('user:id,name,role')
            ->where('user_id', $id)
            ->latest()
            ->get();

        return response()->json(['posts' => $posts]);
    }

    // PUT /api/users/{id}/password — update password
    public function updatePassword(Request $request, $id)
    {
        $user = User::findOrFail($id);
        
        if ($user->id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }
        
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);
        
        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }
        
        $user->password = Hash::make($request->new_password);
        $user->save();
        
        return response()->json(['message' => 'Password updated successfully.']);
    }

    // POST /api/verify-password — verify user's password for account deletion
    public function verifyPassword(Request $request)
    {
        $user = $request->user();
        
        $request->validate([
            'password' => 'required|string',
        ]);
        
        if (!Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Incorrect password'], 401);
        }
        
        return response()->json(['message' => 'Password verified successfully']);
    }

    // DELETE /api/users/{id} — delete own account
    public function destroy(Request $request, $id)
    {
        $user = User::findOrFail($id);
        
        if ($user->id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }
        
        // 🔴 FIX: Prevent admin from deleting their account
        if ($user->is_admin) {
            $adminCount = User::where('is_admin', true)->count();
            
            if ($adminCount === 1) {
                return response()->json([
                    'message' => 'You are the only admin. Please assign another admin first before deleting your account.'
                ], 422);
            }
            
            // Prevent ANY admin from deleting themselves through settings
            return response()->json([
                'message' => 'Admin accounts cannot be deleted. Please contact another admin to remove your admin privileges first.'
            ], 403);
        }
        
        // Only non-admin users can delete themselves
        // Delete user's posts
        Post::where('user_id', $user->id)->delete();
        
        // Delete user's comments
        Comment::where('user_id', $user->id)->delete();
        
        // Delete user's messages (both sent and received)
        Message::where('sender_id', $user->id)->orWhere('receiver_id', $user->id)->delete();
        
        // Delete user's conversations
        Conversation::where('user_one', $user->id)->orWhere('user_two', $user->id)->delete();
        
        // Delete the user's tokens
        $user->tokens()->delete();
        
        // Delete the user
        $user->delete();
        
        return response()->json(['message' => 'Account deleted successfully.']);
    }
}