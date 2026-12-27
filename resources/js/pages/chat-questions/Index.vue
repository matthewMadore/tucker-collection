<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index } from '@/actions/App/Http/Controllers/ChatQuestionController';
import {
    create,
    index as faqIndex,
} from '@/actions/App/Http/Controllers/FaqEntryController';
import { Badge } from '@/components/ui/badge';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Chat answers', href: faqIndex() },
            { title: 'What people asked', href: index() },
        ],
    },
});

type Question = {
    id: number;
    /** Emails and long numbers are masked. */
    question: string;
    answer: string | null;
    /** faq, filter (offered to show pieces), ai, or store (no answer: offered to message the store). */
    source: 'faq' | 'filter' | 'ai' | 'store';
    /** The piece whose page they asked from. */
    piece: string | null;
    at: string;
};

defineProps<{
    questions: {
        data: Question[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    keepDays: number;
}>();

const sourceLabel: Record<Question['source'], string> = {
    faq: 'Your answer',
    filter: 'Showed pieces',
    ai: 'AI answered',
    store: 'Not answered',
};

const when = (iso: string): string =>
    new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

/** "Save as FAQ": a new answer started from this question (and the AI's answer). */
function saveAsFaq(question: Question): string {
    return create.url({
        query: {
            question: question.question,
            answer: question.source === 'ai' ? (question.answer ?? '') : '',
        },
    });
}
</script>

<template>
    <Head title="What people asked" />

    <!-- Made for a phone: one column. -->
    <div class="mx-auto grid w-full max-w-2xl gap-5 p-4 pb-12">
        <div class="grid gap-1">
            <h1 class="text-xl font-semibold">What people asked</h1>
            <p class="text-muted-foreground text-sm">
                Questions from the site's chat, newest first. Emails and phone
                numbers are hidden, and questions are deleted after
                {{ keepDays }} days. Asked often? Save it as an FAQ answer.
            </p>
        </div>

        <p
            v-if="questions.data.length === 0"
            class="text-muted-foreground text-sm"
        >
            No questions yet.
        </p>

        <ul class="grid gap-2">
            <li
                v-for="question in questions.data"
                :key="question.id"
                class="grid gap-2 rounded-lg border p-3"
                data-test="chat-question-row"
            >
                <div class="flex items-start justify-between gap-2">
                    <p class="font-medium whitespace-pre-line">
                        {{ question.question }}
                    </p>
                    <Badge
                        :variant="
                            question.source === 'store'
                                ? 'destructive'
                                : 'secondary'
                        "
                        class="shrink-0"
                        >{{ sourceLabel[question.source] }}</Badge
                    >
                </div>
                <p
                    v-if="question.answer"
                    class="text-muted-foreground line-clamp-3 text-sm whitespace-pre-line"
                >
                    {{ question.answer }}
                </p>
                <div
                    class="text-muted-foreground flex flex-wrap items-center justify-between gap-2 text-xs"
                >
                    <span>
                        {{ when(question.at) }}
                        <template v-if="question.piece">
                            · on “{{ question.piece }}”</template
                        >
                    </span>
                    <Link
                        v-if="
                            question.source === 'ai' ||
                            question.source === 'store'
                        "
                        :href="saveAsFaq(question)"
                        class="text-foreground text-sm font-medium underline underline-offset-4"
                        data-test="save-as-faq"
                        >Save as FAQ</Link
                    >
                </div>
            </li>
        </ul>

        <div
            v-if="questions.last_page > 1"
            class="flex items-center justify-between"
        >
            <Link
                v-if="questions.prev_page_url"
                :href="questions.prev_page_url"
                preserve-scroll
            >
                Previous
            </Link>
            <span v-else></span>
            <span
                >Page {{ questions.current_page }} of
                {{ questions.last_page }}</span
            >
            <Link
                v-if="questions.next_page_url"
                :href="questions.next_page_url"
                preserve-scroll
            >
                Next
            </Link>
            <span v-else></span>
        </div>
    </div>
</template>
