<script setup>
import { computed, ref, useTemplateRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, get } from '../api';
import { day, money, pence, plain, thousandths, today, totals } from '../format';
import { useAction, useLoad } from '../load';
import CustomerPicker from '../parts/CustomerPicker.vue';
import History from '../parts/History.vue';
import State from '../parts/State.vue';
import Status from '../parts/Status.vue';

const route = useRoute();
const router = useRouter();
const id = route.params.id;
const customer = ref(null);
const blank = () => ({ description: '', quantity: '1', unit_price: '', vat_rate: 2000 });
const lines = ref(null);
const job = ref(null);
const history = useTemplateRef('history');
const { busy, error: failed, run } = useAction();

const { data: invoice, error, loading, load } = useLoad(async () => {
    if (id) return get(`invoices/${id}`);
    lines.value = [blank()];
    if (route.query.job) {
        job.value = await get(`jobs/${route.query.job}`);
        customer.value = job.value.customer_id;
        lines.value[0].description = job.value.title ?? '';
        if (job.value.price_basis === 'net') lines.value[0].unit_price = plain(job.value.price);
    }
    return {};
});

const read = computed(() => (lines.value ?? []).map((l) => ({ description: l.description.trim(), quantity: thousandths(l.quantity), unit_price: pence(l.unit_price) ?? undefined, vat_rate: l.vat_rate })));
const clear = computed(() => read.value.filter((l) => l.quantity && l.unit_price !== undefined));
const sums = computed(() => totals(lines.value ? clear.value : (invoice.value?.lines ?? [])));
// Taking VAT out of a price can leave a penny: no net amount gives exactly that total.
const net = computed(() => Math.round((job.value?.price ?? 0) / 1.2));
const penny = computed(() => net.value + Math.floor((net.value * 2000 + 5000) / 10000) - (job.value?.price ?? 0));
const useAs = (p) => (lines.value[0].unit_price = plain(p));

const edit = () => (lines.value = invoice.value.lines.map((l) => ({ ...l, quantity: String(l.quantity / 1000), unit_price: plain(l.unit_price) })));
const save = () => run(async () => {
    const wrong = read.value.findIndex((l) => !l.description || !l.quantity || l.unit_price === undefined);
    if (wrong >= 0) throw new Error(`Line ${wrong + 1} needs a description, a quantity and a price such as 45.00.`);
    if (id) {
        await api('PUT', `invoices/${id}/lines`, { version: invoice.value.version, lines: read.value });
        lines.value = null;
        return refresh();
    }
    if (!customer.value) throw new Error('Pick the customer from the list that opens while you type.');
    router.replace(`/invoices/${(await api('POST', 'invoices', { customer_id: customer.value, job_id: job.value?.id ?? null, lines: read.value })).id}`);
});
const refresh = () => Promise.all([load(), history.value?.load()]);
const act = (work) => run(async () => (await work(), refresh()));
const issue = () => act(() => api('POST', `invoices/${id}/issue`));
const paid = () => act(() => api('PATCH', `invoices/${id}`, { version: invoice.value.version, status: 'paid', paid_on: today() }));
const credit = () => window.confirm(`Make a credit note for all of ${invoice.value.number} (${money(invoice.value.gross)})? This can't be taken back.`) && act(() => api('POST', `invoices/${id}/credit`));
const discard = () => window.confirm('Throw this draft away?') && run(async () => (await api('DELETE', `invoices/${id}`), router.replace('/invoices')));
const isOwed = computed(() => invoice.value.number && invoice.value.type === 'invoice' && !invoice.value.credited_by && ['issued', 'sent', 'unpaid'].includes(invoice.value.status));
const print = () => window.print();
</script>

<template>
    <p class="back"><RouterLink to="/invoices">Invoices</RouterLink></p>
    <State v-bind="{ loading, error, has: !!invoice }" @again="load" />
    <template v-if="invoice">
        <div class="top">
            <h1>{{ !id ? 'New invoice' : invoice.number ? `${invoice.type === 'credit' ? 'Credit note' : 'Invoice'} ${invoice.number}` : 'Draft invoice' }} <Status v-if="id" :value="invoice.credited_by ? 'credited' : invoice.status" /></h1>
            <template v-if="id && !lines">
                <template v-if="!invoice.number">
                    <button type="button" class="go" :disabled="busy" @click="issue">Issue it</button>
                    <button type="button" class="second" @click="edit">Change the lines</button>
                    <button type="button" class="second" :disabled="busy" @click="discard">Discard</button>
                </template>
                <button v-if="isOwed" type="button" class="go" :disabled="busy" @click="paid">Paid today</button>
                <button v-if="invoice.number" type="button" class="second" @click="print">Print</button>
                <button v-if="invoice.number && invoice.type === 'invoice' && !invoice.credited_by" type="button" class="second" :disabled="busy" @click="credit">Credit note</button>
            </template>
        </div>
        <p v-if="failed" class="problem" role="alert">{{ failed }}</p>
        <p v-if="id && !invoice.number" class="small">A draft has no number. It gets the next one when you issue it, and can't be changed after that.</p>
        <p v-if="invoice.credited_by">Taken back in full by <RouterLink :to="`/invoices/${invoice.credited_by.id}`">credit note {{ invoice.credited_by.number }}</RouterLink>.</p>

        <form v-if="lines" class="panel lines" @submit.prevent="save">
            <p v-if="job">For <RouterLink :to="`/jobs/${job.id}`">job {{ job.number }}</RouterLink>, {{ job.customer }}</p>
            <CustomerPicker v-else-if="!id" v-model="customer" />
            <div v-if="job?.price != null && job.price_basis !== 'net'" class="earth">
                <span v-if="job.price_basis === 'unstated'">The job says {{ money(job.price) }}, but not whether VAT is inside.</span>
                <span v-else>The job says {{ money(job.price) }} with VAT inside.</span>
                <span><button v-if="job.price_basis === 'unstated'" type="button" class="second" @click="useAs(job.price)">VAT comes on top</button>
                    <button type="button" class="second" @click="useAs(net)">Take 20% VAT out: {{ money(net) }}</button></span>
                <small v-if="penny">With VAT added again this comes to {{ money(job.price + penny) }}: no net amount gives exactly {{ money(job.price) }}.</small>
            </div>
            <fieldset v-for="(l, i) in lines" :key="i">
                <legend class="off">Line {{ i + 1 }}</legend>
                <label class="what">Work or material<input v-model="l.description" maxlength="500"></label>
                <label>Quantity<input v-model="l.quantity" inputmode="decimal"></label>
                <label>Price each<input v-model="l.unit_price" inputmode="decimal" placeholder="0.00"></label>
                <label>VAT<select v-model="l.vat_rate"><option :value="2000">20%</option><option :value="500">5%</option><option :value="0">0%</option></select></label>
                <button v-if="lines.length > 1" type="button" class="plain" :aria-label="`Remove line ${i + 1}`" @click="lines.splice(i, 1)">Remove</button>
            </fieldset>
            <button type="button" class="plain" @click="lines.push(blank())">Add a line</button>
            <p class="sum">Net {{ money(sums.net) }}, VAT {{ money(sums.vat) }}, total <b>{{ money(sums.gross) }}</b><small v-if="clear.length < lines.length"> without {{ lines.length - clear.length }} unfinished</small></p>
            <div class="acts"><button class="go" :disabled="busy">{{ busy ? 'Saving…' : 'Save the draft' }}</button><button v-if="id" type="button" class="second" @click="lines = null">Cancel</button></div>
        </form>

        <article v-else class="paper">
            <header><div><p class="firm">{{ invoice.seller.name }}</p><p class="small">{{ invoice.seller.address }}<br>VAT no. {{ invoice.seller.vat_number }}</p></div>
                <dl><div v-if="invoice.number"><dt>{{ invoice.type === 'credit' ? 'Credit note' : 'Invoice' }}</dt><dd>{{ invoice.number }}</dd></div><div v-if="invoice.credits"><dt>For invoice</dt><dd>{{ invoice.credits }}</dd></div>
                    <div v-if="invoice.issued_on"><dt>Date</dt><dd>{{ day(invoice.issued_on) }}</dd></div><div v-if="invoice.due_on"><dt>Due</dt><dd>{{ day(invoice.due_on) }}</dd></div><div v-if="invoice.paid_on"><dt>Paid</dt><dd>{{ day(invoice.paid_on) }}</dd></div></dl></header>
            <p>To <RouterLink :to="`/customers/${invoice.customer_id}`">{{ invoice.customer }}</RouterLink><template v-if="invoice.bill_to.address || invoice.bill_to.postcode">, {{ [invoice.bill_to.address, invoice.bill_to.postcode].filter(Boolean).join(' ') }}</template><template v-if="invoice.job">, job <RouterLink :to="`/jobs/${invoice.job_id}`">{{ invoice.job }}</RouterLink></template></p>
            <table v-if="invoice.lines.length">
                <thead><tr><th scope="col">Work or material</th><th scope="col" class="money">Quantity</th><th scope="col" class="money">Each</th><th scope="col" class="money">VAT</th><th scope="col" class="money">Net</th></tr></thead>
                <tbody><tr v-for="l in invoice.lines" :key="l.id"><td>{{ l.description }}</td><td class="money">{{ l.quantity / 1000 }}</td><td class="money">{{ money(l.unit_price) }}</td><td class="money">{{ l.vat_rate / 100 }}%</td><td class="money">{{ money(l.net) }}</td></tr></tbody>
            </table>
            <p v-else class="small">From the old workbook, which kept only the amounts.</p>
            <dl class="totals"><div v-if="invoice.net != null"><dt>Net</dt><dd>{{ money(invoice.net) }}</dd></div>
                <template v-if="invoice.lines.length"><div v-for="r in sums.rates" :key="r.rate"><dt>VAT {{ r.rate / 100 }}% on {{ money(r.net) }}</dt><dd>{{ money(r.vat) }}</dd></div></template>
                <div v-else-if="invoice.vat != null"><dt>VAT</dt><dd>{{ money(invoice.vat) }}</dd></div>
                <div class="all"><dt>{{ invoice.type === 'credit' ? 'Taken back' : 'To pay' }}</dt><dd>{{ money(invoice.gross ?? invoice.net) }}</dd></div></dl>
            <p v-if="invoice.lines.length" class="small">VAT is worked out once per rate, on the sum of its lines, and rounded to the nearest penny.</p>
        </article>
        <History v-if="id" ref="history" list="invoices" :id="id" />
    </template>
</template>
