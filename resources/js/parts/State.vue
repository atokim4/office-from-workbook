<script setup>
defineProps({ loading: Boolean, error: { type: String, default: '' }, has: Boolean });
defineEmits(['again']);
</script>

<template>
    <p v-if="error" class="problem" role="alert">{{ error }} <button type="button" class="plain" @click="$emit('again')">Try again</button></p>
    <p v-else-if="loading && !has" class="wait" role="status">Loading…</p>
</template>
