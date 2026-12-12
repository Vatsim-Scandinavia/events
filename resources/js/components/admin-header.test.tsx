import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AdminHeader } from '@/components/admin-header';
import type { AuthUser } from '@/types/inertia';

type Ability = keyof AuthUser['can'];

const page = vi.hoisted(() => ({ props: {}, url: '/admin' }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
}));

const noAbilities: AuthUser['can'] = {
    createEvent: false,
    viewAnyUser: false,
    viewAnyRole: false,
    viewAnyFir: false,
    viewAnyEventType: false,
    viewAnyIntegration: false,
    updateSiteSettings: false,
};

const tabs: { label: string; ability: Ability }[] = [
    { label: 'Users', ability: 'viewAnyUser' },
    { label: 'Roles', ability: 'viewAnyRole' },
    { label: 'FIRs', ability: 'viewAnyFir' },
    { label: 'Event types', ability: 'viewAnyEventType' },
    { label: 'Integrations', ability: 'viewAnyIntegration' },
    { label: 'Settings', ability: 'updateSiteSettings' },
];

function renderHeaderFor(can: AuthUser['can']) {
    page.props = {
        auth: {
            user: { id: 1000001, name: 'Test User', cid: 1000001, rating: 'S2', subdivision: 'SCA', can },
        },
    };

    render(<AdminHeader title="Admin" description="Manage the hub." />);
}

function shownTabs(): string[] {
    return screen.queryAllByRole('link').map((link) => link.textContent ?? '');
}

describe('AdminHeader', () => {
    beforeEach(() => {
        // jsdom has no font loading; the header waits on it to scroll the active tab into view.
        Object.defineProperty(document, 'fonts', { value: { ready: Promise.resolve() }, configurable: true });
    });

    afterEach(() => {
        cleanup();
    });

    it.each(tabs)('shows only the $label tab when the user has only $ability', ({ label, ability }) => {
        renderHeaderFor({ ...noAbilities, [ability]: true });

        expect(shownTabs()).toEqual([label]);
    });

    it('shows no tabs to a user without any admin ability', () => {
        renderHeaderFor(noAbilities);

        expect(shownTabs()).toEqual([]);
    });
});
