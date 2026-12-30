/**
 * Where a piece goes when it's dragged on the dashboard. Ranked pieces
 * come first (ranks 1 to rankedCount), then the unranked ones in the order
 * set by dragging. A drag only reorders: it never ranks or unranks a piece
 * (the Gallery rank box does that).
 *
 * - A ranked piece takes the rank where it's dropped; dropped among the
 *   unranked, it snaps to the last rank.
 * - An unranked piece takes the place where it's dropped among the
 *   unranked; dropped in front of a ranked one, it snaps to the front of
 *   the unranked (right behind the last ranked piece).
 *
 * Null means it ends up where it started: nothing to save.
 */
export type DragResult = { rank: number } | { unrankedPlace: number } | null;

/**
 * @param currentRank the piece's rank before the drag (null: unranked)
 * @param from where it was, counting from the first piece on the first
 *   page (0-based)
 * @param droppedAt where it was dropped, counted the same way
 * @param rankedCount how many pieces are ranked
 */
export function placeAfterDrop(
    currentRank: number | null,
    from: number,
    droppedAt: number,
    rankedCount: number,
): DragResult {
    if (currentRank !== null) {
        const rank = Math.min(droppedAt + 1, rankedCount);

        return rank === currentRank ? null : { rank };
    }

    const place = Math.max(droppedAt - rankedCount, 0) + 1;

    return place === from - rankedCount + 1 ? null : { unrankedPlace: place };
}

/**
 * The rank colours, so the dashboard's cards and reorder mode agree: each
 * rank its own colour (#1 red, #2 blue, #3 amber ...), ordered so that
 * neighbouring ranks never look alike, starting over after #9; unranked
 * pieces all grey. A dot beside the rank, and on a phone in reorder mode
 * the whole row tinted with a bar of the full colour down its left edge
 * (below md, where a dot is easy to miss; computers keep plain rows). In
 * dark mode the tint is the vivid colour, faint, not the darkest shade:
 * the darkest shades of red, orange, amber and fuchsia all look like the
 * same mahogany. Full class names, so Tailwind sees them.
 */
const RANK_COLOURS = [
    {
        dot: 'bg-red-500',
        row: 'max-md:border-l-8 max-md:border-l-red-500 max-md:bg-red-100 max-md:dark:bg-red-500/25',
    },
    {
        dot: 'bg-blue-500',
        row: 'max-md:border-l-8 max-md:border-l-blue-500 max-md:bg-blue-100 max-md:dark:bg-blue-500/25',
    },
    {
        dot: 'bg-amber-400',
        row: 'max-md:border-l-8 max-md:border-l-amber-400 max-md:bg-amber-100 max-md:dark:bg-amber-400/25',
    },
    {
        dot: 'bg-emerald-500',
        row: 'max-md:border-l-8 max-md:border-l-emerald-500 max-md:bg-emerald-100 max-md:dark:bg-emerald-500/25',
    },
    {
        dot: 'bg-violet-500',
        row: 'max-md:border-l-8 max-md:border-l-violet-500 max-md:bg-violet-100 max-md:dark:bg-violet-500/25',
    },
    {
        dot: 'bg-orange-500',
        row: 'max-md:border-l-8 max-md:border-l-orange-500 max-md:bg-orange-100 max-md:dark:bg-orange-500/25',
    },
    {
        dot: 'bg-cyan-400',
        row: 'max-md:border-l-8 max-md:border-l-cyan-400 max-md:bg-cyan-100 max-md:dark:bg-cyan-400/25',
    },
    {
        dot: 'bg-fuchsia-500',
        row: 'max-md:border-l-8 max-md:border-l-fuchsia-500 max-md:bg-fuchsia-100 max-md:dark:bg-fuchsia-500/25',
    },
    {
        dot: 'bg-lime-400',
        row: 'max-md:border-l-8 max-md:border-l-lime-400 max-md:bg-lime-100 max-md:dark:bg-lime-400/25',
    },
] as const;

// A plain grey, not a bluish one, so it's never mistaken for #2's blue.
const UNRANKED_COLOURS = {
    dot: 'bg-neutral-400 dark:bg-neutral-500',
    row: 'max-md:border-l-8 max-md:border-l-neutral-400 max-md:bg-neutral-100 max-md:dark:bg-neutral-800 max-md:dark:border-l-neutral-600',
} as const;

/** A piece's colours: its rank's, or grey when unranked. */
export function rankColours(galleryPosition: number | null): {
    dot: string;
    row: string;
} {
    if (galleryPosition === null) {
        return UNRANKED_COLOURS;
    }

    return (
        RANK_COLOURS[(galleryPosition - 1) % RANK_COLOURS.length] ??
        UNRANKED_COLOURS
    );
}
