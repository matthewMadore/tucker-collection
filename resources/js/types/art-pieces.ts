/**
 * Mirrors StoreArtPieceRequest::imageUploadLimits().
 */
export type ImageUploadLimits = {
    max_images: number;
    max_image_bytes: number;
    max_total_bytes: number;
    accepted_extensions: string[];
};

/** One choice in a menu: what goes in the address, and what people see. */
export type MenuOption = { value: string; label: string };

/**
 * The Filter and Sort menus' props, shared by the gallery and the
 * dashboard. Mirrors ArtPieceFilters::props().
 */
export type ArtPieceFilterProps = {
    /** Series with pieces to show, alphabetically. */
    seriesFilters: MenuOption[];
    /** The series shown, or null for all of them. */
    selectedSeries: string | null;
    /** Characters in those pieces, alphabetically. */
    characterFilters: MenuOption[];
    /** The character shown, or null for everyone. */
    selectedCharacter: string | null;
    /** Whether only sold pieces are shown. */
    soldOnly: boolean;
    /** Whether anything has sold, to offer the Sold filter. */
    hasSold: boolean;
    /** Whether only scenes are shown. */
    scenesOnly: boolean;
    /** Whether any piece is a scene, to offer the Scenes filter. */
    hasScenes: boolean;
    /** The order: "featured" (the usual) or "most-viewed". */
    sort: string;
    sortOptions: MenuOption[];
};
