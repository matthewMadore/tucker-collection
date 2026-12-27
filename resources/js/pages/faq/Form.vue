<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    destroy,
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/FaqEntryController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Chat answers', href: index() }],
    },
});

const props = defineProps<{
    /** The entry being edited, or null when adding one. */
    entry: {
        id: number;
        question: string;
        answer: string;
        keywords: string;
        is_published: boolean;
    } | null;
    /** A new answer's starting text ("Save as FAQ" from a chat question). */
    prefill: { question: string; answer: string } | null;
}>();

const form = useForm({
    question: props.entry?.question ?? props.prefill?.question ?? '',
    answer: props.entry?.answer ?? props.prefill?.answer ?? '',
    keywords: props.entry?.keywords ?? '',
    is_published: props.entry?.is_published ?? false,
});

const deleteForm = useForm({});

function save(): void {
    if (props.entry) {
        form.put(update.url(props.entry.id), { preserveScroll: true });
    } else {
        form.post(store.url(), { preserveScroll: true });
    }
}

function remove(): void {
    if (props.entry) {
        deleteForm.delete(destroy.url(props.entry.id));
    }
}

const textarea =
    'border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 dark:bg-input/30 w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base leading-relaxed shadow-xs outline-none focus-visible:ring-[3px]';
</script>

<template>
    <Head :title="entry ? 'Edit answer' : 'New answer'" />

    <form
        class="mx-auto grid w-full max-w-2xl gap-5 p-4 pb-12"
        @submit.prevent="save"
    >
        <h1 class="text-xl font-semibold">
            {{ entry ? 'Edit answer' : 'New answer' }}
        </h1>

        <div class="grid gap-2">
            <Label for="question">Question</Label>
            <Input
                id="question"
                v-model="form.question"
                class="text-base"
                maxlength="200"
                required
                placeholder="How much is shipping?"
            />
            <InputError :message="form.errors.question" />
        </div>

        <div class="grid gap-2">
            <Label for="answer">Answer</Label>
            <textarea
                id="answer"
                v-model="form.answer"
                rows="6"
                maxlength="2000"
                :class="textarea"
                data-test="faq-answer"
            ></textarea>
            <InputError :message="form.errors.answer" />
        </div>

        <div class="grid gap-2">
            <Label for="keywords">Other words people use</Label>
            <p class="text-muted-foreground text-sm">
                So different wordings find this answer too, e.g. "canada
                overseas abroad". Separate them with spaces.
            </p>
            <Input
                id="keywords"
                v-model="form.keywords"
                class="text-base"
                maxlength="300"
            />
            <InputError :message="form.errors.keywords" />
        </div>

        <!-- The whole row is the tap target (phones). -->
        <Label
            for="is_published"
            class="flex cursor-pointer items-start gap-3 rounded-md border p-3 font-normal"
        >
            <Checkbox
                id="is_published"
                v-model="form.is_published"
                class="mt-0.5"
                data-test="faq-published"
            />
            <span class="grid gap-0.5">
                <span class="font-medium">Published</span>
                <span class="text-muted-foreground text-sm"
                    >The chat uses this answer. Leave it off while it's a
                    draft.</span
                >
            </span>
        </Label>

        <div class="grid gap-3 sm:flex sm:items-center sm:justify-between">
            <Button
                type="submit"
                size="lg"
                class="w-full sm:w-auto"
                :disabled="form.processing || !form.isDirty"
                data-test="save-faq"
            >
                {{ form.processing ? 'Saving…' : 'Save' }}
            </Button>

            <Dialog v-if="entry">
                <DialogTrigger as-child>
                    <Button
                        type="button"
                        variant="ghost"
                        class="text-destructive"
                        >Delete</Button
                    >
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete this answer?</DialogTitle>
                        <DialogDescription>
                            The chat stops using it. This can't be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            :disabled="deleteForm.processing"
                            @click="remove"
                        >
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    </form>
</template>
