<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { show } from '@/actions/App/Http/Controllers/ArtPieceController';
import { index } from '@/actions/App/Http/Controllers/ContactMessageController';
import { Badge } from '@/components/ui/badge';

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

const sentAt = (iso: string | null): string =>
    iso
        ? new Date(iso).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '';
</script>

<template>
    <Head title="Messages" />

    <!-- Messages from the public contact form, newest first. -->
    <div class="grid gap-4 p-4">
        <p v-if="messages.data.length === 0">No messages yet.</p>

        <article
            v-for="message in messages.data"
            :key="message.id"
            data-test="contact-message"
            class="grid gap-2 rounded-xl border p-4"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Badge v-if="message.is_new">New</Badge>
                <p class="font-medium">{{ message.topic }}</p>
                <p class="text-muted-foreground text-sm">
                    {{ sentAt(message.sent_at) }}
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

        <div
            v-if="messages.last_page > 1"
            class="flex items-center justify-between"
        >
            <Link
                v-if="messages.prev_page_url"
                :href="messages.prev_page_url"
                preserve-scroll
            >
                Previous
            </Link>
            <span v-else></span>
            <span
                >Page {{ messages.current_page }} of
                {{ messages.last_page }}</span
            >
            <Link
                v-if="messages.next_page_url"
                :href="messages.next_page_url"
                preserve-scroll
            >
                Next
            </Link>
            <span v-else></span>
        </div>
    </div>
</template>
