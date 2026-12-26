<script setup lang="ts">
/**
 * One piece in the public gallery, the same card as on the admin
 * dashboard: the photo, the full name, the price and the number of images
 * (in smaller type than the dashboard's). No status tag. Prices always
 * show; gallery-only mode only hides the Buy button.
 */
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show } from '@/actions/App/Http/Controllers/GalleryController';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';

const props = defineProps<{
    piece: {
        id: number;
        name: string;
        price_cents: number;
        status: string;
        status_label: string;
        cover_image_url: string | null;
        image_count: number;
        /** The storyboard it belongs to, if any. */
        scene_name?: string | null;
    };
}>();

/** Sold and held pieces say so instead of showing a price. */
const priceLine = computed(() => {
    if (props.piece.status !== 'published') {
        return props.piece.status_label;
    }

    return `$${(props.piece.price_cents / 100).toFixed(2)}`;
});
</script>

<template>
    <!-- The same card as the admin dashboard's (Dashboard.vue). -->
    <Link
        :href="show(piece.id)"
        data-test="gallery-card"
        class="border-sidebar-border/70 hover:border-primary focus-visible:ring-ring block overflow-hidden rounded-xl border bg-white transition-colors focus-visible:ring-2 focus-visible:outline-none"
    >
        <div class="relative aspect-video">
            <img
                v-if="piece.cover_image_url"
                :src="piece.cover_image_url"
                :alt="piece.name"
                loading="lazy"
                decoding="async"
                data-test="gallery-photo"
                class="size-full object-cover"
            />
            <PlaceholderPattern v-else />
        </div>
        <div class="p-3">
            <p class="font-medium">{{ piece.name }}</p>
            <p v-if="priceLine">{{ priceLine }}</p>
            <p
                v-if="piece.image_count > 0"
                data-test="photo-count"
                class="text-muted-foreground text-sm"
            >
                {{ piece.image_count }}
                {{ piece.image_count === 1 ? 'image' : 'images' }}
            </p>
            <span v-if="piece.scene_name" class="sr-only">
                From the {{ piece.scene_name }}
            </span>
        </div>
    </Link>
</template>
