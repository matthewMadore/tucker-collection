<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Code, LayoutGrid } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import ChatWidget from '@/components/ChatWidget.vue';
import { Button } from '@/components/ui/button';
import { SOURCE_CODE_URL } from '@/lib/links';
import { loadStripeWhenIdle } from '@/lib/stripe';
import { onMounted } from 'vue';
import { about, contact, dashboard, home, login, stats } from '@/routes';

/*
 * Stripe's fraud signals cover the whole visit, so its script loads on
 * every public page, after the page itself (only when selling is on).
 */
onMounted(() => loadStripeWhenIdle(usePage().props.stripeKey));
</script>

<template>
    <!-- Always white: the public site ignores dark mode. -->
    <div class="always-light bg-paper flex min-h-svh flex-col">
        <header class="border-sidebar-border/80 border-b">
            <div
                class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-2 px-2.5 min-[360px]:px-4 sm:gap-4"
            >
                <!-- On phones only the logo shows (the name stays for screen readers). -->
                <Link
                    :href="home()"
                    class="flex items-center gap-x-2 max-sm:[&>div]:sr-only"
                >
                    <AppLogo />
                </Link>
                <!-- Narrower buttons on phones, so all of them fit. -->
                <nav
                    class="flex items-center sm:gap-1 [&>*]:px-0.5 min-[360px]:[&>*]:px-1.5 sm:[&>*]:px-3"
                    aria-label="Site"
                >
                    <Button as-child variant="ghost" size="sm">
                        <Link
                            :href="home()"
                            :aria-current="
                                $page.component === 'gallery/Index' ||
                                $page.component === 'gallery/Show'
                                    ? 'page'
                                    : undefined
                            "
                        >
                            Gallery
                        </Link>
                    </Button>
                    <Button as-child variant="ghost" size="sm">
                        <Link
                            :href="about()"
                            :aria-current="
                                $page.component === 'gallery/About'
                                    ? 'page'
                                    : undefined
                            "
                        >
                            About
                        </Link>
                    </Button>
                    <Button as-child variant="ghost" size="sm">
                        <Link
                            :href="contact()"
                            :aria-current="
                                $page.component === 'gallery/Contact'
                                    ? 'page'
                                    : undefined
                            "
                        >
                            Contact
                        </Link>
                    </Button>
                    <Button as-child variant="ghost" size="sm">
                        <Link
                            :href="stats()"
                            :aria-current="
                                $page.component === 'gallery/Stats'
                                    ? 'page'
                                    : undefined
                            "
                        >
                            Stats
                        </Link>
                    </Button>
                    <!--
                        The site's source code, in a new tab. On phones just
                        the </> icon (the word stays for screen readers), so
                        the header still fits.
                    -->
                    <Button as-child variant="ghost" size="sm">
                        <a
                            :href="SOURCE_CODE_URL"
                            target="_blank"
                            rel="noopener noreferrer"
                            title="Source code on GitHub"
                            data-test="source-code-link"
                        >
                            <Code class="size-4 sm:hidden" aria-hidden="true" />
                            <span class="max-sm:sr-only">Code</span>
                        </a>
                    </Button>
                    <Button
                        v-if="$page.props.auth.user"
                        as-child
                        variant="outline"
                        size="sm"
                    >
                        <!-- On phones just the icon, like Code, so it fits. -->
                        <Link :href="dashboard()" data-test="dashboard-link">
                            <LayoutGrid
                                class="size-4 sm:hidden"
                                aria-hidden="true"
                            />
                            <span class="max-sm:sr-only">Dashboard</span>
                        </Link>
                    </Button>
                    <Button v-else as-child variant="ghost" size="sm">
                        <Link :href="login()">Log in</Link>
                    </Button>
                </nav>
            </div>
            <p
                v-if="$page.props.underConstruction"
                role="note"
                class="bg-muted text-foreground px-4 py-2 text-center text-sm"
            >
                Site under construction: pieces aren't for sale yet.
            </p>
        </header>
        <!-- Room at the bottom so the chat button never covers the end of a page. -->
        <main
            class="mx-auto w-full max-w-7xl flex-1"
            :class="{ 'pb-16': $page.props.chatEnabled }"
        >
            <slot />
        </main>

        <ChatWidget v-if="$page.props.chatEnabled" />
    </div>
</template>
