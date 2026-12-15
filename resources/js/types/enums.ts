// Generated from app/Enums by `php artisan typescript:enums`. Edit the enums, not this file.

// App\Enums\ControllerAccessOrigin
export type ControllerAccessOrigin = 'source' | 'hand';

// App\Enums\ControllerRating
export type ControllerRating = -1 | 0 | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 | 11 | 12;

// App\Enums\IntegrationRunStatus
export type IntegrationRunStatus = 'running' | 'succeeded' | 'failed' | 'held' | 'approved';

// App\Enums\NameDisplay
export type NameDisplay = 'full_name' | 'first_name' | 'cid_only';

// App\Enums\Permission
export type Permission = 'manage-events' | 'manage-staffing' | 'view-events' | 'manage-users';

// App\Enums\RepeatInterval
export type RepeatInterval = 'none' | 'weekly' | 'biweekly' | 'monthly_weekday' | 'monthly_last_weekday';

// App\Enums\SignInProvider
export type SignInProvider = 'vatsim' | 'handover';

// App\Enums\StaffingMode
export type StaffingMode = 'none' | 'open_interest' | 'shifts';

// App\Enums\StaffingRefusal
export type StaffingRefusal = 'draft' | 'other_mode' | 'started' | 'cancelled' | 'not_open_yet' | 'closed' | 'not_next_date' | 'sign_in_needed' | 'not_controller';

// App\Enums\Theme
export type Theme = 'default' | 'vatsca';
