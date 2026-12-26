<script setup>
import { ref } from 'vue';
import { api, session } from '../api';
import { useAction } from '../load';

const email = ref('');
const password = ref('');
const { busy, error, run } = useAction();
const signIn = () => run(async () => (session.user = await api('POST', 'session', { email: email.value, password: password.value })));
</script>

<template>
    <main class="login">
        <form @submit.prevent="signIn">
            <h1>Larkmoor <span>Electrical</span></h1>
            <label>Email<input v-model="email" type="email" autocomplete="username" required autofocus></label>
            <label>Password<input v-model="password" type="password" autocomplete="current-password" required></label>
            <p v-if="error" class="problem" role="alert">{{ error }}</p>
            <button class="go" :disabled="busy">{{ busy ? 'Signing in…' : 'Sign in' }}</button>
            <p class="small">A made-up firm. This is a personal project, not a real company's app.</p>
        </form>
    </main>
</template>
