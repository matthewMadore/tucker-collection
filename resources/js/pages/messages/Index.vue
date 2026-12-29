<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { show } from '@/actions/App/Http/Controllers/ArtPieceController';
import { index } from '@/actions/App/Http/Controllers/ContactMessageController';
import { Badge } from '@/components/ui/badge';
import { dateTime } from '@/lib/format';
import Pager from '@/components/Pager.vue';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Messages', href: index() }],
    },
});

type Message = {
    id: number;
    name: string;
    email: string;
    topic: string;
    message: string;
    piece: { id: number; name: string } | null;
    sent_at: string | null;
    /** Not seen before this visit (opening the page marks it read). */
    is_new: boolean;
};

defineProps<{
    messages: {
        data: Message[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <Head title="Messages" />
    <h1 class="sr-only">Messages</h1>

    <!-- Messages from the public contact form, newest first. -->
    <div class="grid gap-4 p-4">
        <p v-if="messages.data.length === 0">No messages yet.</p>

        <article
            v-for="message in messages.data"
            :key="message.id"
            data-test="contact-message"
            class="grid gap-2 rounded-xl border p-4 wrap-anywhere"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Badge v-if="message.is_new">New</Badge>
                <p class="font-medium">{{ message.topic }}</p>
                <p class="text-muted-foreground text-sm">
                    {{ dateTime(message.sent_at) }}
                </p>
            </div>
            <p class="text-sm">
                From {{ message.name }} ·
                <a
                    :href="`mailto:${message.email}`"
                    class="underline underline-offset-4"
                    >{{ message.email }}</a
                >
                <template v-if="message.piece">
                    · about
                    <Link
                        :href="show(message.piece.id)"
                        class="underline underline-offset-4"
                        >{{ message.piece.name }}</Link
                    >
                </template>
            </p>
            <p class="whitespace-pre-line">{{ message.message }}</p>
        </article>

        <Pager :page="messages" />
    </div>
</template>
