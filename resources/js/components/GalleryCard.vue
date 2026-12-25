<script setup lang="ts">
/**
 * One piece in the public gallery: only the art, no name or labels (those
 * are on the piece's page; screen readers get them here). Hover or keyboard
 * focus lifts it and fades in a picture frame, with the drawing shrinking
 * to sit exactly inside it.
 *
 * Only transform and opacity animate (no size, position or shadow), so the
 * browser never redoes layout or repaints while the mouse crosses cards
 * during a scroll.
 */
import { Link } from '@inertiajs/vue3';
import { show } from '@/actions/App/Http/Controllers/GalleryController';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import { frameFor } from '@/lib/frames';

defineProps<{
    piece: {
        id: number;
        name: string;
        /** null in gallery-only mode */
        price_cents: number | null;
        status: string;
        status_label: string;
        cover_image_url: string | null;
        /** The storyboard it belongs to, if any. */
        scene_name?: string | null;
    };
}>();
</script>

<template>
    <Link
        :href="show(piece.id)"
        data-test="gallery-card"
        class="group relative block overflow-hidden rounded-sm shadow-md transition-transform duration-300 ease-out hover:z-10 hover:scale-[1.06] hover:shadow-2xl focus-visible:z-10 focus-visible:scale-[1.06] focus-visible:shadow-2xl focus-visible:ring-4 focus-visible:ring-stone-900 focus-visible:outline-none motion-reduce:transition-none"
    >
        <!--
            --frame is the frame's width: 12% of the square (cqw is a percent
            of this container's width). On hover the drawing scales to 0.76
            (1 - 2 × 0.12), so it sits exactly inside the frame.
        -->
        <div
            class="@container relative aspect-square bg-stone-100 [--frame:12cqw]"
        >
            <img
                v-if="piece.cover_image_url"
                :src="piece.cover_image_url"
                alt=""
                loading="lazy"
                decoding="async"
                class="absolute inset-0 size-full object-cover transition-transform duration-300 ease-out group-hover:scale-[0.76] group-focus-visible:scale-[0.76] motion-reduce:transition-none"
            />
            <PlaceholderPattern v-else />
            <div
                v-if="piece.cover_image_url"
                aria-hidden="true"
                data-test="gallery-frame"
                :data-frame="frameFor(piece.id).name"
                class="pointer-events-none absolute inset-0 border-(length:--frame) border-solid opacity-0 transition-opacity duration-300 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none"
                :style="{
                    borderImageSource: `url(${frameFor(piece.id).url})`,
                    borderImageSlice: frameFor(piece.id).slice,
                    borderImageRepeat: 'stretch',
                }"
            ></div>
        </div>
        <span class="sr-only">
            {{ piece.name
            }}{{
                piece.price_cents !== null
                    ? `, $${(piece.price_cents / 100).toFixed(2)}`
                    : ''
            }}{{ piece.status !== 'published' ? `, ${piece.status_label}` : ''
            }}{{ piece.scene_name ? `, from the ${piece.scene_name}` : '' }}
        </span>
    </Link>
</template>
