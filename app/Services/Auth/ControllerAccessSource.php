<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * An Integration feature that decides who has automatic Controller Access, such as a training
 * system's roster sync. Only one is in charge at a time; while one is, the rule for Controller
 * Ratings steps aside.
 *
 * It records its decisions through App\Services\Auth\Controllers (planAutomaticAccess and
 * applyAutomaticAccess), and owns all stored automatic Controller Access, including what an earlier
 * one gave. Manual Controller Access is never its to touch.
 */
interface ControllerAccessSource
{
    /**
     * What Administrators see as deciding Controller Access, e.g. "Control Center’s roster sync".
     */
    public function controllerAccessSourceName(): string;

    /**
     * Whether it has decided anything yet, e.g. synced at least once. Until it has, the rule for
     * Controller Ratings keeps deciding, so switching a feature on never takes Controller Access
     * away before it knows who should have it.
     */
    public function hasDecided(): bool;

    /**
     * Bring the user's automatic Controller Access up to date, as they sign in.
     */
    public function syncController(User $user): void;
}
