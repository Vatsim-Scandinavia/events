import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import AppLayout from '@/layouts/AppLayout';

const page = vi.hoisted(() => ({ current: {} }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => page.current,
    router: {},
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
}));

// A response from the server, which always brings new flash and errors objects.
function respondWith({ success, errors = {} }: { success?: string; errors?: Record<string, string> }) {
    page.current = {
        url: '/events',
        flash: { success },
        props: {
            errors: { ...errors },
            vacc: { name: 'Test vACC', logo: null },
            auth: { user: null, signIn: { page: '/login', label: 'Sign in with VATSIM' } },
        },
    };
}

// A closed notice stays until its closing animation ends, which jsdom doesn't run.
function finishClosing(role: 'status' | 'alert') {
    // Without AnimationEvent, which jsdom lacks, React listens for the prefixed name.
    fireEvent(screen.getByRole(role), new Event('webkitAnimationEnd', { bubbles: true }));
}

describe('AppLayout notices', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        cleanup();
        vi.useRealTimers();
    });

    it('takes a success message away after a while', () => {
        respondWith({ success: 'Saved.' });
        render(<AppLayout>Page</AppLayout>);
        expect(screen.getByRole('status').textContent).toBe('Saved.');

        act(() => vi.advanceTimersByTime(6000));
        finishClosing('status');

        expect(screen.queryByRole('status')).toBeNull();
    });

    it('starts the time over when the same message comes twice in a row', () => {
        respondWith({ success: 'Saved.' });
        const { rerender } = render(<AppLayout>Page</AppLayout>);
        act(() => vi.advanceTimersByTime(4000));

        respondWith({ success: 'Saved.' });
        rerender(<AppLayout>Page</AppLayout>);
        act(() => vi.advanceTimersByTime(4000));
        finishClosing('status');

        expect(screen.getByRole('status').textContent).toBe('Saved.');
    });

    it('shows a dismissed message again when the next response repeats it', () => {
        respondWith({ success: 'Saved.' });
        const { rerender } = render(<AppLayout>Page</AppLayout>);
        fireEvent.click(screen.getByLabelText('Dismiss'));
        finishClosing('status');
        expect(screen.queryByRole('status')).toBeNull();

        respondWith({ success: 'Saved.' });
        rerender(<AppLayout>Page</AppLayout>);

        expect(screen.getByRole('status').textContent).toBe('Saved.');
    });

    it('keeps an error until it is dismissed', () => {
        respondWith({ errors: { booking: 'That shift is taken.' } });
        render(<AppLayout>Page</AppLayout>);

        act(() => vi.advanceTimersByTime(60_000));
        finishClosing('alert');
        expect(screen.getByRole('alert').textContent).toBe('That shift is taken.');

        fireEvent.click(screen.getByLabelText('Dismiss'));
        finishClosing('alert');
        expect(screen.queryByRole('alert')).toBeNull();
    });
});
