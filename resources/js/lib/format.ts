/**
 * How the site writes money and times, in one place.
 */

const usd = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
});

/** "$1,425.00" from a price in cents, as the emails write it. */
export function dollars(cents: number): string {
    return usd.format(cents / 100);
}

/** "425.00": a price in cents as typed in a price box. */
export function priceInput(cents: number): string {
    return (cents / 100).toFixed(2);
}

/** "Dec 27, 2026, 12:21 PM" in the visitor's own format; '' for none. */
export function dateTime(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '';
}
