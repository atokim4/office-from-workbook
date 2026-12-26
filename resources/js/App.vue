<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, session } from './api';
import { day, demoDay } from './format';
import DemoLogin from './pages/DemoLogin.vue';
import Login from './pages/Login.vue';

const route = useRoute();
const router = useRouter();
const open = ref(false);
watch(() => route.path, () => (open.value = false));

const links = computed(() => (session.user?.role === 'worker' ? [] : [
    ['/', 'This week'], ['/jobs', 'Jobs'], ['/quotes', 'Quotes'], ['/invoices', 'Invoices'], ['/customers', 'Customers'], ['/hours', 'Hours'], ['/staff', 'Staff'],
    ...(session.user?.role === 'owner' ? [['/imports', 'Workbooks'], ['/logins', 'Logins']] : []),
]));
const isHere = (to) => (to === '/' ? route.path === '/' : route.path.startsWith(to));

async function signOut() {
    await api('DELETE', 'session').catch(() => {});
    session.user = null;
    router.replace('/');
}
</script>

<template>
    <p v-if="!session.ready" class="wait" role="status">Opening…</p>
    <component :is="demoDay ? DemoLogin : Login" v-else-if="!session.user" />
    <div v-else class="shell" :class="{ worker: session.user.role === 'worker' }">
        <a class="skip" href="#main">Skip to the page</a>
        <header class="rail">
            <RouterLink to="/" class="firm">Larkmoor <span>Electrical</span></RouterLink>
            <button v-if="links.length" class="menu" type="button" :aria-expanded="open" aria-controls="nav" @click="open = !open">{{ open ? 'Close' : 'Menu' }}</button>
            <nav v-if="links.length" id="nav" :class="{ open }" aria-label="Main">
                <RouterLink v-for="[to, label] in links" :key="to" :to="to" :aria-current="isHere(to) ? 'page' : null">{{ label }}</RouterLink>
            </nav>
            <div class="me" :class="{ open }">
                <span>{{ session.user.name }}</span>
                <a href="/api/export" download>{{ session.user.role === 'worker' ? 'My jobs and hours (.xlsx)' : 'Export to .xlsx' }}</a>
                <button type="button" @click="signOut">{{ demoDay ? 'Be someone else' : 'Sign out' }}</button>
            </div>
        </header>
        <main id="main" tabindex="-1"><p v-if="demoDay" class="small demo">Demo with a made-up firm. Changes stay in your own copy. It is always {{ day(demoDay) }} here.</p><RouterView :key="route.path" /></main>
    </div>
</template>
