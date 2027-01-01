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
