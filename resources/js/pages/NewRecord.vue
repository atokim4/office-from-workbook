<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { money, pence, totals } from '../format';
import { lists } from '../lists';
import { useAction } from '../load';
import CustomerPicker from '../parts/CustomerPicker.vue';
import Fields from '../parts/Fields.vue';

const { list } = useRoute().params;
const router = useRouter();
const about = lists[list];
const isQuote = list === 'quotes';
const fields = isQuote ? [{ key: 'title', label: 'Work', required: true }, { key: 'net', label: 'Price without VAT', type: 'money' }, { key: 'notes', label: 'Notes', type: 'long' }] : about.fields.filter((f) => !f.link);
const form = ref({ staff_id: null, ...(list === 'jobs' ? { status: 'booked', price_basis: 'net' } : {}) });
const customer = ref(null);
const rate = ref(2000);
const { busy, error, fields: wrong, run } = useAction();
const sums = computed(() => (pence(form.value.net) ? totals([{ quantity: 1000, unit_price: pence(form.value.net), vat_rate: rate.value }]) : null));

const save = () => run(async () => {
    const body = Object.fromEntries(fields.map((f) => [f.key, f.type === 'money' ? pence(form.value[f.key]) : form.value[f.key] || null]));
    const unclear = fields.find((f) => f.type === 'money' && body[f.key] === undefined);
    if (unclear) throw new Error(`${unclear.label}: write an amount such as 1250 or 1,250.50.`);
    if (list !== 'customers') {
        if (!customer.value) throw new Error('Pick the customer from the list that opens while you type.');
        body.customer_id = customer.value;
    }
    if (isQuote) body.vat_rate = rate.value;
    router.replace(`/${list}/${(await api('POST', list, body)).id}`);
});
</script>

<template>
    <p class="back"><RouterLink :to="`/${list}`">{{ about.title }}</RouterLink></p>
    <h1>New {{ about.one }}</h1>
    <form class="fields panel" @submit.prevent="save">
        <CustomerPicker v-if="list !== 'customers'" v-model="customer" />
        <Fields v-model="form" :fields="fields" :errors="wrong" />
        <label v-if="isQuote">VAT rate<select v-model="rate"><option :value="2000">20%</option><option :value="500">5%</option><option :value="0">0%</option></select></label>
        <p v-if="sums" class="long">With VAT: <b>{{ money(sums.gross) }}</b> ({{ money(sums.vat) }} VAT)</p>
        <p v-if="error" class="problem" role="alert">{{ error }}</p>
        <button class="go" :disabled="busy">{{ busy ? 'Saving…' : `Add this ${about.one}` }}</button>
    </form>
</template>
