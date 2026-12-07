<?php

use Illuminate\Support\Facades\Route;
use User\Application\Http\Controllers\AuthController;
use User\Application\Http\Controllers\DiscountManagementController;
use User\Application\Http\Controllers\FavoriteHallController;
use User\Application\Http\Controllers\HomePageController;
use User\Application\Http\Controllers\ProfileController;
use User\Application\Http\Controllers\ReservationManagementController;

Route::prefix('home')
    ->name('home.')
    ->controller(HomePageController::class)
    ->whereNumber('hall')
    ->group(function () {
        Route::get('halls', 'hallsInArea')->name('hallsInArea');
        Route::get('halls/{hall}', 'hallDetails')->name('hallDetails');
        Route::get('halls/services/{hall}', 'hallServices')->name('hallServices');
    });

Route::prefix('auth')
    ->name('auth.')
    ->controller(AuthController::class)
    ->group(function () {
        Route::post('register', 'register')->name('register');
        Route::post('send_otp', 'sendOtp')->name('sendOtp')->middleware('throttle:otp');
        Route::post('login_with_otp', 'loginWithOtp')->name('loginWithOtp')->middleware('throttle:login');
        Route::post('login_with_password', 'loginWithPassword')->name('loginWithPassword')->middleware('throttle:login');
        Route::post('logout', 'logout')->middleware('auth:user')->name('logout');
    });

Route::prefix('profile')
    ->name('profile.')
    ->middleware('auth:user')
    ->controller(ProfileController::class)
    ->group(function () {
        Route::get('info', 'info')->name('info');
        Route::post('complete', 'complete')->name('complete');
        Route::post('edit', 'edit')->name('edit');
        Route::post('change_password', 'changePassword')->name('changePassword');
        Route::post('change_avatar', 'changeAvatar')->name('changeAvatar');
    });

Route::prefix('reservations')
    ->name('reservation.')
    ->middleware('auth:user')
    ->controller(ReservationManagementController::class)
    ->whereNumber(['hall', 'expert', 'reservation'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/staff/schedule', 'staffSchedule')->name('staffSchedule');
        Route::get('/staff/{hall}', 'staff')->name('staff');
        Route::get('/staff/working_hours/{hall}/{expert}', 'staffWorkingHours')->name('staffWorkingHours');
        Route::get('/{reservation}', 'show')->name('show')->can('userReservation.show', 'reservation');
        Route::post('/{reservation}', 'update')->name('update')->can('userReservation.update', 'reservation');
        Route::delete('/{reservation}', 'destroy')->name('destroy')->can('userReservation.delete', 'reservation');
    });

Route::prefix('favorites')
    ->name('favorite.')
    ->middleware('auth:user')
    ->controller(FavoriteHallController::class)
    ->whereNumber('hall')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{hall}', 'store')->name('store');
        Route::delete('/{hall}', 'destroy')->name('destroy');
    });

Route::prefix('discounts')
    ->name('discount.')
    ->middleware('auth:user')
    ->controller(DiscountManagementController::class)
    ->whereNumber('discount')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/available', 'available')->name('available');
        Route::get('/{discount}', 'show')->name('show')->can('userDiscount.show', 'discount');
    });
