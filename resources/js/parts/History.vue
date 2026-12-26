<script setup>
import { get } from '../api';
import { capital, money } from '../format';
import { useLoad } from '../load';

const props = defineProps({ list: { type: String, required: true }, id: { type: [String, Number], required: true } });
const { data, error, load } = useLoad(() => get(`${props.list}/${props.id}/history`));
defineExpose({ load });

const MONEY = ['net', 'vat', 'gross', 'price'];
const WORDS = { starts_on: 'start', ends_on: 'finish', worker: 'electrician', title: 'work', price_basis: 'VAT in the price', paid_on: 'paid on', worked_on: 'day', seconds: 'seconds', quoted_on: 'date' };
const say = (k, v) => (v == null || v === '' ? 'empty' : MONEY.includes(k) ? money(v) : String(v));
function changes(h) {
    const [before, after] = [h.before, h.after];
    if (!after) return '';
    return Object.keys(after).filter((k) => before || (after[k] != null && after[k] !== '')).map((k) => `${WORDS[k] ?? k} ${before ? `${say(k, before[k])} → ` : ''}${say(k, after[k])}`).join(' · ');
}
const when = (at) => new Date(`${at.replace(' ', 'T')}`).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' });
</script>

<template>
    <section v-if="data?.length || error" class="history">
        <h2>Who changed what</h2>
        <p v-if="error" class="problem">{{ error }}</p>
        <ol v-else><li v-for="(h, i) in data" :key="i"><b>{{ capital(h.action) }}</b> by {{ h.by ?? 'a removed login' }}, {{ when(h.at) }}<small>{{ changes(h) }}</small></li></ol>
    </section>
</template>
