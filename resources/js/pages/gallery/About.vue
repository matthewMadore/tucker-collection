<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { home } from '@/routes';
</script>

<template>
    <Head title="About" />

    <!--
        About the store. The text is a starting point for Gina to rewrite in
        her own words; it's all in this file.
    -->
    <article class="mx-auto grid max-w-3xl gap-6 p-4 pb-12">
        <h1 class="text-3xl font-semibold">About The Tucker Collection</h1>

        <figure class="grid gap-2">
            <img
                src="/images/about-collection.webp"
                alt="Framed pieces from the collection on a wall: a storyboard drawing and a signed SpongeBob SquarePants movie poster"
                width="1600"
                height="1200"
                class="w-full rounded-xl border"
            />
            <figcaption class="text-muted-foreground text-sm">
                A corner of the collection.
            </figcaption>
        </figure>

        <div class="grid gap-4 text-lg leading-relaxed">
            <p>
                The Tucker Collection is a small, personal collection of
                original animation production art: storyboards and drawings from
                shows like SpongeBob SquarePants and The Simpsons.
            </p>
            <p>
                These aren't prints. Each piece is a one-of-a-kind drawing made
                while the show was being produced, so once a piece is sold, it's
                gone.
            </p>
            <p>
                Every piece is photographed here as it really is, often with a
                ruler for scale, and with several photos when there's more to
                see.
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
