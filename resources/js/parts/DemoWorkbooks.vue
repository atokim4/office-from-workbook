<script setup>
import { useRouter } from 'vue-router';
import { api, get } from '../api';
import { useAction, useLoad } from '../load';
import State from './State.vue';

const router = useRouter();
const { data, error, loading, load } = useLoad(() => get('demo/workbooks'));
const { busy, error: failed, run } = useAction();
const bring = (key) => run(async () => {
    const { id, already } = await api('POST', `demo/workbooks/${key}`);
    router.push({ path: `/imports/${id}`, query: already ? { already: 1 } : { new: 1 } });
});
</script>

<template>
    <p class="note">This demo takes no files of your own, so nobody's real data ends up in it. Try one of these.</p>
    <State v-bind="{ loading, error, has: !!data }" @again="load" />
    <p v-if="failed" class="problem" role="alert">{{ failed }}</p>
    <ul v-if="data" class="rows books">
        <li v-for="w in data" :key="w.key">
            <span><b>{{ w.name }}</b> <span>{{ w.about }}</span></span>
            <span class="acts"><a class="second" :href="`/api/demo/workbooks/${w.key}`" download :aria-label="`Download ${w.name}`">Download</a><button type="button" class="go" :disabled="busy" :aria-label="`Bring in ${w.name}`" @click="bring(w.key)">Bring in</button></span>
        </li>
    </ul>
</template>
