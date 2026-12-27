<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    edit,
    update,
} from '@/actions/App/Http/Controllers/AboutPageController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { about } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'About page', href: edit() }],
    },
});

const props = defineProps<{
    heading: string;
    /** Paragraphs separated by a blank line. */
    body: string;
    caption: string;
    updatedAt: string | null;
}>();

const form = useForm({
    heading: props.heading,
    body: props.body,
    caption: props.caption,
});

function save(): void {
    form.put(update.url(), { preserveScroll: true });
}

const lastSaved = (iso: string | null): string =>
    iso
        ? new Date(iso).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '';
</script>

<template>
    <Head title="Edit About page" />

    <!--
        Made for a phone: one column, 16px text in the boxes (iPhone zooms
        in on anything smaller), a tall text box and a full-width Save.
    -->
    <form
        class="mx-auto grid w-full max-w-2xl gap-5 p-4 pb-12"
        @submit.prevent="save"
    >
        <div class="grid gap-1">
            <h1 class="text-xl font-semibold">About page</h1>
            <p class="text-muted-foreground text-sm">
                What visitors read on the
                <Link :href="about()" class="underline underline-offset-4"
                    >About page</Link
                >. Saving updates it right away.
                <template v-if="updatedAt">
                    Last saved {{ lastSaved(updatedAt) }}.</template
                >
            </p>
        </div>

        <div class="grid gap-2">
            <Label for="heading">Heading</Label>
            <Input
                id="heading"
                v-model="form.heading"
                class="text-base"
                maxlength="120"
                required
            />
            <InputError :message="form.errors.heading" />
        </div>

        <div class="grid gap-2">
            <Label for="body">Text</Label>
            <p class="text-muted-foreground text-sm">
                Leave an empty line between paragraphs.
            </p>
            <textarea
                id="body"
                v-model="form.body"
                rows="14"
                maxlength="10000"
                required
                class="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 dark:bg-input/30 w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base leading-relaxed shadow-xs outline-none focus-visible:ring-[3px]"
            ></textarea>
            <InputError :message="form.errors.body" />
        </div>

        <div class="grid gap-2">
            <Label for="caption">Photo caption</Label>
            <Input
                id="caption"
                v-model="form.caption"
                class="text-base"
                maxlength="200"
                placeholder="None"
            />
            <InputError :message="form.errors.caption" />
        </div>

        <div class="grid gap-3 sm:flex sm:items-center">
            <Button
                type="submit"
                size="lg"
                class="w-full sm:w-auto"
                :disabled="form.processing || !form.isDirty"
                data-test="save-about"
            >
                {{ form.processing ? 'Saving…' : 'Save' }}
            </Button>
            <Link
                :href="about()"
                class="text-center text-sm underline underline-offset-4"
            >
                View the About page
            </Link>
        </div>
    </form>
</template>
