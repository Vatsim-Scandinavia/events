import { Head, Link, router, usePage } from '@inertiajs/react';
import { CircleAlert, Plane } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { signInUrl } from '@/lib/utils';

// Mirrors the props of App\Http\Controllers\Auth\SessionsController@create.
type SignInProps = {
    // Every Sign-in Provider the Hub has set up.
    providers: { label: string; url: string }[];
    // Where to land afterwards, a path on this site.
    returnTo: string | null;
};

// The test VATSIM members in the Connect sandbox, whom the seeder creates.
const sandboxCids = Array.from({ length: 10 }, (_, index) => 10000001 + index);

export default function SignIn({ providers, returnTo }: SignInProps) {
    const { vacc, errors, environment } = usePage().props;

    return (
        <>
            <Head title="Sign in" />

            <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted px-4 py-10">
                <div className="flex w-full max-w-sm flex-col gap-6">
                    <Link href="/" className="flex items-center gap-2 self-center font-semibold">
                        {vacc.logo ? (
                            // Decorative: the vACC's name is right next to it.
                            <img src={vacc.logo} alt="" className="size-8 shrink-0 object-contain" />
                        ) : (
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-icon">
                                <Plane className="size-4" />
                            </span>
                        )}
                        {vacc.name}
                    </Link>

                    <Card>
                        <CardHeader className="text-center">
                            <CardTitle className="text-xl">Welcome</CardTitle>
                            <CardDescription>
                                Sign in with your VATSIM account to book shifts and follow events.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-2">
                            {errors.signIn && (
                                <p
                                    role="alert"
                                    className="flex items-start gap-2 rounded-lg bg-destructive/10 px-3 py-2.5 text-sm text-destructive ring-1 ring-destructive/30"
                                >
                                    <CircleAlert className="mt-0.5 size-4 shrink-0" />
                                    {errors.signIn}
                                </p>
                            )}
                            {providers.map((provider) => (
                                <Button key={provider.url} className="w-full" asChild>
                                    {/* A full page visit: the sign-in provider is on another origin. */}
                                    <a href={returnTo ? signInUrl(provider.url, returnTo) : provider.url}>
                                        {provider.label}
                                    </a>
                                </Button>
                            ))}
                            {providers.length === 0 && (
                                <p className="text-center text-sm text-muted-foreground">
                                    Sign-in isn’t set up on this Hub yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {environment === 'local' && <DevSignIn returnTo={returnTo} />}
                </div>
            </div>
        </>
    );
}

// Signs in through spatie/laravel-login-link, which refuses outside APP_ENV=local. Its own React
// component needs Ziggy and a vendor/ import, so this posts to its route as its README describes.
function DevSignIn({ returnTo }: { returnTo: string | null }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Development</CardTitle>
                <CardDescription>
                    Sign in as one of the test VATSIM members in the Connect sandbox. Only offered with APP_ENV=local.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-wrap gap-2">
                {sandboxCids.map((cid) => (
                    <Button
                        key={cid}
                        size="sm"
                        variant="outline"
                        onClick={() => router.post('/laravel-login-link-login', { key: cid, redirect_url: returnTo })}
                    >
                        {cid}
                    </Button>
                ))}
            </CardContent>
        </Card>
    );
}
