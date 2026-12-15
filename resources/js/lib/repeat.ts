// Helpers for days as YYYY-MM-DD in UTC. Which dates a schedule gives an event, and which repeat
// intervals fit, are worked out on the server (see useSchedulePreview and useRepeatIntervals).

const DAY = 86_400_000;

export const parseDay = (day: string) => new Date(`${day}T00:00:00Z`);
export const toDay = (date: Date | number) => new Date(date).toISOString().slice(0, 10);
export const addDays = (day: string, days: number) => toDay(parseDay(day).getTime() + days * DAY);

export const formatDay = (day: string) =>
    parseDay(day).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });

export const formatShortDay = (day: string) =>
    parseDay(day).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });

export const daysBetween = (from: string, to: string) =>
    Math.round((parseDay(to).getTime() - parseDay(from).getTime()) / DAY);
