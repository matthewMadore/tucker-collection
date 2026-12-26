<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { about, contact, dashboard, home, login, stats } from '@/routes';
</script>

<template>
    <!-- Always white: the public site ignores dark mode. -->
    <div class="always-light bg-paper flex min-h-svh flex-col">
        <header class="border-sidebar-border/80 border-b">
            <div
                class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-2 px-4 sm:gap-4"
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
                    class="flex items-center sm:gap-1 [&>*]:px-1 min-[360px]:[&>*]:px-1.5 sm:[&>*]:px-3"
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
                    <Button
                        v-if="$page.props.auth.user"
                        as-child
                        variant="outline"
                        size="sm"
                    >
                        <Link :href="dashboard()">Dashboard</Link>
                    </Button>
                    <Button v-else as-child variant="ghost" size="sm">
                        <Link :href="login()">Log in</Link>
                    </Button>
                </nav>
            </div>
        </header>
        <p
            v-if="$page.props.underConstruction"
            role="note"
            class="bg-muted text-muted-foreground px-4 py-2 text-center text-sm"
        >
            Site under construction: pieces aren't for sale yet.
        </p>
        <main class="mx-auto w-full max-w-7xl flex-1">
            <slot />
        </main>
    </div>
</template>
