<script setup>
import { computed, ref } from 'vue';
import { capital, count } from '../format';
import { cellOf } from '../questions';

const OUT = '\u0000out';
const props = defineProps({ q: { type: Object, required: true }, answers: { type: Object, required: true } });
const emit = defineEmits(['answer']);
const typed = ref(props.answers[props.q.key] ?? '');
const all = ref(false);
const isOut = computed(() => props.q.rows.every((r) => props.answers[`row|${r.id}`] === 'skip'));
const chosen = computed(() => (isOut.value && !props.q.options.some(([v]) => v === 'skip') ? OUT : props.answers[props.q.key]));
const rows = computed(() => (all.value ? props.q.rows : props.q.rows.slice(0, 3)));

function choose(value, label) {
    const outs = Object.fromEntries(props.q.rows.map((r) => [`row|${r.id}`, value === OUT ? 'skip' : null]));
    emit('answer', { ...outs, ...(value === OUT ? (props.q.key.startsWith('row|') ? {} : { [props.q.key]: null }) : { [props.q.key]: value }) }, { why: props.q.why, label });
}
const type = () => typed.value.trim() !== '' && choose(typed.value.trim(), typed.value.trim());
const leave = computed(() => (props.q.rows.length === 1 ? 'Leave this row out' : `Leave these ${props.q.rows.length} rows out`));
</script>

<template>
    <fieldset class="question">
        <legend>{{ capital(q.why) }}</legend>
        <ul class="source">
            <li v-for="r in rows" :key="r.id"><b>{{ r.sheet }} row {{ r.row }}</b> <template v-for="(text, at, i) in r.raw" :key="at"><span v-if="i" class="gap"> | </span><mark v-if="cellOf(q.key) === at">{{ text }}</mark><template v-else>{{ text }}</template></template></li>
            <li v-if="q.rows.length > 3"><button type="button" class="plain" @click="all = !all">{{ all ? 'Show fewer' : `Show all ${count(q.rows.length, 'row')}` }}</button></li>
        </ul>
        <div class="choices">
            <label v-for="[value, label] in q.options" :key="value"><input type="radio" :name="q.key" :checked="chosen === value" @change="choose(value, label)">{{ capital(label) }}</label>
            <span v-if="q.typed && !q.options.length" class="typed"><label>What it should say<input v-model="typed" maxlength="500" @keydown.enter.prevent="type" @blur="type"></label></span>
            <label v-if="!q.options.some(([v]) => v === 'skip')"><input type="radio" :name="q.key" :checked="chosen === OUT" @change="choose(OUT, leave)">{{ leave }}</label>
        </div>
    </fieldset>
</template>
