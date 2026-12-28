<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!--
        The store's picture (the same image as its eBay profile and the
        browser tab icon, public/logo.webp), used wherever the logo appears.
        Empty alt: every use has the store's name beside it (shown or
        screen-reader only), so a screen reader would otherwise say it twice.
    -->
    <img
        src="/logo.webp"
        alt=""
        class="rounded-md object-cover"
        :class="className"
        v-bind="$attrs"
    />
</template>
