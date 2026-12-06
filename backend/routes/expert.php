<?php

use Expert\Application\Http\Controllers\Admin\AdminController;
use Expert\Application\Http\Controllers\AuthController;
use Expert\Application\Http\Controllers\JobApplicationController;
use Expert\Application\Http\Controllers\Manager\DashboardController;
use Expert\Application\Http\Controllers\Manager\DiscountManagementController;
use Expert\Application\Http\Controllers\Manager\ExpertManagementController;
use Expert\Application\Http\Controllers\Manager\HallManagementController;
use Expert\Application\Http\Controllers\Manager\HallServicesManagementController;
use Expert\Application\Http\Controllers\Manager\JobOfferController as ManagerJobOfferController;
use Expert\Application\Http\Controllers\Manager\ServiceManagementController;
use Expert\Application\Http\Controllers\MyServiceController;
use Expert\Application\Http\Controllers\ProfileController;
use Expert\Application\Http\Controllers\ReservationManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')
    ->name('auth.')
    ->controller(AuthController::class)
    ->group(function () {
        Route::post('register', 'register')->name('register');
        Route::post('send_otp', 'sendOtp')->name('sendOtp')->middleware('throttle:otp');
        Route::post('login_with_otp', 'loginWithOtp')->name('loginWithOtp')->middleware('throttle:login');
        Route::post('login_with_password', 'loginWithPassword')->name('loginWithPassword')->middleware('throttle:login');
        Route::post('logout', 'logout')->middleware('auth:expert')->name('logout');
    });

Route::prefix('profile')
    ->name('profile.')
    ->middleware(['auth:expert'])
    ->controller(ProfileController::class)
    ->whereNumber('hall')
    ->group(function () {
        Route::get('info', 'info')->name('info');
        Route::post('complete', 'complete')->name('complete');
        Route::post('update', 'update')->name('update');
        Route::post('change_password', 'changePassword')->name('changePassword');
        Route::post('upload_portfolio', 'uploadPortfolio')->name('uploadPortfolio');
        Route::post('define_role', 'defineRole')->name('defineRole');
        Route::get('my_halls', 'myHalls')->name('myHalls');
        Route::post('define_working_hours/{hall}', 'defineWorkingHour')->name('defineWorkingHour');
    });

Route::prefix('halls')
    ->name('hall.')
    ->middleware(['auth:expert', 'role:manager|admin'])
    ->controller(HallManagementController::class)
    ->whereNumber('hall')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{hall}', 'show')->name('show')->withoutMiddleware('role:manager|admin')->can('hall.view', 'hall');
        Route::post('/{hall}', 'update')->name('update')->can('hall.update', 'hall');
        Route::delete('/{hall}', 'destroy')->name('destroy')->can('hall.delete', 'hall');
        Route::get('/services/{hall}', 'services')->name('services')->withoutMiddleware('role:manager|admin')->can('hall.view', 'hall');
        Route::get('/working_hours/{hall}', 'workingHours')->name('workingHours')->withoutMiddleware(['auth:expert', 'role:manager|admin']);
        Route::post('/define_working_hours/{hall}', 'defineWorkingHours')->name('defineWorkingHours')->can('hall.update', 'hall');
    });

Route::prefix('reservations')
    ->name('reservation.')
    ->middleware(['auth:expert'])
    ->controller(ReservationManagementController::class)
    ->whereNumber(['hall', 'reservation', 'expert'])
    ->group(function () {
        Route::get('/{hall}', 'index')->name('index')->can('reservation.view', 'hall');
        Route::post('/{hall}', 'store')->name('store')->can('reservation.store', 'hall');
        Route::get('/{hall}/experts', 'bookableExperts')->name('experts')->can('reservation.experts', 'hall');
        Route::get('/{hall}/experts/{expert}/free_slots', 'freeSlots')->name('freeSlots')->can('reservation.experts', 'hall');
        Route::get('/details/{reservation}', 'show')->name('show')->can('reservation.show', 'reservation');
        Route::post('/{hall}/{reservation}', 'update')->name('update')->can('reservation.update', ['hall', 'reservation']);
        Route::delete('/{hall}/{reservation}', 'destroy')->name('destroy')->can('reservation.delete', ['hall', 'reservation']);
    });

Route::prefix('my_services')
    ->name('myService.')
    ->middleware(['auth:expert'])
    ->controller(MyServiceController::class)
    ->whereNumber(['hall', 'expertService'])
    ->group(function () {
        Route::get('/{hall}', 'index')->name('index')->can('hall.view', 'hall');
        Route::post('/{hall}', 'store')->name('store');
        Route::get('/show/{expertService}', 'show')->name('show')->can('myService.show', 'expertService');
        Route::post('/update/{expertService}', 'update')->name('update')->can('myService.update', 'expertService');
        Route::delete('/delete/{expertService}', 'destroy')->name('destroy')->can('myService.delete', 'expertService');
    });

Route::prefix('service_categories')
    ->name('service_categories.')
    ->middleware(['auth:expert'])
    ->controller(ServiceManagementController::class)
    ->whereNumber('category')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/{category}', 'show')->name('show');

        // The catalog is shared by every salon: only a platform admin may change it.
        Route::middleware('role:admin')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/{category}', 'update')->name('update');
            Route::delete('/{category}', 'destroy')->name('destroy');
        });
    });

Route::prefix('staff')
    ->name('staff.')
    ->middleware(['auth:expert', 'role:manager|admin'])
    ->controller(ExpertManagementController::class)
    ->whereNumber(['hall', 'expert'])
    ->group(function () {
        Route::get('/list/{hall}', 'staffList')->name('list')->where('hall', '[0-9]+')->can('staff.view', 'hall');
        Route::get('/{hall}', 'index')->name('index')->can('staff.view', 'hall');
        Route::post('/{hall}', 'store')->name('store')->can('staff.store', 'hall');
        Route::get('/details/{expert}', 'show')->name('show');
        Route::post('/{hall}/{expert}', 'toggleActivation')->name('toggleActivation')->can('staff.toggleActivation', ['hall', 'expert']);
        Route::delete('/{hall}/{expert}', 'destroy')->name('destroy')->can('staff.delete', ['hall', 'expert']);
    });

Route::prefix('services')
    ->name('services.')
    ->middleware(['auth:expert', 'role:manager|admin'])
    ->controller(HallServicesManagementController::class)
    ->whereNumber(['hall', 'hallService'])
    ->group(function () {
        Route::get('/{hall}', 'index')->name('index')->can('hallService.view', 'hall');
        Route::post('/{hall}', 'store')->name('store')->can('hallService.store', 'hall');
        Route::get('/show/{hallService}', 'show')->name('show')->can('hallService.show', 'hallService');
        Route::post('/update/{hallService}', 'update')->name('update')->can('hallService.update', 'hallService');
        Route::delete('/delete/{hallService}', 'destroy')->name('destroy')->can('hallService.delete', 'hallService');
    });

// Platform admin. Work on a single hall (edit, delete, staff, services, discounts,
// reservations, dashboard) uses the manager routes, which admit an admin on any hall.
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth:expert', 'role:admin'])
    ->controller(AdminController::class)
    ->whereNumber('hall')
    ->group(function () {
        Route::get('/overview', 'overview')->name('overview');
        Route::get('/halls', 'halls')->name('halls');
        Route::post('/halls', 'storeHall')->name('storeHall');
        Route::post('/halls/{hall}/activation', 'setHallActive')->name('setHallActive');
        Route::get('/experts', 'experts')->name('experts');
        Route::get('/customers', 'customers')->name('customers');
    });

Route::prefix('dashboard')
    ->name('dashboard.')
    ->middleware(['auth:expert'])
    ->controller(DashboardController::class)
    ->whereNumber(['hall', 'user'])
    ->group(function () {
        Route::get('/{hall}/summary', 'summary')->name('summary')->can('dashboard.view', 'hall');
        Route::get('/{hall}/timeline', 'timeline')->name('timeline')->can('dashboard.view', 'hall');
        Route::get('/{hall}/experts', 'experts')->name('experts')->can('dashboard.view', 'hall');
        Route::get('/{hall}/services', 'services')->name('services')->can('dashboard.view', 'hall');
        Route::get('/{hall}/customers', 'customers')->name('customers')->can('dashboard.view', 'hall');
        Route::get('/{hall}/customers/{user}', 'customer')->name('customer')->can('dashboard.view', 'hall');
    });

Route::prefix('discounts')
    ->name('discount.')
    ->middleware(['auth:expert'])
    ->controller(DiscountManagementController::class)
    ->whereNumber(['hall', 'discount'])
    ->group(function () {
        Route::get('/{hall}', 'index')->name('index')->can('discount.view', 'hall');
        Route::post('/{hall}', 'store')->name('store')->can('discount.store', 'hall');
        Route::get('/details/{hall}/{discount}', 'show')->name('show')->can('discount.show', ['hall', 'discount']);
        Route::post('/{hall}/{discount}', 'update')->name('update')->can('discount.update', ['hall', 'discount']);
        Route::delete('/{hall}/{discount}', 'destroy')->name('destroy')->can('discount.delete', ['hall', 'discount']);
    });

Route::prefix('job_offers')
    ->name('job_offers.')
    ->middleware(['auth:expert', 'role:manager|admin'])
    ->controller(ManagerJobOfferController::class)
    ->whereNumber(['hall', 'jobOffer', 'application'])
    ->group(function () {
        Route::get('/{hall}', 'index')->name('index')->can('jobOffer.view', 'hall');
        Route::post('/{hall}', 'store')->name('store')->can('jobOffer.store', 'hall');
        Route::get('/details/{jobOffer}', 'show')->name('show')->can('jobOffer.show', 'jobOffer');
        Route::post('/update/{jobOffer}', 'update')->name('update')->can('jobOffer.update', 'jobOffer');
        Route::delete('/delete/{jobOffer}', 'destroy')->name('destroy')->can('jobOffer.delete', 'jobOffer');
        Route::get('/applications/{jobOffer}', 'applications')->name('applications')->can('jobOffer.applications', 'jobOffer');
        Route::post('/accept/{application}', 'acceptApplication')->name('acceptApplication')->can('jobOffer.acceptApplication', 'application');
        Route::post('/reject/{application}', 'rejectApplication')->name('rejectApplication')->can('jobOffer.rejectApplication', 'application');
    });

Route::prefix('jobs')
    ->name('jobs.')
    ->middleware(['auth:expert', 'role:expert|admin'])
    ->controller(JobApplicationController::class)
    ->whereNumber('jobOffer')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/my_applications', 'myApplications')->name('myApplications');
        Route::get('/{jobOffer}', 'show')->name('show');
        Route::post('/apply/{jobOffer}', 'apply')->name('apply');
    });
