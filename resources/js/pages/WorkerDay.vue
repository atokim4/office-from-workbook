<script setup>
import { computed, ref } from 'vue';
import { get, session } from '../api';
import { addDays, day, hours, longDay, today } from '../format';
import { useLoad } from '../load';
import HoursForm from '../parts/HoursForm.vue';
import State from '../parts/State.vue';
import Status from '../parts/Status.vue';

const now = today();
const { data, error, loading, load } = useLoad(async () => {
    const [jobs, customers, worked] = await Promise.all([get('jobs'), get('customers'), get('hours')]);
    return { jobs: jobs.data, worked: worked.data, customers: Object.fromEntries(customers.data.map((c) => [c.id, c])) };
});
const open = computed(() => (data.value?.jobs ?? []).filter((j) => ['booked', 'in progress'].includes(j.status)).sort((a, b) => (a.starts_on ?? '9').localeCompare(b.starts_on ?? '9')));
const groups = computed(() => [
    ['Today', open.value.filter((j) => j.starts_on === now || (j.starts_on < now && j.ends_on >= now))],
    ['Started before, still open', open.value.filter((j) => j.starts_on && j.starts_on < now && !(j.ends_on >= now))],
    ['Coming up', open.value.filter((j) => !j.starts_on || j.starts_on > now)],
]);
const monday = addDays(now, -((new Date(`${now}T00:00Z`).getUTCDay() + 6) % 7));
const week = computed(() => (data.value?.worked ?? []).filter((h) => h.worked_on >= monday && h.worked_on <= addDays(monday, 6)));
const adding = ref(null);
const add = (id) => (adding.value = adding.value === id ? null : id);
const phone = (c) => c?.mobile || c?.phone;
</script>

<template>
    <h1>{{ longDay(now) }}</h1>
    <State v-bind="{ loading, error, has: !!data }" @again="load" />
    <template v-if="data">
        <section v-for="[title, jobs] in groups" :key="title">
            <h2 v-if="jobs.length || title === 'Today'">{{ title }}</h2>
            <p v-if="title === 'Today' && !jobs.length" class="none">No job is booked for you today.</p>
            <article v-for="j in jobs" :key="j.id" class="job">
                <h3>{{ j.title || 'No description' }}</h3>
                <p>{{ j.customer }}<template v-if="j.site">, {{ j.site }}</template></p>
                <p v-if="data.customers[j.customer_id]?.address" class="small">{{ data.customers[j.customer_id].address }} {{ data.customers[j.customer_id].postcode }}</p>
                <p class="small">Job {{ j.number }}<template v-if="title !== 'Today'">, {{ day(j.starts_on) || 'no date yet' }}</template> <Status :value="j.status" /></p>
                <div class="acts">
                    <button type="button" class="go" :aria-expanded="adding === j.id" @click="add(j.id)">{{ adding === j.id ? 'Close' : 'Add hours' }}</button>
                    <a v-if="phone(data.customers[j.customer_id])" class="second" :href="`tel:${phone(data.customers[j.customer_id])}`">Call {{ data.customers[j.customer_id].contact || 'customer' }}</a>
                </div>
                <HoursForm v-if="adding === j.id" :jobs="data.jobs" :job-id="j.id" @added="load" />
            </article>
        </section>
        <section>
            <h2>Your hours this week: {{ hours(week.reduce((s, h) => s + h.seconds, 0)) }}</h2>
            <ul v-if="week.length" class="rows">
                <li v-for="h in week" :key="h.id"><span><b>{{ day(h.worked_on) }}</b> <span>{{ h.job ? `Job ${h.job}` : 'Not on a job' }}{{ h.notes ? `, ${h.notes}` : '' }}</span></span><span class="side">{{ hours(h.seconds) }}</span></li>
            </ul>
            <p v-else class="none">None yet.</p>
            <button type="button" class="second" :aria-expanded="adding === 0" @click="add(0)">{{ adding === 0 ? 'Close' : 'Add hours without a job' }}</button>
            <HoursForm v-if="adding === 0" :jobs="data.jobs" @added="load" />
        </section>
    </template>
</template>
