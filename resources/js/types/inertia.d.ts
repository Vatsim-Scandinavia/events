import '@inertiajs/core';

// Mirrors App\Models\Fir as the site lists it.
export type Fir = {
    icao: string;
    name: string;
};

export type Vacc = {
    name: string;
    division: string | null;
    // VATSIM subdivision code, e.g. SCA.
    subdivision: string | null;
    // The FIRs the vACC covers, by ICAO code.
    firs: Fir[];
    website: string | null;
    // Public URL of the uploaded logo, null when none is set.
    logo: string | null;
};

// Mirrors App\Enums\Permission.
export type PermissionName = 'manage-events' | 'manage-staffing' | 'view-events' | 'manage-users';

// Mirrors the auth props shared by App\Http\Middleware\HandleInertiaRequests.
export type AuthUser = {
    id: number;
    name: string;
    cid: number | null;
    // e.g. "S2", or "OBS" for most pilots.
    rating: string | null;
    // The VATSIM subdivision code, e.g. "SCA"; null outside any subdivision.
    subdivision: string | null;
    // The policy abilities that decide which pages and links show.
    can: Record<
        | 'createEvent'
        | 'viewAnyUser'
        | 'viewAnyRole'
        | 'viewAnyFir'
        | 'viewAnyEventType'
        | 'viewAnyIntegration'
        | 'updateSiteSettings',
        boolean
    >;
};

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            vacc: Vacc;
            // APP_ENV, e.g. 'local' or 'production'.
            environment: string;
            auth: {
                user: AuthUser | null;
                // The sign-in page and the button text.
                signIn: { page: string; label: string };
            };
            // IANA time zone event times are shown in, 'UTC' (zulu) by default.
            displayTimezone: string;
        };
        flashDataType: {
            success?: string;
        };
    }
}
