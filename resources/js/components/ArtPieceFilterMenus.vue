<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowDownUp, ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { track } from '@/lib/analytics';
import type { ArtPieceFilterProps } from '@/types';
import type { RouteDefinition, RouteQueryOptions } from '@/wayfinder';

/**
 * The Sort and Filter menus, shared by the public gallery and the admin
 * dashboard (ArtPieceFilters on the server). The choices are links, so a
 * filtered list has its own address.
 */
const props = withDefaults(
    defineProps<
        ArtPieceFilterProps & {
            /** The page the links go to: home or dashboard. */
            page: (options?: RouteQueryOptions) => RouteDefinition<'get'>;
            /**
             * The public gallery: always light, and the filter choices are
             * counted in the analytics. The admin follows dark mode, uncounted.
             */
            isPublic?: boolean;
            /** Admin only: whether only drafts are shown, and whether any exist. */
            draftsOnly?: boolean;
            hasDrafts?: boolean;
        }
    >(),
    { isPublic: false, draftsOnly: false, hasDrafts: false },
);

/** The sort to keep when changing the filter (none for the usual order). */
const sortQuery = computed(() =>
    props.sort === 'featured' ? {} : { sort: props.sort },
);

/** The filter to keep when changing the sort. */
const filterQuery = computed(() => {
    if (props.soldOnly) {
        return { show: 'sold' };
    }

    if (props.scenesOnly) {
        return { show: 'scenes' };
    }

    if (props.draftsOnly) {
        return { show: 'drafts' };
    }

    if (props.selectedSeries !== null) {
        return { series: props.selectedSeries };
    }

    return props.selectedCharacter !== null
        ? { character: props.selectedCharacter }
        : {};
});

function sortHref(value: string): RouteDefinition<'get'> {
    return props.page({
        query: {
            ...filterQuery.value,
            ...(value === 'featured' ? {} : { sort: value }),
        },
    });
}

/** A filter choice's link, keeping the sort. */
function filterHref(query: Record<string, string>): RouteDefinition<'get'> {
    return props.page({ query: { ...query, ...sortQuery.value } });
}

/** Count a filter choice in the analytics (the public gallery only). */
function trackFilter(filter: string): void {
    if (props.isPublic) {
        track('filter_used', { filter });
    }
}

/** On the Sold list the usual order is "most recently sold". */
function sortLabel(option: { value: string; label: string }): string {
    return props.soldOnly && option.value === 'featured'
        ? 'Recently sold'
        : option.label;
}

const currentSortLabel = computed(() => {
    const option = props.sortOptions.find(
        (sortOption) => sortOption.value === props.sort,
    );

    return option ? sortLabel(option) : 'Sort';
});

const filterLabel = computed(() => {
    if (props.scenesOnly) {
        return 'Scenes';
    }

    if (props.soldOnly) {
        return 'Sold';
    }

    if (props.draftsOnly) {
        return 'Drafts';
    }

    return (
        props.seriesFilters.find(
            (filter) => filter.value === props.selectedSeries,
        )?.label ??
        props.characterFilters.find(
            (filter) => filter.value === props.selectedCharacter,
        )?.label ??
        null
    );
});

const showingAll = computed(
    () =>
        props.selectedSeries === null &&
        props.selectedCharacter === null &&
        !props.soldOnly &&
        !props.scenesOnly &&
        !props.draftsOnly,
);

/** The public gallery's buttons and menus stay light, like the rest of it. */
const buttonClass = computed(() =>
    props.isPublic ? 'bg-white shadow-sm' : '',
);
const menuClass = computed(() => (props.isPublic ? 'always-light' : ''));
</script>

<template>
    <div class="flex flex-wrap justify-end gap-2">
        <!-- Sort: the usual order or most viewed, with any filter. -->
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    :class="buttonClass"
                    data-test="gallery-sort"
                >
                    <ArrowDownUp class="size-4" />
                    {{ currentSortLabel }}
                    <ChevronDown class="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" :class="[menuClass, 'min-w-40']">
                <DropdownMenuItem
                    v-for="option in sortOptions"
                    :key="option.value"
                    as-child
                >
                    <Link
                        :href="sortHref(option.value)"
                        class="w-full cursor-pointer"
                        :aria-current="
                            sort === option.value ? 'page' : undefined
                        "
                        :class="{ 'font-semibold': sort === option.value }"
                    >
                        {{ sortLabel(option) }}
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <!-- Filter: All, each series, each character, Scenes, Drafts, Sold. -->
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    :class="buttonClass"
                    data-test="series-filter"
                >
                    {{ filterLabel ?? 'Filter' }}
                    <ChevronDown class="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                :class="[menuClass, 'max-h-[70vh] min-w-48 overflow-y-auto']"
            >
                <DropdownMenuItem as-child>
                    <Link
                        :href="filterHref({})"
                        class="w-full cursor-pointer"
                        @click="trackFilter('all')"
                        :aria-current="showingAll ? 'page' : undefined"
                        :class="{ 'font-semibold': showingAll }"
                    >
                        All
                    </Link>
                </DropdownMenuItem>
                <template v-if="seriesFilters.length > 0">
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel
                        class="text-muted-foreground text-xs font-normal"
                    >
                        Series
                    </DropdownMenuLabel>
                </template>
                <DropdownMenuItem
                    v-for="filter in seriesFilters"
                    :key="filter.value"
                    as-child
                >
                    <Link
                        :href="filterHref({ series: filter.value })"
                        class="w-full cursor-pointer"
                        @click="trackFilter(filter.value)"
                        :aria-current="
                            selectedSeries === filter.value ? 'page' : undefined
                        "
                        :class="{
                            'font-semibold': selectedSeries === filter.value,
                        }"
                    >
                        {{ filter.label }}
                    </Link>
                </DropdownMenuItem>
                <template v-if="characterFilters.length > 0">
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel
                        class="text-muted-foreground text-xs font-normal"
                    >
                        Characters
                    </DropdownMenuLabel>
                </template>
                <DropdownMenuItem
                    v-for="filter in characterFilters"
                    :key="`character-${filter.value}`"
                    as-child
                >
                    <Link
                        :href="filterHref({ character: filter.value })"
                        class="w-full cursor-pointer"
                        data-test="character-filter-item"
                        @click="trackFilter(`character:${filter.value}`)"
                        :aria-current="
                            selectedCharacter === filter.value
                                ? 'page'
                                : undefined
                        "
                        :class="{
                            'font-semibold': selectedCharacter === filter.value,
                        }"
                    >
                        {{ filter.label }}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuSeparator
                    v-if="hasScenes || hasDrafts || hasSold"
                />
                <DropdownMenuItem v-if="hasScenes" as-child>
                    <Link
                        :href="filterHref({ show: 'scenes' })"
                        class="w-full cursor-pointer"
                        @click="trackFilter('scenes')"
                        :aria-current="scenesOnly ? 'page' : undefined"
                        :class="{ 'font-semibold': scenesOnly }"
                    >
                        Scenes
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem v-if="hasDrafts" as-child>
                    <Link
                        :href="filterHref({ show: 'drafts' })"
                        class="w-full cursor-pointer"
                        data-test="drafts-filter-item"
                        :aria-current="draftsOnly ? 'page' : undefined"
                        :class="{ 'font-semibold': draftsOnly }"
                    >
                        Drafts
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem v-if="hasSold" as-child>
                    <Link
                        :href="filterHref({ show: 'sold' })"
                        class="w-full cursor-pointer"
                        @click="trackFilter('sold')"
                        :aria-current="soldOnly ? 'page' : undefined"
                        :class="{ 'font-semibold': soldOnly }"
                    >
                        Sold
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
