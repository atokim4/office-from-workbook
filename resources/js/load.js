import { onUnmounted, ref, shallowRef } from 'vue';

/** Runs a request and keeps its state. A slower earlier answer never replaces a later one. */
export function useLoad(ask) {
    const data = shallowRef(null);
    const error = ref('');
    const loading = ref(true);
    let turn = 0;
    async function load() {
        const mine = ++turn;
        loading.value = true;
        error.value = '';
        try {
            const got = await ask();
            if (mine === turn) data.value = got;
        } catch (e) {
            if (mine === turn) error.value = e.message;
        } finally {
            if (mine === turn) loading.value = false;
        }
    }
    onUnmounted(() => turn++);
    load();
    return { data, error, loading, load };
}

/** For a button: busy while it runs, the message when it fails. */
export function useAction() {
    const busy = ref(false);
    const error = ref('');
    const fields = ref({});
    async function run(work) {
        if (busy.value) return;
        busy.value = true;
        error.value = '';
        fields.value = {};
        try {
            return await work();
        } catch (e) {
            error.value = e.message;
            fields.value = e.fields ?? {};
        } finally {
            busy.value = false;
        }
    }
    return { busy, error, fields, run };
}
