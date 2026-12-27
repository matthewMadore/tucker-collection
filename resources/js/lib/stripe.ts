import type { Stripe } from '@stripe/stripe-js';
import { loadStripe } from '@stripe/stripe-js/pure';

/**
 * Stripe.js, loaded once per visit.
 *
 * Stripe asks for its script on every page of a shop: while visitors
 * browse, it collects the fraud signals its Radar model uses. But it's a
 * large script (~310 KB to download, 1.25 MB to run), so it waits until
 * the page has loaded and the browser is idle, never competing with the
 * photos. The `/pure` import loads nothing until asked (the plain import
 * would start the download the moment it's imported).
 */

let stripePromise: Promise<Stripe | null> | null = null;

/**
 * Stripe.js with the store's publishable key; the first call starts the
 * download, later calls share it. A failed download is forgotten, so the
 * next call (the buyer pressing Continue) tries again.
 */
export function getStripe(publishableKey: string): Promise<Stripe | null> {
    stripePromise ??= loadStripe(publishableKey).catch((error: unknown) => {
        stripePromise = null;
        throw error;
    });

    return stripePromise;
}

/**
 * Start loading Stripe.js once the page has finished loading and the
 * browser is idle. No key (selling is off): nothing is loaded.
 */
export function loadStripeWhenIdle(publishableKey: string | null): void {
    if (!publishableKey || stripePromise) {
        return;
    }

    const start = (): void => {
        getStripe(publishableKey).catch(() => {
            // Retried when the buyer gets to payment.
        });
    };

    const whenIdle = (): void => {
        // Older Safari has no requestIdleCallback: a short wait instead.
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(start, { timeout: 3000 });
        } else {
            setTimeout(start, 1000);
        }
    };

    if (document.readyState === 'complete') {
        whenIdle();
    } else {
        window.addEventListener('load', whenIdle, { once: true });
    }
}
