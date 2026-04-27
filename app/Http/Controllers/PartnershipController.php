<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Partnership;
use App\Models\User;

class PartnershipController extends Controller
{
    // GET /api/partners/search?q=...&role=...
    public function search(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:255',
            'role' => 'nullable|in:innovator,investor',
        ]);

        $query = User::where('id', '!=', $request->user()->id)
            ->select('id', 'name', 'email', 'role', 'bio', 'avatar_url');

        if ($request->filled('q')) {
            $search = $request->q;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        $users = $query->limit(50)->get();

        // Attach partnership status for each user
        $userId = $request->user()->id;
        $partnerships = Partnership::where(function ($q) use ($userId) {
            $q->where('requester_id', $userId)->orWhere('requested_id', $userId);
        })->get()->keyBy(function ($item) use ($userId) {
            return $item->requester_id === $userId ? $item->requested_id : $item->requester_id;
        });

        $users = $users->map(function ($u) use ($partnerships, $userId) {
            $p = $partnerships->get($u->id);
            $u->partnership_status = $p ? $p->status : null;
            $u->partnership_id = $p ? $p->id : null;
            $u->is_partner = $p && $p->status === 'accepted';
            $u->is_request_sent = $p && $p->status === 'pending' && $p->requester_id === $userId;
            $u->is_request_received = $p && $p->status === 'pending' && $p->requested_id === $userId;
            return $u;
        });

        return response()->json(['users' => $users]);
    }

    // POST /api/partners/request/{userId}
    public function sendRequest(Request $request, $userId)
    {
        $requested = User::findOrFail($userId);

        if ($requested->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot partner with yourself.'], 422);
        }

        $existing = Partnership::where(function ($q) use ($request, $userId) {
            $q->where('requester_id', $request->user()->id)->where('requested_id', $userId);
        })->orWhere(function ($q) use ($request, $userId) {
            $q->where('requester_id', $userId)->where('requested_id', $request->user()->id);
        })->first();

        if ($existing) {
            if ($existing->status === 'accepted') {
                return response()->json(['message' => 'You are already partners.'], 422);
            }
            if ($existing->status === 'pending') {
                return response()->json(['message' => 'A partnership request already exists.'], 422);
            }
            if ($existing->status === 'declined') {
                $existing->status = 'pending';
                $existing->requester_id = $request->user()->id;
                $existing->requested_id = $userId;
                $existing->save();
                return response()->json(['message' => 'Partnership request sent.', 'partnership' => $existing]);
            }
        }

        $partnership = Partnership::create([
            'requester_id' => $request->user()->id,
            'requested_id' => $userId,
            'status' => 'pending',
        ]);

        return response()->json(['message' => 'Partnership request sent.', 'partnership' => $partnership], 201);
    }

    // PUT /api/partners/{id}/accept
    public function acceptRequest(Request $request, $id)
    {
        $partnership = Partnership::findOrFail($id);

        if ($partnership->requested_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $partnership->status = 'accepted';
        $partnership->save();

        return response()->json(['message' => 'Partnership accepted.', 'partnership' => $partnership]);
    }

    // PUT /api/partners/{id}/decline
    public function declineRequest(Request $request, $id)
    {
        $partnership = Partnership::findOrFail($id);

        if ($partnership->requested_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $partnership->status = 'declined';
        $partnership->save();

        return response()->json(['message' => 'Partnership declined.', 'partnership' => $partnership]);
    }

    // DELETE /api/partners/{id}
    public function removePartner(Request $request, $id)
    {
        $partnership = Partnership::findOrFail($id);

        if ($partnership->requester_id !== $request->user()->id && $partnership->requested_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $partnership->delete();

        return response()->json(['message' => 'Partner removed.']);
    }

    // GET /api/partners
    public function myPartners(Request $request)
    {
        $userId = $request->user()->id;

        $acceptedIds = Partnership::where(function ($q) use ($userId) {
            $q->where('requester_id', $userId)->orWhere('requested_id', $userId);
        })->where('status', 'accepted')->get()->map(function ($p) use ($userId) {
            return $p->requester_id === $userId ? $p->requested_id : $p->requester_id;
        });

        $partners = User::whereIn('id', $acceptedIds)
            ->select('id', 'name', 'email', 'role', 'bio', 'avatar_url')
            ->get();

        // Attach partnership_id
        $partners = $partners->map(function ($user) use ($userId) {
            $p = Partnership::where(function ($q) use ($userId, $user) {
                $q->where('requester_id', $userId)->where('requested_id', $user->id);
            })->orWhere(function ($q) use ($userId, $user) {
                $q->where('requester_id', $user->id)->where('requested_id', $userId);
            })->where('status', 'accepted')->first();
            $user->partnership_id = $p ? $p->id : null;
            return $user;
        });

        return response()->json(['partners' => $partners]);
    }

    // GET /api/partners/requests
    public function myRequests(Request $request)
    {
        $userId = $request->user()->id;

        $pendingRequests = Partnership::with('requester:id,name,role,avatar_url')
            ->where('requested_id', $userId)
            ->where('status', 'pending')
            ->get();

        return response()->json(['requests' => $pendingRequests]);
    }

    // GET /api/partners/sent
    public function sentRequests(Request $request)
    {
        $userId = $request->user()->id;

        $sentRequests = Partnership::with('requested:id,name,role,avatar_url')
            ->where('requester_id', $userId)
            ->where('status', 'pending')
            ->get();

        return response()->json(['requests' => $sentRequests]);
    }

    // GET /api/partners/status/{userId}
    public function getStatus(Request $request, $userId)
    {
        $partnership = Partnership::where(function ($q) use ($request, $userId) {
            $q->where('requester_id', $request->user()->id)->where('requested_id', $userId);
        })->orWhere(function ($q) use ($request, $userId) {
            $q->where('requester_id', $userId)->where('requested_id', $request->user()->id);
        })->first();

        if (!$partnership) {
            return response()->json(['status' => null]);
        }

        return response()->json([
            'status' => $partnership->status,
            'partnership_id' => $partnership->id,
            'is_requester' => $partnership->requester_id === $request->user()->id,
        ]);
    }

    // PUT /api/partners/{id}/cancel - Cancel a sent request
    public function cancelRequest(Request $request, $id)
    {
        $partnership = Partnership::findOrFail($id);
        
        // Check if user is the one who sent the request
        if ($partnership->requester_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized. You did not send this request.'], 403);
        }
        
        // Only pending requests can be cancelled
        if ($partnership->status !== 'pending') {
            return response()->json(['message' => 'Request already processed and cannot be cancelled.'], 422);
        }
        
        $partnership->delete();
        
        return response()->json(['message' => 'Request cancelled successfully']);
    }

    // Alternative method name for admin - gets all partnerships for a specific user
    public function getUserPartnerships($id)
    {
        $user = User::findOrFail($id);
        
        // All partnerships involving this user
        $allPartnerships = Partnership::where('requester_id', $id)
            ->orWhere('requested_id', $id)
            ->with(['requester', 'requested'])
            ->get();
        
        $pendingFromOthers = [];
        $requestedToOthers = [];
        $partners = [];
        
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