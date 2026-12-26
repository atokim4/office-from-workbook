<script setup>
import { capital } from '../format';
import StaffPicker from './StaffPicker.vue';

/** Inputs for a record. Money stays the text a person typed until the form is sent. */
const form = defineModel({ type: Object, required: true });
defineProps({ fields: { type: Array, required: true }, errors: { type: Object, default: () => ({}) } });
</script>

<template>
    <label v-for="f in fields" :key="f.key" :class="{ long: f.type === 'long' }">
        {{ f.label }}
        <textarea v-if="f.type === 'long'" v-model="form[f.key]" rows="3" />
        <select v-else-if="f.type === 'select'" v-model="form[f.key]"><option v-for="o in f.options" :key="o" :value="o">{{ f.words?.[o] ?? capital(o) }}</option></select>
        <StaffPicker v-else-if="f.type === 'staff'" v-model="form[f.key]" none="Nobody yet" />
        <input v-else-if="f.type === 'money'" v-model="form[f.key]" inputmode="decimal" placeholder="0.00">
        <input v-else v-model="form[f.key]" :type="f.type ?? 'text'" :required="f.required">
        <em v-if="errors[f.key]" role="alert">{{ errors[f.key] }}</em>
    </label>
</template>
