<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\AdminController;

// Public routes — no token needed
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// Protected routes — requires ventur_token from frontend
Route::middleware('auth:sanctum')->group(function () {
    // Auth
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me',      [AuthController::class, 'me']);

    // Posts — CRUD
    Route::get('/posts',         [PostController::class, 'index']);
    Route::post('/posts',        [PostController::class, 'store']);
    Route::get('/posts/{id}',    [PostController::class, 'show']);
    Route::put('/posts/{id}',    [PostController::class, 'update']);
    Route::delete('/posts/{id}', [PostController::class, 'destroy']);

    // Comments — CRUD
    Route::get('/posts/{post_id}/comments',    [CommentController::class, 'index']);
    Route::post('/posts/{post_id}/comments',   [CommentController::class, 'store']);
    Route::delete('/comments/{id}',            [CommentController::class, 'destroy']);

    // Search route (must come before {id} routes)
    Route::get('/users/search', [MessageController::class, 'searchUsers']);

    // Users
    Route::get('/users/{id}',       [UserController::class, 'show']);
    Route::put('/users/{id}',       [UserController::class, 'update']);
    Route::get('/users/{id}/posts', [UserController::class, 'posts']);
    Route::put('/users/{id}/password', [UserController::class, 'updatePassword']);
    Route::delete('/users/{id}', [UserController::class, 'destroy']);


    // Messages
    Route::get('/conversations', [MessageController::class, 'conversations']);
    Route::get('/conversations/{userId}/messages', [MessageController::class, 'messages']);
    Route::post('/conversations/{userId}/send', [MessageController::class, 'send']);
    Route::post('/messages/{messageId}/read', [MessageController::class, 'markAsRead']);
    Route::delete('/conversations/{id}', [MessageController::class, 'destroy']);
    Route::delete('/messages/{id}', [MessageController::class, 'destroyMessage']);

    // Admin routes (protected by admin middleware)
    Route::middleware(['admin'])->prefix('admin')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users', [AdminController::class, 'createUser']);
        Route::put('/users/{id}/role', [AdminController::class, 'updateRole']);
        Route::put('/users/{id}', [AdminController::class, 'updateUser']);
        Route::put('/users/{id}/password', [AdminController::class, 'resetPassword']);
        Route::delete('/users/{id}', [AdminController::class, 'deleteUser']);
        Route::get('/posts', [AdminController::class, 'allPosts']);
        Route::delete('/posts/{id}', [AdminController::class, 'deletePost']);
        Route::put('/posts/{id}', [AdminController::class, 'updatePost']);
        Route::get('/messages', [AdminController::class, 'allMessages']);
        Route::delete('/messages/{id}', [AdminController::class, 'deleteMessage']);
        Route::get('/comments', [AdminController::class, 'allComments']);
        Route::delete('/comments/{id}', [AdminController::class, 'deleteComment']);
    });
});