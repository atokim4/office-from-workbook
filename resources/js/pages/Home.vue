<script setup>
import { session } from '../api';
import Week from './Week.vue';
import WorkerDay from './WorkerDay.vue';
</script>

<template>
    <WorkerDay v-if="session.user.role === 'worker'" />
    <Week v-else />
</template>
