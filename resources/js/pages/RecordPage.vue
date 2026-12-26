<script setup>
import { computed, ref, useTemplateRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, get, session } from '../api';
import { capital, day, hours, money, pence, plain } from '../format';
import { lists } from '../lists';
import { useAction, useLoad } from '../load';
import Fields from '../parts/Fields.vue';
import History from '../parts/History.vue';
import State from '../parts/State.vue';
import Status from '../parts/Status.vue';

const { list, id } = useRoute().params;
const router = useRouter();
const about = lists[list];
const fields = about.fields.filter((f) => !f.ownerOnly || session.user.role === 'owner');
const editable = fields.filter((f) => !f.fixed && !f.link);
const { data: record, error, loading, load } = useLoad(() => get(`${list}/${id}`));
const { data: near } = useLoad(async () => {
    const by = { customers: 'customer_id', jobs: 'job_id' }[list];
    if (!by) return [];
    const kinds = list === 'customers' ? ['jobs', 'quotes', 'invoices'] : ['quotes', 'invoices', 'hours'];
    return Promise.all(kinds.map(async (k) => ({ kind: k, page: await get(k, { [by]: id }) })));
});
const form = ref(null);
const history = useTemplateRef('history');
const { busy, error: failed, fields: wrong, run } = useAction();
const extra = computed(() => Object.entries(JSON.parse(record.value?.extra ?? 'null') ?? {}));

const shown = (f) => {
    const v = record.value[f.shown ?? f.key];
    return f.type === 'money' ? money(v) : f.type === 'date' ? day(v) : f.type === 'hours' ? hours(v) : (f.words?.[v] ?? v);
};
const edit = () => (form.value = Object.fromEntries(editable.map((f) => [f.key, f.type === 'money' ? plain(record.value[f.key]) : record.value[f.key]])));
const save = () => run(async () => {
    const body = { version: record.value.version };
    for (const f of editable) {
        const v = f.type === 'money' ? pence(form.value[f.key]) : form.value[f.key] === '' ? null : form.value[f.key];
        if (v === undefined) throw new Error(`${f.label}: write an amount such as 1250 or 1,250.50.`);
        if (v !== record.value[f.key]) body[f.key] = v;
    }
    await api('PATCH', `${list}/${id}`, body);
    form.value = null;
    await Promise.all([load(), history.value?.load()]);
});
const accept = () => run(async () => router.push(`/jobs/${(await api('POST', `quotes/${id}/accept`)).id}`));
</script>

<template>
    <p class="back"><RouterLink :to="`/${list}`">{{ about.title }}</RouterLink></p>
    <State v-bind="{ loading, error, has: !!record }" @again="load" />
    <template v-if="record">
        <div class="top">
            <h1>{{ about.name(record) }} <Status v-if="about.status" :value="record.status" /></h1>
            <template v-if="!form">
                <RouterLink v-if="list === 'jobs'" class="go" :to="`/invoices/new?job=${id}`">Make an invoice</RouterLink>
                <button v-if="list === 'quotes' && !record.job_id && record.status !== 'declined'" type="button" class="go" :disabled="busy" @click="accept">Accepted: make the job</button>
                <button v-if="!about.readOnly" type="button" class="second" @click="edit">Edit</button>
            </template>
        </div>
        <p v-if="failed" class="problem" role="alert">{{ failed }}</p>
        <form v-if="form" class="fields panel" @submit.prevent="save">
            <Fields v-model="form" :fields="editable" :errors="wrong" />
            <div class="acts long"><button class="go" :disabled="busy">{{ busy ? 'Saving…' : 'Save' }}</button><button type="button" class="second" @click="form = null">Cancel</button></div>
        </form>
        <dl v-else class="facts">
            <template v-for="f in fields" :key="f.key">
                <div v-if="shown(f)"><dt>{{ f.label }}</dt><dd><RouterLink v-if="f.link && record[f.id]" :to="`/${f.link}/${record[f.id]}`">{{ shown(f) }}</RouterLink><template v-else>{{ f.type === 'select' && !f.words ? capital(shown(f)) : shown(f) }}</template></dd></div>
            </template>
            <div v-for="[heading, value] in extra" :key="heading"><dt>{{ heading }} <small>(other column in the workbook)</small></dt><dd>{{ value }}</dd></div>
            <div v-if="record.import_id"><dt>Where it came from</dt><dd>
                <component :is="session.user.role === 'owner' ? 'RouterLink' : 'span'" :to="`/imports/${record.import_id}`">{{ record.source_row ? `${record.source_sheet}, row ${record.source_row}` : 'A name on another row' }} of the imported workbook</component></dd></div>
        </dl>
        <section v-for="{ kind, page } in near?.filter((n) => n.page.total)" :key="kind">
            <h2>{{ lists[kind].title }} <span class="small">{{ page.total }}</span></h2>
            <ul class="rows">
                <li v-for="r in page.data.slice(0, 12)" :key="r.id">
                    <RouterLink :to="`/${kind}/${r.id}`"><b>{{ kind === 'hours' ? r.worker : r.number ?? 'Draft' }}</b> <span>{{ kind === 'hours' ? r.notes : r.title }}</span></RouterLink>
                    <span class="side">{{ kind === 'hours' ? hours(r.seconds) : money(r.type === 'credit' ? -r.gross : (r.gross ?? r.price)) }}<small>{{ day(r.worked_on ?? r.issued_on ?? r.quoted_on ?? r.starts_on) }}</small></span>
                    <Status v-if="r.status" :value="r.credited ? 'credited' : r.status" />
                </li>
            </ul>
        </section>
        <History v-if="list !== 'staff' || session.user.role === 'owner'" ref="history" :list="list" :id="id" />
    </template>
</template>
