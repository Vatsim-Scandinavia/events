<?php

use App\Http\Controllers\Admin\ApproveIntegrationRunController;
use App\Http\Controllers\Admin\ControllerAccessController;
use App\Http\Controllers\Admin\EventTypesController;
use App\Http\Controllers\Admin\FirsController;
use App\Http\Controllers\Admin\IntegrationsController;
use App\Http\Controllers\Admin\RoleAssignmentsController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\SiteSettingsController;
use App\Http\Controllers\Admin\SyncIntegrationFeatureController;
use App\Http\Controllers\Admin\TestIntegrationConnectionController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Auth\HandleSignInProviderCallbackController;
use App\Http\Controllers\Auth\RedirectToSignInProviderController;
use App\Http\Controllers\Auth\SessionsController;
use App\Http\Controllers\EventsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShiftBookingsController;
use App\Http\Controllers\Staff\EventCancellationsController;
use App\Http\Controllers\Staff\EventManagementController;
use App\Http\Controllers\Staff\EventPublicationsController;
use App\Http\Controllers\Staff\OccurrenceCancellationsController;
use App\Http\Controllers\Staff\PreviewEventScheduleController;
use App\Http\Controllers\Staff\RepeatIntervalsController;
use App\Http\Controllers\Staff\RosterPublicationsController;
use App\Http\Controllers\Staff\StaffingController;
use App\Http\Controllers\Staff\StaffingPlansController;
use App\Http\Controllers\StaffingInterestsController;
use App\Http\Middleware\RedirectToCurrentEventUrl;
use App\Models\Event;
use Illuminate\Support\Facades\Route;

// Events are linked by ID and slug, e.g. 42-copenhagen-fly-in (see Event::getRouteKey). Starting
// with digits also keeps /events/create and /events/schedule from being read as events.
Route::pattern('event', '[0-9]+(?:-[a-z0-9-]*)?');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('events', [EventsController::class, 'index'])->name('events.index');
Route::get('events/{event}', [EventsController::class, 'show'])->middleware(RedirectToCurrentEventUrl::class)->name('events.show');

Route::middleware('guest')->group(function () {
    Route::middleware('throttle:signIn')->group(function () {
        // Only a sign-in provider that is set up answers; the others return 404.
        Route::get('auth/{provider}', RedirectToSignInProviderController::class)->name('auth.redirect');
        Route::get('auth/{provider}/callback', HandleSignInProviderCallbackController::class)->name('auth.callback');
    });

    Route::get('sign-in', [SessionsController::class, 'create'])->name('login');
});

Route::middleware(['auth', 'throttle:signedIn'])->group(function () {
    Route::post('logout', [SessionsController::class, 'destroy'])->name('logout');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    // Temporary (307), so a save from a page opened before the move keeps its method and data,
    // and browsers don't cache it past a rollback.
    Route::redirect('settings', '/profile', 307);

    Route::post('occurrences/{occurrence}/shifts/{shift}/booking', [ShiftBookingsController::class, 'store'])->name('bookings.store');
    Route::delete('bookings/{booking}', [ShiftBookingsController::class, 'destroy'])->name('bookings.destroy');

    Route::put('occurrences/{occurrence}/interest', [StaffingInterestsController::class, 'update'])->name('interest.update');
    Route::delete('occurrences/{occurrence}/interest', [StaffingInterestsController::class, 'destroy'])->name('interest.destroy');

    // Creating events anywhere lets someone in, checked here so it's refused before the input is
    // validated; the FIR the new event goes to is checked by EventRequest's fir_id rule.
    Route::middleware('can:create,'.Event::class)->group(function () {
        Route::get('events/create', [EventManagementController::class, 'create'])->name('events.create');
        Route::post('events', [EventManagementController::class, 'store'])->name('events.store');
        // The dates a schedule gives a new event, previewed on the form.
        Route::post('events/schedule', PreviewEventScheduleController::class)->name('events.schedule');
    });

    // The repeat intervals the event form offers for a first date, when creating or editing an event.
    Route::get('events/repeat-intervals', [RepeatIntervalsController::class, 'index'])->name('repeatIntervals.index');

    // Editing, deleting, publishing and cancelling an event or its dates are checked by EventPolicy's
    // update, delete, publish and cancel against the event's own FIR: in the controller or, where
    // input is sent, in EventScheduleRequest before it's validated.
    Route::get('events/{event}/edit', [EventManagementController::class, 'edit'])->middleware(RedirectToCurrentEventUrl::class)->name('events.edit');
    Route::put('events/{event}', [EventManagementController::class, 'update'])->name('events.update');
    Route::delete('events/{event}', [EventManagementController::class, 'destroy'])->name('events.destroy');
    Route::post('events/{event}/schedule', PreviewEventScheduleController::class)->name('events.editSchedule');
    Route::post('events/{event}/publish', [EventPublicationsController::class, 'store'])->name('events.publish');
    Route::post('events/{event}/cancel', [EventCancellationsController::class, 'store'])->name('events.cancel');
    Route::delete('events/{event}/cancel', [EventCancellationsController::class, 'destroy'])->name('events.restore');
    Route::post('occurrences/{occurrence}/cancel', [OccurrenceCancellationsController::class, 'store'])->name('occurrences.cancel');
    Route::delete('occurrences/{occurrence}/cancel', [OccurrenceCancellationsController::class, 'destroy'])->name('occurrences.restore');

    // Checked by EventPolicy's manageStaffing in the controller, against the event's own FIR.
    Route::get('events/{event}/staffing', [StaffingController::class, 'edit'])->middleware(RedirectToCurrentEventUrl::class)->name('staffing.edit');
    Route::put('events/{event}/staffing', [StaffingController::class, 'update'])->name('staffing.update');
    Route::put('events/{event}/staffing/plan', [StaffingPlansController::class, 'update'])->name('staffing.plan');
    Route::post('occurrences/{occurrence}/roster/publish', [RosterPublicationsController::class, 'store'])->name('roster.publish');
    Route::delete('occurrences/{occurrence}/roster/publish', [RosterPublicationsController::class, 'destroy'])->name('roster.unpublish');

    Route::prefix('admin')->name('admin.')->group(function () {
        // Checked by UserPolicy in the controller. Giving and taking away roles and Controller
        // Access also needs seeing the user, checked here so it's refused before the input is
        // validated; where they may do it is decided by RoleAssignmentPolicy and
        // ControllerAccessPolicy.
        Route::get('users', [UsersController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [UsersController::class, 'edit'])->name('users.edit');
        Route::middleware('can:view,user')->group(function () {
            Route::post('users/{user}/roles', [RoleAssignmentsController::class, 'store'])->name('users.roles.store');
            Route::delete('users/{user}/roles/{roleAssignment}', [RoleAssignmentsController::class, 'destroy'])->scopeBindings()->name('users.roles.destroy');
            Route::post('users/{user}/controller-access', [ControllerAccessController::class, 'store'])->name('users.controllerAccess.store');
            Route::delete('users/{user}/controller-access/{controllerAccess}', [ControllerAccessController::class, 'destroy'])->scopeBindings()->name('users.controllerAccess.destroy');
        });

        // Checked by RolePolicy in the controller.
        Route::resource('roles', RolesController::class)->except('show');
        // Checked by FirPolicy in the controller.
        Route::resource('firs', FirsController::class)->except('show');
        // Checked by EventTypePolicy in the controller.
        Route::resource('event-types', EventTypesController::class)->except('show')->names('eventTypes')->parameters(['event-types' => 'eventType']);
        // Checked by IntegrationSettingPolicy in the controller.
        Route::get('integrations', [IntegrationsController::class, 'index'])->name('integrations.index');
        Route::get('integrations/{integration}', [IntegrationsController::class, 'edit'])->name('integrations.edit');
        Route::put('integrations/{integration}', [IntegrationsController::class, 'update'])->name('integrations.update');
        Route::post('integrations/{integration}/test', TestIntegrationConnectionController::class)->name('integrations.test');
        Route::post('integrations/{integration}/features/{feature}/sync', SyncIntegrationFeatureController::class)->name('integrations.sync');
        Route::post('integrations/{integration}/runs/{run}/approve', ApproveIntegrationRunController::class)->name('integrations.approve');

        // Checked by SiteSettingPolicy, in the controller when opened and in SiteSettingsRequest when saved.
        Route::get('settings', [SiteSettingsController::class, 'edit'])->name('settings.edit');
        // POST, as the form is sent as multipart when it carries a logo.
        Route::post('settings', [SiteSettingsController::class, 'update'])->name('settings.update');
    });
});
