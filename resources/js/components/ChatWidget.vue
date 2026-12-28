<script setup lang="ts">
import { Link, router, useHttp, usePage } from '@inertiajs/vue3';
import { MessageCircleQuestion, SendHorizontal } from '@lucide/vue';
import { DialogDescription } from 'reka-ui';
import { computed, nextTick, ref } from 'vue';
import ChatController from '@/actions/App/Http/Controllers/ChatController';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { track } from '@/lib/analytics';
import { contact } from '@/routes';

/**
 * The site's chat: the store's FAQ answers first, then the AI (from the
 * store's public information), and otherwise a link to send the question
 * to the store (with the question filled in, and the piece when asked
 * from a piece's page). Answers are plain text, never HTML; the only
 * links are this site's own piece pages (/art/...).
 */

/** A gallery filter the chat offers (built by the app, never the AI). */
type FilterOffer = {
    label: string;
    url: string;
    /** How the Stats page names the filter. */
    analytics: string;
};

type Reply = {
    answer: string | null;
    source: 'faq' | 'filter' | 'ai' | 'store';
    matched_question: string | null;
    filter: FilterOffer | null;
};

type Message =
    | { from: 'visitor'; text: string }
    | {
          from: 'store';
          text: string;
          byAi: boolean;
          filter: FilterOffer | null;
      }
    | { from: 'handoff'; question: string; reason: 'unanswered' | 'busy' };

/** A piece's path on this site, e.g. /art/10/sideshow-bob. */
const PIECE_PATH = /(\/art\/\d+(?:\/[a-z0-9-]+)?)/;

/** An answer split into text and this site's piece links. */
function parts(text: string): { text: string; isLink: boolean }[] {
    return text
        .split(PIECE_PATH)
        .filter((part) => part !== '')
        .map((part) => ({ text: part, isLink: PIECE_PATH.test(part) }));
}

const page = usePage<{ artPiece?: { id: number; name: string } }>();

/** The piece being looked at, when the chat is opened on its page. */
const piece = computed(() =>
    page.component === 'gallery/Show' ? (page.props.artPiece ?? null) : null,
);

const open = ref(false);
const messages = ref<Message[]>([]);
const http = useHttp<{ question: string; piece: number | null }, Reply>({
    question: '',
    piece: null,
});
const list = ref<HTMLElement | null>(null);

async function scrollDown(): Promise<void> {
    await nextTick();
    list.value?.scrollTo({ top: list.value.scrollHeight, behavior: 'smooth' });
}

async function send(): Promise<void> {
    const question = http.question.trim();

    if (question === '' || http.processing) {
        return;
    }

    messages.value.push({ from: 'visitor', text: question });
    http.question = question;
    http.piece = piece.value?.id ?? null;
    void scrollDown();

    try {
        const reply = await http.post(ChatController.url());
        messages.value.push(
            reply.answer === null
                ? { from: 'handoff', question, reason: 'unanswered' }
                : {
                      from: 'store',
                      text: reply.answer,
                      byAi: reply.source === 'ai',
                      filter: reply.filter,
                  },
        );
        http.question = '';
    } catch {
        /*
         * Too many questions, or the site is having trouble: the store can
         * still answer by message.
         */
        messages.value.push({ from: 'handoff', question, reason: 'busy' });
    }

    void scrollDown();
}

/** Filter the gallery, and close the chat so the pieces show. */
function showFiltered(filter: FilterOffer): void {
    track('filter_used', { filter: filter.analytics });
    open.value = false;
    router.visit(filter.url);
}

function contactUrl(question: string): string {
    return contact.url({
        query: piece.value ? { piece: piece.value.id, question } : { question },
    });
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetTrigger as-child>
            <Button
                class="fixed right-4 bottom-4 z-40 h-12 rounded-full px-4 shadow-lg"
                data-test="chat-open"
            >
                <MessageCircleQuestion class="size-5" />
                Ask
            </Button>
        </SheetTrigger>

        <!-- From the bottom on phones; a panel at the side on wider screens. -->
        <SheetContent
            side="bottom"
            class="always-light mx-auto h-[85svh] max-w-lg gap-0 rounded-t-xl p-0 sm:right-4 sm:bottom-4 sm:left-auto sm:h-[70svh] sm:rounded-xl sm:border"
        >
            <SheetHeader class="border-b p-4 pr-10">
                <SheetTitle>Ask a question</SheetTitle>
                <DialogDescription class="text-muted-foreground text-sm">
                    Answers come from the store's FAQ and an AI assistant.
                    <template v-if="piece">About “{{ piece.name }}”? </template>
                    For anything else, you can message the store.
                </DialogDescription>
            </SheetHeader>

            <div
                ref="list"
                class="grid flex-1 content-start gap-3 overflow-y-auto p-4"
                aria-live="polite"
                data-test="chat-messages"
            >
                <p
                    v-if="messages.length === 0"
                    class="text-muted-foreground text-sm"
                >
                    Try "Do you ship to Canada?" or "Are these originals?"
                </p>
                <template v-for="(message, index) in messages" :key="index">
                    <p
                        v-if="message.from === 'visitor'"
                        class="bg-primary text-primary-foreground max-w-[85%] justify-self-end rounded-2xl rounded-br-sm px-3 py-2 whitespace-pre-line"
                    >
                        {{ message.text }}
                    </p>
                    <div
                        v-else-if="message.from === 'store'"
                        class="bg-muted grid max-w-[85%] gap-1 rounded-2xl rounded-bl-sm px-3 py-2"
                        data-test="chat-answer"
                    >
                        <p class="whitespace-pre-line">
                            <template
                                v-for="(part, partIndex) in parts(message.text)"
                                :key="partIndex"
                            >
                                <Link
                                    v-if="part.isLink"
                                    :href="part.text"
                                    class="font-medium break-all underline underline-offset-4"
                                    >{{ part.text }}</Link
                                >
                                <template v-else>{{ part.text }}</template>
                            </template>
                        </p>
                        <Button
                            v-if="message.filter"
                            type="button"
                            size="sm"
                            class="mt-1 justify-self-start"
                            data-test="chat-filter"
                            @click="showFiltered(message.filter)"
                        >
                            {{ message.filter.label }}
                        </Button>
                        <p
                            v-if="message.byAi"
                            class="text-muted-foreground text-xs"
                            data-test="chat-ai-note"
                        >
                            AI answer, may be wrong. Prices are confirmed on the
                            piece's page.
                        </p>
                    </div>
                    <p
                        v-else
                        class="bg-muted max-w-[85%] rounded-2xl rounded-bl-sm px-3 py-2"
                        data-test="chat-handoff"
                    >
                        {{
                            message.reason === 'busy'
                                ? "Sorry, I can't answer right now."
                                : "I don't have an answer for that yet."
                        }}
                        <Link
                            :href="contactUrl(message.question)"
                            class="font-medium underline underline-offset-4"
                            >Send your question to the store</Link
                        >
                        and they'll reply by email.
                    </p>
                </template>
                <p v-if="http.processing" class="text-muted-foreground text-sm">
                    …
                </p>
            </div>

            <form class="flex gap-2 border-t p-3" @submit.prevent="send">
                <label for="chat-question" class="sr-only">Your question</label>
                <!-- 16px text, so iPhones don't zoom in. -->
                <input
                    id="chat-question"
                    v-model="http.question"
                    class="border-input focus-visible:border-ring focus-visible:ring-ring/50 min-w-0 flex-1 rounded-full border bg-transparent px-4 py-2 text-base outline-none focus-visible:ring-[3px]"
                    maxlength="500"
                    autocomplete="off"
                    placeholder="Type a question"
                    data-test="chat-question"
                />
                <Button
                    type="submit"
                    size="icon"
                    class="size-10 shrink-0 rounded-full"
                    :disabled="http.processing || http.question.trim() === ''"
                >
                    <SendHorizontal class="size-4" />
                    <span class="sr-only">Send</span>
                </Button>
            </form>
        </SheetContent>
    </Sheet>
</template>
