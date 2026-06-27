<?php

use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\AssignmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CoachController;
use App\Http\Controllers\Api\V1\DietPlanController;
use App\Http\Controllers\Api\V1\GymController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PricingPlanController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\WorkoutVideoController;
use Illuminate\Support\Facades\Route;

/*
 * MartialPro API v1 — consumed by the Next.js web console and the Flutter app.
 * `auth:sanctum` authenticates; `tenant` binds the gym scope (must follow auth);
 * `role:...` gates staff/superadmin actions.
 */
Route::prefix('v1')->group(function () {
    // ---- Public auth ----------------------------------------------------
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/resend-otp', [AuthController::class, 'resendOtp']);
    Route::post('auth/verify-otp', [AuthController::class, 'verifyOtp']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/login-otp', [AuthController::class, 'loginOtp']);

    // ---- Authenticated --------------------------------------------------
    Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        // Gym registration (owner, pre-gym) + own-gym settings.
        Route::post('gyms/register', [GymController::class, 'register']);
        Route::get('gyms/me', [GymController::class, 'showMine']);
        Route::patch('gyms/me', [GymController::class, 'updateMine']);

        // Staff (owner/admin) domain.
        Route::middleware('role:owner,admin')->group(function () {
            Route::get('members', [MemberController::class, 'index']);
            Route::post('members', [MemberController::class, 'store']);
            Route::get('memberships/{membership}', [MemberController::class, 'showMembership']);
            Route::patch('memberships/{membership}', [MemberController::class, 'updateMembership']);
            Route::patch('memberships/{membership}/subscription', [MemberController::class, 'assignSubscription']);
            Route::delete('memberships/{membership}', [MemberController::class, 'deactivate']);
            Route::post('memberships/{membership}/payments', [PaymentController::class, 'store']);
            Route::get('payments', [PaymentController::class, 'index']);

            Route::post('pricing-plans', [PricingPlanController::class, 'store']);
            Route::get('pricing-plans/{pricing_plan}', [PricingPlanController::class, 'show']);
            Route::patch('pricing-plans/{pricing_plan}', [PricingPlanController::class, 'update']);
            Route::delete('pricing-plans/{pricing_plan}', [PricingPlanController::class, 'destroy']);

            Route::post('content/videos', [WorkoutVideoController::class, 'store']);
            Route::delete('content/videos/{video}', [WorkoutVideoController::class, 'destroy']);
            Route::post('content/diet-plans', [DietPlanController::class, 'store']);
            Route::delete('content/diet-plans/{diet_plan}', [DietPlanController::class, 'destroy']);

            // Branches
            Route::post('branches', [BranchController::class, 'store']);
            Route::patch('branches/{branch}', [BranchController::class, 'update']);
            Route::delete('branches/{branch}', [BranchController::class, 'destroy']);

            // Coaches + assignments
            Route::post('coaches', [CoachController::class, 'store']);
            Route::patch('coaches/{coach}', [CoachController::class, 'update']);
            Route::delete('coaches/{coach}', [CoachController::class, 'destroy']);
            Route::post('assignments', [AssignmentController::class, 'store']);
            Route::delete('assignments/{assignment}', [AssignmentController::class, 'destroy']);

            // Applications
            Route::post('applications/{application}/approve', [ApplicationController::class, 'approve']);
            Route::post('applications/{application}/reject', [ApplicationController::class, 'reject']);

            // Reports
            Route::get('reports/overview', [ReportController::class, 'overview']);
            Route::get('reports/analytics', [ReportController::class, 'analytics']);
        });

        // Readable by any member of the gym.
        Route::get('pricing-plans', [PricingPlanController::class, 'index']);
        Route::get('content/videos', [WorkoutVideoController::class, 'index']);
        Route::get('content/diet-plans', [DietPlanController::class, 'index']);
        Route::get('branches', [BranchController::class, 'index']);
        Route::get('coaches', [CoachController::class, 'index']);
        Route::get('assignments', [AssignmentController::class, 'index']);
        Route::get('applications', [ApplicationController::class, 'index']);

        // Notifications (own).
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/gym-registration', [NotificationController::class, 'gymRegistration']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);

        // Superadmin platform console.
        Route::middleware('role:superadmin')->group(function () {
            Route::get('admin/gyms', [GymController::class, 'index']);
            Route::get('admin/gyms/{gym}', [GymController::class, 'show']);
            Route::post('admin/gyms/{gym}/approve', [GymController::class, 'approve']);
            Route::post('admin/gyms/{gym}/reject', [GymController::class, 'reject']);
            Route::post('admin/gyms/{gym}/suspend', [GymController::class, 'suspend']);
        });
    });
});

// Signed, unauthenticated streaming URLs for media (dev/local disk).
Route::get('content/videos/{video}/stream', [WorkoutVideoController::class, 'stream'])
    ->middleware('signed')
    ->name('content.videos.stream');
Route::get('content/diet-plans/{diet_plan}/image', [DietPlanController::class, 'image'])
    ->middleware('signed')
    ->name('content.diet.image');
