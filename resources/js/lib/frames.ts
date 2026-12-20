/**
 * Picture frames shown around a piece in the gallery on hover. Each is an
 * image in public/frames with a transparent center, applied with CSS 9-slice
 * (border-image): `slice` is the molding's thickness in the image's pixels
 * (top, right, bottom, left), so the corners keep their shape at any card
 * size.
 *
 * Frames come from photographs of real frames, cut out of their background.
 */
export type Frame = {
    name: string;
    url: string;
    /** Molding thickness in source pixels (CSS border-image-slice order). */
    slice: string;
    /** Where the photo came from, for the record. */
    source: string;
};

export const frames: Frame[] = [
    {
        name: 'cassetta',
        url: '/frames/cassetta.webp',
        slice: '188 187 190 189',
        source: 'Cassetta frame, mid-16th century, pine, gilt. The Metropolitan Museum of Art, Robert Lehman Collection, 1975 (object 460550), Open Access (CC0).',
    },
];

/**
 * A frame for a piece, picked from its id so each piece keeps the same
 * frame (and neighbors differ once there are several).
 */
export function frameFor(pieceId: number): Frame {
    return frames[pieceId % frames.length];
}
