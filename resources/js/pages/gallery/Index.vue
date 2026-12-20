<script setup lang="ts">
import { Head, InfiniteScroll, Link } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import GalleryCard from '@/components/GalleryCard.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes';

type GalleryPiece = {
    id: number;
    name: string;
    /** The storyboard it belongs to, if any (for screen readers). */
    scene_name: string | null;
    /** null in gallery-only mode */
    price_cents: number | null;
    status: string;
    status_label: string;
    cover_image_url: string | null;
};

const props = defineProps<{
    artPieces: {
        data: GalleryPiece[];
    };
    /** Series with public pieces, alphabetically. */
    seriesFilters: { value: string; label: string }[];
    /** The series shown, or null for all of them. */
    selectedSeries: string | null;
    /** Whether only storyboard (scene) pieces are shown. */
    storyboardsOnly: boolean;
    /** Whether there are public storyboards, to offer the filter. */
    hasStoryboards: boolean;
    /** The shuffle's seed, sent back when loading more. */
    seed: number;
}>();

const filterLabel = computed(() =>
    props.storyboardsOnly
        ? 'Storyboards'
        : (props.seriesFilters.find(
              (filter) => filter.value === props.selectedSeries,
          )?.label ?? null),
);

const showingAll = computed(
    () => props.selectedSeries === null && !props.storyboardsOnly,
);
</script>

<template>
    <Head title="Gallery" />

    <!--
        Two columns on wide screens: the art, and the Filter button in its
        own column to the right, so it never sits over the art. It stays at
        the top of that column while scrolling. Narrow screens have no room
        beside the art, so the button sits above it instead.
    -->
    <div
        class="grid gap-4 p-4 pb-12 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-start lg:gap-6"
    >
        <!--
            Filter by series: one button with a menu. The choices are links,
            so a filtered gallery has its own address.
        -->
        <div class="flex justify-end lg:sticky lg:top-4 lg:order-2">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="outline"
                        class="bg-white shadow-sm"
                        data-test="series-filter"
                    >
                        {{ filterLabel ?? 'Filter' }}
                        <ChevronDown class="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="always-light min-w-48">
                    <DropdownMenuItem as-child>
                        <Link
                            :href="home()"
                            class="w-full cursor-pointer"
                            :aria-current="showingAll ? 'page' : undefined"
                            :class="{ 'font-semibold': showingAll }"
                        >
                            All
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-for="filter in seriesFilters"
                        :key="filter.value"
                        as-child
                    >
                        <Link
                            :href="home({ query: { series: filter.value } })"
                            class="w-full cursor-pointer"
                            :aria-current="
                                selectedSeries === filter.value
                                    ? 'page'
                                    : undefined
                            "
                            :class="{
                                'font-semibold':
                                    selectedSeries === filter.value,
                            }"
                        >
                            {{ filter.label }}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="hasStoryboards" as-child>
                        <Link
                            :href="home({ query: { show: 'storyboards' } })"
                            class="w-full cursor-pointer"
                            :aria-current="storyboardsOnly ? 'page' : undefined"
                            :class="{ 'font-semibold': storyboardsOnly }"
                        >
                            Storyboards
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <div class="grid gap-4 lg:order-1">
            <p
                v-if="artPieces.data.length === 0"
                class="justify-self-start text-stone-600"
            >
                No art to show yet. Check back soon.
            </p>

            <!--
            Endless scroll: nearing the bottom loads the next batch (in the
            same shuffled order, via the seed) and appends it. The address
            bar stays as it is.
        -->
            <InfiniteScroll
                data="artPieces"
                only-next
                preserve-url
                :buffer="800"
                :params="{ data: { seed } }"
                class="grid gap-4 sm:gap-6"
            >
                <!--
                One continuous grid, three across, so every row is full. The
                server keeps a storyboard's pieces next to each other and in
                order, so they read left to right, row by row.
            -->
                <div class="grid grid-cols-3 gap-2 sm:gap-4 lg:gap-6">
                    <GalleryCard
                        v-for="piece in artPieces.data"
                        :key="piece.id"
                        :piece="piece"
                    />
                </div>

                <template #loading>
                    <div class="flex justify-center py-6 text-stone-500">
                        <Spinner />
                        <span class="sr-only">Loading more art</span>
                    </div>
                </template>
            </InfiniteScroll>
        </div>
    </div>
</template>
