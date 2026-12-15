import { router } from '@inertiajs/react';
import { Ban, RotateCcw, Trash2 } from 'lucide-react';
import { useConfirm } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDay } from '@/lib/repeat';
import { cn } from '@/lib/utils';
import type { EditableDate, EditableEvent } from '@/types/event';

/**
 * The danger zone at the end of the event form: cancelling the whole event or single dates,
 * and deleting the event. Kept apart from the form's save, and these apply straight away.
 * Cancelling keeps the dates' staffing so they can be restored; deleting can't be undone.
 */
export function DangerZone({ event, onDelete }: { event: EditableEvent; onDelete: () => void }) {
    const confirm = useConfirm();
    const upcoming = event.dates.filter((date) => !date.hasStarted);
    const isRepeating = event.dates.length > 1;
    const noun = isRepeating ? 'repeating event' : 'event';

    const canCancel = upcoming.length > 0 || event.cancelled;

    async function cancelEvent() {
        const confirmed = await confirm({
            title: `Cancel ${event.name}?`,
            description: `${isRepeating ? 'All upcoming dates' : 'The event'} will show as cancelled and drop off the events list. Controllers can no longer book or show interest. Staffing is kept, so you can restore the ${noun} later.`,
            confirmLabel: `Cancel ${noun}`,
            cancelLabel: 'Keep it',
            destructive: true,
        });

        if (confirmed) {
            router.post(`/events/${event.key}/cancel`, {}, { preserveScroll: true });
        }
    }

    async function cancelDate(date: EditableDate) {
        const confirmed = await confirm({
            title: `Cancel ${formatDay(date.date)}?`,
            description:
                'This date will show as cancelled, and controllers can no longer book or show interest for it. Its staffing is kept, so you can restore it later.',
            confirmLabel: 'Cancel date',
            cancelLabel: 'Keep it',
            destructive: true,
        });

        if (confirmed) {
            router.post(`/occurrences/${date.id}/cancel`, {}, { preserveScroll: true });
        }
    }

    return (
        <Card className="ring-destructive/40">
            <CardHeader>
                <CardTitle>Cancel or delete this event</CardTitle>
                <CardDescription>
                    {!canCancel
                        ? 'This event has finished, so it can only be deleted.'
                        : event.cancelled
                          ? `This ${noun} is cancelled. Restore it to put its dates back on.`
                          : isRepeating
                            ? 'Cancel a single date or the whole repeating event. This applies straight away and can be undone.'
                            : 'Cancel the event. This applies straight away and can be undone.'}
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-6">
                {canCancel && (
                    <div className="flex flex-col gap-4">
                        {isRepeating && !event.cancelled && upcoming.length > 0 && (
                            <ul className="flex max-h-72 flex-col overflow-y-auto rounded-lg ring-1 ring-foreground/10">
                                {upcoming.map((date) => (
                                    <li
                                        key={date.id}
                                        className="flex items-center justify-between gap-3 border-b px-3 py-2 text-sm last:border-b-0"
                                    >
                                        <span
                                            className={cn(
                                                'tabular-nums',
                                                date.cancelled && 'text-muted-foreground line-through',
                                            )}
                                        >
                                            {formatDay(date.date)} · {date.time}
                                        </span>
                                        {date.cancelled ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    router.delete(`/occurrences/${date.id}/cancel`, {
                                                        preserveScroll: true,
                                                    })
                                                }
                                            >
                                                <RotateCcw />
                                                Restore
                                            </Button>
                                        ) : (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                onClick={() => cancelDate(date)}
                                            >
                                                <Ban />
                                                Cancel date
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {event.cancelled ? (
                            <Button
                                type="button"
                                variant="outline"
                                className="self-start"
                                onClick={() => router.delete(`/events/${event.key}/cancel`, { preserveScroll: true })}
                            >
                                <RotateCcw />
                                Restore {noun}
                            </Button>
                        ) : (
                            <Button type="button" variant="destructive" className="self-start" onClick={cancelEvent}>
                                <Ban />
                                Cancel {noun}
                            </Button>
                        )}
                    </div>
                )}
                <div className={cn('flex flex-col items-start gap-4', canCancel && 'border-t pt-6')}>
                    <p className="text-sm text-muted-foreground">
                        Deleting removes the event, all of its dates and their staffing for good.
                    </p>
                    <Button type="button" variant="destructive" onClick={onDelete}>
                        <Trash2 />
                        Delete event
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
