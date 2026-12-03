<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\MyPropertyController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyImageController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');

// Públicas: token opcional, inválido conta como visitante (seção 3.5)
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:refresh')->name('refresh');

// Sem auth:jwt: com o JWT expirado, o logout ainda aceita o refresh_token no corpo
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// /featured e /neighborhoods antes de /{property} (seção 8.1)
Route::get('/properties', [PropertyController::class, 'index'])->name('properties.index');
Route::get('/properties/featured', [PropertyController::class, 'featured'])->name('properties.featured');
Route::get('/properties/neighborhoods', [PropertyController::class, 'neighborhoods'])->name('properties.neighborhoods');
Route::get('/properties/{property}', [PropertyController::class, 'show'])->whereNumber('property')->name('properties.show');
Route::post('/properties/{property}/views', [PropertyController::class, 'registerView'])
    ->whereNumber('property')
    ->middleware('throttle:views')
    ->name('properties.views');

// Sinal de "estou no site" a cada 30 s por aba (seção 10). Fora do limite geral de 60/min por IP,
// senão, com CGNAT, os sinais de muita gente no mesmo IP gastariam o limite das outras rotas
Route::post('/presence', PresenceController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:presence')
    ->name('presence');

Route::get('/profiles', [ProfileController::class, 'index'])->name('profiles.index');
Route::get('/profiles/{username}', [ProfileController::class, 'show'])->name('profiles.show');

Route::post('/leads', [LeadController::class, 'store'])->middleware('throttle:leads')->name('leads.store');

Route::middleware('auth:jwt')->group(function () {
    Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');

    Route::get('/user', [AccountController::class, 'show'])->name('user.show');
    Route::put('/user', [AccountController::class, 'update'])->name('user.update');
    Route::post('/user/avatar', [AccountController::class, 'storeAvatar'])->name('user.avatar.store');
    Route::delete('/user/avatar', [AccountController::class, 'destroyAvatar'])->name('user.avatar.destroy');

    Route::post('/properties', [PropertyController::class, 'store'])->name('properties.store');
    Route::put('/properties/{property}', [PropertyController::class, 'update'])->whereNumber('property')->name('properties.update');
    Route::delete('/properties/{property}', [PropertyController::class, 'destroy'])->whereNumber('property')->name('properties.destroy');
    Route::post('/properties/{property}/images', [PropertyImageController::class, 'store'])->whereNumber('property')->name('properties.images.store');
    Route::delete('/properties/{property}/images/{image}', [PropertyImageController::class, 'destroy'])
        ->whereNumber(['property', 'image'])
        ->name('properties.images.destroy');

    Route::get('/my-properties', [MyPropertyController::class, 'index'])->name('my-properties.index');
    Route::get('/my-properties/stats', [MyPropertyController::class, 'stats'])->name('my-properties.stats');

    Route::get('/my-leads', [LeadController::class, 'mine'])->name('leads.mine');
    Route::patch('/leads/{lead}', [LeadController::class, 'update'])->whereNumber('lead')->name('leads.update');

    Route::prefix('admin')->name('admin.')->middleware('can:admin')->group(function () {
        Route::get('/stats', Admin\StatsController::class)->name('stats');
        Route::get('/presence', Admin\PresenceController::class)->name('presence');
        Route::get('/users', [Admin\UserController::class, 'index'])->name('users');
        Route::post('/users/{user}/suspend', [Admin\UserController::class, 'suspend'])->whereNumber('user')->name('users.suspend');
        Route::post('/users/{user}/unsuspend', [Admin\UserController::class, 'unsuspend'])->whereNumber('user')->name('users.unsuspend');
        Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
        Route::get('/properties', [Admin\PropertyController::class, 'index'])->name('properties.index');
        Route::get('/properties/{property}', [Admin\PropertyController::class, 'show'])->whereNumber('property')->name('properties.show');
        Route::post('/properties/{property}/approve', [Admin\PropertyController::class, 'approve'])->whereNumber('property')->name('properties.approve');
        Route::post('/properties/{property}/reject', [Admin\PropertyController::class, 'reject'])->whereNumber('property')->name('properties.reject');
        Route::put('/properties/{property}/featured', [Admin\PropertyController::class, 'featured'])->whereNumber('property')->name('properties.featured');
    });
});
