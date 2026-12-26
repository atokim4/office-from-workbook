<script setup>
import { get } from '../api';
import { count, day, longDay, money } from '../format';
import { useLoad } from '../load';
import JobRows from '../parts/JobRows.vue';
import State from '../parts/State.vue';

const { data, error, loading, load } = useLoad(() => get('overview'));
</script>

<template>
    <h1>{{ data ? longDay(data.today) : 'This week' }}</h1>
    <State v-bind="{ loading, error, has: !!data }" @again="load" />
    <div v-if="data" class="week">
        <p v-for="w in data.waiting" :key="w.id" class="earth">
            <span><b>{{ count(w.total, 'row') }}</b> of {{ w.file_name }} {{ w.total === 1 ? 'waits' : 'wait' }} for an answer and {{ w.total === 1 ? 'isn\'t' : 'aren\'t' }} in the lists yet.</span>
            <RouterLink class="go" :to="`/imports/${w.id}`">Answer the questions</RouterLink>
        </p>
        <section>
            <h2>On now</h2>
            <JobRows v-if="data.on_now.length" :jobs="data.on_now" />
            <p v-else class="none">No job is in progress.</p>
            <h2>Booked next</h2>
            <JobRows v-if="data.next_up.length" :jobs="data.next_up" />
            <p v-else class="none">Nothing is booked. <RouterLink to="/jobs/new">Book a job</RouterLink></p>
        </section>
        <section>
            <h2>Still to be paid</h2>
            <p class="sum"><b>{{ money(data.owed.gross) }}</b> on {{ count(data.owed.count, 'invoice') }}<template v-if="data.owed.unknown">, {{ data.owed.unknown }} without an amount</template></p>
            <template v-if="data.overdue.length">
                <h3>Overdue: {{ money(data.overdue_gross) }}</h3>
                <ul class="rows">
                    <li v-for="i in data.overdue" :key="i.id">
                        <RouterLink :to="`/invoices/${i.id}`"><b>{{ i.customer }}</b> <span>{{ i.number }}</span></RouterLink>
                        <span class="side">{{ money(i.gross) }}<small>due {{ day(i.due_on) }}</small></span>
                    </li>
                </ul>
            </template>
            <p v-if="data.drafts"><RouterLink to="/invoices?status=draft">{{ count(data.drafts, 'draft') }} not issued yet</RouterLink></p>
            <h2>Done, no invoice yet</h2>
            <JobRows v-if="data.to_invoice.length" :jobs="data.to_invoice" />
            <p v-else class="none">Every finished job has an invoice.</p>
        </section>
    </div>
</template>
