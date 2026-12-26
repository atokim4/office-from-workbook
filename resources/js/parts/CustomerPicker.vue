<script setup>
import { ref, useId, watch } from 'vue';
import { get } from '../api';

/** The id of a customer found by typing part of the name. Nothing is chosen until one is picked from the list. */
const chosen = defineModel({ type: Number, default: null });
const props = defineProps({ name: { type: String, default: '' } });
const text = ref(props.name);
const found = ref(null);
const id = useId();
let timer;
let turn = 0;
watch(() => props.name, (n) => n && (text.value = n));

function look() {
    chosen.value = null;
    clearTimeout(timer);
    const mine = ++turn;
    if (text.value.trim() === '') return void (found.value = null);
    timer = setTimeout(async () => {
        const got = await get('customers', { q: text.value }).catch(() => null);
        if (mine === turn) found.value = got?.data.slice(0, 8) ?? [];
    }, 200);
}
function pick(c) {
    turn++;
    [chosen.value, text.value, found.value] = [c.id, c.name, null];
}
</script>

<template>
    <div class="picker">
        <label :for="id">Customer</label>
        <input :id="id" v-model="text" autocomplete="off" placeholder="Type part of the name" @input="look">
        <ul v-if="found">
            <li v-for="c in found" :key="c.id"><button type="button" @click="pick(c)">{{ c.name }} <small>{{ c.postcode }}</small></button></li>
            <li v-if="!found.length" class="none">No customer like that. <RouterLink to="/customers/new">Add a new one</RouterLink></li>
        </ul>
    </div>
</template>
