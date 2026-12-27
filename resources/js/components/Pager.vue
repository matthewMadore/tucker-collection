<script setup lang="ts">
/**
 * Previous / Page 2 of 5 / Next under a paginated admin list (Laravel's
 * paginate() fields). Hidden when everything fits on one page.
 */
import { Link } from '@inertiajs/vue3';

defineProps<{
    page: {
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <div
        v-if="page.last_page > 1"
        class="flex items-center justify-between"
        data-test="pager"
    >
        <Link
            v-if="page.prev_page_url"
            :href="page.prev_page_url"
            preserve-scroll
        >
            Previous
        </Link>
        <span v-else></span>
        <span>Page {{ page.current_page }} of {{ page.last_page }}</span>
        <Link
            v-if="page.next_page_url"
            :href="page.next_page_url"
            preserve-scroll
        >
            Next
        </Link>
        <span v-else></span>
    </div>
</template>
