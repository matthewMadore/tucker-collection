<script setup lang="ts">
/**
 * The text under a piece card's photo, shared by the public gallery card
 * (GalleryCard.vue) and the admin dashboard card (Dashboard.vue): the
 * show, the characters (the dashboard's only: they're the admin's tags for
 * the filters, hidden from visitors), the description, ending "…" when the
 * piece's page says more, then the price line and photo count on one row.
 * The price row sits at the bottom (mt-auto), so in cards of equal height
 * the rows line up. Put a status badge beside the show in the #badge slot
 * (the dashboard does; the gallery doesn't). No name: pieces have no typed
 * title (it's built from the show and description).
 */
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        /** The show (series), or null for none. */
        series: string | null;
        /** The dashboard's tags; the gallery passes none. */
        characters?: string[];
        /** The description ('' for none); the card shows up to 3 lines. */
        description: string;
        /** Whether the piece's page says more: the description ends "…". */
        hasMoreDescription: boolean;
        /** The price, or what replaces it (the gallery shows "On hold"). */
        priceLine: string;
        imageCount: number;
    }>(),
    { characters: () => [] },
);

/**
 * The description, ending "…" when the piece's page says more (a closing
 * full stop dropped first, so it reads "drawing…", not "drawing.…").
 */
const shownDescription = computed(() =>
    props.hasMoreDescription
        ? `${props.description.replace(/[.\s]+$/, '')}…`
        : props.description,
);
</script>

<template>
    <div class="flex flex-1 flex-col gap-0.5">
        <div class="flex items-start justify-between gap-2">
            <p class="font-semibold" data-test="card-series">
                {{ series }}
            </p>
            <slot name="badge" />
        </div>
        <p
            v-if="characters.length > 0"
            class="text-foreground/80 text-sm font-medium"
            data-test="card-characters"
        >
            {{ characters.join(', ') }}
        </p>
        <p
            v-if="description"
            class="text-muted-foreground line-clamp-3 text-sm wrap-anywhere"
            data-test="card-description"
        >
            {{ shownDescription }}
        </p>
        <div class="mt-auto flex items-baseline justify-between gap-2 pt-1">
            <span>{{ priceLine }}</span>
            <span
                v-if="imageCount > 0"
                class="text-muted-foreground text-sm"
                data-test="photo-count"
            >
                {{ imageCount }} {{ imageCount === 1 ? 'image' : 'images' }}
            </span>
        </div>
    </div>
</template>
