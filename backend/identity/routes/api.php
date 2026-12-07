<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InternalOrganizationController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationInvitationController;
use App\Http\Controllers\Api\V1\OrganizationMemberController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Identity Service API — v1
|--------------------------------------------------------------------------
| Every route here is served under /api/v1 and always answers in JSON.
| "jwt" = auth:api + rejection of tokens issued before a password change.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/health', HealthController::class)->name('health');

    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->name('register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        // Not behind "jwt" on purpose: an expired token may still be refreshed
        // inside the refresh window; the service validates it.
        Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');

        Route::post('/forgot-password', [PasswordController::class, 'forgot'])
            ->middleware('throttle:forgot-password')->name('forgot-password');
        Route::post('/reset-password', [PasswordController::class, 'reset'])->name('reset-password');

        Route::middleware('jwt')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        });
    });

    Route::middleware('jwt')->group(function () {
        Route::get('/me', [UserController::class, 'me'])->name('me');

        Route::get('/users', [UserController::class, 'index'])->middleware('type:admin')->name('users.index');
        // Admin or the user themself (UserPolicy). Non-UUID ids are a plain 404.
        Route::get('/users/{user}', [UserController::class, 'show'])->whereUuid('user')->name('users.show');

        // ADR-013 — organizations, memberships by role and invitations.
        Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
        Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');

        Route::prefix('organizations/{organization}')->whereUuid(['organization', 'user', 'invitation'])
            ->name('organizations.')->scopeBindings()->group(function () {
                Route::get('/', [OrganizationController::class, 'show'])->name('show');
                Route::patch('/', [OrganizationController::class, 'update'])->name('update');
                Route::delete('/', [OrganizationController::class, 'destroy'])->name('destroy');
                Route::post('/transfer-ownership', [OrganizationController::class, 'transferOwnership'])->name('transfer');

                Route::get('/members', [OrganizationMemberController::class, 'index'])->name('members.index');
                Route::patch('/members/{user}', [OrganizationMemberController::class, 'update'])->name('members.update');
                Route::delete('/members/{user}', [OrganizationMemberController::class, 'destroy'])->name('members.destroy');

                Route::get('/invitations', [OrganizationInvitationController::class, 'index'])->name('invitations.index');
                Route::post('/invitations', [OrganizationInvitationController::class, 'store'])
                    ->middleware('throttle:invitations')->name('invitations.store');
                Route::delete('/invitations/{invitation}', [OrganizationInvitationController::class, 'destroy'])->name('invitations.destroy');
            });

        Route::get('/me/invitations', [OrganizationInvitationController::class, 'mine'])->name('me.invitations');
        Route::post('/invitations/{invitation}/accept', [OrganizationInvitationController::class, 'accept'])
            ->whereUuid('invitation')->name('invitations.accept');
        Route::post('/invitations/{invitation}/decline', [OrganizationInvitationController::class, 'decline'])
            ->whereUuid('invitation')->name('invitations.decline');
    });

    // Service-to-service (Commerce, Evidence). Never exposed to the front-end.
    Route::middleware('service')->prefix('internal')->name('internal.')->group(function () {
        Route::get('/organizations/{organization}/members/{user}', [InternalOrganizationController::class, 'membership'])
            ->whereUuid(['organization', 'user'])->name('organizations.membership');
    });
});
