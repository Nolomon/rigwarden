const dateTimeFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

/**
 * An ISO 8601 timestamp in the reader's locale and time zone.
 */
export function formatDateTime(iso: string): string {
    return dateTimeFormat.format(new Date(iso));
}
