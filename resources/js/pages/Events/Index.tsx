import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronRight, Clock, Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { AirportList, EventTypeBadge } from '@/components/event-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/AppLayout';
import { describeTimezone } from '@/lib/time';
import { cn, rowLink } from '@/lib/utils';
import type { HubEvent } from '@/types/event';

type EventFilters = { fir: string | null; airport: string | null };

type EventsIndexProps = {
    events: HubEvent[];
    filters: EventFilters;
    firs: { icao: string; name: string }[];
    airports: string[];
    canCreate: boolean;
};

export default function EventsIndex({ events, filters, firs, airports, canCreate }: EventsIndexProps) {
    const { vacc, displayTimezone } = usePage().props;
    const months = groupByMonth(events);
    const filtered = filters.fir !== null || filters.airport !== null;

    function visit(next: Partial<EventFilters>) {
        const query = { ...filters, ...next };

        router.get(
            '/events',
            { fir: query.fir || undefined, airport: query.airport || undefined },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Events" />

            <section className="border-b bg-muted/40">
                <div className="mx-auto flex max-w-6xl flex-col items-start gap-6 px-4 py-12 sm:px-6 md:py-16">
                    <div className="flex flex-col gap-4">
                        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">Upcoming events</h1>
                        <p className="max-w-2xl text-lg text-muted-foreground">
                            Everything on the {vacc.name} calendar, soonest first. All times are in{' '}
                            {describeTimezone(displayTimezone)}.
                        </p>
                    </div>
                    <div className="flex w-full flex-col gap-3 sm:flex-row sm:items-center">
                        {/* A Hub with one FIR has nothing to choose between. */}
                        {firs.length > 1 && (
                            <div className="sm:w-56">
                                <NativeSelect
                                    value={filters.fir ?? ''}
                                    onChange={(e) => visit({ fir: e.target.value || null })}
                                    aria-label="Filter by FIR"
                                >
                                    <option value="">All FIRs</option>
                                    {firs.map((fir) => (
                                        <option key={fir.icao} value={fir.icao}>
                                            {fir.icao} {fir.name !== fir.icao ? fir.name : ''}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        )}
                        <div className="sm:w-48">
                            <NativeSelect
                                value={filters.airport ?? ''}
                                onChange={(e) => visit({ airport: e.target.value || null })}
                                aria-label="Filter by airport"
                            >
                                <option value="">All airports</option>
                                {airports.map((airport) => (
                                    <option key={airport} value={airport}>
                                        {airport}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        {canCreate && (
                            <Button asChild className="sm:ml-auto">
                                <Link href="/events/create">
                                    <Plus />
                                    New event
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
            </section>

            <div className="mx-auto flex max-w-6xl flex-col gap-10 px-4 py-12 sm:px-6">
                {months.length > 0 ? (
                    months.map(([month, monthEvents]) => (
                        <section key={month} aria-labelledby={`month-${month}`}>
                            <h2
                                id={`month-${month}`}
                                className="mb-4 flex items-center gap-2 text-sm font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                <CalendarDays className="size-4" />
                                {month}
                                <span className="font-normal normal-case">
                                    · {monthEvents.length} {monthEvents.length === 1 ? 'event' : 'events'}
                                </span>
                            </h2>
                            <div className="overflow-hidden rounded-xl bg-card ring-1 ring-foreground/10">
                                <table className="w-full table-fixed text-sm">
                                    {/* On phones the headings are only for screen readers; the row keeps its column widths but takes no height. */}
                                    <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground max-sm:border-b-0 max-sm:[&_th]:py-0">
                                        <tr>
                                            <th scope="col" className="w-20 px-4 py-3 font-medium">
                                                <span className="max-sm:sr-only">Date</span>
                                            </th>
                                            <th scope="col" className="px-4 py-3 font-medium">
                                                <span className="max-sm:sr-only">Event</span>
                                            </th>
                                            <th scope="col" className="hidden w-72 px-4 py-3 font-medium lg:table-cell">
                                                Airports
                                            </th>
                                            <th scope="col" className="hidden w-36 px-4 py-3 font-medium sm:table-cell">
                                                Time
                                            </th>
                                            <th scope="col" className="w-12 px-4 py-3">
                                                <span className="sr-only">Open</span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {monthEvents.map((event) => (
                                            <EventRow key={event.id} event={event} />
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    ))
                ) : filtered ? (
                    <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                        No upcoming events match these filters.{' '}
                        <Link href="/events" className="font-medium text-foreground underline underline-offset-4">
                            Clear filters
                        </Link>
                    </p>
                ) : (
                    <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                        No events are scheduled right now. Check back soon.
                    </p>
                )}
            </div>
        </>
    );
}

EventsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

function EventRow({ event }: { event: HubEvent }) {
    return (
        // The event's name links to it, stretched over the whole row so any part of the row opens the event.
        <tr className="relative transition-colors hover:bg-muted/50">
            <td className="px-4 py-3 align-middle">
                <div className="flex w-12 flex-col items-center rounded-lg bg-muted py-2 leading-none">
                    <span className="text-lg font-semibold tabular-nums">{event.day}</span>
                    <span className="mt-1 text-xs text-muted-foreground uppercase">{event.weekday}</span>
                </div>
            </td>
            <td className="px-4 py-3 align-middle">
                <div className="flex flex-col items-start gap-2">
                    <Link href={`/events/${event.key}`} className={cn('font-medium text-foreground', rowLink)}>
                        {event.name}
                    </Link>
                    <div className="flex flex-wrap items-center gap-2">
                        <EventTypeBadge type={event.type} />
                        {event.draft && <Badge variant="outline">Draft</Badge>}
                        <span className="text-xs text-muted-foreground">{event.fir.name}</span>
                    </div>
                    {event.summary && (
                        <span className="line-clamp-2 max-w-prose text-sm text-muted-foreground">{event.summary}</span>
                    )}
                    {/* On narrower screens the time and airports columns are hidden, so they're shown here instead. */}
                    <div className="flex flex-col gap-2 text-sm text-muted-foreground lg:hidden">
                        <span className="flex items-center gap-2 tabular-nums sm:hidden">
                            <Clock className="size-4" />
                            {event.time}
                        </span>
                        <AirportList airports={event.airports} />
                    </div>
                </div>
            </td>
            <td className="hidden px-4 py-3 align-middle text-muted-foreground lg:table-cell">
                <AirportList airports={event.airports} />
            </td>
            <td className="hidden px-4 py-3 align-middle whitespace-nowrap text-muted-foreground tabular-nums sm:table-cell">
                {event.time}
            </td>
            <td className="px-4 py-3 text-right align-middle">
                <ChevronRight className="ml-auto size-4 text-muted-foreground" aria-hidden="true" />
            </td>
        </tr>
    );
}

// Events arrive sorted by start time, so grouping keeps months in order.
function groupByMonth(events: HubEvent[]): [string, HubEvent[]][] {
    const groups = new Map<string, HubEvent[]>();

    for (const event of events) {
        groups.set(event.month, [...(groups.get(event.month) ?? []), event]);
    }

    return [...groups.entries()];
}
