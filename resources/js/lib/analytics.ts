/**
 * Visitors' views and clicks for the analytics pipeline (the Stats page).
 * Events are anonymous: a random visitor id kept in this browser, the
 * page, and what was clicked. The contract is analytics/docs/events.md.
 *
 * Logged-in admins aren't tracked, so Gina's own browsing doesn't count.
 */
import { router } from '@inertiajs/vue3';
import { store } from '@/actions/App/Http/Controllers/AnalyticsEventController';

export type BrowserEventType =
    | 'page_view'
    | 'photo_view'
    | 'filter_used'
    | 'ask_clicked';

export type EventFields = {
    art_piece_id?: number;
    image_id?: number;
    image_position?: number;
    filter?: string;
    referrer?: string;
};

const VISITOR_KEY = 'tucker_visitor_id';

/** Updated on every page: whether the visitor is a logged-in admin. */
let trackingEnabled = false;

/** Only the first page view of a visit carries the referring site. */
let referrerSent = false;

/** Used when the browser blocks localStorage (private modes). */
let fallbackVisitorId: string | null = null;

/**
 * The anonymous id for this browser, made on its first visit.
 */
export function visitorId(): string {
    try {
        const saved = localStorage.getItem(VISITOR_KEY);

        if (saved) {
            return saved;
        }

        const id = crypto.randomUUID();
        localStorage.setItem(VISITOR_KEY, id);

        return id;
    } catch {
        fallbackVisitorId ??= crypto.randomUUID();

        return fallbackVisitorId;
    }
}

/**
 * Send one event. Uses sendBeacon, so it's delivered even when the
 * visitor is leaving the page; falls back to a keepalive fetch.
 */
export function track(type: BrowserEventType, fields: EventFields = {}): void {
    if (!trackingEnabled) {
        return;
    }

    const body = JSON.stringify({
        event_uuid: crypto.randomUUID(),
        event_type: type,
        visitor_id: visitorId(),
        path: window.location.pathname,
        ...fields,
    });
    const url = store.url();

    if (
        navigator.sendBeacon?.(
            url,
            new Blob([body], { type: 'application/json' }),
        )
    ) {
        return;
    }

    void fetch(url, {
        method: 'POST',
        body,
        headers: { 'Content-Type': 'application/json' },
        keepalive: true,
    }).catch(() => undefined);
}

/**
 * Record a page view for every public page (the gallery/ pages), on the
 * first load and on every Inertia navigation after it.
 */
/**
 * The piece's id on its public page: gallery/Show's artPiece prop, which
 * the shared props' type doesn't know about, so it's checked here.
 */
function shownPieceId(props: object): number | null {
    if (
        !('artPiece' in props) ||
        typeof props.artPiece !== 'object' ||
        props.artPiece === null
    ) {
        return null;
    }

    const piece = props.artPiece;

    return 'id' in piece && typeof piece.id === 'number' ? piece.id : null;
}

export function initializeAnalytics(): void {
    router.on('navigate', (event) => {
        const page = event.detail.page;
        trackingEnabled = page.props.auth.user === null;

        if (!page.component.startsWith('gallery/')) {
            return;
        }

        const fields: EventFields = {};

        const pieceId = shownPieceId(page.props);

        if (page.component === 'gallery/Show' && pieceId !== null) {
            fields.art_piece_id = pieceId;
        }

        if (!referrerSent && document.referrer) {
            fields.referrer = document.referrer;
        }

        referrerSent = true;
        track('page_view', fields);
    });
}
