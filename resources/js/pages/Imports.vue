<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, get } from '../api';
import { count } from '../format';
import { useAction, useLoad } from '../load';
import { demoDay } from '../format';
import DemoWorkbooks from '../parts/DemoWorkbooks.vue';
import State from '../parts/State.vue';

const router = useRouter();
const { data, error, loading, load } = useLoad(() => get('imports'));
const { busy, error: failed, run } = useAction();
const over = ref(false);

const send = (file) => file && run(async () => {
    const body = new FormData();
    body.append('workbook', file);
    const { id, already } = await api('POST', 'imports', body);
    router.push({ path: `/imports/${id}`, query: already ? { already: 1 } : { new: 1 } });
});
const counts = (i) => JSON.parse(i.counts ?? '{}');
</script>

<template>
    <h1>Workbooks</h1>
    <p>Bring in the firm's Excel file. You see what would happen to every row before anything is added.</p>
    <DemoWorkbooks v-if="demoDay" />
    <label v-else class="drop" :class="{ over, busy }" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; send($event.dataTransfer.files[0])">
        <b>{{ busy ? 'Sending the workbook…' : 'Choose a workbook' }}</b>
        <span>or drop it here. Excel .xlsx, up to 10 MB, no macros.</span>
        <input type="file" accept=".xlsx" :disabled="busy" @change="send($event.target.files[0]); $event.target.value = ''">
    </label>
    <p v-if="failed" class="problem" role="alert">{{ failed }}</p>
    <h2>Brought in before</h2>
    <State v-bind="{ loading, error, has: !!data }" @again="load" />
    <ul v-if="data?.length" class="rows">
        <li v-for="i in data" :key="i.id">
            <RouterLink :to="`/imports/${i.id}`"><b>{{ i.file_name }}</b> <span>{{ count(counts(i).rows, 'row') }}, {{ counts(i).imported }} imported{{ i.state === 'undone' ? ', then undone' : '' }}</span></RouterLink>
            <span v-if="i.state === 'done' && counts(i).needs_you" class="status" data-is="needs you">{{ counts(i).needs_you }} need you</span>
        </li>
    </ul>
    <p v-else-if="data" class="none">No workbook has been brought in yet.</p>
</template>
