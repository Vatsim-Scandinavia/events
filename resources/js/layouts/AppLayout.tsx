import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, CircleAlert, CircleCheck, CircleUser, LogOut, Menu, Plane, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { ConfirmProvider } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn, signInUrl } from '@/lib/utils';
import type { AuthUser } from '@/types/inertia';

type AppLayoutProps = {
    children: ReactNode;
};

type NavigationItem = { label: string; href: string; section?: string };

const navigation: NavigationItem[] = [{ label: 'Events', href: '/events' }];

// Rows in the phone menu are 44px tall, the recommended size for a touch target.
const menuItemClass =
    'rounded-lg px-3 py-3 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground';

// Errors that aren't tied to a form field, raised by sign-in and the staffing and role rules on the server.
const generalErrorKeys = ['booking', 'interest', 'roster', 'staffing', 'role', 'fir', 'cancel'];

export default function AppLayout({ children }: AppLayoutProps) {
    const { vacc, auth } = usePage().props;
    const { url } = usePage();
    const [menuOpen, setMenuOpen] = useState(false);
    const admin = auth.user?.can.viewAnyUser ? '/admin/users' : null;
    const links = admin ? [...navigation, { label: 'Admin', href: admin, section: '/admin' }] : navigation;

    function isActive(item: NavigationItem) {
        const section = item.section ?? item.href;

        return url === section || url.startsWith(`${section}/`) || url.startsWith(`${section}?`);
    }

    return (
        <ConfirmProvider>
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="sticky top-0 z-40 border-b bg-navbar/80 backdrop-blur [--border:var(--navbar-border)]">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                        {/* Never wraps: a long vACC name is cut short with an ellipsis before the header overflows. */}
                        <Link href="/" title={vacc.name} className="flex min-w-0 items-center gap-2 font-semibold">
                            {vacc.logo ? (
                                // Decorative: the vACC's name is right next to it.
                                <img src={vacc.logo} alt="" className="size-8 shrink-0 object-contain" />
                            ) : (
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-icon">
                                    <Plane className="size-4" />
                                </span>
                            )}
                            <span className="flex min-w-0 flex-col leading-tight whitespace-nowrap">
                                <span className="truncate">{vacc.name}</span>
                                <span className="text-xs font-normal text-muted-foreground">Event Hub</span>
                            </span>
                        </Link>

                        <nav
                            aria-label="Main"
                            className="hidden items-center gap-6 text-sm text-muted-foreground md:flex"
                        >
                            {links.map((item) => (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={isActive(item) ? 'page' : undefined}
                                    className={cn(
                                        'transition-colors hover:text-foreground',
                                        isActive(item) && 'text-foreground',
                                    )}
                                >
                                    {item.label}
                                </Link>
                            ))}
                        </nav>

                        <div className="flex shrink-0 items-center gap-2 sm:gap-3">
                            {auth.user ? (
                                <UserMenu user={auth.user} />
                            ) : (
                                <Button size="sm" asChild>
                                    {/* To the sign-in page, then back here. On phones the provider is left out for room. */}
                                    <Link href={signInUrl(auth.signIn.page, url)} aria-label={auth.signIn.label}>
                                        <span className="sm:hidden">Sign in</span>
                                        <span className="hidden sm:inline">{auth.signIn.label}</span>
                                    </Link>
                                </Button>
                            )}

                            <Popover open={menuOpen} onOpenChange={setMenuOpen}>
                                <PopoverTrigger asChild>
                                    <Button variant="ghost" size="icon" className="md:hidden" aria-label="Open menu">
                                        <Menu />
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent align="end" className="w-60 p-2">
                                    <nav aria-label="Main" className="flex flex-col">
                                        {links.map((item) => (
                                            <Link
                                                key={item.href}
                                                href={item.href}
                                                onClick={() => setMenuOpen(false)}
                                                aria-current={isActive(item) ? 'page' : undefined}
                                                className={cn(
                                                    menuItemClass,
                                                    isActive(item) && 'bg-accent text-foreground',
                                                )}
                                            >
                                                {item.label}
                                            </Link>
                                        ))}
                                    </nav>
                                </PopoverContent>
                            </Popover>
                        </div>
                    </div>
                </header>

                <Notices />

                <main className="flex-1">{children}</main>

                <footer className="border-t">
                    <div className="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-8 text-sm text-muted-foreground sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                        <p>{vacc.name} Event Hub · Part of the VATSIM network</p>
                        <p>For flight simulation use only. Not for real-world navigation.</p>
                    </div>
                </footer>
            </div>
        </ConfirmProvider>
    );
}

// Who is signed in, as VATSIM knows them, with their profile and sign-out tucked behind their name.
// Roles are on the profile page: listed here they crowded the header for people with many.
function UserMenu({ user }: { user: AuthUser }) {
    const standing = [user.rating, user.subdivision].filter(Boolean).join(' · ');
    const details = [user.cid, user.rating, user.subdivision].filter(Boolean).join(' · ');

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" className="h-auto gap-2 px-2 py-1.5" aria-label={`User menu for ${user.name}`}>
                    <CircleUser className="size-5 sm:hidden" />
                    <span className="hidden flex-col text-right text-sm leading-tight font-normal sm:flex">
                        {user.name}
                        {standing && <span className="text-xs text-muted-foreground tabular-nums">{standing}</span>}
                    </span>
                    <ChevronDown className="hidden text-muted-foreground sm:block" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-60">
                <DropdownMenuLabel className="flex flex-col gap-0.5 font-normal">
                    <span className="text-sm font-medium text-foreground">{user.name}</span>
                    {details && <span className="tabular-nums">{details}</span>}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href="/profile">
                        <CircleUser />
                        Profile
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => router.post('/logout')}>
                    <LogOut />
                    Sign out
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

// How long a success message stays up. Errors stay until they're dismissed.
const successDuration = 6000;

// The outcome of the last action: a success message or a rule the server refused it on.
// Floats over the page, so it doesn't push the content down.
function Notices() {
    const { flash, props } = usePage();
    const error = generalErrorKeys.map((key) => props.errors[key]).find(Boolean);
    const message = error ?? flash.success;
    // What is on screen, kept after it closes until it has eased out.
    const [notice, setNotice] = useState<{ message: string; isError: boolean } | null>(null);
    const [open, setOpen] = useState(false);

    const [seen, setSeen] = useState<{ flash: typeof flash; errors: typeof props.errors } | null>(null);

    // Every response brings new flash and errors objects, so the same message twice in a row shows again.
    if (seen?.flash !== flash || seen.errors !== props.errors) {
        setSeen({ flash, errors: props.errors });
        setOpen(!!message);

        if (message) {
            setNotice({ message, isError: !!error });
        }
    }

    // Each message is a new notice, so a repeated one starts the time over.
    useEffect(() => {
        if (!open || !notice || notice.isError) {
            return;
        }

        const timer = setTimeout(() => setOpen(false), successDuration);

        return () => clearTimeout(timer);
    }, [open, notice]);

    if (!notice) {
        return null;
    }

    return (
        <div className="pointer-events-none fixed inset-x-0 top-20 z-30 flex justify-center px-4">
            <div
                role={notice.isError ? 'alert' : 'status'}
                onAnimationEnd={() => !open && setNotice(null)}
                className={cn(
                    'flex w-full max-w-md items-start gap-3 rounded-lg bg-popover px-3 py-2.5 text-sm shadow-lg ring-1',
                    // Without motion the animation still runs, instantly, so its end still takes the notice away.
                    'duration-200 motion-reduce:duration-0',
                    open
                        ? 'pointer-events-auto animate-in ease-out fade-in slide-in-from-top-4'
                        : 'animate-out ease-in fill-mode-forwards fade-out slide-out-to-top-4',
                    notice.isError ? 'text-destructive ring-destructive/50' : 'text-success ring-success/50',
                )}
            >
                {notice.isError ? (
                    <CircleAlert className="mt-0.5 size-4 shrink-0" />
                ) : (
                    <CircleCheck className="mt-0.5 size-4 shrink-0" />
                )}
                <p className="flex-1">{notice.message}</p>
                <button
                    type="button"
                    onClick={() => setOpen(false)}
                    aria-label="Dismiss"
                    className="opacity-70 hover:opacity-100"
                >
                    <X className="size-4" />
                </button>
            </div>
        </div>
    );
}
