<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index as askedIndex } from '@/actions/App/Http/Controllers/ChatQuestionController';
import {
    create,
    edit,
    index,
} from '@/actions/App/Http/Controllers/FaqEntryController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Chat answers', href: index() }],
    },
});

type Entry = {
    id: number;
    question: string;
    answer: string;
    is_published: boolean;
};

const props = defineProps<{
    entries: Entry[];
    /** The question last tried, and the published answer it got (if any). */
    tried: {
        question: string;
        match: { id: number; question: string; answer: string } | null;
    } | null;
}>();

const question = ref(props.tried?.question ?? '');

function tryQuestion(): void {
    router.get(
        index.url({ query: { try: question.value } }),
        {},
        { preserveScroll: true, preserveState: true, only: ['tried'] },
    );
}
</script>

<template>
    <Head title="Chat answers" />

    <!-- Made for a phone: one column, 16px text in the boxes. -->
    <div class="mx-auto grid w-full max-w-2xl gap-6 p-4 pb-12">
        <div class="flex items-start justify-between gap-3">
            <div class="grid gap-1">
                <h1 class="text-xl font-semibold">Chat answers</h1>
                <p class="text-muted-foreground text-sm">
                    The site's chat answers from these first. Only published
                    answers are used.
                    <Link
                        :href="askedIndex()"
                        class="text-foreground font-medium underline underline-offset-4"
                        data-test="what-people-asked"
                        >See what people asked</Link
                    >
                </p>
            </div>
            <Button as-child class="shrink-0">
                <Link :href="create()" data-test="new-faq">New</Link>
            </Button>
        </div>

        <form
            class="grid gap-2 rounded-lg border p-3"
            @submit.prevent="tryQuestion"
        >
            <label for="try" class="text-sm font-medium">Try a question</label>
            <div class="flex gap-2">
                <Input
                    id="try"
                    v-model="question"
                    class="text-base"
                    maxlength="500"
                    placeholder="do u ship to canada?"
                    data-test="try-question"
                />
                <Button type="submit" variant="secondary">Try</Button>
            </div>
            <div v-if="tried" class="text-sm" data-test="try-result">
                <template v-if="tried.match">
                    Answered by
                    <Link
                        :href="edit(tried.match.id)"
                        class="font-medium underline underline-offset-4"
                        >{{ tried.match.question }}</Link
                    >
                </template>
                <template v-else>
                    No answer matches. The chat would offer to put them in touch
                    with you. Add words they used to an answer's keywords, or
                    write a new answer.
                </template>
            </div>
        </form>

        <ul class="grid gap-2 wrap-anywhere">
            <li v-for="entry in entries" :key="entry.id">
                <Link
                    :href="edit(entry.id)"
                    class="hover:border-primary grid gap-1 rounded-lg border p-3 transition-colors"
                    data-test="faq-entry"
                >
                    <span class="flex items-start justify-between gap-2">
                        <span class="font-medium">{{ entry.question }}</span>
                        <Badge
                            v-if="!entry.is_published"
                            variant="secondary"
                            class="shrink-0"
                            >{{
                                entry.answer === '' ? 'Needs answer' : 'Draft'
                            }}</Badge
                        >
                    </span>
                    <span
                        v-if="entry.answer !== ''"
                        class="text-muted-foreground line-clamp-2 text-sm"
                        >{{ entry.answer }}</span
                    >
                </Link>
            </li>
        </ul>
    </div>
</template>
