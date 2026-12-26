<script setup>
import { computed, reactive, ref } from 'vue';
import { api, get, session } from '../api';
import { hours, today } from '../format';
import { useAction, useLoad } from '../load';
import StaffPicker from './StaffPicker.vue';

const props = defineProps({ jobs: { type: Array, default: null }, jobId: { type: Number, default: null } });
const emit = defineEmits(['added']);
const isWorker = session.user.role === 'worker';
const form = reactive({ staff_id: session.user.staff_id, job_id: props.jobId, worked_on: today(), seconds: 27000, notes: '' });
const { data: own } = useLoad(async () => props.jobs ?? (await get('jobs')).data);
const choices = computed(() => props.jobs ?? own.value ?? []);
const { busy, error, run } = useAction();
const done = ref('');
const step = (by) => (form.seconds = Math.min(57600, Math.max(900, form.seconds + by)));

const save = () => run(async () => {
    done.value = '';
    await api('POST', 'hours', { ...form, notes: form.notes || null });
    done.value = `${hours(form.seconds)} added.`;
    form.notes = '';
    emit('added');
});
</script>

<template>
    <form class="fields hours-form" @submit.prevent="save">
        <label v-if="!isWorker">Who<StaffPicker v-model="form.staff_id" none="Choose a person" /></label>
        <label>Job<select v-model="form.job_id"><option :value="null">Not on a job</option><option v-for="j in choices" :key="j.id" :value="j.id">{{ j.number }}, {{ j.title || j.customer }}</option></select></label>
        <label>Day<input v-model="form.worked_on" type="date" :max="today()" required></label>
        <div class="stepper" role="group" aria-label="Hours worked">
            <button type="button" aria-label="15 minutes less" @click="step(-900)">−</button>
            <output>{{ hours(form.seconds) }}</output>
            <button type="button" aria-label="15 minutes more" @click="step(900)">+</button>
        </div>
        <label class="long">Notes<input v-model="form.notes" maxlength="1000"></label>
        <p v-if="error" class="problem" role="alert">{{ error }}</p>
        <p v-if="done" class="good" role="status">{{ done }}</p>
        <button class="go" :disabled="busy">{{ busy ? 'Saving…' : 'Add these hours' }}</button>
    </form>
</template>
