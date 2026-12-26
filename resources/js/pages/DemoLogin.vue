<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, session } from '../api';
import { useAction } from '../load';

const router = useRouter();
const { busy, error, run } = useAction();
const fresh = ref(false);
const been = localStorage.getItem('been') === '1'; // nothing to throw away on a first visit
const roles = [['owner', 'Maeve, the owner', 'Everything, with the workbook import'], ['office', 'Fern, in the office', 'Jobs, quotes and invoices, but no pay'], ['worker', 'Tomasz, an electrician', 'Only their own jobs and hours, made for a phone']];
const enter = (role) => run(async () => {
    const user = await api('POST', 'demo/session', { role, fresh: fresh.value });
    localStorage.setItem('been', '1');
    session.note = '';
    session.user = user;
    router.replace('/');
});
</script>

<template>
    <main class="login">
        <form @submit.prevent>
            <h1>Larkmoor <span>Electrical</span></h1>
            <p>A small firm's office app, filled from its old Excel workbook. Look around as:</p>
            <p v-if="session.note" class="note" role="status">{{ session.note }}</p>
            <button v-for="[role, name, sees] in roles" :key="role" type="button" class="who" :disabled="busy" @click="enter(role)"><b>{{ name }}</b><span>{{ sees }}</span></button>
            <label v-if="been && !session.note" class="tick"><input v-model="fresh" type="checkbox"> Throw away my changes and start again</label>
            <p v-if="error" class="problem" role="alert">{{ error }}</p>
            <p class="small">The firm and everyone in it are made up; this is a personal project. You get a copy of your own, which is deleted after a while.</p>
        </form>
    </main>
</template>
