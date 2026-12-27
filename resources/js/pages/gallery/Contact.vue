<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { store } from '@/actions/App/Http/Controllers/ContactController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { visitorId } from '@/lib/analytics';
import { Textarea } from '@/components/ui/textarea';

const props = defineProps<{
    /** The piece they're asking about (from "Ask about this piece"). */
    piece: { id: number; name: string; url: string } | null;
    topics: { value: string; label: string }[];
    /** A question the chat couldn't answer, to start the message with. */
    question: string;
}>();

const analyticsVisitorId = visitorId();

/** Asking from a piece's page is most often about buying it. */
const defaultTopic = props.piece ? 'buy' : 'question';

const fieldClass =
    'border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm';
</script>

<template>
    <Head title="Contact" />

    <article class="mx-auto grid max-w-2xl gap-6 p-4 pb-12">
        <div class="grid gap-2">
            <h1 class="text-3xl font-semibold">Contact</h1>
            <p class="text-muted-foreground">
                Questions about a piece, or interested in buying something? Send
                a message and we'll reply by email.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            reset-on-success
            v-slot="{ errors, processing, wasSuccessful }"
            class="grid gap-5"
        >
            <p
                v-if="wasSuccessful"
                role="status"
                data-test="contact-sent"
                class="rounded-md border border-green-200 bg-green-50 px-3 py-2 text-green-800"
            >
                Thanks! Your message was sent. We'll reply by email.
            </p>

            <div
                v-if="piece"
                class="bg-muted rounded-md px-3 py-2 text-sm"
                data-test="contact-piece"
            >
                About:
                <Link :href="piece.url" class="font-medium underline">
                    {{ piece.name }}
                </Link>
                <input type="hidden" name="art_piece_id" :value="piece.id" />
            </div>
            <!-- Anonymous, for the Stats page's "sent a message" count. -->
            <input
                type="hidden"
                name="visitor_id"
                :value="analyticsVisitorId"
            />
            <InputError :message="errors.art_piece_id" />

            <div class="grid gap-2 sm:grid-cols-2 sm:gap-4">
                <div class="grid gap-2">
                    <Label for="name">Your name</Label>
                    <Input
                        id="name"
                        name="name"
                        required
                        maxlength="120"
                        autocomplete="name"
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="email">Your email</Label>
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="email"
                    />
                    <InputError :message="errors.email" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="topic">What's it about?</Label>
                <select
                    id="topic"
                    name="topic"
                    :class="[fieldClass, 'bg-white']"
                    required
                >
                    <option
                        v-for="topic in topics"
                        :key="topic.value"
                        :value="topic.value"
                        :selected="topic.value === defaultTopic"
                    >
                        {{ topic.label }}
                    </option>
                </select>
                <InputError :message="errors.topic" />
            </div>

            <div class="grid gap-2">
                <Label for="message">Message</Label>
                <Textarea
                    id="message"
                    name="message"
                    :default-value="question"
                    rows="6"
                    required
                    minlength="10"
                    maxlength="5000"
                    class="md:text-sm"
                />
                <InputError :message="errors.message" />
            </div>

            <!--
                Honeypot: hidden from people (and screen readers), so only
                bots fill it in; the server refuses messages that have it.
            -->
            <div
                aria-hidden="true"
                class="absolute -left-[10000px] h-0 overflow-hidden"
            >
                <label for="website">Website</label>
                <input
                    id="website"
                    name="website"
                    type="text"
                    tabindex="-1"
                    autocomplete="off"
                />
            </div>
            <InputError :message="errors.website" />

            <Button
                type="submit"
                class="justify-self-start"
                :disabled="processing"
                data-test="contact-send"
            >
                <Spinner v-if="processing" />
                Send message
            </Button>
        </Form>
    </article>
</template>
