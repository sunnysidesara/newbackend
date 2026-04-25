<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

class MessageController extends Controller
{
    // Get all conversations for the authenticated user (filter out hidden ones)
    public function conversations(Request $request)
    {
        $userId = $request->user()->id;
        
        $conversations = Conversation::where(function($q) use ($userId) {
                $q->where('user_one', $userId)
                  ->orWhere('user_two', $userId);
            })
            ->where(function($q) use ($userId) {
                $q->whereNull('hidden_for')
                  ->orWhereJsonDoesntContain('hidden_for', $userId);
            })
            ->with(['userOne', 'userTwo'])
            ->orderBy('last_message_at', 'desc')
            ->get();
        
        // Add visible messages for each conversation
        foreach ($conversations as $conversation) {
            $visibleMessages = Message::where('conversation_id', $conversation->id)
                ->where(function($q) use ($userId) {
                    $q->where(function($sub) use ($userId) {
                        $sub->where('sender_id', $userId)
                            ->where('deleted_by_sender', false);
                    })->orWhere(function($sub) use ($userId) {
                        $sub->where('receiver_id', $userId)
                            ->where('deleted_by_receiver', false);
                    });
                })
                ->get();
            
            $conversation->messages = $visibleMessages;
            // Add last message for preview
            $conversation->last_message = $visibleMessages->last();
        }
        
        return response()->json(['conversations' => $conversations]);
    }
    
    public function messages(Request $request, $userId)
    {
        $currentUserId = $request->user()->id;
        
        $conversation = Conversation::where(function($q) use ($currentUserId, $userId) {
            $q->where('user_one', $currentUserId)->where('user_two', $userId);
        })->orWhere(function($q) use ($currentUserId, $userId) {
            $q->where('user_one', $userId)->where('user_two', $currentUserId);
        })->first();
        
        if (!$conversation) {
            return response()->json(['messages' => []]);
        }
        
        // Mark messages as read
        Message::where('conversation_id', $conversation->id)
            ->where('receiver_id', $currentUserId)
            ->update(['is_read' => true, 'read_at' => now()]);
        
        $messages = Message::where('conversation_id', $conversation->id)
            ->where(function($q) use ($currentUserId) {
                $q->where(function($sub) use ($currentUserId) {
                    $sub->where('sender_id', $currentUserId)
                        ->where('deleted_by_sender', false);
                })->orWhere(function($sub) use ($currentUserId) {
                    $sub->where('receiver_id', $currentUserId)
                        ->where('deleted_by_receiver', false);
                });
            })
            ->with(['sender', 'receiver'])
            ->orderBy('created_at', 'asc')
            ->get();
        
        return response()->json(['messages' => $messages]);
    }
    
    // Send a message to a user
    public function send(Request $request, $userId)
    {
        $request->validate([
            'message' => 'required|string|max:1000',
        ]);
        
        $currentUserId = $request->user()->id;
        $receiverId = $userId;
        
        // Find or create conversation
        $conversation = Conversation::where(function($q) use ($currentUserId, $receiverId) {
            $q->where('user_one', $currentUserId)->where('user_two', $receiverId);
        })->orWhere(function($q) use ($currentUserId, $receiverId) {
            $q->where('user_one', $receiverId)->where('user_two', $currentUserId);
        })->first();
        
        if (!$conversation) {
            $conversation = Conversation::create([
                'user_one' => $currentUserId,
                'user_two' => $receiverId,
                'last_message_at' => now(),
            ]);
        }
        
        // Create message
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $currentUserId,
            'receiver_id' => $receiverId,
            'message' => $request->message,
            'is_read' => false,
        ]);
        
        // Update last message time
        $conversation->update(['last_message_at' => now()]);
        
        $message->load(['sender', 'receiver']);
        
        return response()->json(['message' => $message], 201);
    }
    
    // Mark message as read
    public function markAsRead(Request $request, $messageId)
    {
        $message = Message::findOrFail($messageId);
        
        if ($message->receiver_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        $message->update(['is_read' => true, 'read_at' => now()]);
        
        return response()->json(['success' => true]);
    }
    
    // Search users to start a conversation
    public function searchUsers(Request $request)
    {
        $query = $request->input('query');
        
        if (strlen($query) < 2) {
            return response()->json(['users' => []]);
        }
        
        $users = User::where('id', '!=', $request->user()->id)
            ->where(function($q) use ($query) {
                $q->where('name', 'LIKE', "%{$query}%")
                  ->orWhere('email', 'LIKE', "%{$query}%");
            })
            ->limit(10)
            ->get(['id', 'name', 'email', 'role']);
        
        return response()->json(['users' => $users]);
    }
    
    // Hide conversation (not delete) - only for the current user
    public function destroy(Request $request, $id)
    {
        $conversation = Conversation::findOrFail($id);
        $userId = $request->user()->id;
        
        // Check if user is part of this conversation
        if ($conversation->user_one !== $userId && $conversation->user_two !== $userId) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        // Get current hidden_for array or create new one
        $hiddenFor = $conversation->hidden_for ?? [];
        
        // Add current user to hidden_for if not already there
        if (!in_array($userId, $hiddenFor)) {
            $hiddenFor[] = $userId;
            $conversation->hidden_for = $hiddenFor;
            $conversation->save();
        }
        
        return response()->json(['message' => 'Conversation hidden from your view']);
    }
    
    // Delete a single message
    public function destroyMessage(Request $request, $id)
    {
        $message = Message::findOrFail($id);
        $userId = $request->user()->id;
        
        // Check if user is part of this conversation
        $conversation = $message->conversation;
        if ($conversation->user_one !== $userId && $conversation->user_two !== $userId) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        $type = $request->input('type', 'for_me'); // 'for_everyone' or 'for_me'
        
        // If user is the sender and chooses to delete for everyone
        if ($message->sender_id === $userId && $type === 'for_everyone') {
            $message->delete();
            return response()->json(['message' => 'Message permanently deleted', 'type' => 'permanent']);
        }
        
        // Otherwise, hide the message only for this user
        if ($message->sender_id === $userId) {
            $message->deleted_by_sender = true;
        } else {
            $message->deleted_by_receiver = true;
        }
        $message->save();
        
        return response()->json(['message' => 'Message hidden from your view', 'type' => 'hidden']);
    }
}