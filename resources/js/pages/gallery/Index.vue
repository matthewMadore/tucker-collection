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
import { track } from '@/lib/analytics';
import { home } from '@/routes';

type GalleryPiece = {
    id: number;
    name: string;
    /** The storyboard it belongs to, if any (for screen readers). */
    scene_name: string | null;
    price_cents: number;
    status: string;
    status_label: string;
    cover_image_url: string | null;
    image_count: number;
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
    /** Whether only sold pieces are shown (the main gallery hides them). */
    soldOnly: boolean;
    /** Whether there are public storyboards, to offer the filter. */
    hasStoryboards: boolean;
    /** Whether anything has sold, to offer the Sold filter. */
    hasSold: boolean;
    /** The shuffle's seed, sent back when loading more. */
    seed: number;
}>();

const filterLabel = computed(() => {
    if (props.soldOnly) {
        return 'Sold';
    }

    if (props.storyboardsOnly) {
        return 'Storyboards';
    }

    return (
        props.seriesFilters.find(
            (filter) => filter.value === props.selectedSeries,
        )?.label ?? null
    );
});

const showingAll = computed(
    () =>
        props.selectedSeries === null &&
        !props.storyboardsOnly &&
        !props.soldOnly,
);
</script>

<template>
    <Head title="Gallery" />

    <!--
        Laid out like the admin dashboard: the Filter button on its own row at
        the top right (above the art, never over it), then the cards using
        the full width.
    -->
    <div class="grid gap-4 p-4 pb-12">
        <!--
            Filter by series: one button with a menu. The choices are links,
            so a filtered gallery has its own address.
        -->
        <div class="flex justify-end">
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
                            @click="track('filter_used', { filter: 'all' })"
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
                            @click="
                                track('filter_used', { filter: filter.value })
                            "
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
                            @click="
                                track('filter_used', { filter: 'storyboards' })
                            "
                            :aria-current="storyboardsOnly ? 'page' : undefined"
                            :class="{ 'font-semibold': storyboardsOnly }"
                        >
                            Storyboards
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="hasSold" as-child>
                        <Link
                            :href="home({ query: { show: 'sold' } })"
                            class="w-full cursor-pointer"
                            @click="track('filter_used', { filter: 'sold' })"
                            :aria-current="soldOnly ? 'page' : undefined"
                            :class="{ 'font-semibold': soldOnly }"
                        >
                            Sold
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <div class="grid gap-4">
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
                class="grid gap-4"
            >
                <!--
                The dashboard's grid: one card per row on phones, three across
                from tablets up. The server keeps a storyboard's pieces next to
                each other and in order, so they read left to right, row by row.
            -->
                <div class="grid auto-rows-min gap-4 md:grid-cols-3">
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
