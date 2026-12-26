<script setup>
import { capital } from '../format';

defineProps({ value: { type: String, default: '' } });
</script>

<template><span v-if="value" class="status" :data-is="value">{{ capital(value) }}</span></template>
