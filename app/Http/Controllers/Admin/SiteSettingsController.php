<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Theme;
use App\Http\Controllers\Controller;
use App\Http\Requests\SiteSettingsRequest;
use App\Models\SiteSetting;
use App\Services\Auth\Controllers;
use App\Services\SiteLogo;
use App\Services\VaccIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Lets Administrators set who the installation belongs to: the vACC's details, its logo and its
 * theme (see SiteSettingPolicy; saving is checked by SiteSettingsRequest).
 *
 * Secrets and keys for other services never appear here; they stay in the environment.
 */
class SiteSettingsController extends Controller
{
    public function edit(VaccIdentity $identity, Controllers $controllers): Response
    {
        Gate::authorize('update', SiteSetting::class);

        $effective = $identity->effective();

        return Inertia::render('Admin/Settings/Edit', [
            'settings' => [
                'name' => $effective['name'],
                'division' => $effective['division'],
                'subdivision' => $effective['subdivision'],
                'website' => $effective['website'],
                'logo' => $effective['logo'],
                'theme' => $identity->theme()->value,
                'autoController' => $identity->accessByRatingIsOn(),
            ],
            'themes' => collect(Theme::cases())->map(fn (Theme $theme) => ['value' => $theme->value, 'label' => $theme->label()]),
            // The Integration feature deciding Controller Access instead of the rule for Controller
            // Ratings.
            'controllerAccessSource' => $controllers->source()?->controllerAccessSourceName(),
            // Who would no longer be able to staff events if Controller Access by Controller Rating
            // were switched off.
            'controllersOnlyByRule' => $controllers->onlyByRuleCount(),
            // Each locked detail and the environment variable it is set by.
            'locked' => collect($identity->locked())->mapWithKeys(fn (string $field) => [$field => VaccIdentity::Fields[$field]]),
        ]);
    }

    public function update(SiteSettingsRequest $request, VaccIdentity $identity, SiteLogo $logos): RedirectResponse
    {
        $previous = $identity->logo();
        $uploaded = $request->hasFile('logo') ? $logos->store($request->file('logo')) : null;

        try {
            $identity->save($request->details());

            if ($uploaded !== null || $request->boolean('remove_logo')) {
                $identity->saveLogo($uploaded);
            }
        } catch (Throwable $exception) {
            // Don't leave a just-uploaded logo behind if the settings couldn't be saved.
            $logos->delete($uploaded);

            throw $exception;
        }

        if ($identity->logo() !== $previous) {
            $logos->delete($previous);
        }

        if ($request->has('theme')) {
            $identity->saveTheme($request->enum('theme', Theme::class));
        }

        // Controller Access by Controller Rating is worked out live, so switching it takes effect
        // at once.
        $identity->switchAccessByRating($request->boolean('auto_controller'));

        Inertia::flash('success', 'The settings are saved.');

        return redirect('/admin/settings');
    }
}
