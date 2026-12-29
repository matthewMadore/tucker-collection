<script setup lang="ts">
/**
 * One piece in the public gallery: the photo, the full name, the show,
 * the characters, then the price and the number of images on one row. The
 * description is on the piece's own page. No status tag. Prices always
 * show; gallery-only mode only hides the Buy button.
 */
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import { dollars } from '@/lib/format';

const props = defineProps<{
    piece: {
        id: number;
        name: string;
        /** The piece\'s public page, /art/10/its-name. */
        url: string;
        /** A set of drawings from one scene: shows a "Scene" tag. */
        is_scene: boolean;
        price_cents: number;
        status: string;
        status_label: string;
        cover_image_url: string | null;
        /** The cover in several widths, for the browser to pick from. */
        cover_srcset: string;
        image_count: number;
        /** The show (series), or null for none. */
        series: string | null;
        characters: string[];
    };
    /**
     * Its place in the gallery (0 is first). The first row loads its
     * photo right away and the very first with high priority: it's what
     * a visitor sees first (the page's LCP), so lazy loading would only
     * delay it. The rest load as they scroll near.
     */
    position: number;
    /** How wide a card shows, for picking from the srcset (from the server). */
    imageSizes: string;
}>();

/** The first row: three across from tablets up, one on phones. */
const FIRST_ROW = 3;

/** Sold and held pieces say so instead of showing a price. */
const priceLine = computed(() => {
    if (props.piece.status !== 'published') {
        return props.piece.status_label;
    }

    return dollars(props.piece.price_cents);
});
</script>

<template>
    <!--
        A column, so cards in a row (equal heights) keep their price rows
        level whatever the name, show and characters above take.
    -->
    <Link
        :href="piece.url"
        data-test="gallery-card"
        class="border-sidebar-border/70 hover:border-primary focus-visible:ring-ring flex flex-col overflow-hidden rounded-xl border bg-white transition-colors focus-visible:ring-2 focus-visible:outline-none"
    >
        <div class="relative aspect-video overflow-hidden">
            <img
                v-if="piece.cover_image_url"
                :src="piece.cover_image_url"
                :srcset="piece.cover_srcset || undefined"
                :sizes="imageSizes"
                :alt="piece.name"
                :loading="position < FIRST_ROW ? 'eager' : 'lazy'"
                :fetchpriority="position === 0 ? 'high' : 'auto'"
                decoding="async"
                data-test="gallery-photo"
                class="size-full object-cover"
            />
            <PlaceholderPattern v-else />
            <Badge
                v-if="piece.is_scene"
                variant="secondary"
                class="absolute top-2 left-2 bg-white/90"
                data-test="scene-tag"
            >
                Scene
            </Badge>
        </div>
        <div class="flex flex-1 flex-col gap-0.5 p-3">
            <p class="font-medium">{{ piece.name }}</p>
            <p v-if="piece.series" class="text-sm" data-test="card-series">
                {{ piece.series }}
            </p>
            <p
                v-if="piece.characters.length > 0"
                class="text-muted-foreground text-sm"
                data-test="card-characters"
            >
                {{ piece.characters.join(', ') }}
            </p>
            <div class="mt-auto flex items-baseline justify-between gap-2 pt-1">
                <span v-if="priceLine">{{ priceLine }}</span>
                <span
                    v-if="piece.image_count > 0"
                    data-test="photo-count"
                    class="text-muted-foreground text-sm"
                >
                    {{ piece.image_count }}
                    {{ piece.image_count === 1 ? 'image' : 'images' }}
                </span>
            </div>
        </div>
    </Link>
</template>
