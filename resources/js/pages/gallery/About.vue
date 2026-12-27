<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { home } from '@/routes';

defineProps<{
    heading: string;
    /** The text, already split into paragraphs. */
    paragraphs: string[];
    /** Under the photo; empty for none. */
    caption: string;
}>();
</script>

<template>
    <Head title="About" />

    <!-- About the store. The admins edit the text at /about/edit. -->
    <article class="mx-auto grid max-w-3xl gap-6 p-4 pb-12">
        <h1 class="text-3xl font-semibold">{{ heading }}</h1>

        <figure class="grid gap-2">
            <img
                src="/images/about-collection.webp"
                alt="Framed pieces from the collection on a wall: a storyboard drawing and a signed SpongeBob SquarePants movie poster"
                width="1600"
                height="1200"
                class="w-full rounded-xl border"
            />
            <figcaption v-if="caption" class="text-muted-foreground text-sm">
                {{ caption }}
            </figcaption>
        </figure>

        <div class="grid gap-4 text-lg leading-relaxed">
            <!-- One line break inside a paragraph is kept as typed. -->
            <p
                v-for="(paragraph, index) in paragraphs"
                :key="index"
                class="whitespace-pre-line"
            >
                {{ paragraph }}
            </p>
        </div>

        <Link
            :href="home()"
            class="justify-self-start underline underline-offset-4"
        >
            Browse the gallery
        </Link>
    </article>
</template>
