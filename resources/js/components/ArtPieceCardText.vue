<script setup lang="ts">
/**
 * The text under a piece card's photo, shared by the public gallery card
 * (GalleryCard.vue) and the admin dashboard card (Dashboard.vue): the
 * name, the show, the characters, then the price line and photo count on
 * one row. The price row sits at the bottom (mt-auto), so in cards of equal
 * height the rows line up. Put a status badge beside the name in the
 * #badge slot (the dashboard does; the gallery doesn't).
 */
defineProps<{
    name: string;
    /** The show (series), or null for none. */
    series: string | null;
    characters: string[];
    /** The price, or what replaces it (the gallery shows "On hold"). */
    priceLine: string;
    imageCount: number;
}>();
</script>

<template>
    <div class="flex flex-1 flex-col gap-0.5">
        <div class="flex items-start justify-between gap-2">
            <p class="font-medium">{{ name }}</p>
            <slot name="badge" />
        </div>
        <p v-if="series" class="text-sm" data-test="card-series">
            {{ series }}
        </p>
        <p
            v-if="characters.length > 0"
            class="text-muted-foreground text-sm"
            data-test="card-characters"
        >
            {{ characters.join(', ') }}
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
