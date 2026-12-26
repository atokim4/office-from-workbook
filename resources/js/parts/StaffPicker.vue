<script setup>
import { get } from '../api';
import { useLoad } from '../load';

const chosen = defineModel({ type: Number, default: null });
defineProps({ none: { type: String, required: true } });
const { data } = useLoad(() => get('staff'));
</script>

<template>
    <select v-model="chosen">
        <option :value="null">{{ none }}</option>
        <option v-for="s in data?.data" :key="s.id" :value="s.id">{{ s.name }}</option>
    </select>
</template>
