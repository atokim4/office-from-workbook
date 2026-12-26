<script setup>
import { day } from '../format';
import Status from './Status.vue';

defineProps({ jobs: { type: Array, required: true }, status: Boolean });
</script>

<template>
    <ul class="rows">
        <li v-for="j in jobs" :key="j.id">
            <RouterLink :to="`/jobs/${j.id}`"><b>{{ j.title || 'No description' }}</b> <span>{{ j.customer }}</span></RouterLink>
            <span class="side">{{ j.worker || 'Nobody yet' }}<small>{{ day(j.starts_on) || 'No date' }}</small></span>
            <Status v-if="status" :value="j.status" />
        </li>
    </ul>
</template>
