<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, get } from '../api';
import { capital, count, money } from '../format';
import { useAction, useLoad } from '../load';
import Cable from '../parts/Cable.vue';
import Question from '../parts/Question.vue';
import State from '../parts/State.vue';
import { questions, target } from '../questions';

const route = useRoute();
const router = useRouter();
const id = route.params.id;
const answers = reactive({});
const said = reactive(new Map());
const isNew = ref('new' in route.query);
const sent = () => Object.fromEntries(Object.entries(answers).filter(([, v]) => v !== null));
const { data: page, error, loading, load } = useLoad(() => (isNew.value ? api('POST', `imports/${id}/preview`, { answers: sent() }) : get(`imports/${id}`)));
const { busy, error: failed, run } = useAction();
const done = ref('');

const isOpen = computed(() => isNew.value || page.value?.state === 'done');
const asked = computed(() => questions(page.value?.rows ?? []));
const waitingRows = computed(() => new Set(asked.value.waiting.flatMap((w) => w.rows.map((r) => r.id))).size);
const given = computed(() => Object.keys(sent()).length);

function answer(changed, about) {
    Object.assign(answers, changed);
    const key = Object.keys(changed).find((k) => !k.startsWith('row|')) ?? Object.keys(changed)[0];
    said.set(key, { ...about, keys: Object.keys(changed) });
    // Before the import each answer is tried at once, so the picture above is always the true one.
    if (isNew.value) load();
}
function takeBack(key) {
    for (const k of said.get(key).keys) answers[k] = null;
    said.delete(key);
    if (isNew.value) load();
}

const commit = () => run(async () => {
    try {
        await api('POST', `imports/${id}/commit`, { digest: page.value.digest, answers: sent() });
    } catch (e) {
        await load();
        throw e;
    }
    await finished('The workbook is in. Nothing was half saved: it went in as one step.');
});
const addAnswered = () => run(async () => {
    const before = page.value.counts.needs_you;
    await api('POST', `imports/${id}/answer`, { answers: sent() });
    await finished('');
    const fewer = before - page.value.counts.needs_you;
    done.value = fewer ? `${count(fewer, 'row')} settled.` : 'These answers settled no row yet. See what is still asked below.';
});
async function finished(message) {
    isNew.value = false;
    Object.keys(answers).forEach((k) => delete answers[k]);
    said.clear();
    await router.replace({ query: {} });
    await load();
    done.value = message;
    window.scrollTo({ top: 0 });
}
const undo = () => window.confirm('Take this import out again? Its records are removed; everything else stays as it is.') && run(async () => {
    await api('POST', `imports/${id}/undo`);
    await load();
    done.value = 'Undone. Every record this import had added is gone.';
});

const sees = reactive({ status: '', sheet: '', max: 60 });
watch(() => [sees.status, sees.sheet], () => (sees.max = 60));
const sheets = computed(() => [...new Set((page.value?.rows ?? []).map((r) => r.sheet))]);
const rows = computed(() => (page.value?.rows ?? []).filter((r) => (!sees.status || r.status === sees.status) && (!sees.sheet || r.sheet === sees.sheet)));
const WORDS = { imported: 'Imported', merged: 'Merged', needs_you: 'Needs you', left_out: 'Left out' };
const became = (r) => ({ merged: [target(r.into) && `Into ${target(r.into)}`, r.because].filter(Boolean).join(': '), needs_you: r.asks.map((a) => a.why).join('; ') })[r.status] ?? '';
const sum = (m) => m.imported + m.merged + m.needs_you + m.left_out;
const LIST = { customers: 'customers', staff: 'staff', jobs: 'jobs', quotes: 'quotes', hours: 'hours', invoices: 'invoices' };
const listed = computed(() => [...Map.groupBy(page.value?.listed ?? [], (l) => l.kind)].sort(([a], [b]) => (a === 'heading row') - (b === 'heading row')));
</script>

<template>
    <p class="back"><RouterLink to="/imports">Workbooks</RouterLink></p>
    <State v-bind="{ loading, error, has: !!page }" @again="load" />
    <template v-if="page">
        <div class="top"><h1>{{ isNew ? 'Before anything is added' : page.file_name }}</h1><button v-if="page.state === 'done'" type="button" class="second" :disabled="busy" @click="undo">Undo this import</button></div>
        <p v-if="'already' in route.query" class="note">This very file was brought in before, so nothing was added. This is that import.</p>
        <p v-if="page.state === 'undone'" class="note">This import was undone. None of these rows are in the app.</p>
        <p v-if="done" class="good" role="status">{{ done }}</p>
        <p v-if="failed" class="problem" role="alert">{{ failed }}</p>

        <Cable :counts="page.counts" :finished="!isNew" />
        <p class="adds" :aria-busy="loading">{{ page.counts.rows }} = {{ page.counts.imported }} + {{ page.counts.merged }} + {{ page.counts.needs_you }} + {{ page.counts.left_out }}. {{ sum(page.counts) === page.counts.rows ? 'No row is missing.' : 'This does not add up: please don\'t use this import.' }}<template v-if="loading"> Checking your answer…</template></p>

        <section v-if="isOpen && page.counts.needs_you" class="ask">
            <h2>{{ count(asked.open.length, 'question') }} for you</h2>
            <p>The workbook can be read in more than one way here. {{ isNew ? 'Answer now, or import the rest and come back to these.' : 'These rows are kept, but aren\'t in the lists yet.' }}</p>
            <Question v-for="q in asked.open" :key="q.key" :q="q" :answers="answers" @answer="answer" />
            <p v-if="waitingRows" class="small">{{ count(waitingRows, 'more row') }} {{ waitingRows === 1 ? 'depends' : 'depend' }} on these answers and will follow by {{ waitingRows === 1 ? 'itself' : 'themselves' }}.</p>
        </section>
        <section v-if="isNew && said.size">
            <h2>Your answers</h2>
            <ul class="rows"><li v-for="[key, s] in said" :key="key"><span><b>{{ capital(s.label) }}</b> <span>{{ s.why }}</span></span><button type="button" class="plain" @click="takeBack(key)">Change</button></li></ul>
        </section>

        <section>
            <h2>The money, to the penny</h2>
            <div class="scroll" tabindex="0" role="region" aria-label="Money per sheet"><table>
                <thead><tr><th scope="col">Sheet and column</th><th scope="col" class="money">In the workbook</th><th scope="col" class="money">Imported</th><th scope="col" class="money">Merged</th><th scope="col" class="money">Needs you</th><th scope="col" class="money">Left out</th><th scope="col">Adds up</th></tr></thead>
                <tbody><tr v-for="m in page.money" :key="m.sheet + m.field"><th scope="row">{{ m.sheet }}, {{ m.heading }}<small v-if="m.unread">{{ count(m.unread, 'cell') }} can't be read as an amount and {{ m.unread === 1 ? 'isn\'t' : 'aren\'t' }} in these sums</small></th>
                    <td class="money"><b>{{ money(m.source) }}</b></td><td class="money">{{ money(m.imported) }}</td><td class="money">{{ money(m.merged) }}</td><td class="money">{{ money(m.needs_you) }}</td><td class="money">{{ money(m.left_out) }}</td>
                    <td>{{ sum(m) === m.source ? 'Yes' : `No, ${money(m.source - sum(m))} apart` }}</td></tr></tbody>
            </table></div>
        </section>

        <section>
            <h2>In the workbook, but not a record</h2>
            <p>Nothing here is dropped without telling you.</p>
            <details v-for="[kind, items] in listed" :key="kind" :open="kind !== 'heading row' && items.length < 6"><summary>{{ capital(kind) }} <span class="small">{{ items.length }}</span></summary>
                <ul class="source"><li v-for="(l, i) in items" :key="i"><b>{{ l.sheet }}{{ l.row ? ` row ${l.row}` : '' }}</b> {{ l.text }}</li></ul></details>
        </section>

        <section>
            <h2>Every row</h2>
            <form class="find" @submit.prevent>
                <label>What became of it<select v-model="sees.status"><option value="">All</option><option v-for="(w, s) in WORDS" :key="s" :value="s">{{ w }} ({{ page.counts[s] }})</option></select></label>
                <label>Sheet<select v-model="sees.sheet"><option value="">All</option><option v-for="s in sheets" :key="s">{{ s }}</option></select></label>
            </form>
            <table class="every">
                <thead><tr><th scope="col">Row</th><th scope="col">In the workbook</th><th scope="col">Here</th></tr></thead>
                <tbody><tr v-for="r in rows.slice(0, sees.max)" :key="r.id"><td>{{ r.sheet }} {{ r.row }}</td><td>{{ Object.values(r.raw).join(' | ') }}</td>
                    <td><RouterLink v-if="r.record_id" :to="`/${LIST[r.kind]}/${r.record_id}`" class="status" :data-is="r.status">{{ WORDS[r.status] }}</RouterLink><span v-else class="status" :data-is="r.status">{{ WORDS[r.status] }}</span>
                        <small>{{ became(r) }}</small><small v-for="n in r.notes" :key="n">{{ n }}</small></td></tr></tbody>
            </table>
            <button v-if="rows.length > sees.max" type="button" class="second" @click="sees.max += 200">Show more ({{ rows.length - sees.max }} left)</button>
        </section>

        <div v-if="isNew || given" class="bar">
            <template v-if="isNew">
                <span v-if="page.counts.needs_you">{{ count(page.counts.needs_you, 'row') }} will wait for your answer.</span><span v-else>Every row is settled.</span>
                <button type="button" class="go" :disabled="busy || loading || !page.counts.imported && !page.counts.merged" @click="commit">{{ busy ? 'Importing…' : `Import ${count(page.counts.imported, 'row')}` }}</button>
            </template>
            <template v-else><span>{{ count(said.size, 'answer') }} ready.</span><button type="button" class="go" :disabled="busy" @click="addAnswered">{{ busy ? 'Adding…' : 'Use these answers' }}</button></template>
        </div>
    </template>
</template>
