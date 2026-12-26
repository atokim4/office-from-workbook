<script setup>
import { reactive, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, session } from '../api';
import { capital, count, day, hours, money } from '../format';
import { lists } from '../lists';
import { useLoad } from '../load';
import HoursForm from '../parts/HoursForm.vue';
import State from '../parts/State.vue';
import Status from '../parts/Status.vue';

const route = useRoute();
const router = useRouter();
const list = route.params.list;
const about = lists[list];
const columns = about.columns.filter((c) => !c.ownerOnly || session.user.role === 'owner');
const find = reactive({ q: route.query.q ?? '', status: route.query.status ?? '' });
const { data, error, loading, load } = useLoad(() => get(list, { ...route.query }));

let timer;
watch(find, () => {
    clearTimeout(timer);
    timer = setTimeout(() => route.path === `/${list}` && router.replace({ query: Object.fromEntries(Object.entries(find).filter(([, v]) => v)) }), 250);
});
watch(() => route.query, load);

const shown = (r, c) => {
    const v = r[c.key] ?? (c.alt ? r[c.alt] : null);
    // A credit note takes money back.
    if (c.type === 'money') return money(v != null && r.type === 'credit' ? -v : v);
    return c.type === 'date' ? day(v) : c.type === 'hours' ? hours(v) : (v ?? c.empty ?? '');
};
</script>

<template>
    <div class="top">
        <h1>{{ about.title }}</h1>
        <RouterLink v-if="about.canAdd" class="go" :to="`/${list}/new`">New {{ about.one }}</RouterLink>
    </div>
    <details v-if="list === 'hours'" class="panel"><summary>Add hours</summary><HoursForm @added="load" /></details>
    <form class="find" role="search" @submit.prevent>
        <label>Find<input v-model="find.q" type="search" :placeholder="about.hint"></label>
        <label v-if="about.status">Status<select v-model="find.status"><option value="">All</option><option v-for="s in about.status" :key="s" :value="s">{{ capital(s) }}</option></select></label>
        <p v-if="data" role="status">{{ count(data.total, about.one, about.many) }}</p>
    </form>
    <State v-bind="{ loading, error, has: !!data }" @again="load" />
    <template v-if="data">
        <table v-if="data.data.length" class="list" :aria-busy="loading">
            <thead><tr><th v-for="c in columns" :key="c.key" scope="col" :class="[`is-${c.type}`, { wide: c.wide }]">{{ c.label }}</th></tr></thead>
            <tbody>
                <tr v-for="r in data.data" :key="r.id" @click="$event.target.closest('a') || router.push(`/${list}/${r.id}`)">
                    <td v-for="c in columns" :key="c.key" :class="[`is-${c.type}`, { wide: c.wide, number: c.number }]">
                        <RouterLink v-if="c.main" :to="`/${list}/${r.id}`">{{ shown(r, c) || 'No description' }}</RouterLink>
                        <Status v-else-if="c.type === 'status'" :value="r.credited ? 'credited' : r.status" />
                        <template v-else>{{ shown(r, c) }}</template>
                        <small v-if="c.under">{{ r[c.under] }}</small>
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else-if="find.q || find.status" class="none">Nothing here matches. <button type="button" class="plain" @click="find.q = find.status = ''">Show all</button></p>
        <p v-else class="none">Nothing here yet.<template v-if="session.user.role === 'owner'"> <RouterLink to="/imports">Bring in a workbook</RouterLink></template></p>
        <nav v-if="data.last_page > 1" class="pages" aria-label="Pages">
            <RouterLink v-if="data.current_page > 1" :to="{ query: { ...route.query, page: data.current_page - 1 } }">Previous</RouterLink>
            <span>Page {{ data.current_page }} of {{ data.last_page }}</span>
            <RouterLink v-if="data.current_page < data.last_page" :to="{ query: { ...route.query, page: data.current_page + 1 } }">Next</RouterLink>
        </nav>
    </template>
</template>
