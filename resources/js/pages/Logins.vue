<script setup>
import { ref } from 'vue';
import { api, get, session } from '../api';
import { useAction, useLoad } from '../load';
import State from '../parts/State.vue';
import { demoDay } from '../format';
import StaffPicker from '../parts/StaffPicker.vue';

const ROLES = { owner: 'Owner: everything, pay and workbooks included', office: 'Office: everything except pay, workbooks and logins', worker: 'Field worker: own jobs and hours, no prices' };
const { data, error, loading, load } = useLoad(() => get('logins'));
const form = ref(null);
const { busy, error: failed, fields: wrong, run } = useAction();
const start = (u) => (form.value = u ? { ...u, password: '' } : { name: '', email: '', role: 'worker', staff_id: null, password: '' });
const save = () => run(async () => {
    const { id, password, ...rest } = form.value;
    await api(id ? 'PATCH' : 'POST', id ? `logins/${id}` : 'logins', { ...rest, ...(password || !id ? { password } : {}) });
    form.value = null;
    await load();
});
const remove = () => window.confirm(`Remove the login of ${form.value.name}? Their hours and jobs stay.`) && run(async () => {
    await api('DELETE', `logins/${form.value.id}`);
    form.value = null;
    await load();
});
</script>

<template>
    <div class="top"><h1>Logins</h1><button v-if="!form && !demoDay" type="button" class="go" @click="start()">New login</button></div>
    <form v-if="form" class="fields panel" @submit.prevent="save">
        <label>Name<input v-model="form.name" required maxlength="190"><em v-if="wrong.name">{{ wrong.name }}</em></label>
        <label>Email<input v-model="form.email" type="email" required><em v-if="wrong.email">{{ wrong.email }}</em></label>
        <label class="long">May see<select v-model="form.role" :disabled="form.id === session.user.id"><option v-for="(w, r) in ROLES" :key="r" :value="r">{{ w }}</option></select></label>
        <label>Staff member<StaffPicker v-model="form.staff_id" none="None" /><em v-if="wrong.staff_id">{{ wrong.staff_id }}</em></label>
        <label>{{ form.id ? 'New password (empty = keep the old one)' : 'Password' }}<input v-model="form.password" type="password" autocomplete="new-password" minlength="10" :required="!form.id"><em v-if="wrong.password">{{ wrong.password }}</em></label>
        <p v-if="failed" class="problem" role="alert">{{ failed }}</p>
        <div class="acts long"><button class="go" :disabled="busy">Save</button><button type="button" class="second" @click="form = null">Cancel</button><button v-if="form.id && form.id !== session.user.id" type="button" class="second" @click="remove">Remove this login</button></div>
    </form>
    <p v-if="demoDay" class="note">Logins can't be changed in this demo.</p>
    <State v-bind="{ loading, error, has: !!data }" @again="load" />
    <ul v-if="data" class="rows">
        <li v-for="u in data" :key="u.id"><span><b>{{ u.name }}</b> <span>{{ u.email }}</span><small>{{ ROLES[u.role] }}</small></span><button v-if="!demoDay" type="button" class="plain" @click="start(u)">Change</button></li>
    </ul>
</template>
