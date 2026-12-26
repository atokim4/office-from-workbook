<script setup>
import { computed } from 'vue';
import { count } from '../format';

/** All rows go in as one cable and come out as its cores. The cores' thickness is their share of the rows. */
const props = defineProps({ counts: { type: Object, required: true }, finished: Boolean });
const cores = computed(() => [
    ['imported', props.finished ? 'imported' : 'will be imported'], ['merged', props.finished ? 'merged into another row' : 'will be merged'], ['needs_you', props.counts.needs_you === 1 ? 'needs you' : 'need you'], ['left_out', 'left out by you'],
].map(([is, label]) => ({ is, label, n: props.counts[is] })).filter((c) => c.n > 0));
</script>

<template>
    <div class="cable">
        <p class="sheath"><b>{{ counts.rows.toLocaleString('en-GB') }}</b> {{ counts.rows === 1 ? 'row' : 'rows' }} in the workbook</p>
        <ul :aria-label="`${count(counts.rows, 'row')}: `">
            <li v-for="c in cores" :key="c.is" :data-is="c.is" ><i aria-hidden="true" :style="{ height: `max(5px, ${(c.n / counts.rows) * 8.5}rem)` }" /><span><b>{{ c.n.toLocaleString('en-GB') }}</b> {{ c.label }}</span></li>
        </ul>
    </div>
</template>
